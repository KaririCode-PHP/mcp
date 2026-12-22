#!/usr/bin/env python3
"""Runs the official conformance framework against the stdio server, through bridge.py.

    python3 conformance.py --framework <folder with node_modules> [--php php8.5] [--results <folder>]

It runs the scenarios of what the server offers: tools, and the rules of every
request. The other scenarios of the revision test resources, prompts, completion,
input requests and the HTTP transport, which this server does not have.
"""
import argparse
import json
import subprocess
import sys
import tempfile
from collections import Counter
from pathlib import Path

from bridge import Bridge

REVISION = "2026-07-28"
REQUIRED = [
    "server-stateless", "tools-list", "tools-call-simple-text", "tools-call-image", "tools-call-audio",
    "tools-call-embedded-resource", "tools-call-mixed-content", "tools-call-error", "tools-call-with-progress",
]
# The framework runs this one without scoring it, because its own example server does not pass it yet.
PENDING = ["json-schema-2020-12"]


def run(cli, url, scenario, folder):
    """The checks of one scenario, as the framework wrote them."""
    process = subprocess.run(
        ["node", str(cli), "server", "--url", url, "--scenario", scenario, "--spec-version", REVISION, "-o", str(folder)],
        capture_output=True, text=True, timeout=180, check=False,
    )
    files = list(Path(folder).rglob("checks.json"))
    if len(files) != 1:
        raise RuntimeError(f"{scenario}: {len(files)} result files, exit {process.returncode}: {process.stderr[-500:]}")
    return json.loads(files[0].read_text(encoding="utf-8")), process.returncode


def main():
    parser = argparse.ArgumentParser(description=__doc__.splitlines()[0])
    parser.add_argument("--framework", required=True)
    parser.add_argument("--php", default="php")
    parser.add_argument("--results")
    options = parser.parse_args()
    cli = Path(options.framework) / "node_modules/@modelcontextprotocol/conformance/dist/index.js"
    root = Path(options.results or tempfile.mkdtemp(prefix="m0-"))
    good = True
    for each, name in ((False, "one process for all requests"), (True, "one process per request")):
        total = Counter()
        with Bridge(options.php, each) as bridge:
            print(name)
            for scenario in REQUIRED + PENDING:
                checks, code = run(cli, bridge.url, scenario, root / ("each" if each else "one") / scenario)
                count = Counter(check["status"] for check in checks)
                total += count
                bad = [check for check in checks if check["status"] in ("FAILURE", "WARNING")]
                good = good and not bad and code == 0 and count["SUCCESS"] > 0
                print(f"  {'ok  ' if not bad and code == 0 else 'FAIL'} {scenario}: {dict(count)}")
                for check in bad:
                    print(f"       {check['status']} {check['id']}: {check.get('errorMessage')}")
        print(f"  {dict(total)}")
    print(f"results in {root}")
    return 0 if good else 1


if __name__ == "__main__":
    sys.exit(main())
