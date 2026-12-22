# Research decisions and acceptance boundaries

Status: normative draft supplement; runtime admission remains NOT_RUN.

## Capability containment

Adopt the control/data separation principle from CaMeL without mandating a dual-model interpreter. Tool descriptions, results and discovered metadata are untrusted. Only host policy can authorize a registered operation with canonical arguments, actor, tenant, resource and expiry. Recheck revocation at the effect boundary. A denied request MUST NOT enter the handler.

HTTP OAuth and stdio credentials are distinct profiles. Validate resource and issuer using the applicable protocol and token profile; opaque tokens require authoritative introspection rather than JWT parsing. Never forward a bearer token to an unrelated resource. Legacy negotiation MUST NOT downgrade an authorization failure. Approval is additional to authorization.

## Acceptance

Test wrong audience, wrong issuer, expired grants, token passthrough, injected tool descriptions, cross-tenant handles, duplicate JSON keys and incomplete arguments. Require zero handler entries for rejected requests. Measure policy overhead separately from network latency. Protocol fixtures are not security certification.

## Sources

- [OWASP Agentic Top 10](https://genai.owasp.org/top-10-for-agentic-applications-2026/)
- [CaMeL research artifact](https://github.com/google-research/camel-prompt-injection)
- [MCP authorization](https://modelcontextprotocol.io/specification/2025-11-25/basic/authorization)
- [RFC 8707](https://www.rfc-editor.org/rfc/rfc8707)
- [RFC 9207](https://www.rfc-editor.org/rfc/rfc9207)

CaMeL is research, not a supported production dependency.
