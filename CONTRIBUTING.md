# Contributing to kariricode/mcp

Questions, ideas and corrections are welcome. For a vulnerability, write to the address in [SECURITY.md](SECURITY.md)
and open no public issue.

## Setup

```bash
composer install     # the packages of composer.lock
kcode init           # the tools pinned in devkit.php, into .kcode/
```

[KaririCode Devkit](https://github.com/KaririCode-PHP/devkit) (`kcode`) installs the tools and runs them with the
configuration of this repository. Install the release that [`.github/workflows/ci.yml`](.github/workflows/ci.yml) pins
by version and SHA-256. You need Linux with the extensions `posix`, `pcntl` and `pdo_sqlite`, PCOV or Xdebug for the
mutants and the coverage, and Docker for the counts of instructions.

The tests with two servers use SQLite, and PostgreSQL and MySQL or MariaDB when you name them. Each test makes a schema
of its own there and drops it at the end. Never name a server that anybody else uses.

```bash
docker run --detach --rm --name mcp-postgres --publish 127.0.0.1:15432:5432 \
    --env POSTGRES_HOST_AUTH_METHOD=trust --env POSTGRES_DB=mcp postgres:17-alpine
docker run --detach --rm --name mcp-mysql --publish 127.0.0.1:13306:3306 \
    --env MYSQL_ALLOW_EMPTY_PASSWORD=yes --env MYSQL_DATABASE=mcp mysql:8.4
export MCP_PGSQL='pgsql:host=127.0.0.1;port=15432;dbname=mcp' MCP_PGSQL_USER=postgres
export MCP_MYSQL='mysql:host=127.0.0.1;port=13306;dbname=mcp' MCP_MYSQL_USER=root
```

Without these variables the tests are skipped. In CI a skipped one is a failure.

## Gates (KaririCode Specification 4.11.1 §29.1)

| Command | Passes when |
| --- | --- |
| `composer cs-check` | no file has to be fixed (PER Coding Style, `@PER-CS3x0`) |
| `composer phpstan` | level max on `src`, `bin`, `tests` and `tools`, no error, cognitive complexity up to 15 in a method |
| `composer psalm` | level 1 on `src`, no error |
| `composer complexity` | cyclomatic complexity up to 10, nesting up to 3, parameters up to 4 |
| `composer perf-audit` | no finding of the KC-PERF rules |
| `composer test` | every suite is green. Risky tests, warnings, notices and deprecations fail |
| `composer mutation` | at least 80% of the mutants are found |
| `composer docs-check` | the documents pass the linter, their links work and their examples run |
| `composer check` | all of the above, in the order of CI |
| `composer security` | valid manifest, no advisory in both locks, no secret in the tree, the refusals are green |
| `composer coverage` | at least 90% of the statements of the domain and 80% of all are covered |
| `composer spec-check` | the package fits the specification, except for the levels of ARFA and ASVS, which are not declared yet |
| `composer perf-cachegrind` | reading a message and a call need at most 1% more instructions than in `tools/quality/devkit-instructions.json` |

No gate has a list of accepted errors, and none gets one.

A mutant of `ProcessTree` can take every process of your user for a part of the server, and end it. So a test that makes a
`Supervisor`, starts `mcp-supervise` or calls `kill()` uses the trait `EndsProcesses`, which skips it under Infection.
`composer mutation` begins with `UnderInfectionTest`, which finds a test without it. A mutant that only such a test could find
counts as not found.

Two comparisons are outside of the package, each with locks of its own. CI runs both, and puts defects into the code to
see that they are noticed:

- [`proof/m0/run.sh`](proof/m0/README.md): the codec against the official schema, the official conformance framework and
  the client of the official PHP SDK. Run it when you change `src/Core/Codec` or `src/Core/Wire.php`.
- [`proof/m1/run.sh`](proof/m1/README.md): the schemas of the tools against an independent validator. Run it when you
  change `src/Core/Shape.php` or `src/Integration/OpenApi`.

## Rules

- Begin with [KC-AI-007](docs/spec/KC-AI-007.md). A change of what the library promises changes the specification, its
  table `tests/traceability.csv` and the tests together. `TraceabilityTest` compares them.
- `src` knows no SQL, no PDO and no framework. An optional package is used only by its adapter in `src/Integration`.
  `StructureTest` checks it.
- Nothing that a client sends says who the caller is. The person and the tenant come from the identity that the
  application finds, for every message.
- What can happen in a correct program is a value: `CallOutcome` has a case for it. An exception means a wrong setup or
  a failure.
- Each failure has one final class, one code, fixed sentences in named constructors, and typed data. No message has a
  value of the client or a text of a driver. `ExceptionShapeTest` checks the form.
- A value object does not write or read itself. `CodingRulesTest` checks it.
- A new public type has a tier and a documentation with an example that runs. `ApiSurfaceTest` checks the tiers
  ([ADR-007](docs/adr/ADR-007-public-types.md)).
- A correction comes with a test that fails without it. A test of a refusal is in the group `fail-closed`, and a control
  in SECURITY.md names its tests.
- At most four parameters in a method, and names for the arguments from three on. A reference is not given by its name
  to a function of PHP without a leading `\`: PHP before 8.4.29 loses it under its JIT.
- A change that costs more instructions needs a reason. `composer perf-cachegrind -- --update-baseline` writes the new
  counts, and the commit says why they changed.
- Everything in this repository is in English. Commits follow
  [Conventional Commits](https://www.conventionalcommits.org/). A change that a user notices has a line in the
  changelog.

## Codes

`kariricode/exception` keeps 5600 to 5699 with the prefix `MCP` for this library. [The README](README.md#errors) has the
table. A new failure takes the next free number of its group: 5600 for definitions, 5620 for values, 5640 for the
streams, 5660 for keys and 5680 for the supervision.

## Decisions

Decisions are in `docs/adr/` (context, decision, consequences, alternatives, references). An accepted record is not
edited. A later one replaces or refines it.
