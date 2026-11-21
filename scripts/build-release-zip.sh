#!/usr/bin/env sh
# Builds the installation package from the committed tree: only the artifact file set
# (no tests/scripts/deploy/.github, no runtime state). Usage: scripts/build-release-zip.sh OUT.zip
set -eu
ROOT=$(CDPATH= cd -- "$(dirname -- "$0")/.." && pwd)
OUT=${1:?usage: build-release-zip.sh OUT.zip}
cd "$ROOT"
php tools/refresh_release_inventory.php --check
LIST=$(mktemp)
php tools/refresh_release_inventory.php --list > "$LIST"
rm -f "$OUT"
zip -q -X "$OUT" -@ < "$LIST"
rm -f "$LIST"
echo "built $OUT ($(unzip -Z1 "$OUT" | wc -l) files)"
