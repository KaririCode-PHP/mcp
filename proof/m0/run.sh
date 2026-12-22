#!/usr/bin/env bash
# Runs the three checks of the M0 proof, on pinned versions of all that it fetches.
#
#     proof/m0/run.sh                  with the php of the PATH
#     PHP=php8.5 proof/m0/run.sh       with another one
#
# It needs PHP 8.4, Composer, Node 22, Python 3.10, git, and Linux: the checker
# reads the memory of the server from /proc. It writes to folders that git ignores,
# and leaves in results/ what each check said, with the SHA-256 of every file.
set -euo pipefail
cd "$(dirname "${BASH_SOURCE[0]}")"

php=${PHP:-php}
# The tag 2026-07-28 of the specification, and its schema.
commit=5f5440bb26a62e2cf3440b92da5a667efa03b267
sha256=ef70b61f99b6d2e5e3b46863822eab08dff6a45bedc7a08914e0e5b133f40203

for folder in . sdk; do
    "$php" "$(command -v composer)" install --working-dir="$folder" --quiet --no-interaction --no-plugins --no-scripts
done
npm ci --ignore-scripts --no-audit --no-fund --silent
python3 -m venv .venv
.venv/bin/python -m pip install --quiet --disable-pip-version-check --no-deps --only-binary :all: --require-hashes -r requirements.txt

if [ ! -d .spec ]; then
    git clone --quiet --filter=blob:none --no-checkout https://github.com/modelcontextprotocol/modelcontextprotocol .spec
    git -C .spec sparse-checkout set --no-cone /schema/2026-07-28/
fi
git -C .spec checkout --quiet "$commit"
schema=.spec/schema/2026-07-28
echo "$sha256  $schema/schema.json" | sha256sum --check --quiet

results=results/php-$("$php" -r 'echo PHP_MAJOR_VERSION, ".", PHP_MINOR_VERSION;')
rm -rf "$results"
mkdir -p "$results"

echo "1. The frames of the server and the official schema"
.venv/bin/python check.py --php "$php" --schema "$schema/schema.json" --examples "$schema/examples" --mutations 20000 --results "$results/frames.json"
echo "2. The official conformance framework"
.venv/bin/python conformance.py --php "$php" --framework . --results "$results/framework" | tee "$results/framework.txt"
echo "3. The client of the official PHP SDK"
"$php" sdk/peer.php "$php" | tee "$results/sdk.txt"

cd "$results"
find . -type f ! -name SHA256SUMS -print0 | sort -z | xargs -0 sha256sum > SHA256SUMS
echo "What each check said is in proof/m0/$results. SHA-256 of its SHA256SUMS: $(sha256sum < SHA256SUMS | cut -d' ' -f1)"
