"""Controls for evidence inventory status validation, not runtime admission."""

import contextlib
import csv
import io
from pathlib import Path
import shutil
import tempfile
import unittest

import validate_traceability as validator


class TraceabilityStatusTest(unittest.TestCase):
    def test_status_and_evidence_controls(self) -> None:
        source = validator.ROOT
        with (source / "tests/traceability.csv").open(encoding="utf-8") as file:
            rows = list(csv.DictReader(file))
        self.addCleanup(setattr, validator, "ROOT", source)

        with tempfile.TemporaryDirectory() as directory:
            root = Path(directory)
            validator.ROOT = root
            (root / "tests").mkdir()
            (root / "docs/spec").mkdir(parents=True)
            shutil.copyfile(source / "docs/spec/KC-AI-007.md", root / "docs/spec/KC-AI-007.md")
            for row in rows:
                for evidence in row["evidence"].split():
                    path = root / evidence
                    path.parent.mkdir(parents=True, exist_ok=True)
                    path.touch()

            cases = (
                ("recorded failure", "KC-AI-007-R09", "FAIL", "existing", True),
                ("failure without evidence", "KC-AI-007-R09", "FAIL", "", False),
                ("failure with missing path", "KC-AI-007-R09", "FAIL", "nonexistent", False),
                ("pass without evidence", "KC-AI-007-R01", "PASS", "", False),
                ("not run with evidence", "KC-AI-007-R01", "NOT_RUN", "existing", False),
                ("unknown status", "KC-AI-007-R09", "APPROVED", "existing", False),
            )
            for label, requirement, status, evidence, valid in cases:
                with self.subTest(label=label):
                    candidate = [dict(row) for row in rows]
                    changed = next(row for row in candidate if row["requirement"] == requirement)
                    changed["status"] = status
                    if evidence == "existing":
                        changed["evidence"] = "docs/spec/KC-AI-007.md"
                    else:
                        changed["evidence"] = evidence
                    with (root / "tests/traceability.csv").open("w", encoding="utf-8") as file:
                        writer = csv.DictWriter(file, fieldnames=list(rows[0]))
                        writer.writeheader()
                        writer.writerows(candidate)
                    with contextlib.redirect_stdout(io.StringIO()) as output:
                        if valid:
                            validator.main()
                            self.assertRegex(output.getvalue(), r"[1-9][0-9]* FAIL")
                            self.assertIn("not admitted", output.getvalue())
                        else:
                            with self.assertRaises(AssertionError):
                                validator.main()


if __name__ == "__main__":
    unittest.main()
