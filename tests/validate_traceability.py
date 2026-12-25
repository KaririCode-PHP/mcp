#!/usr/bin/env python3
"""Check the integrity of the requirement-to-evidence inventory.

PASS and FAIL both require an existing evidence reference. NOT_RUN is not PASS.
This is an inventory check, not an admission verdict or execution of the evidence.
The suites and the two proofs run on each change.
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
        assert row["status"] in {"PASS", "FAIL", "NOT_RUN"}, row
        assert bool(evidence) == (row["status"] in {"PASS", "FAIL"}), (
            f"{row['test']}: a recorded PASS or FAIL requires evidence"
        )
        missing = [path for path in evidence if not (ROOT / path).is_file()]
        assert missing == [], f"{row['test']}: {missing} does not exist"
    passed = sum(row["status"] == "PASS" for row in rows)
    failed = sum(row["status"] == "FAIL" for row in rows)
    print(f"{len(rows)} requirements: {passed} PASS, {failed} FAIL, {len(rows) - passed - failed} NOT_RUN.")
    if failed:
        print("Inventory is consistent; failed requirements are not admitted.")


if __name__ == "__main__":
    main()
