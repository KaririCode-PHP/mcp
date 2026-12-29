# KC-AI-007: MCP server for the tools of an application

Version 0.4.0, for the release 0.1.0 of `kariricode/mcp`.

The words MUST and MUST NOT are used as in RFC 2119. The requirements hold for every version of the library. The table
in [Scope of 0.1](#scope-of-01) says which part of each one 0.1 implements.

## Purpose

A model that only writes text cannot look up an invoice or pay it. With the Model Context Protocol (MCP) a program
offers such work as tools, and a client calls them for the model. The application has to stay in charge of them: a model
makes up the arguments, the person behind it may have fewer rights than the application, and a call is sent again when
its answer was lost.

This library serves the tools of a PHP application over MCP. It checks every value against the types of the tool, asks
the rules of the application about every call, runs an effect once for each key, and leaves a record of each call.

It is not an MCP client, it does not run a model, and it does not sign people in. The MCP server of KaririCode Devkit is
for work on the code of a project. It has settings and rights of its own, and this library does not use Devkit at run
time.

## Terms

| Term | Meaning |
| --- | --- |
| Tool | A name, a description, an input type, an output type and a handler, which the application registers |
| Client | The program that speaks MCP with the server, for a person and a model. Nothing that it sends is trusted |
| Caller | The authenticated identity that the application finds for a message |
| Tenant | The claim `tenant_id` of that identity, or another claim that the application names |
| Authority | The rules of the application: may this caller use this tool, and with this input |
| Effect | What a tool changes. A tool without one only reads |
| Key | A text that the client creates for one effect that it intends, and sends with each attempt |
| Operation | One effect under one key, for one person of one tenant |
| Supervisor | The process outside the server that ends it when it passes a limit |

## Requirements

- **KC-AI-007-R01, protocol.** The library MUST announce only revisions and capabilities of MCP that it has, and it MUST
  have been tested with each of them against the official schema, the official conformance framework and an official
  client.
- **KC-AI-007-R02, registration.** The application MUST register each tool. A second tool with the same name MUST be
  refused. A name in a request MUST select a registered tool or nothing, and MUST NOT become a class, a path or a
  command. The list MUST show a caller only the tools that this caller may use.
- **KC-AI-007-R03, values.** Arguments and results MUST be checked against the schema of the tool, without a conversion
  of types. A text of JSON that two readers can understand in two ways MUST be refused. A published schema MUST be
  closed at every depth, and MUST accept exactly the values that the check accepts.
- **KC-AI-007-R04, authority.** Each call and each repeated call MUST be decided, from the authenticated caller and the
  rules of the application. The decision that counts is the last one before the effect starts or a stored result is
  read: after anything that can wait, as the claim of a key does, the caller MUST be found again and the authority MUST
  be asked again. Another person, another tenant, a lost right, a cancellation or a passed deadline MUST end the call
  there, and MUST leave no new key.
- **KC-AI-007-R05, transport.** A line MUST have a limit, and one that is too long MUST be dropped without harm to the
  next one. The answers MUST keep the order of the messages. A cancellation that arrives behind other messages MUST be
  seen while a tool runs, unless more waits in front of it than the server reads ahead. The protocol MUST have streams
  of its own, so that nothing that a tool prints lands among the messages.
- **KC-AI-007-R06, lifecycle.** Each request MUST say its revision and the capabilities of its client. The library MUST
  NOT conclude anything from the process, the connection or an earlier request. A revision that it does not speak MUST
  be refused with an error that names the one that it speaks, and MUST NOT be served in another way.
- **KC-AI-007-R07, tenants.** The tenant MUST come from the authenticated identity, as a text of 1 to 128 characters. It
  MUST NOT come from an argument, from what a client says about itself or from a result. What the library counts, keeps
  or records for a caller MUST name the tenant beside the person: one subject in two tenants is two callers.
- **KC-AI-007-R08, effects.** A tool with an effect MUST need a key. The key and a digest of the canonical request MUST
  be stored in the transaction of the effect, or before an effect that no transaction covers. Another request under a
  used key MUST be refused. An operation with an unknown outcome MUST NOT run again before the application settled it.
  Time MUST NOT turn a used key into a new one: only its stored result may expire.
- **KC-AI-007-R09, limits.** There MUST be a limit for the time of a call, for the calls of each person of each tenant,
  for the bytes and the names of a message, for the bytes of a result and for what waits to be read. All the bytes of
  one answer have one deadline, however slowly the client reads. A message that is not complete MUST NOT start a tool.
  The host that starts the process MUST limit its time, its memory, its writing and its child processes, and MUST say
  why it ended one: the limit that was passed, a server that ended by itself in the middle of its work, or an order to
  stop. What the server had written to its log until then MUST still reach the host, within the limit of its writing.
- **KC-AI-007-R10, results.** A result MUST fit its schema before it leaves, and a schema MUST NOT refer to another
  document. What a tool sends to a client, a result or the text of a refusal, has one limit of bytes, and over it the
  client MUST read an internal error. An error MUST NOT give the client a text that was not written for it.
- **KC-AI-007-R11, HTTP.** A transport over HTTP MUST follow the
  [authorization of MCP](https://modelcontextprotocol.io/specification/2026-07-28/basic/authorization): it checks the
  issuer, the audience and the resource of each token, and MUST NOT pass a token on.
- **KC-AI-007-R12, records.** Each call of a tool MUST be recorded with the tool, the person, the tenant and the trace,
  and without its arguments and its result: once before the tool starts, so that a call which is cut leaves a record,
  and once with its outcome. The second record MUST say whether the client had cancelled the call and whether the result
  is a stored one. A call that cannot be recorded MUST NOT start. A message that the protocol refuses MUST leave a record
  with the reason, and without a text of the client other than the trace.

## Scope of 0.1

| Requirement | In 0.1 | Not in 0.1 |
| --- | --- | --- |
| R01 | `server/discover`, `tools/list` and `tools/call` of the revision `2026-07-28`, with progress and cancellation | Every other revision. Resources, prompts, completion, subscriptions, and questions to the client |
| R02 | Everything | |
| R03 | Classes, lists, enums, texts, numbers and booleans of PHP | A type that the schema and the reader cannot both express. It is refused when the tool is registered |
| R04 | Everything | |
| R05 | Standard input and output, for one client and one call at a time. The server reads up to 1,024 lines or 8 MiB ahead | Every other transport |
| R06 | Everything | The older lifecycle, which begins with `initialize` |
| R07 | Everything | |
| R08 | Effects in the SQL database that keeps the key | An effect outside of that database. A use case of the application can keep its key itself, and answer `unknown` until it is settled |
| R09 | Everything, with a supervisor for Linux | Limits that hold against an attack. A container has them |
| R10 | Everything | |
| R11 | Nothing. There is no transport over HTTP, and the library opens no network connection | HTTP |
| R12 | Two records for each call and one for each refused message, to the PSR-3 logger of the application. A request that the client cancels before it starts has none | How long records are kept and who may change them, an emergency stop, and a second confirmation by a person. They belong to the application |

## Protocol

- A client may ask for `server/discover` first, and does not have to. Each request has the revision and the capabilities
  of the client in `params._meta`. What a client says about itself there is no identity.
- `initialize` belongs to the revisions up to 2025-11-25. A client that opens with it reads an error that names the
  revision of the server.
- A progress notification belongs to a request that is being served and that asked for it with a token. Each one has a
  greater value than the one before, and none follows the answer. What a tool reports beyond that is not sent.
- The key of an effect travels in the extension `org.kariricode/idempotency`
  ([ADR-003](../adr/ADR-003-idempotency-key.md)).
- The list and the discovery are marked as private and as already stale, because they depend on what the caller may do
  now.
- A registered tool can be called without a server, in the process of the application. R03, R04, R08 and R10 hold there
  as they do behind a server. The rate, the records and the end of a tool that hangs (R09, R12) belong to the
  application then.

## Parts of other libraries

`Identity` and `RateLimiter` of `kariricode/contract` are what the application gives to the server: who is calling, and
how often this person may. An identity that is anonymous is nobody. The server does not read a `ContextStorage`: over
stdio nobody clears one between two messages, so the application gives a function that finds the caller for each
message.

A failure follows KaririCode Specification 4.11.1 §8.4: one final class for each failure, with a private constructor, a
code from 5600 to 5699 and fixed sentences. No message has a value of the client or a text of a driver.

## Threats

[SECURITY.md](../../SECURITY.md#threat-model) has each threat with its control, with what remains for the application
and with the requirement of OWASP ASVS that asks for it. [Trust boundaries](../architecture/TRUST_BOUNDARIES.md) says
who is trusted with what.

## Acceptance

The full list, with the tests that decide each line, is [traceability.csv](../../tests/traceability.csv). A conformance
test checks that every test named there exists.

| Test | Accepted when |
| --- | --- |
| KC-AI-007-T01 | The answers fit the official schema, the official framework finds no failure, the official client is served, and discovery names nothing that is not there |
| KC-AI-007-T02 | A second tool with a name and a definition out of form are refused; the list has only the tools of the caller; a hidden tool answers like an unknown one |
| KC-AI-007-T03 | A value of another type, a repeated name and an undeclared name are refused at every depth; an independent validator agrees about every generated value |
| KC-AI-007-T04 | A right, a role or a person that is gone starts nothing and reads nothing, also when it went while the call waited for its key, on SQLite, PostgreSQL, MySQL and MariaDB |
| KC-AI-007-T05 | A line that is too long is dropped and the next one is served; answers keep their order; a cancelled call sends no answer; what a program prints is not among the messages |
| KC-AI-007-T06 | A request needs no handshake; one without its metadata, or of another revision, is refused |
| KC-AI-007-T07 | A tenant in the arguments is refused or gives no right; one subject in two tenants has two rates and two sets of keys |
| KC-AI-007-T08 | The same request reads the stored result; another one is refused; an expired result, an unknown outcome, a dead process and a transaction that ended early lead to no second effect |
| KC-AI-007-T09 | Nothing starts after a deadline or from a message that was cut; one slow reader has one deadline; the supervisor ends a server at each of its four limits, says which it was, and passes on what was in the log until then |
| KC-AI-007-T10 | A result that does not fit or is too large does not leave, and undoes its effect; a failure of the server reads the same for every cause |
| KC-AI-007-T11 | Nothing in the library opens a network connection |
| KC-AI-007-T12 | A call has its two records, a cut one has the first, a refused one has the second; a message that the protocol refuses has one; no record has an argument, a result, a message of an exception or a text of a refused message |

## ARFA 1.3

This is what the library does for each principle at level 1. The level itself is declared in `composer.json`, when the
maintainer decides it.

| Principle | Where it is |
|---|---|
| P1, immutable state | Every value, definition and answer is `final readonly`. What reads, writes or watches a stream has state, and `Decisions` knows whether the rules are deciding right now. There is one of each for a process or for a call |
| P2, a pipeline that runs in one request | A message is read, checked, decided, run and answered in this order, one message at a time |
| P3, rules that follow the numbers | Not here; level 1 only recommends it. The limits are values that the application sets |
| P4, independence of protocols | A tool is a class of the application and knows neither JSON-RPC nor the streams. The rules, the rate and the logger are interfaces |
| P5, observability of each request | Two records for each call: who, which tool, how it ended, how long it took, and the trace of the client. A failed request has its class and its place, and a refused message has the reason |
