# ADR-006: Require a host that supervises the server

- Status: Accepted
- Date: 2026-12-22
- Refinement accepted: 2026-12-25 (maintainer decision); implementation and admission are pending.
- Item 4 of the refinement completed: 2026-12-29, for a server that does not end after its input did.

## Context

KC-AI-007-R09 asks for a deadline and an execution budget. PHP cannot interrupt, from inside its own process, a tool
that never asks for the time. Slice M0 also left two points open: a client that stops reading can block the server while
it writes, and a child process inherits the streams of the protocol.

## Decision

1. **Inside the process, the deadline is cooperative.** Each call has one, and a tool can ask for it. The package starts
   nothing after it, and gives up on an answer that the client does not read.
2. **Outside the process, a supervisor is mandatory.** The host that starts the server ends it, with every process that
   it started, when it passes one of four limits: the time of a call, the memory, the writing and the number of child
   processes.
3. **A supervised end is an expected event.** The client starts the server again, as the stdio transport says. The effect
   either committed with its result or did not happen ([ADR-005](ADR-005-operation-identity.md)), so the call can be
   repeated with its key.
4. A server without a supervisor is outside the supported use, and the documentation says so before the first example.

## Original Slice M1 implementation (historical)

- The reference supervisor is in the package: `Supervisor`, and the command `mcp-supervise` that a client starts in the
  place of the server. It has no default for a limit.
- It passes the bytes on and reads none of them. The server says on a pipe of its own when it serves a message, so a
  call that the client cancelled is watched too.
- The writing is what the server and its children write to the two streams while one message is served.
- A process belongs to the server when its parent does, when it has the mark that the server got in its environment, or
  when it still holds the pipe on which the server says that it is busy. A daemon loses its parent, and one that was
  started with an empty environment loses the mark too. One that also closes what it got is not found.
- It needs Linux, with `/proc`, and the extensions `posix` and `pcntl`. Without `pcntl`, a client that stops the
  supervisor would leave a server that hangs, with its transaction open and its key held. So `mcp-supervise` does not
  start without it.
- It looks at the memory and the processes every 50 ms, so it stops accidents. Against an attack, a container with limits
  of the kernel is the control.
- Nobody watches the supervisor. PHP cannot ask the kernel to end a child with its parent, but `setpriv --pdeathsig KILL`
  of util-linux can, in front of the command of the server, and the documentation shows it there. Without it, a server
  whose supervisor is killed ends after the call that it serves, and a call that never ends stays.

## Accepted refinement: acknowledged writing epochs

The second adversarial review of revision `34290d9101a16ad9e61cd44c7bcb24662feb2185` found
that a fast-exiting writer of 4,096 bytes was reported as Finished in eight of eight runs
against a 128-byte limit. The one-way pulse cannot identify when the two output pipes
cross message boundaries: 96 + 96 valid bytes and 160 + 32 invalid bytes can produce
the same 192 identical bytes and the pulse sequence `1010`. Reordering polls is not a
solution. See the [review record](../quality/M1-RUNTIME.md#second-review-of-supervision).

The following constraints supersede the original one-way pulse; R09 and the public MCP
stdio wire format remain unchanged.

1. The supervisor continues to forward opaque bytes. A private, versioned, bidirectional
   control channel between the server and its supervisor identifies each writing epoch.
   It is not an MCP transport or an authorization mechanism.
2. The server starts no call or output for that call until it receives the corresponding
   begin acknowledgement. It starts no following call until the corresponding end
   acknowledgement. The host acknowledges the end only after synchronous writers have
   quiesced, both output pipes have been drained to nonblocking exhaustion, every byte
   has been accounted for, and any buffered delivery is within its bounded policy.
3. Startup, idle, beginning, active, ending and closed are distinct control states.
   Unexpected, duplicate, stale, truncated or out-of-order transitions, EOF in an active
   epoch, protocol mismatch or missing acknowledgement terminate supervision as a failure.
   A clean exit checks the final drain. Startup and idle output are bounded separately,
   not charged by resetting an active epoch.
4. A single monotonic call deadline includes active execution and end/drain. Startup
   and acknowledgements are bounded. A quiet connected client does not consume a call
   deadline. Idle memory, process and output limits remain enforced. Backpressure
   must not grow unbounded memory, extend the deadline or cause false success.
   When the client closed its input, no message can follow, so an idle server is on its
   way out and has the time of one call for it. Without this, a server that hangs after
   its last answer stayed for good: its client is gone, and nobody else would end it.
5. The cooperative call must have no undrained independent writer at the end boundary.
   The reference supervisor rejects an ending boundary with a tracked surviving writer
   sharing the server output streams unless its streams are independently isolated by
   a governed adapter. No following call may be admitted under an ambiguous boundary.
   The existing process-discovery limitations remain. Kernel isolation is required
   against adversarial tools and escaped descendants; user-space polling is not a
   security sandbox.
6. The server and reference supervisor upgrade together. Version mismatches, including
   the legacy pulse, fail closed; a legacy process is not R09-admitted by silently
   switching accounting modes. The existing public MCP compatibility profile is preserved.
7. Account both stdout and stderr against the configured per-epoch limit before forwarding
   excess bytes. A failed epoch terminates the process tree with an accurate failure
   cause and preserves ADR-005 reconciliation and idempotency semantics. It does not
   permit automatic repetition of an uncertain external effect.

The research prototype passed 270 process-pipe and backpressure controls. A separate
16-run forked-process witness showed that a surviving writer can write after an empty
pipe check and before acknowledgement. A handshake by itself is therefore insufficient.

### Acceptance before C6 or M1 can be admitted

- Distinguish 96 + 96 (success) from 160 + 32 (failure), 128 from 129, combined stdout
  and stderr, repeated epochs, incomplete active EOF, and final idle output.
- Exercise real blocked downstream delivery, bounded startup and end acknowledgement,
  stale/mismatched/duplicate/missing control events and version incompatibility. Failure
  must prevent further dispatch and terminate tracked processes.
- Exercise surviving child writers before and after the boundary, isolated streams,
  final tails, cancellation, health failures, quiet idle clients and restart/replay.
- Run the official DevKit gates, positive/negative controls, fault injection and
  differential tests in PHP 8.4 and 8.5. Measure latency and instruction cost against
  the existing profile. Preserve existing limits and evidence requirements.
- Keep C6 and M1 in review until the production implementation and independent
  acceptance evidence satisfy the criteria. The standalone prototype is not admission.

## Consequences

- The slice is not finished without a reference supervisor, and one test for each limit that makes it act.
- A tool that ignores the deadline costs the whole process, not only its own call. Other calls in progress end too.
- The limits belong to the deployment. The package documents them and does not choose their values.

## Alternatives Considered

- **Only the cooperative deadline.** Rejected: one tool that never asks would stop the server for good.
- **Keep the one-way pulse or count the entire session.** Rejected: the first loses writing
  boundaries and the second rejects valid multi-message sessions.
- **Parse MCP replies in the host.** Rejected: it changes the opaque transport boundary
  and cannot attribute stderr or child output.
- **An alarm signal inside the process.** Not enough: it covers neither memory nor writing nor child processes. A host can use it in addition.
- **One process for each call.** Rejected for this slice: the deployment would pay a start for every call. The server
  keeps no state between calls, so nothing here prevents it later.

## References

- [KC-AI-007](../spec/KC-AI-007.md), requirement R09, and
  [what slice M0 left to slice M1](../quality/M0-CODEC-PROOF.md#what-is-left-to-slice-m1).
