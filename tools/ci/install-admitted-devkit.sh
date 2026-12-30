#!/usr/bin/env bash
# Install the exact admitted PHAR, including its signed tag and build provenance.
set -euo pipefail
export -n DEVKIT_TAG_TOKEN

: "${GH_CLI_VERSION:?pin the GitHub CLI verifier version}"
: "${GH_CLI_SHA256:?pin the GitHub CLI archive digest}"
: "${KCODE_VERSION:?pin the admitted DevKit version}"
: "${KCODE_SHA256:?pin the PHAR digest}"
: "${KCODE_TAG_OBJECT:?pin the signed tag object}"
: "${KCODE_SOURCE_COMMIT:?pin the attested source commit}"
: "${KCODE_BUNDLE_SHA256:?pin the attestation bundle digest}"
: "${RUNNER_TEMP:?a GitHub-hosted runner is required}"
: "${GITHUB_PATH:?the runner PATH output file is required}"

[[ "$KCODE_VERSION" =~ ^[0-9]+\.[0-9]+\.[0-9]+$ ]]
[[ "$GH_CLI_VERSION" =~ ^[0-9]+\.[0-9]+\.[0-9]+$ ]]
[[ "$(uname -m)" == x86_64 ]]
for digest in "$KCODE_SHA256" "$KCODE_BUNDLE_SHA256" "$GH_CLI_SHA256"; do
    [[ "$digest" =~ ^[a-f0-9]{64}$ ]]
done
for revision in "$KCODE_TAG_OBJECT" "$KCODE_SOURCE_COMMIT"; do
    [[ "$revision" =~ ^[a-f0-9]{40}$ ]]
done

repository=KaririCode-PHP/devkit
tag="v${KCODE_VERSION}"
directory="$(mktemp -d "$RUNNER_TEMP/kcode-admission.XXXXXX")"
trap 'rm -rf "$directory"' EXIT

fetch() {
    curl --retry 3 --retry-all-errors --retry-max-time 60 --connect-timeout 10 \
        --max-time 30 -fsSLo "$2" "$1"
}

# Bootstrap the independent verifier from the versioned official GitHub CLI
# release. Archive integrity is rooted in the explicitly reviewed SHA-256.
cli="gh_${GH_CLI_VERSION}_linux_amd64"
fetch "https://github.com/cli/cli/releases/download/v${GH_CLI_VERSION}/$cli.tar.gz" "$directory/gh.tar.gz"
(
    cd "$directory"
    printf '%s  gh.tar.gz\n' "$GH_CLI_SHA256" | sha256sum -c -
    tar -xzf gh.tar.gz -- "$cli/bin/gh"
)
verifier="$directory/$cli/bin/gh"
"$verifier" --version | grep -F "gh version $GH_CLI_VERSION " >/dev/null

# Only the two fixed GitHub API tag lookups need the read-only job token.
fetch_tag() {
    curl --retry 3 --retry-all-errors --retry-max-time 60 --connect-timeout 10 \
        --max-time 30 -fsS -o "$2" -H @- \
        "https://api.github.com/repos/$repository/git/$1" <<< "Authorization: Bearer ${DEVKIT_TAG_TOKEN:?missing read token}"
}
fetch_tag "ref/tags/$tag" "$directory/tag-ref.json"
jq -e --arg sha "$KCODE_TAG_OBJECT" --arg ref "refs/tags/$tag" \
    '.ref == $ref and .object.type == "tag" and .object.sha == $sha' \
    "$directory/tag-ref.json" >/dev/null
fetch_tag "tags/$KCODE_TAG_OBJECT" "$directory/tag.json"
jq -e --arg sha "$KCODE_SOURCE_COMMIT" \
    '.object.type == "commit" and .object.sha == $sha and .verification.verified == true and .verification.reason == "valid"' \
    "$directory/tag.json" >/dev/null

unset DEVKIT_TAG_TOKEN
release="https://github.com/$repository/releases/download/$tag"
fetch "$release/kcode.phar" "$directory/kcode.phar"
fetch "$release/kcode.phar.sha256" "$directory/kcode.phar.sha256"
fetch "$release/kcode.phar.sigstore.json" "$directory/kcode.phar.sigstore.json"
printf '%s  kcode.phar\n' "$KCODE_SHA256" | cmp - "$directory/kcode.phar.sha256"

(
    cd "$directory"
    sha256sum -c kcode.phar.sha256
    printf '%s  kcode.phar.sigstore.json\n' "$KCODE_BUNDLE_SHA256" | sha256sum -c -
    "$verifier" attestation verify kcode.phar --repo "$repository" \
        --bundle kcode.phar.sigstore.json \
        --signer-workflow "$repository/.github/workflows/ci.yml" \
        --source-ref refs/heads/main --source-digest "$KCODE_SOURCE_COMMIT" \
        --deny-self-hosted-runners --format json > verified-attestation.json
    jq -e 'type == "array" and length > 0' verified-attestation.json >/dev/null
)
printf 'Verified DevKit %s: signed tag %s, attested source %s.\n' \
    "$KCODE_VERSION" "$KCODE_TAG_OBJECT" "$KCODE_SOURCE_COMMIT"

destination="$(mktemp -d "$RUNNER_TEMP/kariricode-kcode.XXXXXX")"
install -m 0755 "$directory/kcode.phar" "$destination/kcode"
printf '%s\n' "$destination" >> "$GITHUB_PATH"
"$destination/kcode" --version
