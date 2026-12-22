#!/usr/bin/env bash
# The differential test of the schemas (criterion C2 of slice M1), on a pinned validator.
#
#     proof/m1/run.sh                  with the php of the PATH
#     PHP=php8.5 proof/m1/run.sh       with another one
#
# It makes types of tools at random and values for each, and compares what the package
# reads with what the validator accepts. The seed is on the first line of each run.
set -euo pipefail
cd "$(dirname "${BASH_SOURCE[0]}")"

php=${PHP:-php}
npm ci --ignore-scripts --no-audit --no-fund --silent

for seed in 1 2 3 "$RANDOM"; do
    "$php" values.php 200 200 "$seed" | node judge.mjs
done
