#!/usr/bin/env bash
# The configuration that the KaririCode Specification asks for, except for the ARFA and the ASVS level,
# which nobody declared yet. spec:check has to fail on these two and on nothing else, so this script fails
# when anything else is wrong, and also once the levels are declared: spec:check takes its place then.
# The one warning is allowed word for word: DevKit 1.15.0 carries the rules of 4.11.0, and the erratum of
# 4.11.1 (E-102) concerns kariricode/contract only.
set -euo pipefail
cd "$(dirname "${BASH_SOURCE[0]}")/.."

if report=$(kcode --no-docker spec:check --json); then
    echo 'The levels are declared. Run this in the place of the script: kcode --no-docker spec:check' >&2
    exit 1
fi

jq --raw-output '.checks[] | "\(.status) \(.check): \(.message)"' <<< "$report"
jq --exit-status '[.checks[] | select(.status != "passed") | "\(.status) \(.check): \(.message)"] == [
    "failed extra.kariricode.arfa.level: not declared; the specification requires it",
    "failed extra.kariricode.asvs.level: not declared; the specification requires it",
    "warning extra.kariricode.spec: verified against the specification 4.11.1; kcode checks against 4.11.0"
]' <<< "$report" > /dev/null
