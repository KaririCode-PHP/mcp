# Security Policy

The runtime of slice M1, a server over stdio, is in review. **There is no release, no version is supported, and no ARFA
or ASVS level is declared.** A test that passes is not certification.

## Supported Versions

| Version | Status |
| --- | --- |
| None released | Not supported |

## Reporting a vulnerability

Report weaknesses in the code, the specifications or the proofs privately, through
[GitHub security advisories](https://github.com/KaririCode-PHP/mcp/security/advisories/new) or
[security@kariricode.org](mailto:security@kariricode.org). Do not submit credentials, customer information, or
production dumps.

Application teams are responsible for their integration and operations. This policy is not an additional warranty, a
service-level commitment, incident response for third-party systems, or permission to test any system. It does not
change the applicable license or legal obligations.

## Threat Model

This is the model of slice M1: a server over stdio with registered tools. Each control has the test that shows it. The
[record of the slice](docs/quality/M1-RUNTIME.md) says what these tests do not show.

The client, the model behind it and everything they send are not trusted: text, names, arguments, metadata and declared
capabilities. The host is: it starts the process, authenticates the caller and gives the identity and the tenant.

```text
client ─► stdin ─► codec ─► typed arguments ─► decision ─► key, effect and result in one transaction ─► checked result ─► stdout
                                                  ▲
host ─► identity and tenant, before the first message
host ─► supervisor around the process: time, memory, writing and child processes
tool and its child processes ─► stderr, limited and not redacted
```

| Threat | Control | What stays | ASVS 5.0 | Test |
| --- | --- | --- | --- | --- |
| A message gives itself authority: a tenant, a role or an identity in the arguments or the metadata | Both come only from the identity that the host finds. A name that a tool does not declare is refused, and the authority compares the ones that it does | A host that finds the wrong identity | V8.3.1, V8.4.1 | NEG-03 in `FailClosedTest` |
| A call repeated after the server died, or sent twice at once, runs its effect twice | The key, the digest, the effect and the result are one commit, unique over the tenant and the caller | An effect outside that database can stay `unknown`, and the application reconciles it | V2.3.3, V2.3.4, V15.4.2 | REUSE-NEG-05 in `RestartTest` and `CommandTest`. Two at once: `PdoStoreTest` of `kariricode/idempotency` |
| The database ends the transaction under a tool, as on a deadlock, and the tool goes on | The transaction of the store leaves nothing that the tool still writes without its key, and the call fails | A tool that ends the transaction and begins another one itself, and a transaction that is not the one of the store | V2.3.3 | `OnceInTransactionTest`. On each database: `PdoStoreTest` of `kariricode/idempotency` 1.1.1 |
| A key used again for another request | The canonical digest of the tool and its arguments is compared before anything runs | None known | V2.2.3 | NEG-04 in `FailClosedTest` |
| A key used again much later, when its result is gone | The identity of the operation stays and refuses it. Only the result expires | The small records grow with the number of operations | V2.3.3 | `ToolCallTest` |
| An effect that could not be undone is taken for a refusal, or read as committed by the next call | After each request the server asks the host whether the process can serve another one. On a no the client reads an internal error, and the server ends with the connection that holds the transaction | A check of the host that does not ask the connection. The client has to start the server again | V2.3.3 | `OnceInTransactionTest`, `StdioServerTest` |
| An effect for someone who lost the right to it, or a stored result returned to them | The caller is found and the decision is taken for each call, before the key is looked up and again when its claim returned. A no undoes the claim | A host that keeps the identity, and gives the same one at each message. Rights that are read through the connection of the transaction on PostgreSQL under `REPEATABLE READ` or `SERIALIZABLE`, which are those from before the wait | V8.3.1 | `ToolCallTest`, `LostWhileWaitingTest`, `TwoServersTest` |
| An application calls a tool in its own process, and a control is missing there | The tool itself checks the input, the key, the authority, the time and the result, and the caller is found again after the wait for the key | The rate, the records and the end of a tool that hangs, which the README gives to the application | V8.3.1 | `InProcessCallTest` |
| A caller learns of tools that it may not call | The list shows only what the same authority allows, and a hidden tool answers like an unknown one | The time of an answer is not made equal | V8.2.1 | `ToolCallTest` |
| A tool has to be stopped while the server runs | The decision is asked before each call and kept by nobody, so the application can deny the next one at once | A call that already started, until the supervisor ends the process | V8.3.2 | `ToolCallTest`, `AuthorizerAuthorityTest` |
| Two readers of one message disagree: a repeated name, another type, a name that the tool does not have | A strict reader, a typed object without coercion, schemas closed at every depth and a differential test against them | A number with a fraction is the nearest double, so an exact identifier has to be text | V1.5.3, V2.2.1 | NEG-08 in `FailClosedTest`, `proof/m1` |
| A message cut by a disconnect or a limit starts a tool | Only a whole line that reads as one object gets further | None known | V16.5.3 | NEG-09 in `FailClosedTest` |
| Exhaustion: floods, large messages, names chosen to collide, a tool that does not end, a client that does not read | Limits on lines, bytes and names, a rate for each person of each tenant, a cooperative deadline, a bound on writing, and a supervisor that ends the process | A deployment without the supervisor, which is not supported, and a call that never ends when the supervisor was killed and the server had no `setpriv` in front of it. The supervisor looks every 50 ms | V2.4.1, V15.2.2 | `StdioServerTest`, `MessageReaderTest`, `SupervisorTest`, `CommandTest` |
| A call is cut, and nobody can tell which one it was | One record before the tool starts, with the tool, the person, the tenant and the trace, and one with the outcome. A call that cannot be recorded does not start | A logger that loses what it took. A request that was cancelled before it started has no record | V16.2.1 | `ToolCallTest`, `CommandTest` |
| An error, a result or the log tells more than it should | Fixed texts, results checked against the output type, a log with closed labels and without arguments | What a tool prints by itself goes to standard error as it is | V16.2.5, V16.5.1 | `ToolCallTest`, `StdioServerTest` |
| A tool or its child process breaks the channel | The protocol has its own copies of the streams, the numbers 0 and 1 lead elsewhere, and the supervisor ends every child with the server | A child inherits the copies while the server lives | None | `proof/m0`, `SupervisorTest` |
| The result of a tool carries instructions for the model | Results are data and are never executed here | The model can still be misled: the client decides | None | None |

## ASVS 5.0

Empty, because no requirement was verified. The references in the model above only say which requirement a control is
about. A requirement enters this map with its test and its review.

## Supply Chain

- The manifest requires `kariricode/contract`, `kariricode/exception`, `kariricode/serializer` and `psr/log`, for the
  interface of PSR-3. The official MCP SDK and the validator of the schemas are peers of the proofs, with manifests of
  their own.
- `composer.lock` and `devkit.lock` are committed, and the tools have exact versions.
- CI starts with read-only permissions, pins each action to a commit, keeps no credentials in a checkout and verifies the
  Devkit PHAR by its SHA-256. It audits the locks of the package and of the proofs.
- A release needs the gates of the [admission plan](docs/quality/ADMISSION.md), an SBOM and a tag signed by the maintainer.
