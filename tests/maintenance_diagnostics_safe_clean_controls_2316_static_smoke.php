<?php
$root = dirname(__DIR__);
$cleanup = $root . '/admin/views/diagnostics/cleanup.php';
$helpers = $root . '/admin/views/diagnostics/_helpers.php';
$checks = [
    [$cleanup, 'diag-safe-clean-panel'],
    [$cleanup, 'diag-safe-clean-controls'],
    [$helpers, '.diag-safe-clean-panel{display:flex;flex-direction:column;min-height:205px}'],
    [$helpers, '.diag-safe-clean-form{margin-top:auto;display:grid;gap:12px;padding-top:16px;border-top:1px solid #e2e8f0}'],
];
foreach ($checks as [$file, $needle]) {
    if (!is_file($file)) { fwrite(STDERR, "Missing file: {$file}\n"); exit(1); }
    $body = file_get_contents($file);
    if (strpos($body, $needle) === false) { fwrite(STDERR, "Missing marker: {$needle} in {$file}\n"); exit(1); }
}
echo "MAINTENANCE DIAGNOSTICS SAFE CLEAN CONTROLS 2316 STATIC SMOKE: PASS\n";
