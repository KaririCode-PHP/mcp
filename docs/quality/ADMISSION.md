# Admission plan

Current normative target: [Specification 4.10.0](https://github.com/KaririCode-PHP/specification/tree/2e04f0f1a913da6c5cb54253953eaa80fae3eb3e) (§§8, 17, 19, 24, 29–32), ARFA 1.3 and OWASP ASVS 5.0. The component declaration remains 4.9.0 until its evidence is approved. This is a plan and its
state, not a release quality record. Slice M1 is in review, and nothing here admits it.

| Gate | Required outcome | State on 2026-12-22 |
| --- | --- | --- |
| Documentation | Complete specification, coherent contracts, valid examples and links | Runs in CI |
| Quality | PHPUnit, PHPStan max, Psalm 1, PER-CS 3.0, complexity, conformance | Runs in CI, on PHP 8.4 and 8.5 |
| Mutation | MSI and covered MSI of at least 80% | Runs in CI |
| Performance | Algorithmic audit; measured lanes when a claim needs them | The audit runs in CI. There is no measurement and no claim |
| Security | Audit of the dependencies, secret scan and applicable ASVS evidence | The first two run in CI. The [threat model](../../SECURITY.md#threat-model) names a test for each control. No ASVS review |
| Architecture | ARFA level with its reviewer and its evidence | NOT_RUN. No level is declared |
| Supply chain | Pinned tools and locks, verified PHAR, read-only CI, pinned actions, audit, SBOM, provenance and signed tag | Development tool provenance and existing gates; signed release admission NOT_RUN |

## Development CI provenance

Both DevKit-using development jobs verify the admitted DevKit 1.13.0 PHAR
before executing it: the versioned signed tag object, exact source commit,
PHAR and bundle digests, and the build attestation restricted to the official
DevKit main-branch CI workflow and GitHub-hosted runners. They use a GitHub
CLI 2.108.0 Linux amd64 archive pinned to the SHA-256 published in the official
release asset metadata, not an ambient verifier. The archive digest is the
reviewed bootstrap trust input, not a separate affirmation of CLI artifact
attestation. The [official DevKit release documentation](https://github.com/KaririCode-PHP/devkit/blob/bc3bd674e5ec4aa685ead489cbe4174bf8d12015/docs/RELEASES.md)
explains the consumer verification process. Existing package and proof locks
and gates remain unchanged.

This change verifies engineering-tool provenance only. It does not establish
component admission, declare ARFA or ASVS levels, supply an independent G6
owner policy, or advance the component declaration. DevKit 1.13.0 embeds the
4.10.0 manifest at `2e04f0f`; the version warning identifies the intentionally
unadvanced 4.9.0 declaration. The E-097 documentation-portal profile is not
a PHP component exemption; E-098 permits explicit owner selection of a separately
admitted OpenGrep backend, not an automatic fallback. Existing mandatory
security controls and thresholds remain in force.

For a release, record each command, its budget, the measured values and the raw evidence in
`docs/quality/QD-V490-COMPLIANCE.md`, with the manual reviews G2 and G3. No gate, baseline or threshold is relaxed to
make a check pass.

## Serializer dependency refresh — 2026-12-27

The signed [Serializer 4.0.0 release](https://github.com/KaririCode-PHP/serializer/releases/tag/v4.0.0)
replaces 3.3.0 in the lock. Its exact source is
`79e23991f282210ec2df4ce9e0bc408f0bdffc75`; all other locked packages are
unchanged. This component uses `StrictJsonReader`, `CanonicalJson` and
`JsonObject`, including the previously established read/write exception
families. It does not construct the removed legacy exception constructors
or consume the changed Serializer engine result snapshot contract.

Local PHP 8.4.29 with admitted DevKit 1.14.1 passed style, PHPStan, Psalm
and all 471 tests (2,676 assertions); the §13 complexity audit found 320
methods and zero breaches, algorithmic audit found zero findings. The
Composer partial update reported no advisories. Historical M0/M1 evidence
remains tied to the original version, not relabelled as evidence for this
lock. CI and full applicable admission remain separate requirements.

## Serializer 4.0.1 dependency refresh

Composer 2.11.4 resolved and installed signed Serializer v4.0.1 at source
`ea9933f7cb4df7059df6058733715f198a2798ad` without changing other package
versions. At the PR #12 working tree based on `e9f5796`, PHP 8.4.29 and
admitted DevKit 1.14.2 passed 471 tests / 2,676 assertions, PHPStan maximum,
Psalm level 1, style, 320 methods within complexity budgets, performance
audit (75 files, no findings), documentation (one executable, three
illustrative examples) and secret scan. No protocol or runtime source was
changed. The dependency refresh is development evidence, not admission.
Fresh hosted CI and exact-candidate gates remain required. The published
Serializer still requires Exception 2.x pending its compatibility candidate.

## Exception 3.x and Serializer 5.0 dependency migration — 2026-12-29

The successor of development revision `c48a6db8e8b7b98be3fa01e24a8bded7f7a2058f`
resolves the published packages through Composer, without path repositories,
branch aliases or Exception 2.x compatibility:

| Package | Locked version |
| --- | --- |
| Contract | 2.17.2 (unchanged) |
| Exception | 3.0.1 |
| Serializer | 5.0.0 |
| Authorization (optional adapter tests) | 5.3.0 |
| Idempotency (optional adapter tests) | 1.2.0 |
| OpenAPI (optional adapter tests) | 3.2.0 |
| Router (transitive development dependency) | 6.1.0 |

The official DevKit 1.15.0 PHAR (SHA-256
`27d68088e0d467b7c1f2a3349dab10608198415d88ef086192c7b56169a1bc9a`)
and PHP 8.4.29 validated the locked successor: 471 tests / 2,676 assertions,
122 fail-closed tests / 1,471 assertions, maximum PHPStan, Psalm level 1,
style, 320 methods within the complexity budgets (zero accepted breaches),
and algorithmic audit (75 files, zero findings). Documentation validation,
one executable example (three illustrative examples), dependency audits
(project and toolchain), secret scan and SBOM generation (122 components,
238 edges, zero unresolved requirements) passed. The three soft
public-method-count warnings remain visible.

The traceability inventory remains 10 PASS, 1 FAIL and 1 NOT_RUN.
The two undeclared conformity levels and the historical Specification
4.9.0 declaration remain explicit in `spec:check`; this migration does
not advance them. Hosted CI, including mutation and interoperability
proofs, is separate evidence. Full admission and production release
remain open; no prior source-bound security receipt is transferred.

The separately locked M0 codec proof is also upgraded to Exception 3.0.1
and Serializer 5.0.0. Its SDK peer remains independently locked and the
protocol schema, proof inputs and comparison criteria remain unchanged.
The original M0 record still refers to its historical proof lock; new
proof results must be recorded separately.

The dependency successor `bdd74742cff7fa83f6847879fd3452b8c484f623`
also completed the full local mutation campaign and the independently
locked M0 proof. The mutation campaign produced 1,822 mutants: 1,576
were killed by tests, 194 escaped, one errored and 51 timed out.
Infection reported MSI and covered-code MSI of 89.35%, with 100%
mutation code coverage; direct kills alone account for 86.50% of the
total. The unchanged 80% gates passed. Errors and timeouts are reported
separately rather than represented as direct kills.

On PHP 8.4.29 and Node 24, the M0 proof passed all 371 frame/schema
checks, 51 official conformance checks in each process model (five
skipped per model), and 22 SDK checks with official PHP SDK 0.10.0.
The proof runner reported manifest SHA-256
`79bb4d34aa8ca69e3426b14a64e27abe494ae2adbb280ca7e1cb0cae7c6ca27e`.
The hosted Node 22 and PHP 8.5 lanes remain independent evidence.
This update records results without changing the measured source,
dependencies, proof inputs or thresholds.
