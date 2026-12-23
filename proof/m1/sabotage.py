#!/usr/bin/env python3
"""Puts one defect at a time into a copy of the runtime, and asks the independent validator to notice it.

A comparison that cannot fail compares nothing. Run run.sh first, which installs the validator:

    python3 sabotage.py [--php php8.5]
"""
import argparse
import shutil
import subprocess
import sys
import tempfile
from pathlib import Path

HERE = Path(__file__).resolve().parent
ROOT = HERE.parent.parent
SHAPE = "src/Core/Shape.php"
READER = "src/Integration/OpenApi/TypeReader.php"
# The defect, the file, the right code and the wrong code.
DEFECTS = [
    ("none", SHAPE, "namespace KaririCode\\Mcp\\Core;", "namespace KaririCode\\Mcp\\Core;"),
    ("a name that is not declared is ignored", SHAPE, "self::undeclared($value, $members) ?", "false ?"),
    ("a member that is missing is not noticed", SHAPE, "return $missing === null ? null : \"{$path} has no {$missing}\";", "return null;"),
    ("1.0 is not an integer", SHAPE, "!is_int($value) && !(is_float($value) && floor($value) === $value) => \"{$path} is not an integer\"", "!is_int($value) => \"{$path} is not an integer\""),
    ("a number with a fraction is an integer", SHAPE, "!is_int($value) && !(is_float($value) && floor($value) === $value) => \"{$path} is not an integer\"", "!is_int($value) && !is_float($value) => \"{$path} is not an integer\""),
    ("any large number is a value of an enum", SHAPE, " && abs($value) <= self::MOST ? (int) $value", " ? (int) $value"),
    ("a length counts bytes", SHAPE, "return strlen($value) - (int) preg_match_all('/[\\x80-\\xBF]/', $value);", "return strlen($value);"),
    ("a lower bound is not in the range", SHAPE, "$value < $least =>", "$value <= $least =>"),
    ("a number is compared with more digits than a double has", SHAPE, "value: (float) $value,", "value: $value,"),
    ("an upper bound is not checked", SHAPE, "$most !== null && $value > $most =>", "false =>"),
    ("a pattern forgives a line break at the end", SHAPE, "'~Du'", "'~u'"),
    ("a long text is refused when the stack of the JIT is full", SHAPE, "$found === false && preg_last_error() === PREG_JIT_STACKLIMIT_ERROR", "false"),
    ("the published schema does not say how long a text under a group can be", SHAPE, "'minLength' => $least, 'maxLength' => $most, 'pattern' => $pattern]", "'minLength' => $least, 'maxLength' => $most === self::LONGEST ? null : $most, 'pattern' => $pattern]"),
    ("the items of a list are not checked", SHAPE, "$broken = $item->broken($value, \"{$path}[]\");", "$broken = null;"),
    ("a member of an inner object is not checked", SHAPE, "$known->broken($member, \"{$path}.{$name}\")", "null"),
    ("null fits every member", SHAPE, "        return ($this->rule)($value, $path);", "        return $value === null && $path !== 'arguments' ? null : ($this->rule)($value, $path);"),
    ("the published schema leaves an object open", SHAPE, "['additionalProperties' => false]", "[]"),
    ("the published schema forgets what is required", SHAPE, "'required' => $required === [] ? null : $required,", ""),
    ("the published schema has no upper bound for an integer", SHAPE, "self::schema(['type' => 'integer', 'minimum' => $least, 'maximum' => $most])", "self::schema(['type' => 'integer', 'minimum' => $least])"),
    ("a member is read under its name in PHP", READER, "$attribute->name ?? $property->getName()", "$property->getName()"),
]


def main():
    parser = argparse.ArgumentParser(description=__doc__.splitlines()[0])
    parser.add_argument("--php", default="php")
    options = parser.parse_args()
    missed = []
    for name, file, right, wrong in DEFECTS:
        with tempfile.TemporaryDirectory(prefix="m1-") as folder:
            copy = Path(folder)
            shutil.copytree(ROOT / "src", copy / "src")
            shutil.copytree(ROOT / "vendor", copy / "vendor", symlinks=True)
            shutil.copytree(HERE, copy / "proof/m1", symlinks=True)
            code = (copy / file).read_text(encoding="utf-8")
            if code.count(right) != 1:
                raise SystemExit(f"{file} no longer has the code of this defect: {name}")
            (copy / file).write_text(code.replace(right, wrong), encoding="utf-8")
            values = subprocess.run([options.php, "values.php", "80", "150", "1"], cwd=copy / "proof/m1", capture_output=True, check=False)
            judged = subprocess.run(["node", "judge.mjs"], cwd=copy / "proof/m1", input=values.stdout, capture_output=True, check=False)
        # run.sh fails in both cases: the two sides differ, or a value that passed the check cannot be read.
        differ = b"DISAGREE" in judged.stdout
        broken = values.returncode != 0
        if name == "none":
            if differ or broken or judged.returncode != 0:
                raise SystemExit(f"The comparison fails without a defect: {(judged.stdout + judged.stderr + values.stderr).decode()[:500]}")
            continue
        print(f"{'noticed' if differ else 'noticed, because a value cannot be read' if broken else 'MISSED'}: {name}", flush=True)
        missed += [] if differ or broken else [name]
    print(f"{len(DEFECTS) - 1} defects, {len(missed)} missed.")
    return 1 if missed else 0


if __name__ == "__main__":
    sys.exit(main())
