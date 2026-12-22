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
- Pass slice M0, the compatibility proof of the codec that ADR-002 asks for: the official
  schema, the official conformance framework and the client of the official SDK
  accept it over stdio, on PHP 8.4 and 8.5. It lives in `proof/m0`, outside the package.

### Changed

- Move `docs/specifications/` to `docs/spec/`, the folder that KaririCode
  Specification §17.2 gives to specifications.
- Give ADR-001 the five sections of a decision record. Its decision is the same.

No runtime API, public package or formal conformity level is released.
