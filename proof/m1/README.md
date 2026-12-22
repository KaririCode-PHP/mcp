# M1: the differential test of the schemas

[ADR-004](../../docs/adr/ADR-004-closed-tool-schemas.md) says that the schemas that a tool publishes and the validation
that runs accept exactly the same values. This test shows it, with a validator that shares no code with the package:
[Ajv](https://ajv.js.org), for JSON Schema 2020-12. It is criterion C2 of the
[entry gate](../../docs/quality/M1-ENTRY-GATE.md#acceptance-criteria).

## Run it

```bash
proof/m1/run.sh                 # with the php of the PATH
PHP=php8.5 proof/m1/run.sh      # with another one
python3 proof/m1/sabotage.py    # after run.sh: 18 defects that the comparison has to notice
```

It needs PHP 8.4, the packages of the root `composer.lock` and Node 22.

## What it does

`values.php` declares 200 classes at random for each seed, with every type and rule that a tool can use, nested up to the
size of a real one. For each it makes 200 values: most fit, and the rest are off by one, of another type, with a name
that is missing or that nobody declared. `TypedObject` reads each value, and writes back the ones that it took.
`judge.mjs` asks the validator about both. One disagreement fails the run, and so does a run that saw almost only one of
the two verdicts.

Each pattern is also compared over texts of 9,000 and 45,000 characters. The JIT of PCRE has a small stack, and there a
group that repeats does not fit in it. Much longer ones are not compared: PCRE has a limit without its JIT too, some
50,000 repetitions, and `Shape` then refuses the text as one that cannot be checked.

A line that the strict reader refuses, such as one with a repeated name, never gets to a schema, so it is not compared.

## What it found

The first run found that an enum of integers took `1e300`: PHP casts it to `0`, which was one of the values. An
independent review found the long texts: the reading refused what the schema accepts, and no value here had more than 8
characters. Its attacks also had a number under a bound of 10^18, which PHP compared as an integer and every other reader
as a double.
