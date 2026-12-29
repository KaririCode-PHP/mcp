#!/usr/bin/env bash
# The configuration that the KaririCode Specification asks for, except for the ARFA and the ASVS level,
# which nobody declared yet. spec:check has to fail on these two and on nothing else, so this script fails
# when anything else is wrong, and also once the levels are declared: spec:check takes its place then.
set -euo pipefail
cd "$(dirname "${BASH_SOURCE[0]}")/.."

if report=$(kcode --no-docker spec:check --json); then
    echo 'The levels are declared. Run this in the place of the script: kcode --no-docker spec:check' >&2
    exit 1
fi

jq --raw-output '.checks[] | "\(.status) \(.check): \(.message)"' <<< "$report"
jq --exit-status '[.checks[] | select(.status != "passed") | .check] == ["extra.kariricode.arfa.level", "extra.kariricode.asvs.level"]' <<< "$report" > /dev/null
