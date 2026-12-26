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
