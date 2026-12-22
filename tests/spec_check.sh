#!/usr/bin/env bash
# Criterion C9 of slice M1: the ARFA and ASVS levels stay undeclared until the maintainer approves
# their evidence. spec:check asks for both, so it has to fail on these two points and on no other.
set -euo pipefail
cd "$(dirname "${BASH_SOURCE[0]}")/.."

report=$(kcode --no-docker spec:check 2>&1 | sed 's/\x1b\[[0-9;]*m//g' || true)
echo "$report"
diff <(printf '%s\n' extra.kariricode.arfa.level extra.kariricode.asvs.level) <(grep '^✗' <<< "$report" | sed 's/^✗ \([^:]*\):.*/\1/' | sort)
echo "The two levels are undeclared, and nothing else fails."
