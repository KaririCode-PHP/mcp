# Record of slice M1: the stdio server

- Date: 2026-12-22
- Status: `IN REVIEW`. The slice is not concluded: that is for the maintainer to say, after reading this evidence
- Requirements: KC-AI-007-R02 to R10 and R12, under the [entry gate](M1-ENTRY-GATE.md)
- Evidence: the suites of the package, [`proof/m0`](../../proof/m0/README.md), [`proof/m1`](../../proof/m1/README.md) and
  the [books lab](https://github.com/KaririCode-PHP/examples/tree/main/labs/books-http-mcp), with the client of the
  official TypeScript SDK. CI repeats all of them on each change
- Review: [one pass over commit `0989e11`](#the-review-of-the-slice), whose findings are corrected here. A second adversarial pass found a blocking C6
  defect; its correction and admission remain open

No ARFA or ASVS level is declared, there is no release and no tag.

## The nine criteria

| Criterion | Evidence | Result |
| --- | --- | --- |
| C1. Undeclared names are refused, at every depth | `FailClosedTest`, `TypedObjectTest`, `ShapeTest`. For results, a property that a subclass adds | Pass |
| C2. Published schemas and executed validation accept the same values | `proof/m1`: 800 random types and some 220,000 values against Ajv 8.20.0, a quarter of them new in each run, and texts of up to 45,000 characters under each pattern. 19 defects, all noticed | Pass, no disagreement |
| C3. A used key never runs its effect again | `ToolCallTest`: two days and ten years later, with the result erased. `OnceInTransactionTest`: after a transaction that ended under the tool | Pass |
| C4. An `unknown` operation runs nothing until it is reconciled | `ToolCallTest`: before and after its lock ends, 400 days later, and after `recover()` | Pass |
| C5. A death after the commit returns the stored result | `RestartTest` and the lab: a process that sends itself SIGKILL between the commit and the answer, and another one that hangs there until the supervisor ends it | Pass |
| C6. The host ends a server that passes a limit | Existing `SupervisorTest` and `CommandTest` passed; the second review exposed a final-drain writing bypass and ambiguous epoch accounting. See the [accepted refinement](../adr/ADR-006-supervised-process.md#accepted-refinement-acknowledged-writing-epochs) | FAIL (candidate correction in review) |
| C7. `tools/list` shows only what the caller may call | `ToolCallTest`, with a right that is taken away in between | Pass |
| C8. Authority is decided at each call and each replay | `ToolCallTest`: taken away before the call, before its repetition, between the list and the input, and between two messages of one process | Pass |
| C9. The levels stay undeclared | `spec:check` fails on `arfa.level` and `asvs.level`, and CI accepts these two failures and no other | Held |

"Pass" is the result of an automated test. It is not an approval. The suites have to kill at least 80% of the mutants of
`src/`, and the pull request of the slice has the numbers of its last run.

## The negative tests came first

NEG-03, NEG-04, NEG-08, NEG-09 and REUSE-NEG-05 were written against the codec of slice M0 with tools registered on it.
With the controls taken out, 10 of the 13 tests failed. The other three passed without them: the strict reader refuses a
repeated name and a message that was cut, and a transaction undoes what a dead process wrote.

## What the tests found

| Finding | What it did | What it does now |
| --- | --- | --- |
| An enum of integers took `1e300` | PHP casts it to `0`, which was a value of the enum. The differential test saw it | A number past 2^53 − 1 is never cast |
| Counting the names of a message read each text many times | 1 MiB of quotes inside a text took 52 s | It is read once, in 3 ms |
| A rollback that failed left its transaction open | The next call of that server read an invoice that was never committed | The client reads an internal error, and the server ends with its connection |
| The supervisor read the table of processes from the first parenthesis | A program named `a) Z 1 1 1 1` was in no tree, so no limit was for it | The name ends at the last one |

## The review of the slice

Another session reviewed commit `0989e11` with attacks of its own, on PostgreSQL, MariaDB and SQLite. It did not write
the slice, but it is an assistant like the one that did, so its independence is partial. It found six defects, and the
corrections were written against tests that failed first:

| Finding | What it did | What it does now |
| --- | --- | --- |
| The database ends the transaction under a tool, which goes on (high) | What the tool still wrote was committed without its key, so the next call with it had a second effect | Nothing stays without its key: `PdoStore` of `kariricode/idempotency` 1.1.1 |
| A host without `pcntl` stops the supervisor (high in containers) | The server stayed, with its transaction open and its key held | `mcp-supervise` does not start without `pcntl`. `setpriv` covers a supervisor that is killed |
| A right is taken away while the server runs (medium) | The lab found the caller once, so the right stayed until another process started | `Access` takes a function that finds the caller, and the server asks it at each message |
| The database restarts (medium) | The server of the lab answered every call with an error, and never ended | The host says whether the process can serve another message, and on a no the server ends |
| A rollback fails, and so does the log (low) | The server went on, and the next call read what was never committed | The same check, whatever failed before it |
| A long text under a pattern (low) | It was refused as one that does not match, and the schema accepts it | It is matched without the JIT of PCRE. A group that repeats is for 10,000 characters, and the schema says so |

The attacks showed three more things, which are corrected too. A daemon that is started with an empty environment is now
found by the pipe that it holds. A number under a bound of 10^18 is compared as a double, like in the schema. A type whose
definition no JSON can hold stops the registration, and no longer the list.

What held: one key in eight servers at once, 1,200 calls whose server was killed at a random instant, the connection cut
at the commit, and 47,597 results stored and read again.

## Second review of supervision

- Reviewed exact source: `34290d9101a16ad9e61cd44c7bcb24662feb2185` (tree
  `ee97e23e8d0b4e50cb981acc27834c544918fa7c`); PHP 8.4.29, Linux, DevKit 1.12.1.
- In a real child process, open the inherited control pipe `php://fd/3`, write a begin pulse
  (`1`), write 4,096 identical bytes to stdout, write an end pulse (`0`), then exit.
  Run the original `Supervisor` with a 128-byte writing limit, a 1,000 ms call limit,
  134,217,728 bytes of memory and zero children. All eight runs reported Finished;
  eight 64-byte positive controls finished normally. An exact-source rerun of the
  negative control caught the race in seven of eight runs; the eighth reported Writing.
- An experimental accounting patch caught oversized writes, but valid consecutive epochs
  of 96 + 96 bytes were refused in 32/32 runs. The invalid 160 + 32 pair was refused in
  32/32 runs, and 64 + 64 passed 32/32. The first two sequences have indistinguishable
  observations with the original one-way pulse. The patch was not admitted.
- A separate acknowledged-boundary research prototype passed 270/270 real process-pipe
  controls, including three blocked downstream socket trials. A separate real forked-writer
  witness reproduced a post-drain, pre-acknowledgement write in 16/16 trials.
- The maintainer accepted the ADR-006 refinement on 2026-12-25. The production correction is implemented in the candidate below; final admission and independent review remain pending. The
  prior passing tests do not override this failure; C6 remains FAIL.

### Candidate correction

The private control uses the fixed-width version-1 records
`1H0000000000`, `1B0000000001`, `1E0000000001` and the corresponding
lowercase acknowledgements. The epoch counter cannot wrap. End acknowledgement
requires actual nonblocking exhaustion of both output streams, delivery of
buffered bytes and a process-tree/descriptor inspection. The resource check and
writer inspection share the same freshly collected process snapshot; the
monotonic deadline and output limit are checked again after draining.

The host still treats public protocol bytes as opaque. It refuses malformed or
legacy controls, active EOF, an unbounded client stall and a tracked surviving
writer. The regression cases in `EpochTest`, `EpochBoundaryTest`,
`ControlPipeTest` and `SupervisorTest` exercise these conditions. They also
exercise a quiet idle connection and a genuinely isolated child. The public
MCP protocol and ADR-005 durable replay semantics remain unchanged.

The previous failure and the candidate's local tests do not constitute
independent acceptance. C6/R09 stays FAIL until the complete candidate evidence
and review are admitted.

## Idle delivery correction (additional adversarial review)

A separately framed, acknowledged idle peer wrote four bytes to a blocked downstream
socket and remained alive for 1.2 seconds. On source `14fe02e` a supervisor with a
300 ms call limit reported Time only after 1,513 ms (the peer exited before the host
started its final-drain deadline). The correction begins a bounded delivery period when
idle output becomes pending and clears it only after delivery and deadline checking.
It does not charge a quiet idle interval or reset the writing-limit accounting. The
conformance tests exercise stdout and stderr backpressure as well as successful idle
delivery followed by a quiet interval and another admitted epoch. C6 remains in review.

## Deadline after a transactional claim (additional adversarial review)

At revision `c0a7529`, a SQLite writer held its transaction for 750 ms while a
second MCP caller had a 100 ms invocation limit. The second call returned a
successful result after waiting on the idempotency claim. Independent acquired
and replayed claim controls failed too. ADR-006 says the package starts nothing
after the cooperative deadline, and checking it before the adapter alone did
not enforce this rule.

The adapter checks time before opening a transaction, before claiming, and
after the database returns the claim. A late acquired claim is rolled back;
existing stored results are not materialized after the deadline. The internal
abort uses the official DeadlineExceeded exception family and is converted to
a normal late result only after rollback. A rollback failure propagates instead
of masquerading as a refusal. A timely repetition can use the same key; it runs
the effect once if the earlier late claim was rolled back. These are runtime
development controls, not independent C6/R09 admission.

## What changed from the entry gate

| The gate said | The slice has | Why |
| --- | --- | --- |
| The log goes to the `Logger` of Contract | PSR-3, so the manifest has a fourth package, `psr/log` | No component implements the interface of Contract. `kariricode/logging` implements PSR-3, and 14 others use it |
| One registered tool | Two classes, one that reads and one that changes | A tool that does not say whether it has an effect cannot be written |
| A port for one effect under one key, with its adapter | The same. A use case that keeps its own key can implement it too | The use case of the lab serves HTTP as well, and already had the key in its transaction |
| `ContextStorage` holds the identity | A function of the host finds it at each message | Over stdio nobody clears a context between two messages, so an identity in it keeps the rights that it had when the process started |
| The supervisor comes with the lab | It is in the package, as `mcp-supervise` | Without one, the package cannot show C6 by itself, and an application would have to write it |

## What it does not show

1. **An assistant that adds a book.** In the lab the official client settles the revision, checks each result against the
   published schema and sends the key that the application gives it. The extension is of KaririCode, so an assistant does
   not declare it by itself, and with one only the tools that read can be called.
2. **An effect outside the database.** It cannot be in the transaction. Its key has to be committed first, and the
   application has to reconcile it. No tool of this slice does that.
3. **Closure of the second review.** The candidate implements the acknowledged boundary; C6 remains FAIL until the correction is admitted.
4. **An attack from a tool.** The supervisor and the streams stop accidents. A tool is code of the application.
5. **Two callers in one process.** The rate is of the subject of the identity. Before HTTP it has to be of its tenant too.

## How to repeat it

```bash
composer install && kcode init
composer check && composer security
proof/m0/run.sh && proof/m0/.venv/bin/python proof/m0/sabotage.py
proof/m1/run.sh && python3 proof/m1/sabotage.py
```
