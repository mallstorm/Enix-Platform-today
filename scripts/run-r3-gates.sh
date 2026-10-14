#!/bin/sh
set -u

ROOT_DIR=$(CDPATH= cd -- "$(dirname -- "$0")/.." && pwd)
REPORT_DIR=${R3_REPORT_DIR:-"${TMPDIR:-/tmp}/enix-r3-gates"}
mkdir -p "$REPORT_DIR"

FAILED=0

run_gate() {
    name=$1
    shift
    report="$REPORT_DIR/$name.json"
    status_file="$REPORT_DIR/$name.status"

    printf '%s\n' "[R3] $name"
    if "$@" >"$report"; then
        printf '%s\n' pass >"$status_file"
        printf '%s\n' "[PASS] $name"
    else
        code=$?
        printf '%s\n' fail >"$status_file"
        printf '%s\n' "[FAIL] $name (exit $code)"
        FAILED=1
    fi
}

cd "$ROOT_DIR"

run_gate architecture php tools/architecture_gate.php --json
run_gate install_self_test php tools/install_self_test.php --source-tree --json

if [ "${R3_FULL_LINT:-0}" = "1" ]; then
    run_gate core_release_validator php tools/core_release_validator.php --source-tree --full-lint --json
    run_gate release_gate php tools/release_gate.php --source-tree --full-lint --json
else
    run_gate core_release_validator php tools/core_release_validator.php --source-tree --json
    run_gate release_gate php tools/release_gate.php --source-tree --json
fi

php -r '
$dir = $argv[1];
$ids = ["architecture", "install_self_test", "core_release_validator", "release_gate"];
$out = [
    "created_at" => date(DATE_ATOM),
    "mode" => "source-tree",
    "php" => PHP_VERSION,
    "full_lint" => getenv("R3_FULL_LINT") === "1",
    "ok" => true,
    "gates" => [],
];
foreach ($ids as $id) {
    $status = trim((string)@file_get_contents($dir . "/" . $id . ".status"));
    $data = json_decode((string)@file_get_contents($dir . "/" . $id . ".json"), true);
    if (!is_array($data)) { $data = []; }
    $passed = $status === "pass";
    $out["ok"] = $out["ok"] && $passed;
    $entry = [
        "status" => $passed ? "pass" : "fail",
        "report" => $id . ".json",
    ];
    if (isset($data["score"])) { $entry["score"] = (int)$data["score"]; }
    if (isset($data["status"])) { $entry["gate_status"] = (string)$data["status"]; }
    if (isset($data["summary"]) && is_array($data["summary"])) { $entry["summary"] = $data["summary"]; }
    if (array_key_exists("release_ok", $data)) { $entry["release_ok"] = (bool)$data["release_ok"]; }
    $out["gates"][$id] = $entry;
}
file_put_contents($dir . "/summary.json", json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL);
' "$REPORT_DIR"

printf '%s\n' "R3 reports: $REPORT_DIR"
printf '%s\n' "Summary: $REPORT_DIR/summary.json"
cat "$REPORT_DIR/summary.json"

exit "$FAILED"
