# Changelog

All notable changes are recorded here. This project uses Semantic Versioning
for released APIs and Conventional Commits.

## [Unreleased]

### Added

- Establish the English v0.3.0 draft specifications, acceptance oracles and
  component ownership before runtime implementation.
- Document the applicable KaririCode Specification and evidence requirements.
- Accept ADR-002: the package speaks MCP with a codec of its own, and the official
  SDK is a peer in the compatibility proof.
- Accept ADR-003: a tool with an effect requires an idempotency key, carried as the
  MCP extension `org.kariricode/idempotency`.
- Accept ADR-001 for the revision `2026-07-28` over stdio, and for nothing else.
- Add the compatibility proof of the codec that ADR-002 asks for, in `proof/m0`,
  outside the package. Slice M0 is admitted for the profile in the record of the
  proof, which also says what two independent reviews found, what was corrected and
  what is left. It is not a runtime, nor a claim of conformance with MCP.

### Changed

- Move `docs/specifications/` to `docs/spec/`, the folder that KaririCode
  Specification §17.2 gives to specifications.
- Give ADR-001 the five sections of a decision record. Its decision is the same.

No runtime API, public package or formal conformity level is released.
