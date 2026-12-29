# M0: compatibility proof of the MCP codec

[ADR-002](../../docs/adr/ADR-002-protocol-codec.md) decides that `kariricode/mcp` speaks the protocol with a
codec of its own, and that nothing of the runtime is written before a proof passes. This is that proof. Its
results are in the [record](../../docs/quality/M0-CODEC-PROOF.md), which also says for which profile it was admitted.

It is not the package. It has a manifest of its own, it is never published, and its server only has tools
that test the codec. Its current server lock uses the same published Exception
3.0.1 and Serializer 5.0.0 as the development package; the historical proof
record remains tied to its original dependencies. The independent SDK lock is
unchanged.

## Run it

```bash
proof/m0/run.sh                 # with the php of the PATH
PHP=php8.5 proof/m0/run.sh      # with another one
```

It needs Linux, PHP 8.4 or later, Composer, Node 22, Python 3.10 or later and git. Everything it fetches is
pinned: the specification by commit and SHA-256, the packages by their lock files, those of Python by the hash of
each file. What each check said stays in `results/`, with the SHA-256 of every file.

`sabotage.py` puts 31 defects into a copy of the codec, one at a time, and asks for the check that is there to
notice each one. Another failure does not count. It takes about a minute and a half, after `run.sh`:

```bash
proof/m0/.venv/bin/python proof/m0/sabotage.py
```

With `--official` it also asks the framework and the SDK, in about ten minutes. While you work on one part,
`check.py --only <group>` runs only its checks.

## What is here

| File | Role |
| --- | --- |
| `server.php`, `server/` | A server over the codec of `src/`, with the tools that the framework calls and those that put the codec under stress |
| `cases.json` | Messages and the exact frames that answer them, for any test runner |
| `wire-vectors.json` | Lines that any server of this revision with tools answers alike. Devkit has the same file |
| `check.py` | First condition: the frames, the framing, cancellation, limits and the official schema. It shares no code with the codec |
| `conformance.py`, `bridge.py` | Second condition: the official framework, which reaches a server only over HTTP. The bridge passes bodies and frames as they are |
| `sdk/` | Third condition: the client of the official PHP SDK, with its own manifest |
| `rewrite.php` | Reads and writes the examples of the specification, for `check.py` |
| `audit.py` | Asks PyPI for the known vulnerabilities of what `requirements.txt` pins, as Composer and npm do for their locks |
