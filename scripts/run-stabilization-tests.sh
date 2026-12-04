#!/usr/bin/env sh
# Full verification for the source tree:
#   1. PHP lint of every file;  2. every tests/*.php (failover encryption ENABLED);  3. JS syntax;
#   4. inventory drift check;   5. release validators on a freshly built *installation artifact*.
# Everything runs on throw-away copies, so tests never leave keys/logs behind in the working tree.
set -eu
ROOT=$(CDPATH= cd -- "$(dirname -- "$0")/.." && pwd)
unset ENIX_FAILOVER_PLAINTEXT || true
WORK=$(mktemp -d)
trap 'rm -rf "$WORK"' EXIT INT TERM
mkdir -p "$WORK/src" "$WORK/clean" "$WORK/artifact"
for d in src clean; do
  (cd "$ROOT" && tar --exclude=.git --exclude='data/keys/*.key' --exclude='data/logs/*.log' --exclude=data/config.php --exclude=data/config.enc -cf - .) | tar -xf - -C "$WORK/$d"
done

cd "$WORK/src"
echo "== php -l"
bad=0
find . -type f -name '*.php' -print > "$WORK/php-files"
while IFS= read -r f; do
  php -l "$f" >/dev/null 2>&1 || { echo "SYNTAX ERROR: $f"; bad=1; }
done < "$WORK/php-files"
echo "PHP files linted: $(wc -l < "$WORK/php-files" | tr -d '[:space:]')"
[ "$bad" -eq 0 ] || exit 1

echo "== tests"
fail=0 passed=0 skipped=0
for test in tests/*.php; do
  if ! php -d zend.assertions=1 -d assert.exception=1 "$test" >"$WORK/out" 2>&1; then
    echo "FAIL $test"; tail -5 "$WORK/out"; fail=1
  elif grep -Eq '(^|: )SKIP([ :(.]|$)' "$WORK/out"; then
    echo "REVIEW $test: reports a skip"; grep -E '(^|: )SKIP([ :(.]|$)' "$WORK/out"
    skipped=$((skipped + 1))
  else
    passed=$((passed + 1))
  fi
done
echo "Test files passed: $passed; files reporting skips: $skipped"
[ "$fail" -eq 0 ] || { echo "tests FAILED"; exit 1; }
echo "tests: PASS"

find . -type f -name '*.js' -print > "$WORK/js-files"
while IFS= read -r js; do
  node --check "$js"
done < "$WORK/js-files"
echo "JS files linted: $(wc -l < "$WORK/js-files" | tr -d '[:space:]')"

echo "== inventory"
cd "$ROOT" && php tools/refresh_release_inventory.php --check

echo "== installation artifact"
cd "$ROOT" && sh scripts/build-release-zip.sh "$WORK/pkg.zip"
unzip -q "$WORK/pkg.zip" -d "$WORK/artifact"
cd "$WORK/artifact"
for tool in install_self_test core_release_validator core_final_audit validate_release release_gate; do
  echo "== tools/$tool.php"
  php "tools/$tool.php"
done
cd "$WORK/clean"
echo "== source-tree mode (pristine copy)"
php tools/release_gate.php --source-tree
echo "ENIX full verification: PASS"
