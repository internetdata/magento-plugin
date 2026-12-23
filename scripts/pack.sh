#!/bin/bash
# The archive Adobe's Commerce Marketplace takes, whose composer.json names its version, which Packagist reads from the
# tag instead: bash scripts/pack.sh <version>. It writes internetdata-module-order-check-<version>.zip.
set -euo pipefail

version="${1:?usage: pack.sh <version>}"
here="$(cd "$(dirname "$0")/.." && pwd)"
zip="$PWD/internetdata-module-order-check-${version}.zip"
work="$(mktemp -d)"
trap 'rm -rf "$work"' EXIT
git -C "$here" archive HEAD | tar -C "$work" -xf -
jq --indent 4 --arg v "$version" '{name, version: $v} + .' "$here/composer.json" > "$work/composer.json"
rm -f "$zip"
(cd "$work" && zip -qr "$zip" .)
echo "$zip"
