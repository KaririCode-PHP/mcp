#!/usr/bin/env python3
"""Asks PyPI for the known vulnerabilities of every version that requirements.txt pins.

Composer and npm audit their own locks, and pip does not. This reads the same source
as pip-audit, without the packages that pip-audit would bring. It fails when a version
has a vulnerability or was withdrawn, and also when PyPI does not answer.
"""
import json
import re
import sys
import urllib.request
from pathlib import Path


def main():
    pinned = re.findall(r"^([A-Za-z0-9._-]+)==(\S+)", (Path(__file__).resolve().parent / "requirements.txt").read_text(encoding="utf-8"), re.MULTILINE)
    problems = []
    for name, version in pinned:
        with urllib.request.urlopen(f"https://pypi.org/pypi/{name}/{version}/json", timeout=30) as response:
            release = json.load(response)
        problems += [f"{name} {version}: {found['id']}, fixed in {', '.join(found['fixed_in']) or 'no version'}" for found in release["vulnerabilities"] if not found.get("withdrawn")]
        problems += [f"{name} {version} was withdrawn"] if release["info"]["yanked"] else []
    print("\n".join(problems) or f"PyPI knows no vulnerability of the {len(pinned)} pinned packages.")
    return 1 if problems or not pinned else 0


if __name__ == "__main__":
    sys.exit(main())
