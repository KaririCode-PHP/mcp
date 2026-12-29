# ADR-005: Keep the identity of an operation after its result

- Status: Accepted
- Date: 2026-12-22
- Refined: 2026-12-29, [the decision after the wait](#refinement-the-decision-after-the-wait)

## Context

[ADR-003](ADR-003-idempotency-key.md) left the retention of the key open. `kariricode/idempotency` 1.0.1 has the rules
that the slice needs, but two limits of time: a finished key lives for 30 days at most, and a claimed one for a day.
Then the same key is new again, and the effect would run a second time. Its stores are Redis and memory, so a claim is
also outside the transaction of the effect.

A key identifies an intended effect. An intention does not become another one because time passed.

## Decision

1. **Time never makes a used key new.** The time to live applies to the stored result. When it ends, a small record
   stays: the hash of the scope and the key, the digest of the request, and when the operation finished.
2. **The claim, the effect and the result are one transaction** of the database of the application. Before it commits,
   nothing exists. After it, the result is there to be sent again.
3. **What the server finds under a key decides the answer.** Authority is checked first, in every case.

   | Found | Answer |
   | --- | --- |
   | Nothing | The effect runs |
   | The same request, with its result | The stored result |
   | The same request, and its result expired | An error that says that the operation already ran |
   | The same request, claimed and without a result | `unknown`, until the application reconciles it |
   | Another request | A conflict |

   Only the first case runs anything.
4. **The rules stay in `kariricode/idempotency`.** That component gains the transactional store and the outcome of an
   expired result. This package gains only an adapter, in `Integration/`.

## Settled in Slice M1

- The port is `EffectHandler`: one effect under one key. Its answer is one of the four of the table, and the type of a
  result can only be made by the check of the tool.
- `OnceInTransaction` implements it with `kariricode/idempotency`, around a handler that knows nothing of keys. A use
  case that already keeps its key in its transaction implements the port itself, as the books lab does.
- The result is checked before the commit. One that does not fit undoes the effect, and the key stays free.
- The database can end the transaction under the tool, as InnoDB does on a deadlock, and the tool can go on. Nothing
  that it writes after that stays without its key. The transaction of `PdoStore` does this since version 1.1.1 of
  `kariricode/idempotency`, and one of another origin has to do the same.
- A rollback can fail too. The transaction is then open until its connection ends, and a later call of the same server
  would read what was never committed. A database can also be gone. The host gives the server one check for both, whether
  the process can serve another message, and the server asks it after each request. On a no, or a check that fails, the
  client reads an internal error, never a result or a refusal, and the server ends.
- A stored result that a later version of the tool cannot read is not sent. The answer is `already_ran`.

## Refinement: the decision after the wait

The claim of a key waits while another transaction holds it, for as long as the call has time. A test with two servers
showed what can change meanwhile. A right was taken away while a call waited, and one second later its effect ran. With
the key of the other server, the stored result went to a caller that no longer had the right. A call that the client had
cancelled ran too.

So the authority is asked before the claim, as decision 3 says, and once more after it:

1. When the claim returned, and before the effect starts or a stored result is read, three things can still end the call:
   its time is over, the client cancelled it, or the caller may no longer make it.
2. The caller is found again. The answer is no when nobody is there, when it is another person, and when it is the same
   person in another tenant. Otherwise the authority is asked about the identity of now, so a role that was taken away
   counts.
3. The transaction is rolled back first, and then the client reads the reason. A key that was new is free again, and the
   key of an earlier call stays as it was. The reason does not say what is under the key.
4. What changes after the handler started does not stop it. A handler that takes long can ask its `Invocation` for the
   time that is left and for a cancellation.
5. The second decision is taken inside the transaction, because a claim is only undone there. An authority that reads the
   rights through the same connection sees the ones of now, with the default isolation of SQLite, PostgreSQL, MySQL and
   MariaDB: nothing is read in the transaction before the claim. PostgreSQL under `REPEATABLE READ` or `SERIALIZABLE` is
   different. The claim is what fixes the view of the transaction there, so a right that goes during the wait is still
   seen, and the effect runs. The rights have to come from another connection then. The package cannot see the
   isolation, so the README says it.

`Operation::refusal()` asks all of it. `OnceInTransaction` uses it, and an `EffectHandler` of the application has to.

## Consequences

- A server that dies after the commit and before the answer loses nothing: the repeated call finds the result.
- A server that dies before the commit leaves no trace, so the same key runs the effect for the first time.
- The small records grow with the number of operations, and nothing deletes one because of its age.
- An effect outside that database cannot be in the transaction. Its claim has to be committed first, and a crash leaves
  it `unknown`. Slice M1 has no such tool.

## Alternatives Considered

- **A longer time to live.** Rejected: it only moves the date on which the effect can run twice.
- **A ledger in this package.** Rejected: it would repeat the rules of `kariricode/idempotency`.
- **The Redis store.** Rejected for a tool with an effect: a crash between the two systems leaves an effect without a
  record, or a record without an effect.
- **The `Inbox` port of `kariricode/queue`.** Rejected: it commits a receipt with the effect, but keeps no digest and no
  result, and no component implements it.

## References

- [KC-AI-007](../spec/KC-AI-007.md), requirements R04 and R08.
- MCP 2026-07-28:
  [unexpected termination](https://modelcontextprotocol.io/specification/2026-07-28/basic/transports/stdio#unexpected-termination).
