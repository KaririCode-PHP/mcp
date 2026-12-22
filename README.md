# KaririCode MCP

Application-facing Model Context Protocol integration for the KaririCode ecosystem.

**Specification status:** proposed draft v0.3.0. No PHP package, executable MCP server,
SDK dependency, protocol certification, or security assurance is published by this
repository yet.

## Scope

- Explicitly registered application tools, request validation, authorization, and
  bounded invocation.
- A protocol adapter independent of model inference and agent orchestration.
- Modern MCP (2026-07-28) over standard input/output (stdio) as the initial target.
  A separately admitted compatibility adapter may support older revisions.
- Remote transport, identity-provider integration and governance are subsequent
  implementation stages, not implicit features of the initial target.

Development MCP (repository automation and code quality) remains owned by
[KaririCode DevKit](https://github.com/KaririCode-PHP/devkit). This project does
not replace it. The intended namespace is `KaririCode\Mcp`; no namespace is
exported until implementation.

## Documentation

- [KC-AI-007 — Application MCP](docs/specifications/KC-AI-007.md)
- [Trust boundaries](docs/architecture/TRUST_BOUNDARIES.md)
- [Protocol adapter decision record](docs/adr/ADR-001-protocol-adapter.md)
- [Acceptance traceability](tests/traceability.csv)
- [Illustrative modern request fixtures](tests/fixtures/modern-requests.json)

The [KaririCode Specification](https://github.com/KaririCode-PHP/specification)
and [official KaririCode Contract](https://github.com/KaririCode-PHP/contract)
remain authoritative for engineering standards and shared interfaces. Related
AI specifications are maintained in
[AI Platform](https://github.com/KaririCode-PHP/ai-platform),
[AI Agent](https://github.com/KaririCode-PHP/ai-agent), and
[AI Knowledge](https://github.com/KaririCode-PHP/ai-knowledge).
Runtime integration into the Framework is optional; neither Framework nor
Contract gains a mandatory dependency on this package.

## Verification

The fixtures are proposed test vectors, not observed executions. All runtime
acceptance evidence is `NOT_RUN`. A future package must establish a pinned
candidate, execute the actual normative DevKit gates on PHP 8.4 and 8.5, and
record evidence for each applicable requirement before release. See the
specification for the admission boundary.

See the [admission plan](docs/quality/ADMISSION.md) and [portfolio index](https://github.com/KaririCode-PHP/ai-platform/blob/main/docs/architecture/PORTFOLIO.md). The Composer manifest identifies a specification project for local tooling only; it does not export a runtime package or namespace.

Run the draft's structural checks with `python3 tests/validate_fixtures.py`.
They validate fixture shape and traceability, not JSON-RPC server behavior.

The [local draft validation](docs/quality/DRAFT-VALIDATION.md) records what was actually checked.
