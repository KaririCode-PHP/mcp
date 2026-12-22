# Entry gate of slice M1

- Date: 2026-12-22
- Status: `ACCEPTED` by the maintainer on 2026-12-22, with the [acceptance criteria](#acceptance-criteria) below
- Slice: a stdio server for the revision `2026-07-28` with `server/discover`, `tools/list` and `tools/call` over
  registered tools, for KC-AI-007-R02 to R10 and R12
- Gate: [§12.1 of the blueprint](https://github.com/KaririCode-PHP/ai-platform/blob/d77a0ffcda4b93a1b4097b8d7a71fc29021d908c/docs/how-to/conformance-blueprint.md#121-entry-gate-of-a-package)

| Item | State |
| --- | --- |
| 1. A consumer | [Named](M0-CODEC-PROOF.md#the-first-consumer): one new lab in the examples |
| 2. A reuse review | [Below](#reuse-review) |
| 3. An accepted decision record | [ADR-001](../adr/ADR-001-protocol-adapter.md) to [ADR-006](../adr/ADR-006-supervised-process.md) |
| 4. The decisions that the slice needs | D-01 to D-04, D-06, D-07 and D-10 have their records. [Three more](#decisions) have theirs here |
| 5. A block of error codes | 5600 to 5699, prefix `MCP`, claimed in the registry of `kariricode/exception` |
| 6. The package files | [In the repository](#package-files) |
| 7. A threat model | In [SECURITY.md](../../SECURITY.md#threat-model), with planned controls and no evidence yet |

## Reuse review

Each component was read at the head of its `main` branch on 2026-12-22: `contract` `4a3263e`, `authorization` `be0d650`,
`tenancy` `489ed84`, `idempotency` `3ac7a8a`, `queue` `64f61c7`, `orm` `f42f8bf`, `openapi` `9506134`, `serializer`
`0e0b60c`, `mapper` `1fe3b2d` and `exception` `4af2cad`.

| Need | Reused | What it lacks here | Consequence |
| --- | --- | --- | --- |
| Who calls | Contract 2.17.2: `Identity`, `ContextStorage` | Nothing | Used in the core |
| Whether it may | `authorization` 5.2.1: `Authorizer`, `Policy`, `AuthorizationResult` | Contract has no port for it (D-03) | A port of the package, and an adapter in `Integration/` |
| An emergency stop | `authorization` 5.2.1: `AlwaysDenyPolicy` | Its registry of policies is immutable, so a running server does not see a policy added later | The package asks for the decision before each call, and the application denies from a state that it can change |
| Which tenant | `tenancy` 5.2.2: `CurrentTenant`, `TenantContext` | Its resolvers read an HTTP request, and stdio has none | The host stores the tenant before the first message |
| One effect for one key | `idempotency` 1.0.1: `Idempotency`, and its port `IdempotencyStore` | Its stores are Redis and memory, so a claim is outside the transaction of the effect, and a key ends with its time | That component gains a transactional store that keeps the identity of the operation |
| The same, another way | `queue` 6.2.0: `Inbox` | It commits a receipt with the effect, but keeps no digest and no result, and no component implements it | Not reused |
| One transaction | `orm` 8.2.0: `Session::transactional()` | Nothing | Used in the lab, never in the package |
| The schema of a tool | `openapi`: `SchemaGenerator` | The root is a reference to a component, and objects stay open to other names | An adapter puts the root inline and closes every object |
| Arguments as a typed object | `serializer` 3.3.0, `mapper` | Neither coerces a type, and `serializer` ignores a name that the object does not have | The package refuses such a name first (M1-A1) |
| A value checked against a JSON Schema | None. No public component does it | All of it | Not needed: the package reads only the schemas that it generates (ADR-004) |
| JSON without ambiguity, and the digest | `serializer` 3.3.0: `StrictJsonReader`, `CanonicalJson` | Nothing | Used in the core |
| Rate of calls | Contract: `RateLimiter` | Nothing | Used in the core |
| Deadline | Contract: the family `DeadlineExceeded` | No clock, although Specification §31 names one in Contract | A value object of the package |
| Log of outcomes | Contract: `Logger` | No limit on labels | Used in the core, with a closed set of labels |
| The protocol | [`proof/m0`](../../proof/m0/README.md) | A bound on writing and one on the names of a message | Moves to `Core/` with its checks |

### New types

The names are provisional. Nothing else is new.

| Type | Why no component serves |
| --- | --- |
| A registered tool, and the registry of tools | Nothing registers tools. The catalog of Devkit runs `kcode` commands, and production code may not depend on Devkit |
| A port for the decision on a call | Contract has none until it accepts `Authorizer` (D-03) |
| A port for one effect under one key | Contract has none, and the core may not require `kariricode/idempotency` |
| The budget of a call: deadline and sizes | Contract has neither a deadline nor a clock |
| The check that refuses names that a tool does not declare | `serializer` ignores them |

## Decisions

| Decision | Record |
| --- | --- |
| A tool takes and returns typed objects. Their schemas are closed at every depth, and agree with the validation that runs | [ADR-004](../adr/ADR-004-closed-tool-schemas.md) |
| The key, the effect and the result are one transaction. Time can end the result, and never the identity of the operation | [ADR-005](../adr/ADR-005-operation-identity.md) |
| The deadline is cooperative inside the process, and a supervisor outside it is mandatory | [ADR-006](../adr/ADR-006-supervised-process.md) |

## Acceptance criteria

The maintainer set them on 2026-12-22. The slice ends when each one has its evidence.

| Criterion | Requirement | Evidence |
| --- | --- | --- |
| C1. Names that a tool does not declare are refused, in arguments and in results, at every depth | R03, R10 | T03, T10, NEG-08 |
| C2. The published schemas and the executed validation accept the same values | R03 | T03, with a differential test: no disagreement with an independent validator |
| C3. A used key never runs its effect again, however much time passed | R08 | T08, after the result expired |
| C4. An `unknown` operation runs nothing until the application reconciles it | R08 | T08 |
| C5. A server that dies after the commit and before the answer returns the stored result when the call is repeated | R08 | REUSE-NEG-05, with the process killed at that point |
| C6. The host ends a server that passes its limit of time, memory, writing or child processes | R09 | T09, with one test for each limit |
| C7. `tools/list` shows only the tools that the caller may call | R02 | T02 |
| C8. Authority is decided at each call and each replay | R04, R07 | T04, NEG-03, with a right revoked in between |
| C9. The ARFA and ASVS levels stay undeclared until the maintainer approves their evidence | None | `spec-check`, which fails on these two points until then |

The revision lets the list vary with the authority of the caller, and not with the connection. A list made for one caller
is cached for that caller alone (`cacheScope: private`), and its order is fixed. It is a help for the client and not a
control: the call decides again.

C9 changes decision D-07 for this package. That decision declares the levels in the first pull request with runtime code.

## Package files

`composer.json` is now the manifest of the future library, with the namespace `KaririCode\Mcp`, three packages of
KaririCode and no third party. The tools are those of the blueprint, at exact versions, in `devkit.php` and `devkit.lock`.

There is no `src/` yet, so the gates have nothing to check here. On a disposable copy with one class and one test,
the scripts `cs-check`, `phpstan`, `psalm`, `complexity`, `test` and `mutation` ran and passed. `spec-check` fails
on two points: the ARFA and ASVS levels, which stay undeclared (C9).

## Order of the work

1. The transactional store in `kariricode/idempotency`, with the outcome of an expired result.
2. The lab in the examples: one use case with an authenticated tenant, over HTTP first. `04-auth` and `05-data` do not
   change.
3. The ports of the package, with their conformance suites, and the negative tests NEG-03, NEG-04, NEG-08, NEG-09 and
   REUSE-NEG-05, which have to fail first.
4. The codec moves from `proof/m0` to `Core/`, with the two bounds that it lacks. Then the registry, the typed
   arguments and the call: decision, key, effect, result.
5. The lab serves the same use case over stdio, with its supervisor.
