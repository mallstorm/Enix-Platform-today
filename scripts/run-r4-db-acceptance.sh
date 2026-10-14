#!/bin/sh
set -u

ROOT_DIR=$(CDPATH= cd -- "$(dirname -- "$0")/.." && pwd)
REPORT_DIR=${R4_REPORT_DIR:-"${TMPDIR:-/tmp}/enix-r4-db"}
mkdir -p "$REPORT_DIR"
cd "$ROOT_DIR"

FAILED=0

printf '%s\n' '[R4] clean-install migration contract'
CONTRACT_REPORT="$REPORT_DIR/migration-contract.json"
if php tools/r4_migration_contract.php --json >"$CONTRACT_REPORT"; then
    printf '%s\n' '[PASS] migration contract'
else
    code=$?
    printf '%s\n' "[FAIL] migration contract (exit $code)"
    FAILED=1
fi
cat "$CONTRACT_REPORT" 2>/dev/null || true

run_driver() {
    driver=$1
    report="$REPORT_DIR/$driver.json"
    printf '%s\n' "[R4] database acceptance: $driver"
    if php tools/r4_db_acceptance.php --driver="$driver" --json >"$report"; then
        printf '%s\n' "[PASS] $driver"
    else
        code=$?
        printf '%s\n' "[FAIL] $driver (exit $code)"
        FAILED=1
    fi
    cat "$report" 2>/dev/null || true
}

run_driver sqlite

MYSQL_REQUESTED=0
if [ "${ENIX_R4_MYSQL:-0}" = "1" ]; then
    MYSQL_REQUESTED=1
fi
if [ -n "${ENIX_DB_HOST:-}" ] || [ -n "${ENIX_DB_NAME:-}" ] || [ -n "${MYSQLHOST:-}" ]; then
    MYSQL_REQUESTED=1
fi

# Railway MySQL variables can be mapped directly without leaking them to logs.
if [ "$MYSQL_REQUESTED" = "1" ]; then
    : "${ENIX_DB_HOST:=${MYSQLHOST:-}}"
    : "${ENIX_DB_PORT:=${MYSQLPORT:-3306}}"
    : "${ENIX_DB_NAME:=${MYSQLDATABASE:-}}"
    : "${ENIX_DB_USER:=${MYSQLUSER:-}}"
    : "${ENIX_DB_PASS:=${MYSQLPASSWORD:-}}"
    export ENIX_DB_HOST ENIX_DB_PORT ENIX_DB_NAME ENIX_DB_USER ENIX_DB_PASS
    run_driver mysql
else
    printf '%s\n' '[SKIP] mysql: no acceptance DB configured'
fi

php -r '
$dir = $argv[1];
$mysqlRequested = $argv[2] === "1";
$out = [
    "created_at" => date(DATE_ATOM),
    "stage" => "R4",
    "ok" => true,
    "migration_contract" => ["status" => "missing"],
    "drivers" => [],
];
$contractPath = $dir . "/migration-contract.json";
if (is_file($contractPath)) {
    $contract = json_decode((string)file_get_contents($contractPath), true);
    $contractOk = is_array($contract) && !empty($contract["ok"]);
    $out["migration_contract"] = [
        "status" => $contractOk ? "pass" : "fail",
        "baseline" => is_array($contract) ? (string)($contract["baseline"] ?? "") : "",
        "merged_through" => is_array($contract) ? (int)($contract["merged_through"] ?? 0) : 0,
        "bundled_count" => is_array($contract) ? (int)($contract["bundled_count"] ?? 0) : 0,
        "baseline_bundled_count" => is_array($contract) ? (int)($contract["baseline_bundled_count"] ?? 0) : 0,
        "clean_install_skip_count" => is_array($contract) ? (int)($contract["clean_install_skip_count"] ?? 0) : 0,
        "clean_install_skip_versions" => is_array($contract) ? (array)($contract["clean_install_skip_versions"] ?? []) : [],
        "post_baseline_count" => is_array($contract) ? (int)($contract["post_baseline_count"] ?? 0) : 0,
        "post_baseline_migrations" => is_array($contract) ? (array)($contract["post_baseline_migrations"] ?? []) : [],
        "installer_policy_ok" => is_array($contract) && !empty($contract["installer_policy_ok"]),
        "unsafe_for_blind_registration" => is_array($contract) ? (array)($contract["unsafe_for_blind_registration"] ?? []) : ["invalid_json"],
        "report" => "migration-contract.json",
    ];
    $out["ok"] = $out["ok"] && $contractOk;
} else {
    $out["ok"] = false;
}
foreach (["sqlite", "mysql"] as $driver) {
    $path = $dir . "/" . $driver . ".json";
    if (!is_file($path)) {
        $out["drivers"][$driver] = ["status" => $driver === "mysql" && !$mysqlRequested ? "skipped" : "missing"];
        if ($driver === "sqlite" || $mysqlRequested) { $out["ok"] = false; }
        continue;
    }
    $data = json_decode((string)file_get_contents($path), true);
    $ok = is_array($data) && !empty($data["ok"]);
    $out["drivers"][$driver] = [
        "status" => $ok ? "pass" : "fail",
        "failed_checks" => is_array($data) ? (array)($data["failed_checks"] ?? []) : ["invalid_json"],
        "report" => $driver . ".json",
    ];
    $out["ok"] = $out["ok"] && $ok;
}
file_put_contents($dir . "/summary.json", json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL);
' "$REPORT_DIR" "$MYSQL_REQUESTED"

printf '%s\n' "R4 reports: $REPORT_DIR"
cat "$REPORT_DIR/summary.json"
exit "$FAILED"
