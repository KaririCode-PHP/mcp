# KaririCode MCP

[![CI](https://github.com/KaririCode-PHP/mcp/actions/workflows/ci.yml/badge.svg)](https://github.com/KaririCode-PHP/mcp/actions/workflows/ci.yml)
[![PHP](https://img.shields.io/badge/PHP-%5E8.4-777BB4)](composer.json)
[![License](https://img.shields.io/badge/license-MIT-green)](LICENSE)
[![Status](https://img.shields.io/badge/status-specification%20draft-orange)](#limits)
[![ARFA](https://img.shields.io/badge/ARFA-1.3%20target-blue)](#conformance)
[![ASVS](https://img.shields.io/badge/ASVS-5.0%20target-blue)](SECURITY.md)
[![Spec](https://img.shields.io/badge/Spec-4.9.0-blue)](https://github.com/KaririCode-PHP/specification/tree/d65c082fabee0f950452ce92a07cff472a04cc9e)

Application-facing Model Context Protocol integration with explicitly registered tools and authorization at the protocol boundary.

**Specification draft v0.3.0.** Intended namespace: `KaririCode\Mcp`. No PHP API or Composer package has been released.

## Contents

- [Overview](#overview)
- [Requirements](#requirements)
- [Installation](#installation)
- [Usage](#usage)
- [Limits](#limits)
- [Architecture](#architecture)
- [Ecosystem](#ecosystem)
- [Conformance](#conformance)
- [Compatibility](#compatibility)
- [Development](#development)
- [Documentation](#documentation)
- [Security](#security)
- [Contributing](#contributing)
- [Changelog](#changelog)
- [License](#license)

## Overview

The proposed component defines the following capabilities:

- Stateless MCP 2026-07-28 over stdio is the initial protocol target.
- Explicit tool registration, strict argument/result validation and bounded invocation.
- Authorization and tenant scope come from trusted context, not the model.
- Older protocol versions require a separately admitted compatibility adapter; development MCP remains in DevKit.

## Requirements

- PHP ^8.4 for the planned implementation and local DevKit checks.
- [KaririCode Specification 4.9.0](https://github.com/KaririCode-PHP/specification/tree/d65c082fabee0f950452ce92a07cff472a04cc9e), ARFA 1.3 and OWASP ASVS 5.0 as prospective admission standards.
- [KaririCode Contract](https://github.com/KaririCode-PHP/contract) for applicable shared abstractions.
- Python 3.10+ for specification fixtures only; no production dependency is introduced.

## Installation

This repository holds design artifacts. It is not published on Packagist, and
there is no runtime installation command yet. To examine the draft:

```bash
git clone https://github.com/KaririCode-PHP/mcp.git
cd mcp
```

While the initial proposal is under review, check out its pull request branch
to access the draft files. The Composer manifest is the one of the future library: it names
the namespace `KaririCode\Mcp`, and there is no `src/` yet.

## Usage

The [synthetic JSON-RPC fixtures](tests/fixtures/modern-requests.json) demonstrate discovery and a proposed tool call. A structurally valid tool request still has no execution authority; the expected denial must later be verified against a real server.

```bash
python3 tests/validate_fixtures.py
```

These commands exercise synthetic development fixtures without a provider account
or production credentials.

## Limits

The package has no executable MCP server yet, and no transport certification exists. The server in [`proof/m0`](proof/m0/README.md) only tests the codec; its [record](docs/quality/M0-CODEC-PROOF.md) says what it proves and what it does not. HTTP/OAuth, provider integrations and legacy support require separate evidence. Deprecated protocol features are not automatically treated as removed. This is not a certified implementation.

## Architecture

Protocol adapter → request/version validation → policy authorization → registered tool boundary → validated response. MCP is independent of model inference and agent orchestration.

Existing ecosystem contracts are reused before new abstractions are proposed.
Expected validation and authorization failures are domain Results; exceptional
failures follow the official Contract exception families. No model-generated
content grants permission, and no configuration secret has a default.

## Ecosystem

- [KaririCode AI Platform](https://github.com/KaririCode-PHP/ai-platform)
- [KaririCode AI Agent](https://github.com/KaririCode-PHP/ai-agent)
- [KaririCode AI Knowledge](https://github.com/KaririCode-PHP/ai-knowledge)
- [KaririCode Framework](https://github.com/KaririCode-PHP/framework)
- [KaririCode DevKit](https://github.com/KaririCode-PHP/devkit)

The four AI components are optional. Framework and Contract do not take
mandatory dependencies on them.

## Conformance

| Standard | Status |
| --- | --- |
| Specification 4.9.0 | Design baseline; runtime admission pending |
| ARFA 1.3 | No level declared |
| ASVS 5.0 | No level declared |
| Draft fixture checks | See [local verification](docs/quality/DRAFT-VALIDATION.md) |
| Runtime quality, security and performance | NOT_RUN |

See the [admission plan](docs/quality/ADMISSION.md). Documentation and schema
validation are not runtime certification.

## Compatibility

Draft schemas may change before the first approved release. No public PHP API,
wire-format compatibility promise or release tag exists. Future compatibility
is governed by Semantic Versioning and Specification §32.

## Development

Use the verified official DevKit and Composer, then run the same draft checks
locally before pushing:

```bash
composer validate --strict
composer audit --locked --abandoned=fail
kcode --no-docker docs:lint
kcode --no-docker secret:scan
python3 tests/validate_fixtures.py
```

The [CI workflow](.github/workflows/ci.yml) verifies these draft checks on PHP
8.4 and 8.5. Full runtime gates apply when implementation begins.

## Documentation

- [KC-AI-007 — Application MCP](docs/spec/KC-AI-007.md)
- [Trust boundaries](docs/architecture/TRUST_BOUNDARIES.md)
- [ADR-001 — Protocol adapter](docs/adr/ADR-001-protocol-adapter.md)
- [ADR-002 — Protocol codec](docs/adr/ADR-002-protocol-codec.md)
- [ADR-003 — Idempotency key](docs/adr/ADR-003-idempotency-key.md)
- [ADR-004 — Closed tool schemas](docs/adr/ADR-004-closed-tool-schemas.md)
- [ADR-005 — Identity of an operation](docs/adr/ADR-005-operation-identity.md)
- [ADR-006 — Supervised process](docs/adr/ADR-006-supervised-process.md)
- [Traceability](tests/traceability.csv)
- [Modern request fixtures](tests/fixtures/modern-requests.json)
- [Portfolio index](https://github.com/KaririCode-PHP/ai-platform/blob/main/docs/architecture/PORTFOLIO.md)
- [Admission plan](docs/quality/ADMISSION.md)
- [Record of slice M0](docs/quality/M0-CODEC-PROOF.md): the proof of the codec
- [Entry gate of slice M1](docs/quality/M1-ENTRY-GATE.md): reuse review, new types and acceptance criteria
- [Local draft validation](docs/quality/DRAFT-VALIDATION.md)

## Security

Report vulnerabilities privately as described in [SECURITY.md](SECURITY.md).
No runtime ASVS claim is made.

## Contributing

Follow [AGENTS.md](AGENTS.md), the KaririCode Specification and Conventional
Commits. Open a focused pull request with evidence; do not bypass gates or
claim results that were not executed.

## Changelog

See [CHANGELOG.md](CHANGELOG.md).

## License

[MIT](LICENSE).
