#!/usr/bin/env sh
# Full verification: PHP lint, every smoke test, JS syntax, release validators.
# Tests run with failover encryption ENABLED (production behaviour).
# Everything runs on throw-away copies of the tree, so tests never leave keys/logs behind
# and never touch real runtime data in the working directory.
set -eu
ROOT=$(CDPATH= cd -- "$(dirname -- "$0")/.." && pwd)
unset ENIX_FAILOVER_PLAINTEXT || true
WORK=$(mktemp -d)
trap 'rm -rf "$WORK"' EXIT INT TERM
copy_tree() { mkdir -p "$1"; (cd "$ROOT" && tar --exclude=.git --exclude=data/keys --exclude=data/logs --exclude=data/config.php --exclude=data/config.enc -cf - .) | tar -xf - -C "$1"; }
copy_tree "$WORK/tests"
copy_tree "$WORK/release"

cd "$WORK/tests"
echo "== php -l"
bad=0
for f in $(find . -name '*.php' -not -path './templates/*'); do
  php -l "$f" >/dev/null 2>&1 || { echo "SYNTAX ERROR: $f"; bad=1; }
done
[ "$bad" -eq 0 ] || exit 1

fail=0
for test in tests/*.php; do
  if ! php -d assert.exception=1 "$test" >"$WORK/out" 2>&1; then
    echo "FAIL $test"; tail -5 "$WORK/out"; fail=1
  fi
done
[ "$fail" -eq 0 ] || { echo "tests FAILED"; exit 1; }
echo "tests: PASS"

for js in admin/assets/js/admin-shell.bundle.js admin/assets/js/admin-media-picker.js admin/assets/js/enix-editor-post-ux.js; do
  node --check "$js"
done

cd "$WORK/release"
for tool in install_self_test core_release_validator core_final_audit validate_release; do
  echo "== tools/$tool.php"
  php "tools/$tool.php"
done
echo "ENIX full verification: PASS"
