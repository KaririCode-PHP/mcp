# Admission plan

Normative baseline: Specification 4.9.0 (§§8, 17, 19, 24, 29–32), ARFA 1.3,
OWASP ASVS 5.0. The archived draft's 4.8.1 label was corrected against the
pinned Specification revision. This is a plan, not a release quality record.

| Gate | Required runtime outcome | Current scope |
| --- | --- | --- |
| Documentation | Complete spec, coherent contracts, valid examples and links | Draft artifacts can be checked |
| Quality | PHPUnit, coverage floors, PHPStan max, Psalm 1, PER-CS 3.0, complexity, conformance | NOT_RUN — no runtime PHP package yet |
| Mutation | Domain MSI and covered MSI at least 80% | NOT_RUN — no runtime domain |
| Performance | Algorithmic audit; measured lanes when required, reproducible benchmark | NOT_RUN — no runtime or performance claim |
| Security | Official security scan and secret scan; applicable ASVS evidence | Runtime security NOT_RUN; document secret scan separately |
| Architecture | ARFA level reviewer and behavioral evidence, fail-closed admission | NOT_RUN; level not declared |
| Supply chain | Pinned tools/locks; verified PHAR; read-only CI; SHA-pinned actions; dependency audit, SBOM, admitted artifact provenance and signed tag | NOT_RUN; no runtime dependencies or release yet; draft CI pending |

Prior to runtime code, configure the component's Composer manifest, root
tool configurations, committed lockfiles and actual DevKit scripts per §31.
For release, record individual check commands, budgets, measured values and
raw evidence in `docs/quality/QD-V490-COMPLIANCE.md`, including manual G2/G3
review. Use official commands discovered from the pinned DevKit, not invented
aliases. No gate, baseline or threshold may be relaxed to manufacture a pass.
