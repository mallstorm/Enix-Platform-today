#!/usr/bin/env sh
set -eu
ROOT=$(CDPATH= cd -- "$(dirname -- "$0")/.." && pwd)
cd "$ROOT"
for test in tests/stabilization_0125_*_smoke.php; do
  echo "== $test"
  ENIX_FAILOVER_PLAINTEXT=1 php -d assert.exception=1 "$test"
done
for test in tests/selected_restore_*_smoke.php; do
  echo "== $test"
  ENIX_FAILOVER_PLAINTEXT=1 php -d assert.exception=1 "$test"
done
for test in \
  tests/failover_replay_smoke.php \
  tests/failover_smoke.php \
  tests/failover_conflict_resolution_service_smoke.php \
  tests/failover_conflict_resolution_smoke.php \
  tests/failover_automatic_recovery_service_smoke.php \
  tests/update_center_db_snapshot_smoke.php \
  tests/update_center_retention_smoke.php \
  tests/update_center_rollback_smoke.php \
  tests/migrations_prefix_repair_smoke.php
do
  echo "== $test"
  ENIX_FAILOVER_PLAINTEXT=1 php -d assert.exception=1 "$test"
done
while IFS= read -r php_file; do [ -z "$php_file" ] || php -l "$php_file" >/dev/null; done < scripts/stabilization_php_files.txt
for js in admin/assets/js/admin-shell.bundle.js admin/assets/js/admin-media-picker.js admin/assets/js/enix-editor-post-ux.js; do
  node --check "$js"
done
echo "ENIX stabilization 0/1/2/5 focused suite: PASS"
