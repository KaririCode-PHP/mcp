# The codec against the protocol

`kariricode/mcp` reads and writes MCP with a codec of its own ([ADR-002](../adr/ADR-002-protocol-codec.md)). This page
says what it was compared with, what came out, and what the comparison does not show.
[`proof/m0`](../../proof/m0/README.md) is the program. CI runs it on each change, with PHP 8.4 and 8.5, and keeps what
each check said for 90 days.

It is a statement about the codec for [the part of the protocol below](#what-was-compared), and not about MCP as a
whole.

## What was compared

- The revision `2026-07-28` over stdio, for one client and one request at a time.
- `server/discover`, `tools/list` and `tools/call`, with progress and cancellation.
- Ids and progress tokens that are text, or integers of 64 bits in plain digits. This is
  [narrower than the official schema](#where-the-codec-is-narrower-than-the-schema).
- PHP 8.4 and 8.5 on Linux.

## Result

Measured on 2026-12-29 with PHP 8.4.21.

| Compared with | Check | Result |
| --- | --- | --- |
| The official schema | 371 checks, listed below | All pass |
| The official conformance framework | The 9 required scenarios of what the server offers, and 1 that the framework does not score yet, with one process for all requests and with one per request | 51 checks, no failure, no warning, 5 skipped |
| The client of the official PHP SDK | 22 checks: discovery, listing, each kind of content, progress, errors, cancellation and 500 calls on one connection | All pass |

The five skipped checks are about change notifications, which this server does not announce. The first line is more than
its name says:

- **Ids.** 3,034 ids in every spelling that JSON has, compared digit by digit. Each one comes back exactly, or is
  refused without an id. Progress tokens and the ids of cancellations follow the same rule.
- **Shapes.** Every member that the schema names for the three requests, at every level, is left out and given every
  other type of value: 1,480 requests. The server refuses all that the schema refuses, and 6 more for their ids.
- **Cancellations.** The same is done to the notification. Of 86, 11 are well formed, and only those count, for a
  request that runs and for one that waits.
- **Chance.** 20,000 requests with one to three changes anywhere. The server refuses the 13,072 that the schema refuses,
  and 25 more for their ids.
- **The connection.** Framing, limits, memory, order of the answers, and cancellation behind up to 1,500 requests.
- **Published examples.** The 129 of the specification keep their values, and its requests are served.
- **Shared vectors.** The 35 lines of [`wire-vectors.json`](../../proof/m0/wire-vectors.json), which any server of this
  revision with tools answers alike.

**The checks can fail.** Thirty-one defects are put into the codec, one at a time. Each one has to break the check that
is there for it, by name: a crash, a timeout or another failure does not count. All 31 are noticed. The two official
tools are not enough for this. They look elsewhere, and take most of the defects for correct.

## Where the codec is narrower than the schema

The schema calls an id a string or an integer, and to JSON Schema `1.0` and `1e3` are integers. The codec refuses them:
it takes an integer of 64 bits in plain digits only. Once a number with a fraction or an exponent is read, it is the
nearest double, which can be the id of another request. A client that writes its ids that way cannot use this codec.
Taking them would need a reader that keeps the digits of a number, which `kariricode/serializer` does not do.

This is a rule of ids, not of numbers: `19.90` and `1e-3` are values like any other in the arguments of a tool.

A message that cannot be read for certain is answered without an id, even when it is a notification, because finding out
would take a second parser. JSON-RPC 2.0 does the same with a parse error.

## What follows for a server

1. **PHP writes among the messages unless it is stopped,** and reads them too. `Wire` gives the protocol copies of
   descriptors 0 and 1, and opens the numbers again on nothing and on standard error, before the autoloader runs. It
   changes the whole process, so only a program that is nothing but a server may do it.
2. **An unreadable id is left out, not `null`.** JSON-RPC 2.0 uses `null`, and the schema of this revision refuses it.
3. **An id is never a float,** neither read nor written. The same holds for a progress token and for the id in a
   cancellation. An identifier among the arguments of a tool should be text for the same reason.
4. **Answers leave in the order of the messages.** An error without an id says only by its place which message it is
   about.
5. **Invalid arguments of a tool are a result with `isError`,** not the error `-32602`. The description of that error in
   the schema of the tag says the opposite of the page about tools, and was corrected after it.
6. **A fatal error or an `exit()` in a tool ends the server.** The client starts it again, which is why a tool with an
   effect needs a key ([ADR-003](../adr/ADR-003-idempotency-key.md)).

A cancellation does not stop a request when it comes too late for a tool that does not ask for it, for an answer that is
already being written, or behind more than 1,024 lines or 8 MiB.

## What it was measured with

| Item | Version |
| --- | --- |
| Specification | Tag `2026-07-28` (`5f5440bb26a62e2cf3440b92da5a667efa03b267`); `schema.json` has SHA-256 `ef70b61f99b6d2e5e3b46863822eab08dff6a45bedc7a08914e0e5b133f40203`, the same file that the framework uses |
| Conformance framework | `@modelcontextprotocol/conformance` 0.2.0 |
| Official SDK | `mcp/sdk` 0.10.0 (`5701e69b3f8dcbaf481f8d1ee28a8796a0b7807f`) |
| JSON of the codec | `kariricode/serializer` 5.0.0 |
| Schema validator | `jsonschema` 4.26.0 |

Composer, npm and pip install from locks, pip by the hash of each file. CI audits the four locks.

## What it does not show

**Of the 37 server scenarios that the revision requires, 9 apply.** The others test what this server does not offer. The
whole set was run once, and those that failed did so for that reason alone:

| Scenarios | Count | Why they do not apply |
| --- | --- | --- |
| `input-required-result-*` | 14 | The server never asks the client for input |
| `resources-*`, `sep-2164-resource-not-found` | 5 | No resources |
| `prompts-*` | 5 | No prompts |
| `completion-complete` | 1 | No completion |
| `caching` | 1 | It passes for `tools/list` and fails for the lists above |
| `server-sse-multiple-streams`, `dns-rebinding-protection` | 2 | Rules of the HTTP transport |

**The bridge answers for part of `server-stateless`.** The framework tests a server only by URL, so a bridge puts the
stdio server behind HTTP. The HTTP status codes and the header check (`-32020`) are its work, not the codec's. The
bodies are the server's, byte for byte.

**Not a part of it** are authorization, tenants, keys, deadlines, rates and records, which have
[tests of their own](../../tests/traceability.csv); the arguments and the results of a tool, which
[`proof/m1`](../../proof/m1/README.md) compares; Streamable HTTP; every revision before `2026-07-28`; Windows; and the
inside of `inputResponses`, which answers a question that this server never asks.

## What is left to slice M1

[ADR-006](../adr/ADR-006-supervised-process.md) refers to this list by its name. It has what a codec alone cannot do,
and M1 was the work that made the server around it. This is who does it:

| What a codec leaves open | Who does it |
| --- | --- |
| A client that stops reading holds the server while it writes | `Limits` has a time for one answer, 10 s by default. After it the client is gone for the server, which ends |
| The arguments and the results of a tool | `ToolType` checks both ([ADR-004](../adr/ADR-004-closed-tool-schemas.md)) |
| A message with many names that collide in a PHP array takes seconds to read | A message has at most 10,000 names, counted before it is read |
| A child process that a tool leaves behind keeps the streams of the client open | The supervisor ends such a server ([ADR-006](../adr/ADR-006-supervised-process.md)) |
| What a tool prints goes to standard error as it is | The supervisor limits how much. Nobody takes anything out of it |
| A cancellation or a deadline does not undo an effect that began | The key, the effect and the result are one transaction ([ADR-005](../adr/ADR-005-operation-identity.md)) |
