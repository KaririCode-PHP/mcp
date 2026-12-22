#!/usr/bin/env python3
"""Puts one defect at a time into a copy of the codec, and asks for the check that is there to notice it.

A proof that cannot fail proves nothing. A defect counts as noticed only when the
check named beside it fails: a crash, a timeout or another failure does not count.
Run run.sh first, which installs what this uses:

    .venv/bin/python sabotage.py [--php php8.5] [--official]

--official also says whether the conformance framework and the SDK client notice each defect.
"""
import argparse
import shutil
import subprocess
import sys
import tempfile
from pathlib import Path

HERE = Path(__file__).resolve().parent
SCHEMA = HERE / ".spec/schema/2026-07-28"
LAX = """    private static function lax(string $line): mixed
    {
        $convert = static function (mixed $value) use (&$convert): mixed {
            return is_array($value) ? array_map($convert, $value) : ($value instanceof \\stdClass ? new JsonObject(array_map($convert, (array) $value)) : $value);
        };

        return $convert(json_decode($line, false, 64, JSON_THROW_ON_ERROR));
    }

"""
# The defect, the file, the right code, the wrong code, the group of checks and the check that has to fail.
DEFECTS = [
    # Found by the independent review of 2026-12-22.
    ("a number with a fraction or an exponent becomes an id (M0-A1, M0-A2)", "src/Core/Codec/MessageReader.php",
     "return is_int($value) || is_string($value) ? $value : null;",
     "return is_int($value) || is_string($value) ? $value : (is_float($value) && abs($value) <= 9_007_199_254_740_992.0 && floor($value) === $value ? (int) $value : null);",
     "correlation", "each one comes back exactly, or is refused without an id"),
    ("a second parser finds the id of an ambiguous line (M0-A3)", "src/Core/Codec/MessageReader.php",
     "Failure::ambiguous($malformed->offset);", "Failure::invalidRequest(self::id(json_decode($line, true)['id'] ?? null), 'ambiguous');",
     "correlation", "and does not answer for the request that has that id"),
    ("the name of a capability declares it (M0-A4)", "src/Core/Codec/RequestMeta.php",
     "                'sampling' => Shape::object(['context' => $any, 'tools' => $any]),\n", "",
     "table", "a capability is declared by an object, not by its name"),
    ("any text is a log level (M0-A5)", "src/Core/Codec/RequestMeta.php",
     "Shape::oneOf('debug', 'info', 'notice', 'warning', 'error', 'critical', 'alert', 'emergency')", "$text",
     "table", "a log level is one of the schema"),
    ("only 64 lines are read ahead (M0-A6)", "src/Core/Codec/Inbox.php", "MAX_LINES = 1_024", "MAX_LINES = 64",
     "cancellation", "a cancellation behind 64 requests is seen"),
    # Found when the review was repeated.
    ("a malformed cancellation counts", "src/Core/Codec/StdioServer.php", " && self::cancellation()->broken($notification->params, 'params') === null", "",
     "malformed_cancellations", "malformed cancellations do not stop a request that runs"),
    # Found while the review was answered.
    ("a large progress token is written through a double", "src/Core/Codec/MessageWriter.php",
     "self::id($message->token)", "CanonicalJson::of($message->token)", "correlation", "a progress token comes back exactly"),
    ("standard input is not set apart", "src/Core/Wire.php", "        fclose($stdin);\n", "", "purity", "a tool cannot take the messages of the client"),
    ("any number of lines can wait", "src/Core/Codec/Inbox.php", "count($this->waiting) >= self::MAX_LINES || ", "",
     "cancellation", "a cancellation behind 1,500 requests comes late"),
    ("any number of bytes can wait", "src/Core/Codec/Inbox.php", " || $this->bytes >= self::MAX_BYTES", "",
     "cancellation", "a cancellation behind 10 MiB comes late"),
    ("the metadata has any shape", "src/Core/Codec/RequestMeta.php", "$broken = self::shape()->broken($meta, '_meta');", "$broken = null;", "shapes", "shapes of every member"),
    ("so do the params of a call", "src/Core/Codec/CallParams.php", "$broken = self::shape()->broken($request->params, 'params');", "$broken = null;", "shapes", "shapes of every member"),
    ("a refusal overtakes the answers before it", "src/Core/Codec/StdioServer.php",
     "$this->inbox->add($line, $message->id);", "$message instanceof Failure ? $this->send($message) : $this->inbox->add($line, $message->id);",
     "correlation", "each one comes back exactly, or is refused without an id"),
    # The others.
    ("an unreadable id is written as null", "src/Core/Codec/MessageWriter.php", "$failure->id === null ? '' :", "$failure->id === null ? '\"id\":null,' :",
     "vectors", "text that is not JSON is refused without an id"),
    ("an integer id goes through a double", "src/Core/Codec/MessageWriter.php", "is_int($id) ? (string) $id", "is_int($id) ? CanonicalJson::of((float) $id)",
     "vectors", "an integer id keeps every digit"),
    ("{} is written as []", "src/Core/Codec/Protocol.php", "$tools = ['tools' => new JsonObject()];", "$tools = ['tools' => []];", "table", "discovery needs no handshake"),
    ("no resultType", "src/Core/Codec/Protocol.php", "            'resultType' => 'complete',\n", "", "vectors", "discovery is served"),
    ("no ttlMs", "src/Core/Codec/Protocol.php", "'ttlMs' => 0, ", "", "table", "discovery needs no handshake / the schema takes the answer"),
    ("any revision is accepted", "src/Core/Codec/RequestMeta.php", "? Failure::unsupportedVersion(id: $request->id, requested: $version, supported: Protocol::REVISION)", "? self::ofThisRevision($request, $meta)",
     "vectors", "another revision is refused with the one that is served"),
    ("a missing capability is ignored", "src/Core/Codec/Protocol.php", "$missing !== [] =>", "false =>", "table", "a tool that needs a capability refuses a client that does not declare it"),
    ("the message of an exception reaches the client", "src/Core/Codec/Protocol.php", "throw $thrown : Failure::internal($request->id);", "throw $thrown : Failure::invalidRequest($request->id, $thrown->getMessage());",
     "purity", "the exception leaves its class, not its message"),
    ("the code of an unsupported version is the one of a draft", "src/Enum/RpcErrorCode.php", "-32_022", "-32_004", "vectors", "another revision is refused with the one that is served"),
    ("missing client capabilities are accepted", "src/Core/Codec/RequestMeta.php",
     "return self::refused($request, '_meta.' . self::PREFIX . 'clientCapabilities is not an object');", "$capabilities = new JsonObject();", "vectors", "the capabilities are required"),
    ("a repeated name keeps its last value", "src/Core/Codec/MessageReader.php", "StrictJsonReader::read(json: $line, depth: self::MAX_DEPTH, format: 'json-rpc')", "self::lax($line)",
     "table", "a line that is ambiguous is refused without an id"),
    ("a notification is answered", "src/Core/Codec/MessageReader.php", "if (!array_key_exists('id', $members) && is_string($members['method'] ?? null)) {", "if (false) {",
     "vectors", "a notification is never answered"),
    ("a cancelled request is answered", "src/Core/Codec/StdioServer.php", "            if (!$this->isCancelled()) {\n                $this->send($answer);\n            }", "            $this->send($answer);",
     "cancellation", "the cancelled request is not answered, the next one is"),
    ("a waiting request cannot be cancelled", "src/Core/Codec/StdioServer.php", "        $this->inbox->drop($id);\n", "", "cancellation", "a waiting request that is cancelled never starts"),
    ("a line that is too long is kept", "src/Core/Codec/Frames.php", "$tooLong = strlen($line) > $this->limit;", "$tooLong = false;", "limits", "an endless line is refused before it ends"),
    ("the last line needs its break", "src/Core/Codec/Frames.php", "$last = $this->ended && $line !== '';", "$last = false;", "framing", "the last line may miss its break"),
    ("progress is sent under another token", "src/Core/Codec/Call.php", "new Progress(token: $this->progressToken,", "new Progress(token: 'other',", "table", "progress is sent before the result, under the token of the request"),
    ("standard output is not set apart", "src/Core/Wire.php", "        fclose($stdout);\n", "", "purity", "only messages reach standard output"),
]


def failures(command, folder, timeout=180):
    """The checks that failed, or what stopped them from running to the end."""
    try:
        process = subprocess.run(command, cwd=folder, capture_output=True, text=True, timeout=timeout, check=False)
    except subprocess.TimeoutExpired:
        return ["the checks did not end in time"]
    if process.returncode == 0:
        return []
    return [line.removeprefix("  FAIL ") for line in process.stdout.splitlines() if line.startswith("  FAIL ")] or [f"the checks broke: {(process.stderr or process.stdout)[-300:]}"]


def main():
    parser = argparse.ArgumentParser(description=__doc__.splitlines()[0])
    parser.add_argument("--php", default="php")
    parser.add_argument("--official", action="store_true")
    options = parser.parse_args()
    missed = []
    official = {"framework": 0, "SDK": 0}
    for name, file, right, wrong, group, reason in DEFECTS:
        with tempfile.TemporaryDirectory(prefix="m0-") as folder:
            copy = Path(folder) / "proof/m0"
            shutil.copytree(HERE, copy, symlinks=True, ignore=shutil.ignore_patterns(".spec", ".venv", "node_modules", "results"))
            shutil.copytree(HERE.parent.parent / "src", Path(folder) / "src")
            target = Path(folder) / file
            code = target.read_text(encoding="utf-8")
            if code.count(right) != 1:
                raise SystemExit(f"{file} no longer has the code of this defect: {name}")
            code = code.replace(right, wrong)
            if "self::lax(" in code:
                code = code.replace("    /**\n     * The value as the id of a request", LAX + "    /**\n     * The value as the id of a request", 1)
            target.write_text(code, encoding="utf-8")
            found = failures([sys.executable, "check.py", "--php", options.php, "--schema", str(SCHEMA / "schema.json"), "--examples", str(SCHEMA / "examples"), "--only", group], copy)
            also = []
            if options.official:
                also = [tool for tool, command in {
                    "framework": [sys.executable, "conformance.py", "--php", options.php, "--framework", str(HERE)],
                    "SDK": [options.php, "sdk/peer.php", options.php],
                }.items() if failures(command, copy)]
                for tool in also:
                    official[tool] += 1
        if any(reason in line for line in found):
            print(f"noticed: {name}{' (also by the ' + ' and the '.join(also) + ')' if also else ''}", flush=True)
        else:
            missed.append(name)
            print(f"MISSED: {name}: {reason!r} did not fail, but {found or 'nothing'}"[:600], flush=True)
    print(f"{len(DEFECTS)} defects, {len(missed)} missed.{' Noticed by the official tools: ' + str(official) if options.official else ''}")
    return 1 if missed else 0


if __name__ == "__main__":
    sys.exit(main())
