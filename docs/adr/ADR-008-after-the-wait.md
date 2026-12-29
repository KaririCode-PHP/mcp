# ADR-008: Decide again after the wait for a key, and end a server without a client

- Status: Accepted
- Date: 2026-12-29
- Refines: [ADR-005](ADR-005-operation-identity.md), decision 3, and [ADR-006](ADR-006-supervised-process.md), item 4 of
  its accepted refinement

## Context

Two accepted decisions left a gap in time.

**The wait for a key.** ADR-005 asks the authority before the claim of a key. The claim waits while another transaction
holds the key, for as long as the call has time. A test with two servers showed what can change meanwhile. A right was
taken away while a call waited, and one second later its effect ran. With the key of the other server, the stored result
went to a caller that no longer had the right. A call that the client had cancelled ran too.

**The end of the input.** ADR-006 says that a quiet client uses no time of a call. A client that closed the input is quiet
as well, but no message can follow. A server that hung after its last answer stayed for good: its client was gone, and
nobody else would end it.

## Decision

The authority is asked before the claim, as ADR-005 says, and once more after it:

1. When the claim returned, and before the effect starts or a stored result is read, three things can still end the call:
   its time is over, the client cancelled it, or the caller may no longer make it.
2. The caller is found again. The answer is no when nobody is there, when it is another person, and when it is the same
   person in another tenant. Otherwise the authority is asked about the identity of now, so a role that was taken away
   counts.
3. The transaction is rolled back first, and then the client reads the reason. A key that was new is free again, and the
   key of an earlier call stays as it was. The reason does not say what is under the key.
4. What changes after the handler started does not stop it. A handler that takes long can ask its `Invocation` for the
   time that is left and for a cancellation.
5. The second decision is taken inside the transaction, because a claim is only undone there.
   `Operation::refusal()` asks all of it. `OnceInTransaction` uses it, and an `EffectHandler` of the application has to.

The supervisor of ADR-006 gives an idle server the time of one call to end:

6. The time starts when the client closed the input and the server serves no message. A server that is still there when it
   is over ends with every process that it started.

## Consequences

- For a call with a key, the application finds the caller and answers for its rights up to four times. Both have to be
  quick, and the last time a transaction is open.
- An authority that reads the rights through the connection of the effect sees the ones of now, with the default isolation
  of SQLite, PostgreSQL, MySQL and MariaDB: nothing is read in the transaction before the claim. PostgreSQL under
  `REPEATABLE READ` or `SERIALIZABLE` is different. The claim is what fixes the view of the transaction there, so a right
  that goes during the wait is still seen, and the effect runs. The rights have to come from another connection then. The
  package gets the transaction as a closure and cannot see its isolation, so the README says it.
- A server that needs longer than one call to end after its input did is cut.

## Alternatives Considered

- **Ask the authority only after the claim.** Rejected: a caller without the right would wait for a key, and hold it, before
  the no.
- **Ask again with the identity of before the wait.** Rejected: it has the roles of before the wait too.
- **Give the claim back instead of a rollback.** Rejected: the claim is in the transaction of the application, and
  `kariricode/idempotency` does not abandon one there. A rollback leaves the key as it was in every case.
- **A limit of its own for the end of a server.** Rejected: one more number for the deployment to choose, for something
  that takes less time than a call.

## References

KC-AI-007-R04, R08, R09; [ADR-005](ADR-005-operation-identity.md); [ADR-006](ADR-006-supervised-process.md); ASVS 5.0
V2.3.3, V8.3.1; KaririCode Specification 4.11.0 §17.3.
