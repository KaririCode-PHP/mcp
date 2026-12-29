# Changelog

All notable changes are recorded here. This project uses Semantic Versioning
for released APIs and Conventional Commits.

## [Unreleased]

- Make `Tool` and `CallResult` public, so an application can call a tool in its own process.
  `CallResult` has the checked result and says whether it is a stored one. A tool with an
  effect answers `invalid_arguments` to a call whose key has not the form of ADR-003. Before,
  such a call reached the handler with an empty key.

- Say in each docblock what a version promises. `Authority` is `@api`, the other types that an
  application uses are `@experimental`, and those behind `mcp-supervise` are `@internal`
  (ADR-007).

- Send progress as the protocol wants it. A report that was not past the last one was sent,
  and so was one of a tool that had kept the invocation of an earlier call. That invocation
  also read the cancellation of the call that ran then, and reads now that it is cancelled.

- Record a call before its tool starts too. A call that the supervisor ended, or that ended
  its own process, left nothing in the log. The record of the end says now whether the client
  had cancelled the call and whether the result is a stored one, and a refused call has its
  trace. `Recorded::stored()` became `answered()`, for an effect that ran now, and `replayed()`.

- End a supervised server that does not end after its client closed the input. It has the
  time of one call for that. Before, one that hung after its last answer stayed for good.

- Count the rate of a caller for its tenant too, and name the tenant in the record of a
  call. One subject in two tenants shared one rate, and the log did not tell them apart.

- Decide a call again when the claim of its key returned, for the caller of now.
  A claim waits while another transaction holds the key. A right, a role or a person
  that was gone by then, and a call that the client had cancelled, still ran the effect
  or read the stored result. `Access` is the authority of a call and finds the caller
  again, `Operation::refusal()` says why nothing may start, and the claim is rolled back.
  An `EffectHandler` of the application has to ask it too. The new outcome is `cancelled`.

- Require Exception 3.0.1 and Serializer 5.0.0 from published packages. Test
  optional integrations with Authorization 5.3.0, Idempotency 1.2.0 and
  OpenAPI 3.2.0 (Router 6.1.0 in the resolved development lock). No
  Exception 2.x compatibility or temporary dependency aliases remain.

- Test the optional transaction adapter against Idempotency 1.1.2 from
  Packagist. Remove the branch alias and development VCS override.

- Refresh the locked strict JSON and canonicalization dependency to signed Serializer 4.0.1 without altering MCP protocol behavior or admission status.

- Verify fragmented oversize frames, resynchronization and EOF during discard. Test out-of-order supervision, successive epochs and surplus control bytes. Preserve ancestor paths by value during schema expansion. Report mutation locations in CI.

- Recheck the invocation deadline after constructing the canonical request digest,
  before entering an effect handler. The original pre-digest deadline check still
  refuses an invocation that is already late.

- Bound expected synchronous fixture reads and exercise multi-piece writes through
  real socket backpressure, with a regular-file positive control. Missing output
  becomes an assertion failure rather than a fixture wait. Verify that PCRE
  fallback retains the original anchored pattern. Runtime and gate limits are unchanged.

- Adopt the signed and attested DevKit 1.13.0 and the Specification 4.10.0
  development baseline, without advancing the declared conformity or weakening any gate.

- Check the optional Idempotency key format against MCP wire acceptance at both length boundaries and across all byte values.

- Cover the final writable epoch, rejected rollover and clean shutdown after exhaustion.

- Verify the signed DevKit tag and build provenance with a SHA-256-pinned independent CLI before development gates.

- Recheck the invocation deadline around the transactional idempotency claim.
  A request that becomes late while waiting for the database neither dispatches nor
  replays a result; a newly acquired claim is rolled back, not left unknown.

- Bound pending idle output delivery by the configured supervision deadline. A quiet
  connection remains unlimited and delivered idle bytes retain their separate epoch accounting.

- Verify that early and duplicate control records preserve the pending acknowledgment across consecutive epochs.

- Ignore unsolicited acknowledgments in the internal epoch state machine.

- Correct supervised writing-limit accounting using private acknowledged epochs (ADR-006).
  Both output pipes are bounded before delivery, including final drain; incompatible or
  malformed private controls and surviving shared writers fail closed. The server and
  supervisor must upgrade together. Public MCP framing and durable idempotency are unchanged.


### Added

- Serve the registered tools of an application over stdio, in the revision
  `2026-07-28` of MCP: `McpServer`, `ToolRegistry`, `ReadingTool` and `ChangingTool`.
- Generate the two schemas of a tool from its PHP types, closed at every depth, with
  `Integration\OpenApi\TypedObject`. A differential test compares them with an
  independent validator (`proof/m1`).
- Decide each call and each repeated call through the port `Authority`, with an adapter
  for `kariricode/authorization`. The list shows only what the caller may call. The
  host finds the caller at each message, so a right that was taken away ends at once.
- Run an effect once for each key, in one transaction with its result, through the port
  `EffectHandler` and the adapter `OnceInTransaction` for `kariricode/idempotency`.
- End the server, after an internal error, when the host says that the process cannot
  serve another message: a transaction that stayed open, or a database that is gone.
- End a server that passes its limit of time, memory, writing or child processes, with
  everything that it started: `Supervisor` and `bin/mcp-supervise`, which needs the
  extensions `posix` and `pcntl`.
- Bound the names of a message, and the time that an answer waits for a client that
  does not read.
- Record the evidence of slice M1 in `docs/quality/M1-RUNTIME.md`, with what an
  independent review found and what was corrected. The slice is in review, and no level
  is declared.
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
- Decide that tools publish closed schemas that agree with the validation (ADR-004),
  that time never makes a used key new (ADR-005) and that a supervisor is mandatory
  (ADR-006). KC-AI-007-R03, R08 and R09 say so.

### Changed

- Adopt the signed, admitted DevKit 1.14.0 and its first-party E-099
  cognitive complexity checks without weakening the existing thresholds.
  Remove the abandoned cognitive complexity tool from the engineering lock.

- Refine ADR-006 to require acknowledged, bounded writing epochs and quiescent
  writers. A second review reproduced a writing-limit bypass; C6 is not admitted.
  This is a normative decision, not a runtime correction or release.

- Move the codec from `proof/m0` to `src/Core/Codec`. The proof runs against it there.
- Write the log to PSR-3 and require `psr/log`. No KaririCode component implements the
  logger interface of Contract.
- Make `composer.json` the manifest of the future library, with Contract, Exception and
  Serializer as its only packages, and add the configuration of the quality tools.
- Move `docs/specifications/` to `docs/spec/`, the folder that KaririCode
  Specification §17.2 gives to specifications.
- Give ADR-001 the five sections of a decision record. Its decision is the same.

No runtime API, public package or formal conformity level is released.
