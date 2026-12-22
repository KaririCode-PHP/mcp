#!/usr/bin/env python3
"""Puts one defect at a time into a copy of the codec and says which checks notice it.

A proof that cannot fail proves nothing. Run run.sh first, which installs what this uses:

    .venv/bin/python sabotage.py [--php php8.5]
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
DEFECTS = [
    ("an unreadable id is written as null", "codec/MessageWriter.php", "$failure->id === null ? '' :", "$failure->id === null ? '\"id\":null,' :"),
    ("an integer id goes through a double", "codec/MessageWriter.php", "is_int($id) ? (string) $id", "is_int($id) ? CanonicalJson::of((float) $id)"),
    ("{} is written as []", "codec/Protocol.php", "new JsonObject(['tools' => new JsonObject()])", "new JsonObject(['tools' => []])"),
    ("no resultType", "codec/Protocol.php", "            'resultType' => 'complete',\n", ""),
    ("no ttlMs", "codec/Protocol.php", "'ttlMs' => 0, ", ""),
    ("any revision is accepted", "codec/Protocol.php", "$meta->version !== self::REVISION", "false"),
    ("a missing capability is ignored", "codec/Protocol.php", "return $missing === []", "return true"),
    ("the message of an exception reaches the client", "codec/Protocol.php", "return Failure::internal($request->id);", "return Failure::invalidRequest($request->id, $thrown->getMessage());"),
    ("the code of an unsupported version is the one of a draft", "codec/ErrorCode.php", "-32_022", "-32_004"),
    ("missing client capabilities are accepted", "codec/RequestMeta.php", "=> 'clientCapabilities is not an object'", "=> new self(version: $version, capabilities: new JsonObject(), progressToken: $token)"),
    ("a repeated name keeps its last value", "codec/MessageReader.php", "StrictJsonReader::read(json: $line, depth: self::MAX_DEPTH, format: 'json-rpc')", "self::lax($line)"),
    ("a notification is answered", "codec/MessageReader.php", "return !array_key_exists('id', $members) && is_string($members['method'] ?? null);", "return false;"),
    ("a cancelled request is answered", "codec/StdioServer.php", "        if (!$this->isCancelled()) {\n            $this->send($answer);\n        }", "        $this->send($answer);"),
    ("a waiting request cannot be cancelled", "codec/StdioServer.php", "bool => $message->id !== $id", "bool => true"),
    ("a line that is too long is kept", "codec/Frames.php", "$tooLong = strlen($line) > $this->limit;", "$tooLong = false;"),
    ("the last line needs its break", "codec/Frames.php", "$last = $this->ended && $line !== '';", "$last = false;"),
    ("progress is sent under another token", "codec/Call.php", "'progressToken' => $this->progressToken", "'progressToken' => 'other'"),
    ("standard output is not set apart", "server.php", "$output = WireOutput::claim();", "$output = (object) ['stream' => STDOUT];"),
]


def passes(command, folder):
    try:
        return subprocess.run(command, cwd=folder, capture_output=True, timeout=180, check=False).returncode == 0
    except subprocess.TimeoutExpired:
        return False


def main():
    parser = argparse.ArgumentParser(description=__doc__.splitlines()[0])
    parser.add_argument("--php", default="php")
    php = parser.parse_args().php
    missed = 0
    for name, file, right, wrong in DEFECTS:
        with tempfile.TemporaryDirectory(prefix="m0-") as folder:
            copy = Path(folder) / "m0"
            shutil.copytree(HERE, copy, symlinks=True, ignore=shutil.ignore_patterns(".spec", ".venv", "node_modules"))
            code = (copy / file).read_text(encoding="utf-8")
            if code.count(right) != 1:
                raise SystemExit(f"{file} no longer has the code of this defect: {name}")
            code = code.replace(right, wrong)
            if "self::lax(" in code:
                code = code.replace("    /**\n     * The value as a JSON-RPC id", LAX + "    /**\n     * The value as a JSON-RPC id", 1)
            (copy / file).write_text(code, encoding="utf-8")
            results = {
                "frames": passes([sys.executable, "check.py", "--php", php, "--schema", str(SCHEMA / "schema.json"), "--examples", str(SCHEMA / "examples"), "--mutations", "2000"], copy),
                "framework": passes([sys.executable, "conformance.py", "--php", php, "--framework", str(HERE)], copy),
                "SDK": passes([php, "sdk/peer.php", php], copy),
            }
        noticed = [check for check, result in results.items() if not result]
        missed += not noticed
        print(f"{name}: {', '.join(noticed) or 'NOT NOTICED'}", flush=True)
    print(f"{len(DEFECTS)} defects, {missed} not noticed.")
    return 1 if missed else 0


if __name__ == "__main__":
    sys.exit(main())
