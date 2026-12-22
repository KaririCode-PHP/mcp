# ADR-001: Protocol adapter and supported revision

- Status: Accepted on 2026-12-22 for the revision `2026-07-28` over stdio, and for
  nothing else. HTTP, any other revision and optional extensions need a decision of
  their own. It admits no runtime code. The choice between the SDK and a codec of our
  own is settled by [ADR-002](ADR-002-protocol-codec.md).
- Date: 2026-12-22

## Context

The initial AI study requires application MCP independently of inference and
agent orchestration. Protocol code must not duplicate DevKit MCP responsibilities
or create a private alternative to KaririCode Contract. It must interoperate
with the actual MCP wire format without making every application depend on a
remote runtime.

The official PHP SDK describes a framework-independent client and server,
including modern and legacy lifecycles. The official SDK's v0.8.0 release notes
explicitly describe support for 2026-07-28. The SDK remains pre-1.0 and
experimental. This is evidence that a compatibility spike is worthwhile, not
that the package is homologated or that its transitive dependencies satisfy
KaririCode policies.

## Decision

Use a narrow boundary around a tested protocol implementation. Initial
experiments must evaluate a pinned upstream implementation and authoritative
schemas for the 2026-07-28 protocol with stdio. Keep an explicitly opted-in
legacy profile isolated from modern traffic; disable unimplemented
capabilities. Remote HTTP and optional extensions require independent admission.

Evaluate the official PHP SDK before creating a custom parser or transport.
Inspect its actual dependency graph, version/API stability, isolation behavior,
license, supported PHP versions and wire conformance. No production dependency
or new public shared port is approved by this record. If an existing component
already supplies an equivalent mechanism, prefer reusing it.

## Consequences

An initial documentation-only commit may define requirements and synthetic
fixtures. The next implementation step must run a small compatibility proof,
not expand the architecture. Record exact versions and measured results
before dependency selection or implementation approval.

## Alternatives Considered

- Reimplement the full protocol now: rejected absent evidence that upstream
  adapters fail a required boundary; maintenance and conformance cost are high.
- Import the SDK into the domain or Framework: rejected because it couples
  stable KaririCode contracts to experimental provider-specific signatures.
- Adopt every protocol revision and capability by default: rejected because
  claimed compatibility would exceed the tested scope.

## References

- [MCP published specification 2026-07-28](https://modelcontextprotocol.io/specification/2026-07-28)
- [Base protocol and metadata](https://modelcontextprotocol.io/specification/2026-07-28/basic)
- [Versioning and compatibility](https://modelcontextprotocol.io/specification/2026-07-28/basic/versioning)
- [Transport overview](https://modelcontextprotocol.io/specification/2026-07-28/basic/transports)
- [Tools](https://modelcontextprotocol.io/specification/2026-07-28/server/tools)
- [Authorization](https://modelcontextprotocol.io/specification/2026-07-28/basic/authorization)
- [Official PHP SDK](https://github.com/modelcontextprotocol/php-sdk)
- [Official PHP SDK v0.8.0](https://github.com/modelcontextprotocol/php-sdk/releases/tag/v0.8.0)

References checked 2026-12-22. No SDK executable or runtime integration
was verified by this documentation revision.
