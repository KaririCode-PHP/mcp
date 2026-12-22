# Admission plan

Normative baseline: Specification 4.9.0 (§§8, 17, 19, 24, 29–32), ARFA 1.3 and OWASP ASVS 5.0. This is a plan and its
state, not a release quality record. Slice M1 is in review, and nothing here admits it.

| Gate | Required outcome | State on 2026-12-22 |
| --- | --- | --- |
| Documentation | Complete specification, coherent contracts, valid examples and links | Runs in CI |
| Quality | PHPUnit, PHPStan max, Psalm 1, PER-CS 3.0, complexity, conformance | Runs in CI, on PHP 8.4 and 8.5 |
| Mutation | MSI and covered MSI of at least 80% | Runs in CI |
| Performance | Algorithmic audit; measured lanes when a claim needs them | The audit runs in CI. There is no measurement and no claim |
| Security | Audit of the dependencies, secret scan and applicable ASVS evidence | The first two run in CI. The [threat model](../../SECURITY.md#threat-model) names a test for each control. No ASVS review |
| Architecture | ARFA level with its reviewer and its evidence | NOT_RUN. No level is declared |
| Supply chain | Pinned tools and locks, verified PHAR, read-only CI, pinned actions, audit, SBOM, provenance and signed tag | All but the last two, which belong to a release |

For a release, record each command, its budget, the measured values and the raw evidence in
`docs/quality/QD-V490-COMPLIANCE.md`, with the manual reviews G2 and G3. No gate, baseline or threshold is relaxed to
make a check pass.
