#!/usr/bin/env python3
"""Checks the frames of the M0 server against cases.json and the official schema.

It reads the server only through its standard streams, and JSON only through
Python, so it shares no code with the codec. Usage:

    python3 check.py --schema <schema.json> --examples <examples folder> [--php php8.5]
"""
import argparse
import copy
import json
import os
import random
import select
import socket
import subprocess
import sys
import time
from pathlib import Path

from jsonschema import Draft202012Validator

HERE = Path(__file__).resolve().parent
REVISION = "2026-07-28"
PREFIX = "io.modelcontextprotocol/"
META = {PREFIX + "protocolVersion": REVISION, PREFIX + "clientCapabilities": {}}
FROM = {PREFIX + "serverInfo": {"name": "kariricode-mcp-m0-proof", "version": "0.0.0"}}
REQUESTS = {"server/discover": "DiscoverRequest", "tools/list": "ListToolsRequest", "tools/call": "CallToolRequest"}
RESPONSES = {"server/discover": "DiscoverResultResponse", "tools/list": "ListToolsResultResponse", "tools/call": "CallToolResultResponse"}
ERRORS = {-32700: "ParseError", -32600: "InvalidRequestError", -32601: "MethodNotFoundError", -32602: "InvalidParamsError", -32603: "InternalError"}
ERROR_MESSAGES = {-32021: "MissingRequiredClientCapabilityError", -32022: "UnsupportedProtocolVersionError"}

passed = 0
failed = []


def check(name, condition, detail=""):
    global passed
    if condition:
        passed += 1
    else:
        failed.append(f"{name}: {detail}")
        print(f"  FAIL {name}: {detail}"[:600])


def unique(pairs):
    names = [name for name, _ in pairs]
    if len(names) != len(set(names)):
        raise ValueError("repeated name")
    return dict(pairs)


def parse(line):
    return json.loads(line, object_pairs_hook=unique, parse_constant=lambda text: (_ for _ in ()).throw(ValueError(text)))


def dump(message):
    return json.dumps(message, ensure_ascii=False, separators=(",", ":")).encode()


def same(one, other):
    """Equality that tells 1 from true and "1", which Python's == does not do for booleans."""
    if isinstance(one, bool) or isinstance(other, bool):
        return one is other
    if isinstance(one, dict) and isinstance(other, dict):
        return one.keys() == other.keys() and all(same(one[name], other[name]) for name in one)
    if isinstance(one, list) and isinstance(other, list):
        return len(one) == len(other) and all(map(same, one, other))
    return type(one) is type(other) and one == other or (isinstance(one, (int, float)) and isinstance(other, (int, float)) and one == other)


class Schema:
    def __init__(self, path):
        self.definitions = json.loads(Path(path).read_text(encoding="utf-8"))["$defs"]
        self.validators = {}

    def errors(self, definition, value):
        if definition not in self.validators:
            self.validators[definition] = Draft202012Validator({"$ref": f"#/$defs/{definition}", "$defs": self.definitions})
        return [f"{'/'.join(map(str, error.absolute_path))}: {error.message}"[:200] for error in self.validators[definition].iter_errors(value)]

    def accepts_request(self, message):
        """Whether the schema takes a message as a request of a method this server has, or as any request."""
        method = message.get("method") if isinstance(message, dict) else None
        definitions = [name for name in ("JSONRPCRequest", REQUESTS.get(method) if isinstance(method, str) else None) if name]
        params = message.get("params") if isinstance(message, dict) else None
        return all(not self.errors(name, message) for name in definitions) and not self.errors("RequestParams", params if params is not None else {})

    def frame_errors(self, frame, method):
        """What the schema says against one message of the server."""
        errors = self.errors("JSONRPCMessage", frame)
        if "result" in frame:
            errors += self.errors(RESPONSES.get(method, "JSONRPCResultResponse"), frame)
        elif "error" in frame:
            code = frame["error"].get("code")
            errors += self.errors("JSONRPCErrorResponse", frame)
            errors += self.errors(ERROR_MESSAGES[code], frame) if code in ERROR_MESSAGES else self.errors(ERRORS[code], frame["error"])
        else:
            errors += self.errors("ProgressNotification", frame)
        return errors


class Server:
    """One process of the server, with its three streams."""

    def __init__(self, php):
        self.process = subprocess.Popen(
            [php, "-d", "display_errors=1", str(HERE / "server.php")],
            stdin=subprocess.PIPE, stdout=subprocess.PIPE, stderr=subprocess.PIPE,
        )
        self.buffer = b""

    def send(self, data):
        self.process.stdin.write(data)
        self.process.stdin.flush()

    def line(self, timeout=5.0):
        """The next line of the server, or None when none comes in time."""
        until = time.monotonic() + timeout
        while b"\n" not in self.buffer:
            left = until - time.monotonic()
            if left <= 0 or not select.select([self.process.stdout], [], [], left)[0]:
                return None
            chunk = os.read(self.process.stdout.fileno(), 65536)
            if chunk == b"":
                return None
            self.buffer += chunk
        line, self.buffer = self.buffer.split(b"\n", 1)
        return line

    def end(self):
        """Closes the input and returns the rest of the output, the errors and the exit code."""
        output, errors = self.process.communicate(timeout=30)
        return self.buffer + output, errors, self.process.returncode


def exchange(php, lines):
    """Sends whole lines, closes the input and returns the frames, the errors and the exit code."""
    process = subprocess.run(
        [php, "-d", "display_errors=1", str(HERE / "server.php")],
        input=b"".join(line + b"\n" for line in lines), capture_output=True, timeout=120, check=False,
    )
    output = process.stdout
    if output and not output.endswith(b"\n"):
        raise ValueError("the last line of the output does not end")
    return [parse(line) for line in output.split(b"\n")[:-1]], process.stderr.decode("utf-8", "replace"), process.returncode


def fill(value, tools):
    if isinstance(value, dict):
        return {name: fill(item, tools) for name, item in value.items()}
    if isinstance(value, list):
        return [fill(item, tools) for item in value]
    return {"$meta": META, "$from": FROM, "$tools": tools}.get(value, value) if isinstance(value, str) else value


def request(number, method="tools/call", meta=None, **params):
    return {"jsonrpc": "2.0", "id": number, "method": method, "params": {**params, "_meta": {**META, **(meta or {})}}}


def table(php, schema):
    """Every case of cases.json: the exact frames, and the schema on both sides."""
    for case in json.loads((HERE / "cases.json").read_text(encoding="utf-8"))["cases"]:
        name = case["name"]
        messages = [fill(message, None) for message in case.get("send", [])]
        lines = [dump(message) for message in messages] or [text.encode("utf-8", "surrogatepass") for text in case["raw"]]
        frames, errors, code = exchange(php, lines)
        expected = [fill(frame, None) for frame in case["expect"]]
        check(name, same(frames, expected), f"got {json.dumps(frames, ensure_ascii=False)}")
        check(f"{name} / exit code", code == 0, str(code))

        methods = {repr(message.get("id")): message.get("method") for message in messages if isinstance(message, dict)}
        for frame in frames:
            problems = schema.frame_errors(frame, methods.get(repr(frame.get("id"))))
            check(f"{name} / the schema takes the answer", not problems, str(problems))

        if "raw" in case or not case.get("shape", True):
            continue
        refused = {repr(frame["id"]) for frame in frames if "id" in frame and frame.get("error", {}).get("code") in (-32600, -32602)}
        for message in messages:
            if isinstance(message, dict) and "method" in message and isinstance(message.get("id"), (int, str)) and not isinstance(message["id"], bool):
                check(f"{name} / the schema agrees on id {message['id']!r}", schema.accepts_request(message) == (repr(message["id"]) not in refused), json.dumps(message))


def tools(php, schema):
    """The list has every tool once, always in the same order, and no page after it."""
    first, _, _ = exchange(php, [dump(request(1, "tools/list"))])
    again, _, _ = exchange(php, [dump(request(9, "server/discover")), dump(request(1, "tools/list"))])
    result = first[0]["result"]
    names = [tool["name"] for tool in result["tools"]]
    check("tools/list has each tool once", len(names) == len(set(names)) == 16, str(names))
    check("tools/list takes no page", "nextCursor" not in result and result["ttlMs"] == 0 and result["cacheScope"] == "private")
    check("an empty schema object stays an object", all(isinstance(tool["inputSchema"], dict) for tool in result["tools"]))
    check("tools/list does not depend on earlier requests", same(first[0], again[1]))
    check("tools/list / the schema takes the answer", not schema.frame_errors(first[0], "tools/list"), str(schema.frame_errors(first[0], "tools/list")))


def framing(php):
    """Lines in pieces, many lines at once, a last line without its break, blank lines and CRLF."""
    good = dump(request(1, "server/discover"))
    frames, _, code = exchange(php, [b"", b"  \t", good + b"\r", dump(request(2, "server/discover"))])
    check("blank lines are skipped and CRLF is read", [frame["id"] for frame in frames] == [1, 2] and code == 0, str(frames))

    server = Server(php)
    for index in range(0, len(good), 7):
        server.send(good[index:index + 7])
        time.sleep(0.001)
    check("half a message is not answered", server.line(0.2) is None)
    server.send(b"\n")
    check("a message in pieces is answered once whole", parse(server.line())["id"] == 1)
    server.send(dump(request(2, "server/discover")) + b"\n" + dump(request(3, "tools/list")) + b"\n" + dump(request(4, "server/discover"))[:20])
    check("two messages in one write", [parse(server.line())["id"], parse(server.line())["id"]] == [2, 3])
    server.send(dump(request(4, "server/discover"))[20:])
    rest, _, code = server.end()
    check("the last line may miss its break", parse(rest)["id"] == 4 and code == 0, repr(rest[:200]))

    server = Server(php)
    server.process.stdin.close()
    started = time.monotonic()
    code = server.process.wait(timeout=5)
    check("the server exits when its input closes", code == 0 and time.monotonic() - started < 2, str(code))


def connection(php):
    """A client that goes away, one socket for both directions, and a connection that lasts."""
    server = Server(php)
    server.process.stdout.close()
    server.send(dump(request(1, "server/discover")) + b"\n")
    try:
        code = server.process.wait(timeout=5)
    except subprocess.TimeoutExpired:
        code = "still running"
    check("the server ends when nobody reads its output", code == 0, str(code))

    ours, theirs = socket.socketpair()
    child = subprocess.Popen([php, str(HERE / "server.php")], stdin=theirs, stdout=theirs, stderr=subprocess.DEVNULL)
    theirs.close()
    text = "é" * 500_000
    ours.sendall(dump(request(1, name="proof_echo", arguments={"text": text})) + b"\n")
    time.sleep(0.5)
    received = b""
    ours.settimeout(10)
    while not received.endswith(b"\n"):
        received += ours.recv(65536)
    ours.shutdown(socket.SHUT_WR)
    check("an answer of 1 MB arrives whole over one socket", parse(received)["result"]["structuredContent"]["text"] == text and child.wait(timeout=5) == 0, repr(received[:100]))

    server = Server(php)
    peaks = []
    for number in range(1, 20_001):
        server.send(dump(request(number, name="proof_echo", arguments={"number": number})) + b"\n")
        answer = parse(server.line())
        if answer.get("id") != number or answer["result"]["structuredContent"] != {"number": number}:
            break
        if number in (1_000, 20_000):
            peaks.append(peak(server))
    check("20,000 requests on one connection keep their answers", number == 20_000 and len(peaks) == 2, str(number))
    check("and leave nothing in memory", len(peaks) == 2 and peaks[1] - peaks[0] < 1_024, f"{peaks} KiB")
    server.end()


def peak(server):
    """The most memory the server ever had, in KiB."""
    status = Path(f"/proc/{server.process.pid}/status").read_text(encoding="utf-8")
    return int(next(line for line in status.splitlines() if line.startswith("VmHWM")).split()[1])


def limits(php):
    """A message of the exact limit is read; a longer one is dropped whole, and the next is served."""
    limit = 1_048_576
    message = request(1, "tools/call", name="proof_echo", arguments={"text": ""})
    message["params"]["arguments"]["text"] = "x" * (limit - len(dump(message)))
    assert len(dump(message)) == limit
    frames, _, _ = exchange(php, [dump(message)])
    check("a message of 1 MiB is served", len(frames) == 1 and frames[0]["result"]["structuredContent"] == message["params"]["arguments"])
    message["params"]["arguments"]["text"] += "x"
    frames, _, code = exchange(php, [dump(message), dump(request(2, "server/discover"))])
    check("one byte more is refused", frames[0] == {"jsonrpc": "2.0", "error": {"code": -32600, "message": f"Invalid Request: a message has at most {limit} bytes."}}, str(frames[0])[:200])
    check("and the next message is served", frames[1]["id"] == 2 and len(frames) == 2 and code == 0)

    server = Server(php)
    for _ in range(64):
        server.send(b"y" * limit)
    check("an endless line is refused before it ends", parse(server.line())["error"]["code"] == -32600)
    server.send(b"\n" + dump(request(3, "server/discover")) + b"\n")
    check("64 MiB without a line break are not kept", parse(server.line())["id"] == 3 and peak(server) < 65_536, f"{peak(server)} KiB at most")
    server.end()

    deep = lambda depth: {"jsonrpc": "2.0", "id": 1, "method": "tools/call", "params": {"name": "proof_echo", "arguments": {"a": nest(depth - 4)}, "_meta": META}}
    frames, _, _ = exchange(php, [dump(deep(64)), dump(deep(65))])
    check("64 levels are read, 65 are not", "result" in frames[0] and frames[1] == {"jsonrpc": "2.0", "error": {"code": -32700, "message": "Parse error."}}, str(frames[1])[:200])


def nest(depth):
    value = []
    for _ in range(depth):
        value = [value]
    return value


def cancellation(php):
    """A cancelled request gets no further message, running or waiting, and the server goes on."""
    server = Server(php)
    server.send(dump(request(1, name="proof_waits", meta={"progressToken": "t"})) + b"\n")
    check("the tool started", parse(server.line())["method"] == "notifications/progress")
    server.send(dump(request(2, name="test_simple_text")) + b"\n")
    check("a second request waits for the first", server.line(0.2) is None)
    started = time.monotonic()
    server.send(dump({"jsonrpc": "2.0", "method": "notifications/cancelled", "params": {"requestId": 1, "reason": "enough"}}) + b"\n")
    answer = parse(server.line())
    check("the cancelled request is not answered, the next one is", answer["id"] == 2 and time.monotonic() - started < 1, str(answer))
    server.send(dump(request(3, name="proof_waits", meta={"progressToken": "t"})) + b"\n")
    parse(server.line())
    server.send(dump(request(4, name="test_simple_text")) + b"\n" + dump({"jsonrpc": "2.0", "method": "notifications/cancelled", "params": {"requestId": 4}}) + b"\n")
    server.send(dump({"jsonrpc": "2.0", "method": "notifications/cancelled", "params": {"requestId": 3}}) + b"\n" + dump(request(5, name="test_simple_text")) + b"\n")
    check("a waiting request that is cancelled never starts", parse(server.line())["id"] == 5)
    server.send(dump({"jsonrpc": "2.0", "method": "notifications/cancelled", "params": {"requestId": 5}}) + b"\n" + dump(request(6, name="test_simple_text")) + b"\n")
    check("a late cancellation changes nothing", parse(server.line())["id"] == 6)
    rest, errors, code = server.end()
    check("nothing else was sent", rest == b"" and code == 0 and errors.count(b"waits: cancelled") == 2 and b"ran to its end" not in errors, repr((rest, errors))[:300])

    frames, _, _ = exchange(php, [dump(request(1, name="test_simple_text")), dump({"jsonrpc": "2.0", "method": "notifications/cancelled", "params": {"requestId": "1"}})])
    check('the id "1" does not cancel the id 1', len(frames) == 1, str(frames))


def purity(php):
    """What a tool prints goes to standard error, and what it throws is not told to the client."""
    frames, errors, code = exchange(php, [dump(request(1, name="proof_prints")), dump(request(2, name="proof_throws")), dump(request(3, name="test_simple_text"))])
    check("only messages reach standard output", [frame["id"] for frame in frames] == [1, 2, 3] and code == 0, str(frames)[:300])
    missing = [way for way in ("echo", "printf", "php://output", "php://stdout", "warning", "child process") if f"noise: {way}" not in errors]
    check("every print reaches standard error", missing == [], str(missing))
    check("the exception leaves its class, not its message", "RuntimeException in DiagnosticTools.php" in errors and "hunter2" not in errors + json.dumps(frames), errors[-300:])


def examples(php, schema, folder):
    """The messages that the specification publishes: the requests are served, and all of them survive the JSON layer."""
    files = sorted(Path(folder).rglob("*.json"))
    process = subprocess.run([php, str(HERE / "rewrite.php")], input=b"".join(json.dumps(str(file)).encode() + b"\n" for file in files), capture_output=True, timeout=60, check=False)
    lines = process.stdout.split(b"\n")[:-1]
    check("every published example is read and written", len(lines) == len(files) and process.returncode == 0, process.stderr.decode()[:300])
    for file, line in zip(files, lines):
        check(f"{file.parent.name}/{file.name} keeps its value", same(parse(line), parse(file.read_text(encoding="utf-8"))))
    for definition in REQUESTS.values():
        for file in sorted((Path(folder) / definition).glob("*.json")):
            message = parse(file.read_text(encoding="utf-8"))
            frames, _, _ = exchange(php, [dump(message)])
            told = frames[0].get("error", {}).get("message", "")
            check(f"{definition}/{file.name} is taken as a request", "result" in frames[0] or told in ("Unknown tool.", "Invalid params: unknown cursor."), told)
    return len(files)


def mutations(php, schema, count):
    """Requests changed at random: the server serves no request that the schema refuses, and refuses the shape of none that it takes."""
    source = random.Random(20260728)
    values = [None, True, 0, 1.5, -1, "", "x", [], {}, [{}], {"x": 1}]
    seeds = [
        request(1, "server/discover"),
        request(1, "tools/list"),
        request(1, name="proof_echo", arguments={"a": 1}),
        request(1, name="test_simple_text", meta={PREFIX + "clientInfo": {"name": "c", "version": "1"}, "progressToken": "t"}),
    ]
    messages = []
    while len(messages) < count:
        message = copy.deepcopy(source.choice(seeds))
        for _ in range(source.randint(1, 2)):
            places = [message, message.get("params")]
            places.append(places[1].get("_meta") if isinstance(places[1], dict) else None)
            places.append(places[2].get(PREFIX + "clientInfo") if isinstance(places[2], dict) else None)
            place = source.choice([item for item in places if isinstance(item, dict) and item])
            name = source.choice(sorted(place))
            change = source.random()
            if change < 0.4:
                place["com.example/unknown"] = copy.deepcopy(source.choice(values))
            elif change < 0.65:
                del place[name]
            else:
                place[name] = copy.deepcopy(source.choice(values))
        if message and "id" in message and message != {}:
            messages.append(message)
    disagreements = []
    refused = 0
    # A request whose id cannot be read is answered without one, so a request with a known id follows each message.
    for start in range(0, count, 500):
        batch = messages[start:start + 500]
        fence = lambda number: request(f"fence-{number}", "unknown/method")
        lines = [line for number, message in enumerate(batch) for line in (dump(message), dump(fence(number)))]
        frames, _, code = exchange(php, lines)
        check("the server survives the changed requests", code == 0, str(code))
        groups, group = [], []
        for frame in frames:
            if str(frame.get("id", "")).startswith("fence-"):
                groups.append(group)
                group = []
            else:
                group.append(frame)
        check("every changed request is told apart", len(groups) == len(batch), f"{len(groups)} of {len(batch)}")
        for message, answers in zip(batch, groups):
            answer = next((frame for frame in answers if "method" not in frame), None)
            error = (answer or {}).get("error", {})
            shape = error.get("code") in (-32600, -32602) and error["message"] not in ("Unknown tool.", "Invalid params: unknown cursor.")
            accepted = schema.accepts_request(message)
            refused += not accepted
            if answer is not None and schema.frame_errors(answer, message.get("method") if isinstance(message.get("method"), str) else None):
                disagreements.append(("answer", message, answer))
            if shape if accepted else not (shape or error.get("code") == -32022):
                disagreements.append(("shape", message, answer))
    check(f"{count} changed requests: the server and the schema agree", disagreements == [], f"{len(disagreements)} differ, such as {json.dumps(disagreements[:3])}")
    return refused


def controls(schema):
    """The validator itself: it has to refuse answers that are known to be wrong."""
    good = {"jsonrpc": "2.0", "id": 1, "result": {"resultType": "complete", "supportedVersions": [REVISION], "capabilities": {}, "ttlMs": 0, "cacheScope": "private"}}
    check("control: a right answer is taken", schema.frame_errors(good, "server/discover") == [])
    for name, change in {
        "no resultType": lambda frame: frame["result"].pop("resultType"),
        "a negative ttlMs": lambda frame: frame["result"].update(ttlMs=-1),
        "capabilities as an array": lambda frame: frame["result"].update(capabilities=[]),
        "an unknown cacheScope": lambda frame: frame["result"].update(cacheScope="shared"),
        "a null id": lambda frame: frame.update(id=None),
    }.items():
        wrong = copy.deepcopy(good)
        change(wrong)
        check(f"control: {name} is refused", schema.frame_errors(wrong, "server/discover") != [])
    check("control: an error with a null id is refused", schema.frame_errors({"jsonrpc": "2.0", "id": None, "error": {"code": -32700, "message": "Parse error."}}, None) != [])


def main():
    parser = argparse.ArgumentParser(description=__doc__.splitlines()[0])
    parser.add_argument("--schema", required=True)
    parser.add_argument("--examples", required=True)
    parser.add_argument("--php", default="php")
    parser.add_argument("--mutations", type=int, default=5000)
    options = parser.parse_args()
    schema = Schema(options.schema)
    version = subprocess.run([options.php, "-r", "echo PHP_VERSION;"], capture_output=True, text=True, check=True).stdout
    if tuple(map(int, version.split(".")[:2])) < (8, 4):
        parser.error(f"the codec needs PHP 8.4 or later, and {options.php} is {version}")
    controls(schema)
    table(options.php, schema)
    tools(options.php, schema)
    framing(options.php)
    connection(options.php)
    limits(options.php)
    cancellation(options.php)
    purity(options.php)
    count = examples(options.php, schema, options.examples)
    refused = mutations(options.php, schema, options.mutations)
    print(f"PHP {version}: {passed} checks passed, {len(failed)} failed; {count} published examples; {options.mutations} changed requests, {refused} of them against the schema.")
    return 1 if failed else 0


if __name__ == "__main__":
    sys.exit(main())
