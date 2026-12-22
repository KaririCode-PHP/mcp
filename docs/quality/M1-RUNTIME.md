# Record of slice M1: the stdio server

- Date: 2026-12-22
- Status: `IN REVIEW`. The slice is not concluded: that is for the maintainer to say, after reading this evidence
- Requirements: KC-AI-007-R02 to R10 and R12, under the [entry gate](M1-ENTRY-GATE.md)
- Evidence: the suites of the package, [`proof/m0`](../../proof/m0/README.md), [`proof/m1`](../../proof/m1/README.md) and
  the [books lab](https://github.com/KaririCode-PHP/examples/tree/main/labs/books-http-mcp), with the client of the
  official TypeScript SDK. CI repeats all of them on each change

No ARFA or ASVS level is declared, there is no release and no tag.

## The nine criteria

| Criterion | Evidence | Result |
| --- | --- | --- |
| C1. Undeclared names are refused, at every depth | `FailClosedTest`, `TypedObjectTest`, `ShapeTest`. For results, a property that a subclass adds | Pass |
| C2. Published schemas and executed validation accept the same values | `proof/m1`: 800 random types and some 220,000 values against Ajv 8.20.0, a quarter of them new in each run. 16 defects, all noticed | Pass, no disagreement |
| C3. A used key never runs its effect again | `ToolCallTest`: two days and ten years later, with the result erased | Pass |
| C4. An `unknown` operation runs nothing until it is reconciled | `ToolCallTest`: before and after its lock ends, 400 days later, and after `recover()` | Pass |
| C5. A death after the commit returns the stored result | `RestartTest` and the lab: a process that sends itself SIGKILL between the commit and the answer, and another one that hangs there until the supervisor ends it | Pass |
| C6. The host ends a server that passes a limit | `SupervisorTest`: one test for each limit against a server that passes it, and none of its processes left | Pass |
| C7. `tools/list` shows only what the caller may call | `ToolCallTest`, with a right that is taken away in between | Pass |
| C8. Authority is decided at each call and each replay | `ToolCallTest`: taken away before the call, before its repetition, and between the list and the input | Pass |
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

## What changed from the entry gate

| The gate said | The slice has | Why |
| --- | --- | --- |
| The log goes to the `Logger` of Contract | PSR-3, so the manifest has a fourth package, `psr/log` | No component implements the interface of Contract. `kariricode/logging` implements PSR-3, and 14 others use it |
| One registered tool | Two classes, one that reads and one that changes | A tool that does not say whether it has an effect cannot be written |
| A port for one effect under one key, with its adapter | The same. A use case that keeps its own key can implement it too | The use case of the lab serves HTTP as well, and already had the key in its transaction |
| The supervisor comes with the lab | It is in the package, as `mcp-supervise` | Without one, the package cannot show C6 by itself, and an application would have to write it |

## What it does not show

1. **An assistant that adds a book.** In the lab the official client settles the revision, checks each result against the
   published schema and sends the key that the application gives it. The extension is of KaririCode, so an assistant does
   not declare it by itself, and with one only the tools that read can be called.
2. **An effect outside the database.** It cannot be in the transaction. Its key has to be committed first, and the
   application has to reconcile it. No tool of this slice does that.
3. **An independent review.** The one who wrote the slice wrote its tests.
4. **An attack from a tool.** The supervisor and the streams stop accidents. A tool is code of the application.
5. **Two callers in one process.** The rate is of the subject of the identity. Before HTTP it has to be of its tenant too.

## How to repeat it

```bash
composer install && kcode init
composer check && composer security
proof/m0/run.sh && proof/m0/.venv/bin/python proof/m0/sabotage.py
proof/m1/run.sh && python3 proof/m1/sabotage.py
```
