<?php
$root = dirname(__DIR__);
$must = [
    'admin/views/diagnostics/_helpers.php',
    'admin/views/diagnostics/index.php',
    'admin/views/diagnostics/release.php',
    'admin/views/diagnostics/conflicts.php',
    'admin/views/diagnostics/migrations.php',
    'admin/views/diagnostics/code.php',
    'admin/views/diagnostics/database.php',
    'admin/views/diagnostics/templates.php',
    'admin/views/diagnostics/assets.php',
    'admin/views/diagnostics/routes.php',
    'admin/views/diagnostics/updates.php',
    'admin/views/diagnostics/logs.php',
    'admin/views/diagnostics/cleanup.php',
    'admin/views/diagnostics/report.php',
    'core/Diagnostics/CmsDiagnosticsService.php',
];
foreach ($must as $rel) {
    $path = $root . '/' . $rel;
    if (!is_file($path)) { fwrite(STDERR, "missing: $rel\n"); exit(1); }
    if (str_ends_with($rel, '.php')) {
        $out = [];$code=0;exec('php -l ' . escapeshellarg($path), $out, $code);
        if ($code !== 0) { fwrite(STDERR, implode("\n", $out) . "\n"); exit(1); }
    }
}
$helpers = file_get_contents($root . '/admin/views/diagnostics/_helpers.php') ?: '';
$checks = [
    'tab summary exists' => str_contains($helpers, 'function diag_tab_summary'),
    'tab page exists' => str_contains($helpers, 'function diag_tab_page'),
    'module attention explainer exists' => str_contains($helpers, 'Почему некоторые модули'),
    'update center explanation' => str_contains($helpers, 'update-runtime/staging/tmp/backup-policy'),
    'email center explanation' => str_contains($helpers, 'Email Center'),
    'relative alias exists' => str_contains(file_get_contents($root . '/core/Diagnostics/CmsDiagnosticsService.php') ?: '', 'function relative'),
    'baseline 2.3.46n16' => str_contains(file_get_contents($root . '/core/Diagnostics/CmsDiagnosticsService.php') ?: '', 'schema_2_3_46n16'),
];
foreach ($checks as $name=>$ok) {
    echo ($ok ? '[OK] ' : '[FAIL] ') . $name . PHP_EOL;
    if (!$ok) exit(1);
}
