#!/usr/bin/env python3
"""Puts the stdio server behind HTTP, because the official conformance framework reaches a server only by URL.

The bodies and the frames pass as they are: nothing is parsed and written again.
What the bridge adds is the side of the protocol that stdio does not have, and the
record of the proof names the checks that it answers for:

- the HTTP status, taken from the error code of the server;
- the refusal of a request whose MCP-Protocol-Version header differs from its body (-32020);
- server-sent events when the server sends notifications before its answer.
"""
import json
import queue
import subprocess
import threading
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from pathlib import Path

SERVER = str(Path(__file__).resolve().parent / "server.php")
VERSION = "io.modelcontextprotocol/protocolVersion"
STATUS = {-32601: 404, -32603: 500}


class Process:
    """The server as a child. Its lines come through a queue, and None says that it ended."""

    def __init__(self, php):
        self.child = subprocess.Popen([php, SERVER], stdin=subprocess.PIPE, stdout=subprocess.PIPE, stderr=subprocess.DEVNULL)
        self.lines = queue.Queue()
        threading.Thread(target=self._read, daemon=True).start()

    def _read(self):
        for line in self.child.stdout:
            self.lines.put(line.rstrip(b"\n"))
        self.lines.put(None)

    def ask(self, body):
        """Writes one message and yields the frames up to its answer."""
        self.child.stdin.write(body + b"\n")
        self.child.stdin.flush()
        while (line := self.lines.get(timeout=30)) is not None:
            frame = json.loads(line)
            yield line, frame
            if "method" not in frame:
                return

    def tell(self, body):
        self.child.stdin.write(body + b"\n")
        self.child.stdin.flush()

    def close(self):
        self.child.stdin.close()
        self.child.wait(timeout=30)


class Bridge(ThreadingHTTPServer):
    """One process for every request, or, with each=True, a new process for each one."""

    daemon_threads = True

    def __init__(self, php, each):
        super().__init__(("127.0.0.1", 0), Handler)
        self.php = php
        self.each = each
        self.turn = threading.Lock()
        self.process = None if each else Process(php)
        self.requests = 0

    @property
    def url(self):
        return f"http://127.0.0.1:{self.server_port}/mcp"

    def __enter__(self):
        threading.Thread(target=self.serve_forever, daemon=True).start()
        return self

    def __exit__(self, *_):
        self.shutdown()
        if self.process is not None:
            self.process.close()
        super().__exit__(*_)


class Handler(BaseHTTPRequestHandler):
    protocol_version = "HTTP/1.1"

    def do_POST(self):
        body = self.rfile.read(int(self.headers.get("Content-Length", 0)))
        message = json.loads(body)
        params = message.get("params")
        meta = params.get("_meta") if isinstance(params, dict) else None
        said = meta.get(VERSION) if isinstance(meta, dict) else None

        if said is not None and said != self.headers.get("MCP-Protocol-Version"):
            error = {"code": -32020, "message": "Header mismatch: MCP-Protocol-Version is not the version of the body."}
            self.answer(400, json.dumps({"jsonrpc": "2.0", "id": message.get("id"), "error": error}).encode())
            return

        with self.server.turn:
            self.server.requests += 1
            process = Process(self.server.php) if self.server.each else self.server.process
            if "id" in message:
                self.forward(process.ask(body))
            else:
                process.tell(body)
                self.answer(202, b"")
            if self.server.each:
                process.close()

    def forward(self, frames):
        streaming = False
        for line, frame in frames:
            if "method" not in frame and not streaming:
                self.answer(STATUS.get(frame["error"]["code"], 400) if "error" in frame else 200, line)
                return
            if not streaming:
                streaming = True
                self.send_response(200)
                self.send_header("Content-Type", "text/event-stream")
                self.send_header("Connection", "close")
                self.end_headers()
                self.close_connection = True
            self.wfile.write(b"data: " + line + b"\n\n")
            self.wfile.flush()

    def answer(self, status, body):
        self.send_response(status)
        if body:
            self.send_header("Content-Type", "application/json")
        self.send_header("Content-Length", str(len(body)))
        self.end_headers()
        self.wfile.write(body)

    def log_message(self, *_):
        pass
