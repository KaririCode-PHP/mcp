# Record of slice M0: the compatibility proof of the codec

- Date: 2026-12-22
- Status: `PASS` for the three conditions of [ADR-002](../adr/ADR-002-protocol-codec.md), in the scope below
- Requirements: KC-AI-007-R01 and R05
- Evidence: [`proof/m0`](../../proof/m0/README.md), repeated by the job "Codec proof" of CI on each change

This is the record of a proof, not of a runtime. The package has no code yet, the
[traceability matrix](../../tests/traceability.csv) keeps every runtime test as `NOT_RUN`, and no ARFA or ASVS
level is declared.

## Result

Measured on PHP 8.4.28 and 8.5.13, and repeated on another machine by
[CI run 51083607417](https://github.com/KaririCode-PHP/mcp/actions/runs/51083607417) on PHP 8.4.29 and 8.5.14. All four give the
same result.

| Condition of ADR-002 | Check | Result |
| --- | --- | --- |
| The messages validate against the official schema | 412 checks: exact frames, framing, limits, cancellation, the 129 published examples, and 20,000 requests changed at random, of which the schema refuses 12,905 | `PASS`: the codec serves none that the schema refuses, and refuses the shape of none that it takes |
| The conformance framework accepts the server | The 9 required scenarios of what the server offers, and 1 that the framework does not score yet, with one process for all requests and with one per request | `PASS`: 51 checks, no failure, no warning, 5 skipped |
| The client of the official SDK exchanges messages with it | 22 checks: discovery, listing, each kind of content, progress, errors, cancellation and 500 calls on one connection | `PASS` |

The five skipped checks are about change notifications, which this server does not advertise.

A proof has to be able to fail. Eighteen defects were put into the codec, one at a time, and the checks
noticed all of them. The frames noticed 18, the framework 6 and the SDK 4, so neither official tool replaces
the first check.

## Versions

| Item | Version |
| --- | --- |
| Specification | Tag `2026-07-28` (`5f5440bb26a62e2cf3440b92da5a667efa03b267`); `schema.json` has SHA-256 `ef70b61f99b6d2e5e3b46863822eab08dff6a45bedc7a08914e0e5b133f40203`, the same file that the framework uses |
| Conformance framework | `@modelcontextprotocol/conformance` 0.2.0, on Node 22.24.0 |
| Official SDK | `mcp/sdk` 0.10.0 (`5701e69b3f8dcbaf481f8d1ee28a8796a0b7807f`) |
| JSON of the codec | `kariricode/serializer` 3.3.0, the only package it requires |
| Schema validator | `jsonschema` 4.26.0 |

The schema on the `main` branch of the specification (`fb2bcf7`) differs from the tag only in descriptions,
and the proof passes against it too.

## Scope

**Of the 37 server scenarios that the revision requires, 9 apply.** The others test what this server does
not offer. The whole set was run once, and those that failed did so for that reason alone:

| Scenarios | Count | Why they do not apply |
| --- | --- | --- |
| `input-required-result-*` | 14 | The server never asks the client for input |
| `resources-*`, `sep-2164-resource-not-found` | 5 | No resources |
| `prompts-*` | 5 | No prompts |
| `completion-complete` | 1 | No completion |
| `caching` | 1 | It passes for `tools/list` and fails for the lists above |
| `server-sse-multiple-streams`, `dns-rebinding-protection` | 2 | Rules of the HTTP transport |

**The bridge answers for part of `server-stateless`.** The framework tests a server only by URL, so a bridge
puts the stdio server behind HTTP. The HTTP status codes and the header check (`-32020`) are its work, not
the codec's. The bodies are the server's, byte for byte.

**Not proven here:**

- authorization, tenancy, the idempotency key, deadlines, call rates and audit (R04, R07 to R09, R12);
- the validation of arguments and results against the schemas of a tool (R03, R10);
- Streamable HTTP and its authorization (R11), and any revision before 2026-07-28;
- Windows, which was not tried;
- two tools at the same time: the server runs one request after another.

The codec does not check the inner shape of optional members that it does not use: the capabilities one by
one, `clientInfo.icons`, `logLevel`, `inputResponses` and `requestState`.

## What slice M1 takes from it

1. **PHP writes among the messages unless it is stopped.** An `echo`, a warning or a child process of any
   tool lands on standard output. `WireOutput` gives the protocol a copy of the descriptor and reopens
   descriptor 1 on standard error, before the autoloader runs.
2. **An unreadable id is left out, not `null`.** JSON-RPC 2.0 uses `null`, and the schema of this revision
   refuses it.
3. **An integer id is written digit by digit.** `CanonicalJson` refuses an integer that a double does not
   keep, and an id has to come back as it was sent.
4. **Answers leave in the order of the messages.** An error without an id says only by its place which
   message it is about.
5. **Invalid arguments of a tool are a result with `isError`,** not the error `-32602`. The description of that
   error in the schema of the tag says the opposite of the page about tools, and was corrected after it.
6. **A fatal error or an `exit()` in a tool ends the server.** The client restarts it, which is why a tool with
   an effect needs the key of [ADR-003](../adr/ADR-003-idempotency-key.md).

## Decision

[ADR-002](../adr/ADR-002-protocol-codec.md) stands: the proof gives no reason to reopen it. This record admits
no runtime code. The first pull request of slice M1 still needs the entry gate of the
[blueprint](https://github.com/KaririCode-PHP/ai-platform/blob/33be3f74826ca816ccfee004d788216a37194ad2/docs/how-to/conformance-blueprint.md#121-entry-gate-of-a-package),
with a named consumer and [ADR-001](../adr/ADR-001-protocol-adapter.md) accepted by the maintainer.
