# ADR-006: Require a host that supervises the server

- Status: Accepted
- Date: 2026-12-22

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

## Settled in Slice M1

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

## Consequences

- The slice is not finished without a reference supervisor, and one test for each limit that makes it act.
- A tool that ignores the deadline costs the whole process, not only its own call. Other calls in progress end too.
- The limits belong to the deployment. The package documents them and does not choose their values.

## Alternatives Considered

- **Only the cooperative deadline.** Rejected: one tool that never asks would stop the server for good.
- **An alarm signal inside the process.** Not enough: it covers neither memory nor writing nor child processes. A host can use it in addition.
- **One process for each call.** Rejected for this slice: the deployment would pay a start for every call. The server
  keeps no state between calls, so nothing here prevents it later.

## References

- [KC-AI-007](../spec/KC-AI-007.md), requirement R09, and
  [what slice M0 left to slice M1](../quality/M0-CODEC-PROOF.md#what-is-left-to-slice-m1).
