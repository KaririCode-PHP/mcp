# ADR-002: Speak MCP with a codec of our own

- Status: Accepted
- Date: 2026-12-22

## Context

[ADR-001](ADR-001-protocol-adapter.md) asks for an evaluation of the official PHP
SDK before any custom parser. It rejects a reimplementation while no evidence
shows that the SDK fails a required boundary. The SDK was inspected on
2026-12-22 at v0.10.0:

| Point of ADR-001 | Finding |
| --- | --- |
| Dependency graph | 14 packages required directly, 21 in total. One of them, `php-http/discovery`, is a Composer plugin |
| API stability | Experimental until 1.0, says its README. Its changelog says that 0.10.0 changes most imports |
| License and PHP | Apache-2.0, PHP 8.2 or later |
| Isolation and wire conformance | NOT_RUN. The compatibility proof measures them |

The totals come from `composer require --dry-run mcp/sdk:0.10.0`, with Composer
2.8.12 on PHP 8.4.28.

KaririCode Specification 4.9.0 asks for zero third-party runtime dependencies
(§21, A03), and so does ARFA 1.3 at level 1. `mcp/sdk` cannot meet that boundary,
whatever its quality.

The first delivery needs a small part of the protocol: newline-framed JSON-RPC
over stdio, `server/discover`, `tools/list` and `tools/call`. Devkit already
serves the same revision with `kariricode/contract` as its only package.

## Decision

`kariricode/mcp` encodes and decodes the protocol itself, in `Core/`, for the
revision `2026-07-28` over stdio. No package of the official SDK enters its
manifest.

A compatibility proof, kept outside the manifest, tests the codec first:

1. its messages validate against the official schema of the revision;
2. the official conformance framework accepts the server;
3. the client of the official SDK exchanges messages with it.

The package gets no runtime code before the proof passes (KC-AI-007-R01, R05).

This record is reviewed if the proof fails, or when `mcp/schema` has its first
tagged release.

The proof passed on 2026-12-22, for the profile that its
[record](../quality/M0-CODEC-PROOF.md) describes.

## Consequences

- The package keeps zero third-party runtime dependencies.
- Each revision of the protocol is our work: its messages, its error codes and a
  new proof.
- Streamable HTTP needs a decision of its own (KC-AI-007-R11). This record does not
  settle who implements it.
- Devkit has an MCP server of its own for development tools, and a production
  dependency on Devkit is forbidden. The two codecs stay separate, so a fix in
  one has to be checked in the other.

## Alternatives Considered

- **`mcp/sdk` as a runtime dependency.** Rejected: 21 third-party packages, one of
  them a Composer plugin, and an API that still changes.
- **`mcp/schema` for the message types.** The closest alternative. The SDK is being
  split, and this package requires only PHP and `symfony/polyfill-mbstring`.
  Rejected today: it has no tagged release, and it would still be a third-party
  runtime dependency with an experimental API.
- **The SDK behind an adapter in `Integration/`.** Rejected for the first delivery:
  two implementations of the same messages to test.
- **The codec of Devkit.** Rejected: the component specification forbids a
  production dependency on Devkit.

## References

- [KC-AI-007](../spec/KC-AI-007.md).
- [Conformance blueprint](https://github.com/KaririCode-PHP/ai-platform/blob/5703b1782d12db830e6006c244a1b0e44474029f/docs/how-to/conformance-blueprint.md),
  decision D-01 and slice M0.
- Official PHP SDK v0.10.0:
  [manifest](https://github.com/modelcontextprotocol/php-sdk/blob/v0.10.0/composer.json) and
  [changelog](https://github.com/modelcontextprotocol/php-sdk/blob/v0.10.0/CHANGELOG.md).
- [`mcp/schema`](https://github.com/modelcontextprotocol/php-sdk-schema/tree/af716a7f4293e6233f901ba15e15c8e11a36af20),
  read at `dev-main`.
- [Schema of the revision 2026-07-28](https://github.com/modelcontextprotocol/modelcontextprotocol/tree/main/schema/2026-07-28)
  and the [conformance framework](https://github.com/modelcontextprotocol/conformance).
