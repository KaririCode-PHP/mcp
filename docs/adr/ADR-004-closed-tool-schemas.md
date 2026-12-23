# ADR-004: Publish closed schemas that agree with the validation

- Status: Accepted
- Date: 2026-12-22

## Context

KC-AI-007-R03 asks for input and results that are validated against explicit schemas, without coercion. The revision
`2026-07-28` says that a server validates every input, and that a structured result conforms to the output schema of
its tool.

No KaririCode component validates a value against a JSON Schema. `openapi` generates a schema from a class, but its root
is a reference and its objects stay open to other names. `serializer` fits each value to its property without coercion,
but it ignores a name that the object does not have. A client could then send a misspelled name, and nobody would know.

## Decision

1. A tool names two types, its input and its output. The package generates the two published schemas from them. Every
   object is closed, at every depth, and no schema refers to anything outside itself.
2. The arguments are read into the input type without coercion. A name that a type does not declare is refused at any
   depth, before the handler exists.
3. A result goes through the same check, against the output type, before it is sent.
4. A type that the schema and the reader cannot both express stops the registration of the tool. It never waits for a
   call.
5. The two sides accept exactly the same values. A differential test shows it: an independent validator of JSON Schema
   2020-12 and the reader judge the same generated values, and one disagreement fails the build. The validator is pinned
   outside the manifest of the package, as the peers of the codec proof are.
6. Arguments that fail are a tool execution error, with `isError` and no value repeated. A result that fails is an
   internal error. The handler does not run in the first case, and the result does not leave in the second.

## Settled in Slice M1

- `kariricode/openapi` generates the schema of a class. An adapter follows that schema and the class side by side, puts
  every object in its place and closes it. What one side has and the other cannot keep stops the registration.
- The published schema and the rule that runs are made together, one from the other (`Shape`). The differential test in
  [`proof/m1`](../../proof/m1/README.md) compares them with an independent validator.
- A pattern is taken only when PCRE and ECMA-262 read it alike: literals, listed classes, plain groups, alternatives,
  anchors and quantifiers. `\d`, `.` and look-around are refused.
- PCRE keeps something for each repetition of a group, and gives up on a text that is too long for that. So a text whose
  pattern repeats a group has at most 10,000 characters, and publishes it, as every integer publishes its bounds. A
  pattern can still waste the steps of PCRE, as `^(?:a+)+$` does. The refusal then says that the text cannot be checked,
  and not that it does not match.
- A number is the double that is nearest to it, on both sides, so it is compared as one.
- A definition that is not canonical JSON stops the registration. It would stop the whole list at each request.
- The schemas stay in the core without `kariricode/openapi`. Another source of types implements the port `ToolType`.

## Consequences

- The package does not become a validator of JSON Schema. It reads only the schemas that it generated.
- A tool cannot use a rule that a PHP type or an attribute does not express.
- JSON Schema counts `1.0` as an integer, and RFC 8785 writes it as `1`. The reader therefore accepts it for an integer,
  with the same digest.
- PHP integers have 64 bits and those of JSON Schema have no limit, so every integer publishes its bounds.
- A length counts characters, as JSON Schema does, and not bytes.

## Alternatives Considered

- **A validator of JSON Schema in the package.** Rejected: no tool needs a schema that its own types cannot express, and
  the validator would be a project of its own.
- **A schema written by hand next to the class.** Rejected: the two drift apart, and nothing would notice.
- **Open objects.** Rejected: a name that the tool does not know would be lost in silence.

## References

- [KC-AI-007](../spec/KC-AI-007.md), requirements R03 and R10, and finding M1-A1 of the audit of slice M0.
- MCP 2026-07-28: [output schema](https://modelcontextprotocol.io/specification/2026-07-28/server/tools#output-schema) and
  [error handling](https://modelcontextprotocol.io/specification/2026-07-28/server/tools#error-handling).
