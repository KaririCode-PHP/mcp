# The schemas of the tools against an independent validator

[ADR-004](../../docs/adr/ADR-004-closed-tool-schemas.md) says that the schemas that a tool publishes and the validation
that runs accept exactly the same values. This comparison shows it, with a validator that shares no code with the
package: [Ajv](https://ajv.js.org), for JSON Schema 2020-12.

## Run it

```bash
proof/m1/run.sh                 # with the php of the PATH
PHP=php8.5 proof/m1/run.sh      # with another one
python3 proof/m1/sabotage.py    # after run.sh: 19 defects that the comparison has to notice
```

It needs PHP 8.4, the packages of the root `composer.lock` and Node 22.

## What it does

`values.php` declares 200 classes at random for each seed, with every type and rule that a tool can use, nested up to
the size of a real one. For each it makes 200 values: most fit, and the rest are off by one, of another type, with a
name that is missing or that nobody declared. `TypedObject` reads each value, and writes back the ones that it took.
`judge.mjs` asks the validator about both. One disagreement fails the run, and so does a run that saw almost only one of
the two verdicts.

Each pattern is also compared over texts of 10,000 characters, one more and 45,000. PCRE keeps something for each
repetition of a group, so a schema with such a pattern says that its text has at most 10,000. There the JIT of PCRE is
already out of stack, and the text is matched without it.

A line that the strict reader refuses, such as one with a repeated name, never gets to a schema, so it is not compared.

## Result

On 2026-12-29, with PHP 8.4.21 and Ajv 8.20.0, the four runs had 848 classes and 219,118 values. The validator took
131,724 of them and refused 87,394, and the package agreed about each one. All 19 defects were noticed. CI repeats it on
each change, with PHP 8.4 and 8.5, and with new random classes in one of the four runs.

## What it found

Three errors of earlier versions, which are easy to make again:

- An enum of integers took `1e300`. PHP casts it to `0`, which was one of the values.
- A long text under a pattern was refused, and the schema accepts it.
- A number under a bound of 10^18 was compared as an integer. Every other reader compares it as a double.
