# ADR-007: Say what a version promises, and make a call in the same process public

- Status: Accepted
- Date: 2026-12-29

## Context

A version number promises nothing until each type says whether it belongs to the public API (Specification §32.3). Before
the first release every type outside the codec carried `@api`, and three things were wrong with that:

- `ToolRegistry`, `ReadingTool` and `ChangingTool` had `Tool` and `CallResult` in their signatures, and both were
  `@internal`. Whoever calls a tool without a server needs them.
- The types behind `bin/mcp-supervise` were stable. A deployment uses the command, and nobody uses those types.
- A stable signature may name only stable types, so one port with a promise needs the same promise for everything that it
  takes and returns.

## Decision

1. The types that an application uses are `@experimental` in 0.1.0. They are documented, and may change in a minor
   release, whose changelog says how to upgrade.
2. `Authority` is `@api`. Every application has one, it names nothing but `Identity` of `kariricode/contract`, and it
   answers one question. The names of its parameters belong to the promise, because the package calls it with them.
3. The other ports are not stable yet, each for its own reason:

   | Port | What has to settle first |
   | --- | --- |
   | `ToolHandler`, `EffectHandler`, `Tool` | They take or return `Invocation`, `Operation`, `Recorded` and `CallResult` |
   | `Channel` | The protocol also has a progress without a total, with a fraction or with a text |
   | `ToolType` | Whoever implements it needs the constructors of `RefusedValueException` and `InvalidResultException` |

4. `Tool` and `CallResult` are public. An application may find a tool in the registry and call `serve()` itself. The tool
   checks there what it checks behind a server: the input, the authority, the key, the time and the result.
5. The types of the supervisor are `@internal`. The command with its options and its exit statuses is what is public.
6. No public signature names an `@internal` type.

`ApiSurfaceTest` holds 2, 5 and 6, so a change of the promise is a change of that test too.

## Consequences

- An application that requires `^0.1` gets no other minor release by itself.
- What `GuardedTools` does around a call stays inside: the rate, the records and the text of a refusal by a handler. An
  application without a server does these itself, and the README says so.
- A key that has not the form of ADR-003 is refused by the tool, not only by the protocol. Before, such a call reached the
  handler under an empty key.

## References

KaririCode Specification 4.11.0 §32.3; KC-AI-007-R02, R04, R08; ADR-003, ADR-005, ADR-006.
