# KC-AI-007 — Application MCP

Status: proposed normative draft v0.3.0 | Owner: `mcp` | Priority: P0

Keywords MUST, MUST NOT, SHOULD and MAY are interpreted as in
[BCP 14](https://www.rfc-editor.org/info/bcp14) when capitalized. Requirements
below apply to the future KaririCode integration, not to a claim that the
current documentation is an MCP implementation.

## Scope and baseline

The DevKit MCP endpoint serves engineering workflows. This component serves
application-scoped capabilities, with a separate authorization and configuration
boundary. Verified source baseline:
[Specification 4.9.0](https://github.com/KaririCode-PHP/specification/tree/d65c082fabee0f950452ce92a07cff472a04cc9e),
[Contract](https://github.com/KaririCode-PHP/contract/tree/4a3263ef4f2353ec5f5e23020032aa49c144fd51),
[DevKit](https://github.com/KaririCode-PHP/devkit/tree/2b828d31156fefd12c078f61a3f5ed65e0663ec9).

The following existing Contract interfaces are the candidates for integration.
Slice M1 uses `Identity` and `RateLimiter`; the others have no use yet.

| Official Contract interface | Intended integration |
| --- | --- |
| `KaririCode\Contract\Security\Identity` | Verified principal, roles, scopes and claims; anonymous identity is not a grant. |
| `KaririCode\Contract\Context\ContextStorage` | Read current identity and clear request scope on termination; never leak a tenant across worker reuse. Over stdio nobody clears it between two messages, so there the host finds the identity at each one. |
| `KaririCode\Contract\Configuration\ConfigProvider` | Component defaults, namespace and type schema without overriding explicit application settings. |
| `KaririCode\Contract\DI\ServiceProvider` | Bind explicitly registered services before boot; defer resolution to the boot phase. |
| `KaririCode\Contract\Resilience\RateLimiter` | Bound accepted invocations when backed by an admitted implementation. |
| `KaririCode\Contract\Resilience\RetryPolicy` | Bound eligible retries; unknown write outcomes must reconcile instead. |

The Authorization component's local authorizer remains local unless a shared
interface has demonstrated consumers and is accepted in the official Contract
repository. Do not duplicate contracts or introduce a production dependency on
DevKit. Adapter failures MUST follow the official exception model
(Specification 4.9.0, section 8.4). Adopt the correct official exception
family for the responsible actor; a malformed incoming request differs from
a malformed dependency response. Each failure is a final class with private
constructor, fixed documented code, public named static factories and typed
readonly context; factory callers must not supply message text. Allocate the
component's code range against the existing normative registry before code is
written. Do not expose raw provider or library exception detail.

## Normative requirements

The v0.1 and v0.2 identifiers are preserved.

| Requirement | Required behavior |
| --- | --- |
| KC-AI-007-R01 | Pin the protocol adapter and dependencies after a compatibility spike against the authoritative upstream schema and conformance fixtures. Advertise only tested revisions and capabilities. |
| KC-AI-007-R02 | Register tools explicitly through application configuration. Reject duplicate names and reject unregistered names without arbitrary reflection, dynamic dispatch, filesystem access or execution. Filter discovery by authority. |
| KC-AI-007-R03 | Validate input and structured results against explicit pinned schemas without type coercion; reject ambiguous JSON, invalid protocol messages and malformed result payloads fail-closed. Published schemas are closed at every depth and accept exactly the values that the executed validation accepts. |
| KC-AI-007-R04 | Authorize every invocation, including replay and resumed requests, from authenticated context and trusted policy. Missing or revoked authority prevents effects. The decision that counts is the last one before the effect starts or a stored result is read: after anything that can wait, as the claim of a key does, the caller is found again and the authority is asked again. Another person, another tenant, a lost right, a cancellation or a passed deadline ends the call there and leaves no new key. |
| KC-AI-007-R05 | Admit modern stdio interoperability before remote transport. Transport framing, version handling, message limits and cancellation MUST be tested. |
| KC-AI-007-R06 | Support the modern per-request lifecycle independently of process or connection identity. Any older protocol adapter is explicit and separately gated. |
| KC-AI-007-R07 | Enforce tenant isolation and audience-bound credentials; keep authority outside model arguments, tool annotations and returned data. The tenant is a claim of the authenticated identity, `tenant_id` unless the application names another, and a text of 1 to 128 characters. What the server counts, keeps or records for a caller names the tenant beside the person: one subject in two tenants is two callers. |
| KC-AI-007-R08 | Persist an idempotency key and canonical request digest before an external effect. Recheck authorization, reject conflicting key reuse and reconcile unknown outcomes without blind retry. Time MUST NOT turn a used key into a new one: only its stored result may expire. |
| KC-AI-007-R09 | Enforce a configured deadline, an invocation rate for each person of each tenant, a payload size, buffered bytes and execution budget. All the bytes of one answer have one deadline, however slowly the client reads. Incomplete tool calls MUST NOT dispatch. The host that starts the process MUST limit its time, memory, writing and child processes, and says why it ended one: the limit that was passed, a server that ended by itself in the middle of its work, or an order to stop. |
| KC-AI-007-R10 | Validate and sanitize results before downstream consumption; restrict schema reference resolution, remote origins and redirects. Return protocol-defined errors without secrets. What a tool sends to a client, a result or the text of a refusal, has one limit of bytes, and over it the client reads an internal error. |
| KC-AI-007-R11 | If remote transport is admitted, implement the applicable MCP HTTP authorization requirements, including resource indicators, issuer validation and audience binding. Reject token passthrough. |
| KC-AI-007-R12 | Record each call of a tool with the tool, the person, the tenant and the correlation trace, and without its arguments and its result: once before the tool starts, so that a call which is cut leaves a record, and once with its outcome. The second record says too whether the client had cancelled the call and whether the result is a stored one. A call that cannot be recorded does not start. Immutable owner-governed audit retention, emergency stop and step-up authentication are infrastructure responsibilities and must be verified when applicable. |

## Protocol and transport

The initial target is the published
[MCP 2026-07-28 specification](https://modelcontextprotocol.io/specification/2026-07-28).
The compatibility policy is pinned to this revision, rather than assuming that
a version date orders or proves supported behavior.

- Modern servers implement `server/discover`; clients may call it before
  ordinary requests. Modern requests carry the revision and capability set
  in `params._meta`; self-reported client metadata is not identity.
- Do not negotiate modern requests via `initialize` or `Mcp-Session-Id`.
  Any legacy revision at or before 2025-11-25 requires an explicit supported
  revision list, its own handshake adapter and separate acceptance results.
- Roots, sampling and logging features were deprecated, not categorically
  removed, by the 2026 revision. They and other optional features remain
  disabled in KaririCode's initial supported subset. Do not advertise their
  capabilities before implementation and homologation.
- A progress notification belongs to a request that is being served and that
  asked for it with a token. Each one has a greater value than the one before,
  and none follows the answer. What a tool reports beyond that is not sent.
- A registered tool can be called without a transport, in the process of the
  application. R03, R04, R08 and R10 hold there as they do behind a server. The
  rate, the records and the end of a tool that hangs (R09, R12) belong to the
  application then.
- Only newline-framed stdio belongs to initial admission. Standard Streamable
  HTTP is a future separate gate; legacy HTTP+SSE is not part of the modern
  target. Request-scoped SSE on Streamable HTTP is a different mechanism.

See the [protocol decision record](../adr/ADR-001-protocol-adapter.md) and
[trust boundaries](../architecture/TRUST_BOUNDARIES.md).

## Threat model

Prompt injection, confused deputy, replay, cross-tenant access, stale policy,
schema reference abuse, request smuggling, malformed output, denial of service,
secret exfiltration and uncertain external effects. Treat model proposals and
external data as untrusted. Authentication and valid JSON do not by themselves
establish authority, correctness or a trustworthy result.

## Acceptance and admission

The [traceability matrix](../../tests/traceability.csv) preserves the five
original requirement/test pairs and adds behavioral oracles. Fixtures are
synthetic and contain no production credentials. Positive fixture syntax is
not proof of an actual server, policy engine or transport.

Before production release, apply Specification 4.9.0 and ARFA 1.3 at every
applicable, evidence-supported level and the official DevKit gates without
weakening their thresholds. Verify PHP 8.4 and 8.5, static analysis, unit and
integration tests, coverage, mutation, dependency/secret/security checks,
performance measurements where applicable, and the pinned protocol
conformance suite. Verify ASVS for any application-facing deployment scope;
do not claim a formal level without approved evidence. Record the candidate
commit, runtime and tool versions, evidence artifacts and digests,
limitations and independent review. Unexecuted, incomplete or failing
mandatory evidence blocks admission. The [record of slice M1](../quality/M1-RUNTIME.md)
says which of them ran.
