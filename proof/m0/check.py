#!/usr/bin/env python3
"""Checks the frames of the M0 server against cases.json and the official schema.

It reads the server only through its standard streams, and JSON only through
Python, so it shares no code with the codec. Usage:

    python3 check.py --schema <schema.json> --examples <examples folder> [--php php8.5] [--only <group>] [--results <file>]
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
import threading
import time
from decimal import Decimal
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
VALUES = [None, True, False, 0, 1.0, 1.5, "", "x", [], ["x"], {}, {"x": 1}, {"x": {}}]

passed = []
failed = []


def check(name, condition, detail=""):
    if name in passed or name in failed:
        raise RuntimeError(f"two checks have the name {name!r}, so the number of checks would say less than it seems to")
    if condition:
        passed.append(name)
    else:
        failed.append(name)
        print(f"  FAIL {name}: {detail}"[:600])


def unique(pairs):
    names = [name for name, _ in pairs]
    if len(names) != len(set(names)):
        raise ValueError("repeated name")
    return dict(pairs)


def parse(line):
    return json.loads(line, object_pairs_hook=unique, parse_constant=lambda text: (_ for _ in ()).throw(ValueError(text)))


def read(line):
    """One line of the server as a message. What is no message is told so, for a check to fail on it by its name."""
    try:
        frame = None if line is None else parse(line)
    except ValueError:
        frame = None
    return frame if isinstance(frame, dict) else {"no message": repr(line)[:200]}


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
            if code in ERROR_MESSAGES:
                errors += self.errors(ERROR_MESSAGES[code], frame)
            else:
                errors += self.errors(ERRORS[code], frame["error"]) if code in ERRORS else [f"the revision has no error {code}"]
        else:
            errors += self.errors("ProgressNotification", frame)
        return errors


class Server:
    """One process of the server, with its three streams."""

    def __init__(self, php, *settings):
        self.process = subprocess.Popen(
            [php, "-d", "display_errors=1", *settings, str(HERE / "server.php")],
            stdin=subprocess.PIPE, stdout=subprocess.PIPE, stderr=subprocess.PIPE,
        )
        self.buffer = b""

    def send(self, data):
        try:
            self.process.stdin.write(data)
            self.process.stdin.flush()
        except BrokenPipeError:
            pass  # It ended, which the check of its answer tells.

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

    def message(self, timeout=5.0):
        return read(self.line(timeout))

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
    lines = process.stdout.split(b"\n")
    if lines[-1] == b"":
        lines.pop()  # Every line ends with its break, so nothing is left after the last one.
    else:
        lines[-1] += b" and no line break"
    return [read(line) for line in lines], process.stderr.decode("utf-8", "replace"), process.returncode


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
        problems = [problem for frame in frames for problem in schema.frame_errors(frame, methods.get(repr(frame.get("id"))))]
        check(f"{name} / the schema takes the answer", not problems, str(problems))

        if "raw" in case or not case.get("shape", True):
            continue
        refused = {repr(frame["id"]) for frame in frames if "id" in frame and frame.get("error", {}).get("code") in (-32600, -32602)}
        for message in messages:
            if isinstance(message, dict) and "method" in message and isinstance(message.get("id"), (int, str)) and not isinstance(message["id"], bool):
                check(f"{name} / the schema agrees on id {message['id']!r}", schema.accepts_request(message) == (repr(message["id"]) not in refused), json.dumps(message))


def vectors(php):
    """The lines of wire-vectors.json, which Devkit answers to as well: each one alone, on a server of its own."""
    for vector in json.loads((HERE / "wire-vectors.json").read_text(encoding="utf-8"))["vectors"]:
        frames, _, _ = exchange(php, [vector["line"].encode()])
        expected = vector["answer"]
        if expected is None:
            check(f"vector: {vector['name']}", frames == [], str(frames))
            continue
        frame = frames[0] if len(frames) == 1 else {}
        error = frame.get("error", {})
        right = (
            same(frame.get("id"), expected.get("id")) and ("id" in frame) == ("id" in expected)
            and error.get("code") == expected.get("code")
            and same(error.get("data"), expected.get("data"))
            and all(same(frame.get("result", {}).get(name), value) for name, value in expected.get("result", {}).items())
        )
        check(f"vector: {vector['name']}", right, str(frames)[:300])


def tools(php, schema):
    """The list has every tool once, always in the same order, and no page after it."""
    first, _, _ = exchange(php, [dump(request(1, "tools/list"))])
    again, _, _ = exchange(php, [dump(request(9, "server/discover")), dump(request(1, "tools/list"))])
    result = first[0].get("result", {})
    names = [tool["name"] for tool in result.get("tools", [])]
    check("tools/list has each tool once", len(names) == len(set(names)) == 17, str(names))
    check("tools/list takes no page", "nextCursor" not in result and result.get("ttlMs") == 0 and result.get("cacheScope") == "private")
    check("an empty schema object stays an object", all(isinstance(tool["inputSchema"], dict) for tool in result.get("tools", [])))
    check("tools/list does not depend on earlier requests", same(first[0], again[-1]))
    check("tools/list / the schema takes the answer", not schema.frame_errors(first[0], "tools/list"), str(schema.frame_errors(first[0], "tools/list")))


def spelled(token, method="server/discover", meta="", params=""):
    """A request whose id is written exactly as the token."""
    return (
        f'{{"jsonrpc":"2.0","id":{token},"method":"{method}","params":{{{params}"_meta":{{"{PREFIX}protocolVersion":"{REVISION}",'
        f'"{PREFIX}clientCapabilities":{{}}{meta}}}}}}}'
    ).encode()


def exact(text):
    """JSON with its numbers digit by digit: a double here would hide what a double lost there."""
    return json.loads(text, parse_int=Decimal, parse_float=Decimal, object_pairs_hook=unique)


def numbers(source, count):
    """Numbers in every spelling that JSON has, those that a double rounds first."""
    yield from (
        "0", "-0", "1", "-1", "9007199254740992", "9007199254740993", "9223372036854775807", "-9223372036854775808",
        "9007199254740993e0", "1.00000000000000001", "0.99999999999999999999", "1.0", "1e0", "1E3", "10e-1", "0.0", "1.5",
        "9223372036854775808", "-9223372036854775809", "100000000000000000000", "12345678901234567890", "1e20", "1e400", "1e-400",
    )
    for _ in range(count):
        digits = str(source.randrange(10 ** source.randint(1, 22)))
        sign = source.choice(["", "-"])
        yield sign + source.choice([digits, digits, f"{digits}e{source.choice(['', '+', '-'])}{source.randint(0, 3)}", f"{digits}.{'0' * source.randint(1, 20)}{source.choice(['', '1'])}"])


def correlation(php):
    """An answer has the id of its request, digit by digit, or none: never the id of another request."""
    source = random.Random(7493)
    tokens = list(numbers(source, 3000)) + ['"1"', '"1e0"', '""', '"\\u0061"', '"\\ud83d\\ude00"', '"\\u0000"', "true", "null", "[1]", '{"id":1}']
    integer = lambda token: token.lstrip("-").isdigit() and -2 ** 63 <= int(token) < 2 ** 63
    wrong = []
    for start in range(0, len(tokens), 500):
        batch = tokens[start:start + 500]
        lines = [line for number, token in enumerate(batch) for line in (spelled(token), spelled(f'"fence-{number}"', "unknown/method"))]
        output = subprocess.run([php, str(HERE / "server.php")], input=b"".join(line + b"\n" for line in lines), capture_output=True, timeout=120, check=False).stdout
        frames = [exact(line) for line in output.split(b"\n")[:-1]]
        groups, group = [], []
        for frame in frames:
            if str(frame.get("id", "")).startswith("fence-"):
                groups.append(group)
                group = []
            else:
                group.append(frame)
        if len(groups) != len(batch):
            wrong.append(("lost", len(groups), len(batch)))
        for token, answers in zip(batch, groups):
            sent = exact(token)
            legal = token.startswith('"') or integer(token)
            answer = answers[0] if len(answers) == 1 else {}
            returned = "id" in answer and type(answer["id"]) is type(sent) and answer["id"] == sent
            if not (returned and "result" in answer if legal else "id" not in answer and "error" in answer):
                wrong.append((token, str(answer.get("id", "no id")), "result" if "result" in answer else "error"))
    check(f"{len(tokens)} ids: each one comes back exactly, or is refused without an id", wrong == [], f"{len(wrong)} wrong, such as {wrong[:6]}")

    lines = [spelled(1, "tools/call", f',"progressToken":{token}', '"name":"test_tool_with_progress",') for token in ("9007199254740993", '"9007199254740993e0"', "9007199254740993e0", "1.00000000000000001", "1.0")]
    outputs = [subprocess.run([php, str(HERE / "server.php")], input=line + b"\n", capture_output=True, timeout=20, check=False).stdout for line in lines]
    told = [[exact(line).get("params", {}).get("progressToken") or exact(line).get("error", {}).get("code") for line in output.splitlines()] for output in outputs]
    check("a progress token comes back exactly", told[:2] == [[Decimal("9007199254740993")] * 3 + [None], ["9007199254740993e0"] * 3 + [None]], str(told[:2]))
    check("and is refused when it cannot", told[2:] == [[Decimal(-32602)]] * 3, str(told[2:]))

    repeated = [spelled(f'1,{name}:2') for name in ('"id"', '"\\u0069d"', '"\\u0069\\u0064"')] + [spelled(3).replace(b'"method"', b'"method":"x","method"')]
    frames, _, _ = exchange(php, repeated)
    check("a message that repeats a name is refused without an id", len(frames) == 4 and all("id" not in frame and frame.get("error", {}).get("code") == -32600 for frame in frames), str(frames))
    frames, _, _ = exchange(php, [spelled('3,"id":7'), spelled(7)])
    check("and does not answer for the request that has that id", [frame.get("id") for frame in frames] == [None, 7] and "result" in frames[-1], str(frames)[:300])


def framing(php):
    """Lines in pieces, many lines at once, a last line without its break, blank lines and CRLF."""
    good = dump(request(1, "server/discover"))
    frames, _, code = exchange(php, [b"", b"  \t", good + b"\r", dump(request(2, "server/discover"))])
    check("blank lines are skipped and CRLF is read", [frame.get("id") for frame in frames] == [1, 2] and code == 0, str(frames))

    server = Server(php)
    for index in range(0, len(good), 7):
        server.send(good[index:index + 7])
        time.sleep(0.001)
    check("half a message is not answered", server.line(0.2) is None)
    server.send(b"\n")
    check("a message in pieces is answered once whole", server.message().get("id") == 1)
    server.send(dump(request(2, "server/discover")) + b"\n" + dump(request(3, "tools/list")) + b"\n" + dump(request(4, "server/discover"))[:20])
    check("two messages in one write", [server.message().get("id"), server.message().get("id")] == [2, 3])
    server.send(dump(request(4, "server/discover"))[20:])
    rest, _, code = server.end()
    check("the last line may miss its break", read(rest).get("id") == 4 and code == 0, repr(rest[:200]))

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
    while not received.endswith(b"\n") and (chunk := ours.recv(65536)) != b"":
        received += chunk
    ours.shutdown(socket.SHUT_WR)
    check("an answer of 1 MB arrives whole over one socket", read(received).get("result", {}).get("structuredContent") == {"text": text} and child.wait(timeout=5) == 0, repr(received[:100]))

    server = Server(php)
    peaks = []
    for number in range(1, 20_001):
        server.send(dump(request(number, name="proof_echo", arguments={"number": number})) + b"\n")
        answer = server.message()
        if answer.get("id") != number or answer.get("result", {}).get("structuredContent") != {"number": number}:
            break
        if number in (1_000, 20_000):
            peaks.append(peak(server))
    check("20,000 requests on one connection keep their answers", number == 20_000 and len(peaks) == 2, str(number))
    check("and leave nothing in memory", len(peaks) == 2 and peaks[1] - peaks[0] < 1_024, f"{peaks} KiB")
    server.end()


def peak(server):
    """The most memory the server ever had, in KiB."""
    status = Path(f"/proc/{server.process.pid}/status").read_text(encoding="utf-8")
    return next((int(line.split()[1]) for line in status.splitlines() if line.startswith("VmHWM")), sys.maxsize)  # None is left of a server that ended.


def limits(php):
    """A message of the exact limit is read; a longer one is dropped whole, and the next is served."""
    limit = 1_048_576
    message = request(1, "tools/call", name="proof_echo", arguments={"text": ""})
    message["params"]["arguments"]["text"] = "x" * (limit - len(dump(message)))
    assert len(dump(message)) == limit
    frames, _, _ = exchange(php, [dump(message)])
    check("a message of 1 MiB is served", len(frames) == 1 and frames[0].get("result", {}).get("structuredContent") == message["params"]["arguments"])
    message["params"]["arguments"]["text"] += "x"
    frames, _, code = exchange(php, [dump(message), dump(request(2, "server/discover"))])
    check("one byte more is refused", frames[:1] == [{"jsonrpc": "2.0", "error": {"code": -32600, "message": f"Invalid Request: a message has at most {limit} bytes."}}], str(frames)[:200])
    check("and the next message is served", [frame.get("id") for frame in frames] == [None, 2] and code == 0)

    server = Server(php)
    for _ in range(64):
        server.send(b"y" * limit)
    check("an endless line is refused before it ends", server.message().get("error", {}).get("code") == -32600)
    server.send(b"\n" + dump(request(3, "server/discover")) + b"\n")
    check("64 MiB without a line break are not kept", server.message().get("id") == 3 and peak(server) < 65_536, f"{peak(server)} KiB at most")
    server.end()

    # An empty object takes 30 times the memory of its text. 128 MB is the limit of PHP without a php.ini.
    dense = "[" + ",".join(["{}"] * 349_000) + "]"
    lines = b"".join(json.dumps(request(number, name="test_simple_text", arguments={"a": "$"}), separators=(",", ":")).replace('"$"', dense).encode() + b"\n" for number in range(2, 9))
    server = Server(php, "-d", "memory_limit=128M")
    server.send(dump(request(1, name="proof_waits", meta={"progressToken": "t"})) + b"\n")
    server.line()
    threading.Thread(target=server.send, args=(lines + cancelled(1),), daemon=True).start()
    answers = [server.message(60).get("id") for _ in range(7)]
    check("seven dense messages of 1 MiB can wait", answers == list(range(2, 9)) and peak(server) < 131_072, f"{peak(server)} KiB, {answers}")
    server.end()

    deep = lambda depth: {"jsonrpc": "2.0", "id": 1, "method": "tools/call", "params": {"name": "proof_echo", "arguments": {"a": nest(depth - 4)}, "_meta": META}}
    frames, _, _ = exchange(php, [dump(deep(64)), dump(deep(65))])
    check("64 levels are read, 65 are not", "result" in frames[0] and frames[1:] == [{"jsonrpc": "2.0", "error": {"code": -32700, "message": "Parse error."}}], str(frames[1:])[:200])


def nest(depth):
    value = []
    for _ in range(depth):
        value = [value]
    return value


def cancelled(token):
    """The line that cancels the request whose id is written exactly as the token."""
    return f'{{"jsonrpc":"2.0","method":"notifications/cancelled","params":{{"requestId":{token}}}}}\n'.encode()


def cancellation(php):
    """A cancelled request gets no further message, running or waiting, and the server goes on."""
    server = Server(php)
    server.send(dump(request(1, name="proof_waits", meta={"progressToken": "t"})) + b"\n")
    check("the tool started", server.message().get("method") == "notifications/progress")
    server.send(dump(request(2, name="test_simple_text")) + b"\n")
    check("a second request waits for the first", server.line(0.2) is None)
    started = time.monotonic()
    server.send(dump({"jsonrpc": "2.0", "method": "notifications/cancelled", "params": {"requestId": 1, "reason": "enough"}}) + b"\n")
    answer = server.message()
    check("the cancelled request is not answered, the next one is", answer.get("id") == 2 and time.monotonic() - started < 1, str(answer))
    server.send(dump(request(3, name="proof_waits", meta={"progressToken": "t"})) + b"\n")
    server.line()
    server.send(dump(request(4, name="test_simple_text")) + b"\n" + dump({"jsonrpc": "2.0", "method": "notifications/cancelled", "params": {"requestId": 4}}) + b"\n")
    server.send(dump({"jsonrpc": "2.0", "method": "notifications/cancelled", "params": {"requestId": 3}}) + b"\n" + dump(request(5, name="test_simple_text")) + b"\n")
    check("a waiting request that is cancelled never starts", server.message().get("id") == 5)
    server.send(dump({"jsonrpc": "2.0", "method": "notifications/cancelled", "params": {"requestId": 5}}) + b"\n" + dump(request(6, name="test_simple_text")) + b"\n")
    check("a late cancellation changes nothing", server.message().get("id") == 6)
    rest, errors, code = server.end()
    check("nothing else was sent", rest == b"" and code == 0 and errors.count(b"waits: cancelled") == 2 and b"ran to its end" not in errors, repr((rest, errors))[:300])

    frames, _, _ = exchange(php, [dump(request(1, name="test_simple_text")) + b"\n" + cancelled('"1"') + cancelled("1.00000000000000001") + cancelled("1e0")])
    check("only the exact id cancels", len(frames) == 1, str(frames))
    frames, _, _ = exchange(php, [spelled(9007199254740992, "tools/call", params='"name":"test_simple_text",') + b"\n" + cancelled("9007199254740993e0") + cancelled("9007199254740993")])
    check("the id next to it cancels nothing", len(frames) == 1, str(frames))

    server = Server(php)
    server.send(dump(request(1, name="proof_waits", meta={"progressToken": "t"})) + b"\n")
    server.line()
    server.send(dump(request(1, name="test_simple_text")) + b"\n" + cancelled(1) + dump(request(2, name="test_simple_text")) + b"\n")
    check("a cancellation reaches every request that a careless client gave that id", server.message().get("id") == 2)
    server.end()

    # More than the server reads ahead: the cancellation is seen late, which it says once, and nothing is lost.
    for what, count, text in (("1,500 requests", 1_500, ""), ("10 MiB", 10, "x" * 1_048_000)):
        server = Server(php)
        server.send(dump(request(1, name="proof_waits", arguments={"seconds": 1}, meta={"progressToken": "t"})) + b"\n")
        server.line()
        lines = b"".join(dump(request(number, name="test_simple_text", arguments={"text": text})) + b"\n" for number in range(2, 2 + count)) + cancelled(1)
        writer = threading.Thread(target=server.send, args=(lines,), daemon=True)
        writer.start()
        answers = [server.message().get("id") for _ in range(1 + count)]
        writer.join(5)
        _, errors, code = server.end()
        check(f"a cancellation behind {what} comes late, and every request is answered", answers == list(range(1, 2 + count)) and code == 0, str(answers)[:200])
        check(f"and the server says once that {what} are too many", errors.count(b"a cancellation behind them is seen late") == 1, errors.decode()[-300:])

    for waiting in (1, 64, 1_000):
        server = Server(php)
        server.send(dump(request(1, name="proof_waits", meta={"progressToken": "t"})) + b"\n")
        server.line()
        started = time.monotonic()
        lines = b"".join(dump(request(number, name="test_simple_text")) + b"\n" for number in range(2, 2 + waiting)) + cancelled(1)
        # Written apart, as a client has to: a server that waits to write stops reading.
        writer = threading.Thread(target=server.send, args=(lines,), daemon=True)
        writer.start()
        first = server.message(12).get("id")
        seconds = time.monotonic() - started
        check(f"a cancellation behind {waiting} requests is seen", first == 2 and seconds < 2, f"{first} after {seconds:.1f} s")
        rest = [server.message().get("id") for _ in range(waiting - (first == 2))]
        check(f"and the {waiting} requests are answered in order", [first, *rest][-waiting:] == list(range(2, 2 + waiting)), str(rest)[:200])
        writer.join(5)
        server.end()


def malformed_cancellations(php, schema):
    """A cancellation that the schema refuses has no effect and no answer, for a request that runs and for one that waits.

    Without a method in text a line is no notification, and is refused as such: that is another check.
    """
    whole = lambda number: {"jsonrpc": "2.0", "method": "notifications/cancelled", "params": {"requestId": number, "reason": "enough", "_meta": {PREFIX + "subscriptionId": "s"}}}
    counts = lambda number, message: (
        not schema.errors("CancelledNotification", message) and same(message["params"]["requestId"], number)
        and not any(isinstance(value, float) for value in (message["params"]["requestId"], message["params"].get("_meta", {}).get(PREFIX + "subscriptionId")))
    )
    missing = set(named(schema, schema.definitions["CancelledNotification"])) - set(places(whole(1)))
    check("the full CancelledNotification has every member of the schema", missing == set(), str(missing))

    # Everything arrives while the first request runs, and the last line cancels that one.
    server = Server(php)
    server.send(dump(request("first", name="proof_waits", meta={"progressToken": "t"})) + b"\n")
    server.line()
    notifications = lambda number: [message for _, message in changes(whole(number)) if isinstance(message.get("method"), str)]
    cases = notifications("number")
    cases = [json.loads(json.dumps(message).replace('"number"', str(number))) for number, message in enumerate(cases, 100)]
    server.send(b"".join(dump(request(number, name="test_simple_text")) + b"\n" + dump(message) + b"\n" for number, message in enumerate(cases, 100)) + dump(whole("first")) + b"\n")
    rest, _, _ = server.end()
    answered = [read(line).get("id") for line in rest.splitlines()]
    expected = [number for number, message in enumerate(cases, 100) if not counts(number, message)]
    check(f"{len(cases)} cancellations of a request that waits: {len(cases) - len(expected)} are well formed, and only those count", answered == expected, f"wrong for {[cases[number - 100] for number in sorted(set(answered) ^ set(expected), key=str)[:3] if isinstance(number, int)]}")

    server = Server(php)
    server.send(dump(request(1, name="proof_waits", meta={"progressToken": "t"})) + b"\n")
    server.line()
    malformed = [message for message in notifications(1) if not counts(1, message)]
    server.send(b"".join(dump(message) + b"\n" for message in malformed) + dump(request(2, name="test_simple_text")) + b"\n")
    check(f"{len(malformed)} malformed cancellations do not stop a request that runs", server.line(0.5) is None, "it stopped")
    server.send(dump(whole(1)) + b"\n")
    check("and a well formed one does", server.message().get("id") == 2)
    server.end()


def purity(php):
    """What a tool prints goes to standard error, what it reads is not the client, and what it throws is not told."""
    server = Server(php)
    server.send(dump(request(1, name="proof_reads_input")) + b"\n")
    time.sleep(0.5)
    server.send(dump(request(2, name="test_simple_text")) + b"\n")
    answers = [server.message(3), server.message(3)]
    check("a tool cannot take the messages of the client", [answer.get("id") for answer in answers] == [1, 2] and "Read nothing." in str(answers[0]), str(answers)[:400])
    server.process.kill()

    frames, errors, code = exchange(php, [dump(request(1, name="proof_prints")), dump(request(2, name="proof_throws")), dump(request(3, name="test_simple_text"))])
    check("only messages reach standard output", [frame.get("id") for frame in frames] == [1, 2, 3] and code == 0, str(frames)[:300])
    missing = [way for way in ("echo", "printf", "php://output", "php://stdout", "warning", "child process") if f"noise: {way}" not in errors]
    check("every print reaches standard error", missing == [], str(missing))
    check("the exception leaves its class, not its message", '"exception":"RuntimeException","at":"DiagnosticTools.php:' in errors and "hunter2" not in errors + json.dumps(frames), errors[-300:])


def bounds(php):
    """The two bounds of a server: a client that stops reading, and a message with many names."""
    server = Server(php)
    server.send(dump(request(1, name="proof_echo", arguments={"text": "x" * 200_000})) + b"\n")
    began = time.monotonic()
    try:
        server.process.wait(timeout=15)
    except subprocess.TimeoutExpired:
        server.process.kill()
    check("the server gives up on a client that does not read", server.process.returncode == 0 and time.monotonic() - began > 5, f"{server.process.returncode} after {time.monotonic() - began:.1f} s")

    names = {f"n{number}": 1 for number in range(10_001)}
    frames, _, _ = exchange(php, [dump(request(1, name="proof_echo", arguments=names)), dump(request(2, name="test_simple_text"))])
    check("a message with more than 10,000 names is refused before it is read", [frame.get("error", {}).get("code") for frame in frames] == [-32600, None], str(frames)[:300])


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


def objects(value):
    """Every object inside the value, itself included."""
    if isinstance(value, dict):
        yield value
    for item in value.values() if isinstance(value, dict) else value if isinstance(value, list) else ():
        yield from objects(item)


def mutations(php, schema, count):
    """Requests changed at random: the server serves no request that the schema refuses, and refuses the shape of none that it takes."""
    source = random.Random(20260728)
    values = [None, True, False, 0, 1.0, 1.5, -1, "", "x", [], {}, [{}], {"x": 1}]
    # A cursor is always refused, and the inside of an input response is not looked at: shapes() has both.
    whole = [full(method) for method in REQUESTS]
    whole[1]["params"].pop("cursor")
    whole[2]["params"].pop("inputResponses")
    seeds = [
        request(1, "server/discover"),
        request(1, "tools/list"),
        request(1, name="proof_echo", arguments={"a": 1}),
        *whole,
    ]
    messages = []
    while len(messages) < count:
        message = copy.deepcopy(source.choice(seeds))
        for _ in range(source.randint(1, 3)):
            place = source.choice([item for item in objects(message) if item])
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
    refused = narrower = 0
    survived = apart = True
    # A request whose id cannot be read is answered without one, so a request with a known id follows each message.
    for start in range(0, count, 500):
        batch = messages[start:start + 500]
        fence = lambda number: request(f"fence-{number}", "unknown/method")
        lines = [line for number, message in enumerate(batch) for line in (dump(message), dump(fence(number)))]
        frames, _, code = exchange(php, lines)
        survived = survived and code == 0
        groups, group = [], []
        for frame in frames:
            if str(frame.get("id", "")).startswith("fence-"):
                groups.append(group)
                group = []
            else:
                group.append(frame)
        apart = apart and len(groups) == len(batch)
        for message, answers in zip(batch, groups):
            answer = next((frame for frame in answers if "method" not in frame), None)
            error = (answer or {}).get("error", {})
            shape = error.get("code") in (-32600, -32602) and error["message"] not in ("Unknown tool.", "Invalid params: unknown cursor.")
            accepted = taken(schema, message)
            refused += not schema.accepts_request(message)
            narrower += schema.accepts_request(message) and not accepted
            if answer is not None and schema.frame_errors(answer, message.get("method") if isinstance(message.get("method"), str) else None):
                disagreements.append(("answer", message, answer))
            if shape if accepted else not (shape or error.get("code") == -32022):
                disagreements.append(("shape", message, answer))
    check("the server survives the changed requests", survived)
    check("every changed request is told apart", apart)
    check(f"{count} changed requests: the server refuses the {refused} that the schema refuses, and {narrower} more for their ids", disagreements == [], f"{len(disagreements)} differ, such as {json.dumps(disagreements[:3])}")


def full(method):
    """A request with every member that the schema names for it. shapes() fails when one is missing here."""
    meta = {
        PREFIX + "protocolVersion": REVISION,
        PREFIX + "clientCapabilities": {
            "elicitation": {"form": {}, "url": {}}, "experimental": {"any": {}}, "extensions": {"com.example/any": {}},
            "roots": {}, "sampling": {"context": {}, "tools": {}},
        },
        PREFIX + "clientInfo": {
            "name": "c", "version": "1", "title": "C", "description": "A client.", "websiteUrl": "https://example.com",
            "icons": [{"src": "https://example.com/i.png", "mimeType": "image/png", "sizes": ["any"], "theme": "dark"}],
        },
        PREFIX + "logLevel": "info",
        "progressToken": "t",
    }
    params = {
        "server/discover": {},
        "tools/list": {"cursor": "c"},
        "tools/call": {"name": "proof_echo", "arguments": {"a": 1}, "requestState": "s", "inputResponses": {"r": {"action": "cancel"}}},
    }[method]
    return {"jsonrpc": "2.0", "id": 1, "method": method, "params": {**params, "_meta": meta}}


def named(schema, node, path=()):
    """The path of every member that a definition names, through its references. * stands for any name or place."""
    if "$ref" in node:
        name = node["$ref"].rsplit("/", 1)[1]
        if name not in ("JSONObject", "JSONValue", "InputResponse"):
            yield from named(schema, schema.definitions[name], path)
        return
    for name, member in node.get("properties", {}).items():
        yield (*path, name)
        yield from named(schema, member, (*path, name))
    for inner in ("items", "additionalProperties"):
        if isinstance(node.get(inner), dict) and node[inner]:
            yield from named(schema, node[inner], (*path, "*"))


def taken(schema, message):
    """Whether the server has to take the message: when the schema does, but for an id or a token written as 1.0.

    The codec is narrower than the schema there on purpose, so no check here says that the two are equivalent.
    """
    params = message.get("params")
    meta = params.get("_meta") if isinstance(params, dict) else None
    ids = (message.get("id"), meta.get("progressToken") if isinstance(meta, dict) else None)
    return schema.accepts_request(message) and not any(isinstance(value, float) for value in ids)


def places(value, path=()):
    """The path of every member and item inside the value."""
    if path:
        yield path
    for name, item in value.items() if isinstance(value, dict) else enumerate(value) if isinstance(value, list) else ():
        yield from places(item, (*path, name))


def changes(seed):
    """The message with each member and item at every level left out, and with every other type of value, one at a time."""
    for path in places(seed):
        for change in ["leave out", *VALUES]:
            message = copy.deepcopy(seed)
            *parents, last = path
            place = message
            for part in parents:
                place = place[part]
            if change == "leave out":
                del place[last]
            else:
                place[last] = copy.deepcopy(change)
            yield path, message


def has_input_response(message):
    """Whether the inside of an input response was changed. The server does not look at it, because it never asks for one."""
    params = message.get("params")
    responses = params.get("inputResponses") if isinstance(params, dict) else None
    return isinstance(responses, dict) and any(isinstance(item, dict) and item != {"action": "cancel"} for item in responses.values())


def shapes(php, schema):
    """Every member the schema names, at every level, left out and with every other type of value."""
    messages = []
    for method, definition in REQUESTS.items():
        seed = full(method)
        check(f"the full {definition} is valid", schema.accepts_request(seed), str(schema.errors(definition, seed)))
        stars = lambda path: tuple("*" if isinstance(part, int) or part in ("any", "com.example/any", "r") else part for part in path)
        missing = set(named(schema, schema.definitions[definition])) - {stars(path) for path in places(seed)}
        check(f"the full {definition} has every member of the schema", missing == set(), str(missing))
        messages += [(path, message) for path, message in changes(seed) if not has_input_response(message)]
    wrong = []
    for start in range(0, len(messages), 400):
        batch = messages[start:start + 400]
        frames, _, _ = exchange(php, [line for number, (_, message) in enumerate(batch) for line in (dump(message), dump(request(f"fence-{number}", "unknown/method")))])
        groups, group = [], []
        for frame in frames:
            if str(frame.get("id", "")).startswith("fence-"):
                groups.append(group)
                group = []
            elif "method" not in frame:
                group.append(frame)
        for (path, message), answers in zip(batch, groups):
            error = (answers[0] if answers else {}).get("error", {})
            shape = error.get("code") in (-32600, -32602) and error["message"] not in ("Unknown tool.", "Invalid params: unknown cursor.")
            other = error.get("code") in (-32601, -32022) or error.get("message") == "Invalid params: unknown cursor."
            if shape if taken(schema, message) else "id" in message and not (shape or other):
                wrong.append(("/".join(map(str, path)), json.dumps(message["params"] if "params" in message else message)[-120:], error.get("message", "served")))
        if len(groups) != len(batch):
            wrong.append(("lost", len(groups), len(batch)))
    narrower = sum(schema.accepts_request(message) and not taken(schema, message) for _, message in messages)
    check(f"{len(messages)} shapes of every member: the server refuses what the schema refuses, and {narrower} more for their ids", wrong == [], f"{len(wrong)} differ, at {sorted({item[0] for item in wrong})[:12]}")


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
    parser.add_argument("--only", action="append", help="a group of checks, by the name of its function; it can be repeated")
    parser.add_argument("--results", help="a file for the name of every check and its result")
    options = parser.parse_args()
    schema = Schema(options.schema)
    version = subprocess.run([options.php, "-r", "echo PHP_VERSION;"], capture_output=True, text=True, check=True).stdout
    if tuple(map(int, version.split(".")[:2])) < (8, 4):
        parser.error(f"the codec needs PHP 8.4 or later, and {options.php} is {version}")
    php = options.php
    groups = {
        "controls": lambda: controls(schema),
        "table": lambda: table(php, schema),
        "vectors": lambda: vectors(php),
        "tools": lambda: tools(php, schema),
        "correlation": lambda: correlation(php),
        "shapes": lambda: shapes(php, schema),
        "framing": lambda: framing(php),
        "connection": lambda: connection(php),
        "limits": lambda: limits(php),
        "cancellation": lambda: cancellation(php),
        "malformed_cancellations": lambda: malformed_cancellations(php, schema),
        "purity": lambda: purity(php),
        "bounds": lambda: bounds(php),
        "examples": lambda: examples(php, schema, options.examples),
        "mutations": lambda: mutations(php, schema, options.mutations),
    }
    for name in options.only or groups:
        groups[name]()
    print(f"PHP {version}: {len(passed)} checks passed, {len(failed)} failed.")
    if options.results:
        Path(options.results).write_text(json.dumps({"php": version, "passed": passed, "failed": failed}, ensure_ascii=False, indent=1) + "\n", encoding="utf-8")
    return 1 if failed else 0


if __name__ == "__main__":
    sys.exit(main())
