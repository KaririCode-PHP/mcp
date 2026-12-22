# Security Policy

This repository holds specifications, a proof of the protocol codec and the plan of its first runtime slice. **It has no
runtime yet, no version is supported, and no ARFA or ASVS level is declared.** A draft or a proof is not certification.

## Supported Versions

| Version | Status |
| --- | --- |
| None released | Not supported |

## Reporting a vulnerability

Report weaknesses in the specifications or in the proof privately, through
[GitHub security advisories](https://github.com/KaririCode-PHP/mcp/security/advisories/new) or
[security@kariricode.org](mailto:security@kariricode.org). Do not submit credentials, customer information, or
production dumps.

Application teams are responsible for their integration and operations. This policy is not an additional warranty, a
service-level commitment, incident response for third-party systems, or permission to test any system. It does not
change the applicable license or legal obligations.

## Threat Model

This is the model of slice M1: a server over stdio with registered tools. **Every control below is planned, and none
has evidence yet:** its tests are `NOT_RUN` in the [traceability matrix](tests/traceability.csv). What the proof of the
codec already checks is in [its record](docs/quality/M0-CODEC-PROOF.md).

The client, the model behind it and everything they send are not trusted: text, names, arguments, metadata and declared
capabilities. The host is: it starts the process, authenticates the caller and gives the identity and the tenant.

```text
client ─► stdin ─► codec ─► typed arguments ─► decision ─► key, effect and result in one transaction ─► checked result ─► stdout
                                                  ▲
host ─► identity and tenant, before the first message
tool and its child processes ─► stderr, bounded and redacted
```

| Threat | Planned control | What stays | ASVS 5.0 | Test |
| --- | --- | --- | --- | --- |
| A message gives itself authority: a tenant, a role or an identity in the arguments or the metadata | Both come only from the context that the host stored. Each call is decided before its handler | A host that stores the wrong identity | V8.3.1, V8.4.1 | T04, T07, NEG-03 |
| A call repeated after the server died, or sent twice at once, runs its effect twice | The key, the digest, the effect and the result are one commit, unique over tenant, principal and action | An effect outside that database can stay `unknown`, and the application reconciles it | V2.3.3, V15.4.2 | T08, REUSE-NEG-05 |
| A key used again for another request | The canonical digest is compared before anything runs | None known | V2.2.3 | T08, NEG-04 |
| A key used again much later, when its result is gone | The identity of the operation stays and refuses it. Only the result expires | The small records grow with the number of operations | V2.3.3 | T08 |
| A stored result returned to someone who lost the right to it | The decision is taken again before a replay | None known | V8.3.1 | T04 |
| A caller learns of tools that it may not call | The list shows only what the same authority allows, and a hidden tool answers like an unknown one | None known | V8.2.1 | T02 |
| A tool has to be stopped while the server runs | The decision is asked before each call, so the application can deny the next one at once | A call that already started, until the host ends the process | V8.3.2 | T12 |
| Two readers of one message disagree: a repeated name, another type, a name that the tool does not have | A strict reader, a typed object without coercion, schemas closed at every depth and a differential test against them | A number with a fraction is the nearest double, so an exact identifier has to be text | V1.5.3, V2.2.1 | T03, NEG-08 |
| A message cut by a disconnect or a limit starts a tool | Only a whole line reaches the reader | None known | V16.5.3 | T09, NEG-09 |
| Exhaustion: floods, large messages, names chosen to collide, a tool that does not end, a client that does not read | Limits on lines, bytes and names, a rate for each principal, a cooperative deadline, a bound on writing, and a supervisor that ends the process | A deployment without the supervisor, which is not supported | V2.4.1, V15.2.2 | T09 |
| An error, a result or the log tells more than it should | Fixed texts, results checked against the output type, a log with closed labels and without arguments | What a tool prints by itself goes to standard error | V16.2.5, V16.5.1 | T10, T12 |
| A tool or its child process breaks the channel | The protocol has its own copies of the streams, the numbers 0 and 1 lead elsewhere, and the supervisor ends every child with the server | A child inherits the copies while the server lives | None | T05 |
| The result of a tool carries instructions for the model | Results are data and are never executed here | The model can still be misled: the client decides | None | None |

## ASVS 5.0

Empty. A requirement enters this map only with the test that verifies it.

## Supply Chain

- The manifest requires `kariricode/contract`, `kariricode/exception` and `kariricode/serializer`, and nothing of a third
  party. The official MCP SDK is a peer of the proof, with a manifest of its own.
- `composer.lock` and `devkit.lock` are committed, and the tools have exact versions.
- CI starts with read-only permissions, pins each action to a commit, keeps no credentials in a checkout and verifies the
  Devkit PHAR by its SHA-256. It audits the locks of the package and of the proof.
- A release needs the gates of the [admission plan](docs/quality/ADMISSION.md), an SBOM and a tag signed by the maintainer.
