#!/usr/bin/env python3
"""Check that every requirement has a test, and that every test that passes names evidence that exists.

It does not run the evidence: the suites and the two proofs do, on each change.
"""
import csv
from pathlib import Path
import re

ROOT = Path(__file__).resolve().parent.parent


def main():
    with (ROOT / "tests/traceability.csv").open(encoding="utf-8") as file:
        rows = list(csv.DictReader(file))
    specification = (ROOT / "docs/spec/KC-AI-007.md").read_text(encoding="utf-8")
    assert {row["requirement"] for row in rows} == set(re.findall(r"KC-AI-007-R\d+", specification)), "a requirement has no row"
    assert len(rows) == len({row["test"] for row in rows}), "a test is there twice"
    for row in rows:
        evidence = row["evidence"].split()
        assert row["status"] in {"PASS", "NOT_RUN"}, row
        assert bool(evidence) == (row["status"] == "PASS"), f"{row['test']}: only a test that passes has evidence"
        missing = [path for path in evidence if not (ROOT / path).is_file()]
        assert missing == [], f"{row['test']}: {missing} does not exist"
    passed = sum(row["status"] == "PASS" for row in rows)
    print(f"{len(rows)} requirements: {passed} with evidence, {len(rows) - passed} not run.")


if __name__ == "__main__":
    main()
