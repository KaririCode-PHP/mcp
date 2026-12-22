# Application MCP trust boundaries

Status: proposed draft v0.3.0

## 1. Separation of proposal, authorization, execution and evidence

A model-generated tool proposal is untrusted data. Authentication identifies
an actor; an authorization decision binds that actor and tenant to an action,
resource, canonical argument digest and expiration. Only an independently
validated policy decision can open the execution boundary. A successful
execution does not establish that the remote result is true or authorized to
change policy. Evidence must retain provenance, scope and uncertainty.

The canonical shared invocation, reconciliation, usage and evidence schemas
are defined by their owning AI components. This component does not copy or
rewrite them.

## 2. Request processing

1. Verify byte limits, framing, protocol revision, metadata, authentication
   and requested operation.
2. Resolve a registered handler, parse strict JSON and validate the pinned
   input schema. Detect duplicate keys before canonicalization. Reject unknown
   or unexpected keys according to the registered schema.
3. Derive tenant and actor from the authenticated context. Check least
   privilege, resource scope, approval and revocation at the effect boundary.
   Approval cannot substitute for authorization.
4. Before a write or external effect, persist invocation identity, request
   digest and idempotency key. Apply a fencing token only to a resource capable
   of checking it atomically; do not pretend that an external service accepts
   fencing. On returned data, enforce the result schema and redact secrets.

The handler MUST NOT be entered for rejected requests. A complete and
authorized request may still fail. Outputs must be sanitized within the
response boundary and treated as data, never executable instructions. Partial
streamed model arguments must not execute a tool before validation gates
finish.

## 3. Modern and compatibility protocol boundaries

Use the [MCP protocol versioning rules](https://modelcontextprotocol.io/specification/2026-07-28/basic/versioning)
for revision negotiation. For modern requests, use
`io.modelcontextprotocol/protocolVersion` and
`io.modelcontextprotocol/clientCapabilities` in `params._meta`.
Do not bind tenant authority to stdio process identity or connection history.
A client can omit discovery, but the server must offer it. Legacy
`initialize`-based lifecycles cannot authorize modern requests or cause an
automatic fallback after a failed authentication/authorization attempt.

Initial stdio operation uses explicitly provisioned process credentials and
trusted host context, not the HTTP OAuth flow. Do not run tool descriptions
as shell commands, and do not let discovered names expose arbitrary handlers.
Keep protocol frames on the data stream and diagnostics separate; never
include credentials in either result or diagnostic metadata.

For a future Streamable HTTP adapter, require the modern version/body/header
agreement and standard routing, origin and transport validation rules.
Protocol revision metadata, routing headers, tool annotations and declared
capabilities are not authority and remain untrusted.

## 4. Remote HTTP authorization (future admission)

Use the
[MCP authorization specification](https://modelcontextprotocol.io/specification/2026-07-28/basic/authorization)
and its referenced OAuth standards. The protocol flow applies to
HTTP-based transport, not stdio. A protected MCP endpoint is an OAuth
resource server, not a generic token forwarder.

- Use externally managed identity and validated issuer metadata, protected
  resource metadata (RFC 9728), discovery, PKCE and least-privilege scopes.
- Send the intended canonical resource in both authorization and token
  requests ([RFC 8707](https://www.rfc-editor.org/rfc/rfc8707)).
- Validate token integrity, expiry, issuer and intended audience at the
  resource server for every protected request. An invalid or wrong-audience
  bearer token receives HTTP 401 without reaching a tool. JWT token profiles,
  when used, follow [RFC 9068](https://www.rfc-editor.org/rfc/rfc9068); opaque
  tokens require equivalent authoritative introspection.
- In the callback, compare a present `iss` with the previously established
  issuer exactly; reject its absence where supported as advertised, and never
  exchange the code when validation fails
  ([RFC 9207](https://www.rfc-editor.org/rfc/rfc9207)).
- Do not pass third-party tokens through to unrelated resources. Delegation
  uses verified identity and purpose-specific credentials issued for the
  destination. A static proxy client cannot imply user consent: bind grants
  to the actual client and intended resource to prevent confused-deputy attacks.
- Apply bounded retries for explicit authorization challenges; timeout/unknown
  external effects are not authorization challenges and MUST NOT retry blindly.
  Do not invoke callbacks, open redirects, resolve remote schema references,
  or fetch external URLs without trusted origin and egress policy validation.

## 5. Tenancy, cancellation and governance

`tenant_id` comes only from trusted identity context. Tool and RAG arguments,
handles, cached tool lists, subscriptions, and explicit multi-round-trip
continuation state must be isolated and checked again; handles are identifiers,
not permissions. Default cache scope is private with no freshness guarantee
until the policy proves safe sharing.

A local cancellation or transport disconnect is not evidence of remote
rollback. If the effect may have occurred, preserve `unknown` and require
reconciliation. Persist authoritative results independently of caller claims.
Keep audit records redacted, linked to invocation identity and scoped to the
tenant. Irreversible or privileged effects require explicit trusted approval
and policy-defined step-up outside the model's own dialogue; owner-managed
emergency stop and audit durability are governance requirements, not a
library-level attestation.
