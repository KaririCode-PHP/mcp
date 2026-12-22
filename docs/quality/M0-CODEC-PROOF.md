# Record of slice M0: the compatibility proof of the codec

- Date: 2026-12-22
- Status: `ADMITTED` by the maintainer, for [the profile below](#the-profile) and for nothing else
- Requirements: KC-AI-007-R01 and R05
- Evidence: [`proof/m0`](../../proof/m0/README.md), repeated by the job "Codec proof" of CI on each change, which
  keeps what each check said, with SHA-256 sums, for 90 days

This is the record of a proof, not of a runtime, and no ARFA or ASVS level is declared. Since slice M1 the codec is in
`src/Core/Codec`, and the proof runs against it there. What it had left open is in the [record of slice M1](M1-RUNTIME.md).

## The profile

- The revision `2026-07-28` over stdio, for one client and one request at a time.
- `server/discover`, `tools/list` and `tools/call`, with progress and cancellation.
- Ids and progress tokens that are text, or integers of 64 bits in plain digits. This is
  [narrower than the official schema](#where-the-codec-is-narrower-than-the-schema).
- PHP 8.4 and 8.5 on Linux.

The admission says that the codec does this. It does not say that the codec conforms to MCP as a whole, or that it
is equivalent to the schema of the revision.

## What two independent reviews found

The first version of this proof passed, and this record called the slice done. An independent review of the
same day repeated the checks with the same result, asked other questions, and found defects that no check
looked for:

| Finding | What the codec did | What it does now |
| --- | --- | --- |
| M0-A1, P0 | It answered the id `9007199254740993e0` as `9007199254740992` | A number with a fraction or an exponent is no id: `-32600`, without an id |
| M0-A2, P0 | It took the id `1.00000000000000001` as `1` | The same |
| M0-A3, P0 | A message with two `id` members was refused under the last one, which a second, lax parser had read | There is one parser. What it refuses is answered without an id |
| M0-A4, P0 | `"sampling": false` declared sampling | A capability is an object, and any other value is `-32602` |
| M0-A5, P1 | It accepted `"logLevel": false` | Every member that the schema names for a request is checked, at every level |
| M0-A6, P1 | With 64 requests waiting, a cancellation was seen after 10 s | Up to 1,024 lines or 8 MiB are read ahead. Behind more than that it is still late, and the server says so |
| M0-A7, M1 | A client that stops reading its answers keeps the server alive after it closes the input | The same: [left to M1](#what-is-left-to-slice-m1) |
| M1-A1, M1 | It serves arguments that the schema of the tool refuses | The same: [left to M1](#what-is-left-to-slice-m1) |

Three more came up while the review was answered, and are corrected too:

- A progress token past 2^53 got no progress at all: the writer refused the integer, and the server dropped
  the notification.
- A child process of a tool could read the next message of the client from standard input, and that message
  was never answered.
- What waited was kept decoded, and the values of a message can take 30 times the memory of its text: 64
  messages of 1 MiB took 297 MiB. They now wait as text, and the same messages take 126 MiB.

The review was repeated on the corrected codec, at `4d5f4cc`. It confirmed the corrections and found one more: a
cancellation with a malformed `reason`, such as `false` or `[]`, still cancelled (P1). The protocol
[recommends to ignore](https://modelcontextprotocol.io/specification/2026-07-28/basic/patterns/cancellation#error-handling)
malformed notifications, and the codec now ignores a cancellation when any of its members is malformed. This last
correction came after the second review, so no independent review has seen it.

**Why the first proof missed them.** Its requests changed at random never wrote an id in another spelling and
never changed the inside of a capability. Its count of noticed defects took any failure for a detection, a
crash or a timeout included. And the two official tools do not look there: neither of them notices any of the
four P0 defects, or the malformed cancellation.

## Result

Measured on PHP 8.4.28 and 8.5.13, with the same result on both. CI repeats it on another machine, in the checks of
[pull request #4](https://github.com/KaririCode-PHP/mcp/pull/4/checks).

| Condition of ADR-002 | Check | Result |
| --- | --- | --- |
| The messages validate against the official schema | 371 checks, listed below | All pass |
| The conformance framework accepts the server | The 9 required scenarios of what the server offers, and 1 that the framework does not score yet, with one process for all requests and with one per request | 51 checks, no failure, no warning, 5 skipped |
| The client of the official SDK exchanges messages with it | 22 checks: discovery, listing, each kind of content, progress, errors, cancellation and 500 calls on one connection | All pass |

The five skipped checks are about change notifications, which this server does not advertise. The first
condition is more than its name says:

- **Ids.** 3,034 ids in every spelling that JSON has, compared digit by digit: each one comes back exactly, or is
  refused without an id. Progress tokens and the ids of cancellations follow the same rule.
- **Shapes.** Every member that the schema names for the three requests, at every level, is left out and given every
  other type of value: 1,480 requests. The server refuses all that the schema refuses, and 6 more for their ids.
- **Cancellations.** The same is done to the notification: of 86, 11 are well formed, and only those count, for a
  request that runs and for one that waits.
- **Chance.** 20,000 requests with one to three changes anywhere. The server refuses the 13,072 that the schema
  refuses, and 25 more for their ids.
- **The connection.** Framing, limits, memory, order of the answers, and cancellation behind up to 1,500 requests.
- **Published examples.** The 129 of the specification keep their values, and its requests are served.
- **Shared vectors.** The 35 lines of [`wire-vectors.json`](../../proof/m0/wire-vectors.json) (SHA-256
  `21c05b4862091ec033c3d454513f33e719fb01e5f44d1ada0d98b5a48f7ea7fc`). Devkit 1.12.0 answers 19 of them in another way,
  and [devkit#100](https://github.com/KaririCode-PHP/devkit/pull/100) corrects it.

**A proof has to be able to fail.** Thirty-one defects are put into the codec, one at a time, those of the reviews
among them. Each one has to break the check that is there for it, by name: a crash, a timeout or another failure
does not count. CI repeats it. The framework notices 6 of the 31, and the SDK 4.

## Where the codec is narrower than the schema

The schema calls an id a string or an integer, and to JSON Schema `1.0` and `1e3` are integers. The codec refuses
them on purpose: it takes an integer of 64 bits in plain digits only. Once a number with a fraction or an exponent
is read, it is the nearest double, which can be the id of another request. A client that writes its ids that way
cannot use this codec. Taking them would need a reader that keeps the digits of a number, which is a decision for
`kariricode/serializer`, not a conversion here.

This is a rule of ids, not of numbers: `19.90` and `1e-3` are values like any other in the arguments of a tool, and
the reader of `kariricode/serializer` did not change.

A message that cannot be read for certain is answered without an id even when it is a notification, because
finding out would take the second parser. JSON-RPC 2.0 does the same with a parse error.

## Versions

| Item | Version |
| --- | --- |
| Specification | Tag `2026-07-28` (`5f5440bb26a62e2cf3440b92da5a667efa03b267`); `schema.json` has SHA-256 `ef70b61f99b6d2e5e3b46863822eab08dff6a45bedc7a08914e0e5b133f40203`, the same file that the framework uses |
| Conformance framework | `@modelcontextprotocol/conformance` 0.2.0, on Node 22.24.0 |
| Official SDK | `mcp/sdk` 0.10.0 (`5701e69b3f8dcbaf481f8d1ee28a8796a0b7807f`) |
| JSON of the codec | `kariricode/serializer` 3.3.0, the only package it requires |
| Schema validator | `jsonschema` 4.26.0 |

Composer, npm and pip install from locks, pip by the hash of each file. CI audits the four locks.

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
- two tools at the same time: the server runs one request after another;
- the inside of `inputResponses`, which answers a question that this server never asks, and the `format` of a URL,
  which the schema only annotates.

**When a cancellation does not stop a request.** It comes too late for a tool that does not ask whether it was
cancelled, for an answer that is already being written, and behind more than 1,024 lines or 8 MiB.

## What is left to slice M1

The first two are checked as they are today, so that no change of them goes unseen.

1. **A bound on writing.** When the client stops reading, the server waits for room for ever, and does not notice
   that the input ended (M0-A7).
2. **The schemas of the tools.** Arguments are checked before the tool runs, and results before they are sent (M1-A1).
3. **A bound on the names of one message.** The limit of 1 MiB bounds memory, not time. 40,000 names chosen to
   collide in a PHP array, in 590 KB, take 3 s to read, and 1.5 s with `json_decode()`. Over stdio a client does
   that to its own process only. It has to be settled before any HTTP.
4. **Processes that outlive a tool.** A child process inherits the copies of the client's streams. One that a tool
   leaves behind keeps them open, so the client does not see the end of the output when the server ends.
5. **Standard error is not redacted.** What a tool prints ends there. A server for real data needs a bounded and
   redacted log.
6. **A deadline, and what happened to the effect.** A cancellation or a timeout does not undo an effect that began.

## What slice M1 takes from it

1. **PHP writes among the messages unless it is stopped,** and reads them too. `Wire` gives the protocol copies of
   descriptors 0 and 1, and reopens the numbers on nothing and on standard error, before the autoloader runs.
   It changes the whole process, so only a program that is nothing but a server may do it, never a library.
2. **An unreadable id is left out, not `null`.** JSON-RPC 2.0 uses `null`, and the schema of this revision
   refuses it.
3. **An id is never a float,** neither read nor written. The same holds for a progress token and for the id in a
   cancellation. An identifier inside the arguments of a tool should be text for the same reason.
4. **Answers leave in the order of the messages.** An error without an id says only by its place which
   message it is about.
5. **Invalid arguments of a tool are a result with `isError`,** not the error `-32602`. The description of that
   error in the schema of the tag says the opposite of the page about tools, and was corrected after it.
6. **A fatal error or an `exit()` in a tool ends the server.** The client restarts it, which is why a tool with
   an effect needs the key of [ADR-003](../adr/ADR-003-idempotency-key.md).

## Before slice M1

[ADR-002](../adr/ADR-002-protocol-codec.md) stands: these defects were ours to correct, and none of them is a reason to
bring in the SDK or a second parser. This record admits no runtime code. The
[entry gate](https://github.com/KaririCode-PHP/ai-platform/blob/d77a0ffcda4b93a1b4097b8d7a71fc29021d908c/docs/how-to/conformance-blueprint.md#121-entry-gate-of-a-package)
of the blueprint stood as follows when the slice was admitted. What came after is in
[the entry gate of slice M1](M1-ENTRY-GATE.md).

| Item | State |
| --- | --- |
| 1. A consumer | Named by the maintainer: [a new lab](#the-first-consumer) in the examples |
| 2. A reuse review | Open |
| 3. An accepted decision record | [ADR-001](../adr/ADR-001-protocol-adapter.md), for this revision over stdio only, ADR-002 and ADR-003 |
| 4. The decisions that the slice needs | D-01 is met by this record and D-02 by serializer 3.3.0. D-03, D-04, D-06, D-07 and D-10 have their records |
| 5. A block of error codes | Registered |
| 6. The package files | Open |
| 7. A threat model of the slice | Open |

### The first consumer

The maintainer decided it on 2026-12-22: one lab that joins two
[examples](https://github.com/KaririCode-PHP/examples/tree/ff9476cea0e69dc0b05f413614fde7119f27d0e8), which stay as they are.
`04-auth` gives the policy, `BookPolicy`, and the HTTP answers that must not change. `05-data` gives the books over
the ORM. Read at `ff9476c`, neither of them has what the slice has to prove, so the lab adds:

1. **One use case to create a book,** which HTTP and MCP share. In both examples it is inside `BookResource::add()`,
   which takes a request and returns a response.
2. **An authenticated tenant,** from the context of the host and never from an argument. The table of books has an
   id, a title and a price.
3. **One transaction for the key and its effect:** the idempotency key, the canonical digest of the request, the book
   and the stored result, with a unique constraint over tenant, principal and action. A database in the place of the
   JSON file is not enough by itself.

It has to show the same key and payload sent at the same time, the same key with another payload, a rollback, a
denial that writes nothing, two tenants that do not see each other, and a process that dies after the commit and
before the answer. One thing to settle first: the input takes a title of 255 characters, and the table one of 200.
