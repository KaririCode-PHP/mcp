#!/usr/bin/env bash
# Counts the instructions of the lanes of devkit.php in the PHP build that their baseline comes from
# (Specification 4.11.1 §13.4). Another build of the same version gives other counts, so this is the
# official image, pinned by its digest, with the Valgrind of its Debian.
#
# usage: tools/quality/count-instructions.sh [--update-baseline | --mode=jit | --json]
# needs: docker, kcode, and the packages of composer.lock in vendor/
set -euo pipefail
cd "$(dirname "${BASH_SOURCE[0]}")/../.."

image=$(docker build --quiet - <<'IMAGE'
FROM php:8.4.29-cli-trixie@sha256:d651ca5519da2540f5c7c90488f6e6296a8a768abe6d379a6f53b73d5c413b89
RUN apt-get update && apt-get install --yes --no-install-recommends valgrind
IMAGE
)

docker run --rm --network none --user "$(id -u):$(id -g)" --env HOME=/tmp \
    --volume "$PWD:$PWD" --volume "$(command -v kcode):/usr/local/bin/kcode:ro" --workdir "$PWD" \
    "$image" kcode --no-docker perf:cachegrind "$@"
