# QD-V4120-COMPLIANCE: kariricode/mcp

Quality record of version 0.1.0 against KaririCode Specification 4.12.0 (§29.4).
The gates ran on 2026-12-30 on revision [`3b7ad7f86`](https://github.com/KaririCode-PHP/mcp/commit/3b7ad7f86d0cf6a2d89f5fc211f45ef242d087d5),
with PHP 8.4.29, the official KaririCode DevKit 1.15.0 (`kcode.phar`, SHA-256
`27d68088e0d467b7c1f2a3349dab10608198415d88ef086192c7b56169a1bc9a`) and the tools locked in `devkit.lock`.
The next commit adds these results and the day of the release, and changes nothing else.

- **Status: PASS** (G1, G4 and G5)

**Standards:** Specification 4.12.0; ARFA 1.3 level 1; ASVS 5.0 level 2 (`composer.json`, `extra.kariricode`).

G6, the security gate of §24, is decided from the receipt of the exact commit of the release (§24.7), so its
result cannot be in this file: the GitHub release publishes the receipt and the SHA-256 of its `SHA256SUMS`.

## Gates (§29.1)

| Check | Command | Budget | Measured | Result |
|---|---|---|---|---|
| Static analysis | `composer phpstan` | level max, no error, no baseline | no error | pass |
| Code style | `composer cs-check` | no file to fix (`@PER-CS3x0`) | 0 of 167 files | pass |
| Complexity | `composer complexity` | budgets of §13, cognitive complexity included | 351 methods within the budgets, 0 accepted | pass |
| Algorithmic cost | `composer perf-audit` | no finding outside the baseline (§13.3) | 78 files, 0 findings, 0 accepted | pass |
| Instruction counts | `composer perf-cachegrind` | each lane within 1% of its baseline (§13.4) | decode-1k: 32,056,744 opcache (-0.00%), 23,952,296 jit (-0.00%); decode-16k: 32,067,684 opcache (+0.00%), 23,845,701 jit (-0.01%); decode-64k: 32,063,867 opcache (+0.00%), 23,831,604 jit (-0.00%); call-1k: 172,714,194 opcache (+0.47%), 134,007,425 jit (+0.45%); call-16k: 171,202,652 opcache (+0.03%), 131,442,124 jit (+0.16%); call-64k: 171,239,284 opcache (+0.01%), 131,252,110 jit (+0.02%) instructions per steady pass | pass |
| Unit tests | `composer test` | every suite passes; no failure, warning, deprecation or risky test | 732 tests, 7,313 assertions | pass |
| Coverage | `kcode test --coverage` | §19.5: 90% of the domain, 80% overall | lines: 96.92% (1,166 of 1,203), domain 96.31% (965 of 1,002) | pass |
| Mutation | `composer mutation` | MSI and covered-code MSI at least 80% (§19.4) | covered-code MSI 84%, 2,010 mutants, 314 not detected | pass |
| Conformance | `composer test-conformance` | the rules of §29.2 pass | 134 tests, 3,153 assertions, part of the suite above | pass |
| Type coverage | `composer psalm` | error level 1, no error, no baseline | no error | pass |
| Security | `composer security` | no advisory, no secret, the fail-closed suite passes (§24) | no advisory in the project and toolchain locks, 0 secrets, 343 fail-closed tests | pass |
| Specification | `kcode spec:check` | nothing failed | 7 checks passed, 1 warning | pass |
| Examples (§17.3) | `kcode docs:examples:run` | every example that is not illustrative runs | 44 run, 3 illustrative | pass |

The one warning of `kcode spec:check` says that DevKit 1.15.0 checks against Specification 4.11.0. Neither 4.11.1 nor
4.12.0 changed a check of that command.

## Reproduction

[CI run 52822319641](https://github.com/KaririCode-PHP/mcp/actions/runs/52822319641) ran every check above, the coverage with PCOV and the instruction counts included.

## Not automated

An independent reviewer decided these gates on 2026-12-30, on revision
`3b7ad7f86d0cf6a2d89f5fc211f45ef242d087d5`. The reviewer is an AI agent (Claude) that wrote
none of the changes, apart from the wording of the corrections it asked for. Another such agent had
reviewed the library in depth before.

| Gate | Decision | What it rests on |
|---|---|---|
| G2, the content: C1–C5 of §17.1, the README rules of §17.2, and whether each document serves its kind (§17.6) | Accepted | Every document was read as a newcomer reads it. The three complete README examples and the server command were run in an offline Composer installation of the package, and docs:lint, docs:verify and docs:examples:run pass: 44 examples run, none fails, 3 are illustrative. The limits, the memory that a message can take, the error table, the exit statuses, the log records and the supply chain statements agree with the code. All 141 relative links lead to a file. |
| G3: a manual review for P0 issues | Accepted, no P0 | No P0 and no P1. All of src and bin was read, and 29 probes attacked the library in containers without network. An effect never ran twice or stayed without its key, no lost right was used, nothing that a tool prints reached the messages, and each limit of the supervisor ended the server with all that it had started. An input that ends, breaks or cannot be read ends the server and the supervisor, and a signal or a slow client does not. |
| G4: the declared levels have evidence | Accepted | composer.json, README, SECURITY.md, KC-AI-007 and the quality record all say ARFA 1.3 level 1 and ASVS 5.0 level 2. All 79 tests that SECURITY.md names exist. For the five groups of rows that claim most (V2.3.3/V2.3.4, V8.3.2/V15.4.2, V2.4.1/V15.1.3/V15.2.2, V1.5.3/V2.2.1/V15.3.3/V15.3.5, V16.2.1/V16.3.2/V16.3.3) 37 controls were broken one at a time, and a test that the map names failed for each of them. |

The same reviewer had asked for corrections on revision `51d647d12`: six findings, none of them P0 or P1. This revision has
them all, and the reviewer found no new one. Most of them are texts. Two change what the programs do: an input that cannot
be read ends the server and the supervisor, where the supervisor could run on for ever, and a message of `mcp-supervise`
that nobody reads puts nothing into the stream of the messages.

Seen and not counted as a defect: a tool that leaves an output buffer open makes the server end with exit status 255
instead of 0 after its input ended. The review ran on PHP 8.4 with SQLite. It did not cover the other databases, PHP 8.5,
the comparisons in `proof/` and the TypeScript example, and took the full suites, the coverage, the mutation score and the
instruction counts from the CI run above, which runs PostgreSQL, MySQL, MariaDB, PHP 8.5 and `proof/` as well.
