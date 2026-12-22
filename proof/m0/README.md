# M0: compatibility proof of the MCP codec

[ADR-002](../../docs/adr/ADR-002-protocol-codec.md) decides that `kariricode/mcp` speaks the protocol with a
codec of its own, and that nothing of the runtime is written before a proof passes. This is that proof. Its
results are in the [record](../../docs/quality/M0-CODEC-PROOF.md).

It is not the package. It has a manifest of its own, it is never published, and its server only has tools
that test the codec.

## Run it

```bash
proof/m0/run.sh                 # with the php of the PATH
PHP=php8.5 proof/m0/run.sh      # with another one
```

It needs Linux, PHP 8.4 or later, Composer, Node 22, Python 3.10 or later and git. Everything it fetches is
pinned: the specification by commit and SHA-256, the packages by their lock files.

`sabotage.py` puts 18 defects into a copy of the codec, one at a time, and says which checks notice each one.
It takes about five minutes, so CI does not run it:

```bash
cd proof/m0 && .venv/bin/python sabotage.py
```

## What is here

| File | Role |
| --- | --- |
| `codec/` | The codec: framing, reader, writer, protocol and the stdio server. Its only dependency is `kariricode/serializer` |
| `server.php`, `server/` | A server with the tools that the framework calls and those that put the codec under stress |
| `cases.json` | Messages and the exact frames that answer them, for any test runner |
| `check.py` | First condition: the frames, the framing, cancellation, limits and the official schema. It shares no code with the codec |
| `conformance.py`, `bridge.py` | Second condition: the official framework, which reaches a server only over HTTP. The bridge passes bodies and frames as they are |
| `sdk/` | Third condition: the client of the official PHP SDK, with its own manifest |
| `rewrite.php` | Reads and writes the examples of the specification, for `check.py` |
