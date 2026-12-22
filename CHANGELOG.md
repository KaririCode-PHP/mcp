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

- Accept the entry gate of slice M1: the reuse review, the new types with their
  reasons, the acceptance criteria and the threat model in `SECURITY.md`.
  Every control of that model is planned, and none has evidence yet.
- Decide that tools publish closed schemas that agree with the validation (ADR-004),
  that time never makes a used key new (ADR-005) and that a supervisor is mandatory
  (ADR-006). KC-AI-007-R03, R08 and R09 say so.

### Changed

- Make `composer.json` the manifest of the future library, with Contract, Exception and
  Serializer as its only packages, and add the configuration of the quality tools.
  There is still no runtime code.
- Move `docs/specifications/` to `docs/spec/`, the folder that KaririCode
  Specification §17.2 gives to specifications.
- Give ADR-001 the five sections of a decision record. Its decision is the same.

No runtime API, public package or formal conformity level is released.
