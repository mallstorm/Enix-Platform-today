<?php
$root = dirname(__DIR__);
$file = $root . '/admin/views/diagnostics/_helpers.php';
if (!is_file($file)) {
    fwrite(STDERR, "missing: $file\n");
    exit(1);
}
$src = file_get_contents($file) ?: '';
$checks = [
    'helper exists' => str_contains($src, 'function diag_csrf_token()'),
    'session fallback exists' => str_contains($src, '$_SESSION[\'csrf_token\']'),
    'super panel uses helper' => str_contains($src, '$csrf = diag_h(diag_csrf_token());'),
    'toggle form still POST' => str_contains($src, 'method="post" action="?page=diagnostics&action=toggle_super"'),
    'hidden csrf is rendered' => str_contains($src, 'name="csrf_token" value="')
];
$failed = [];
foreach ($checks as $label => $ok) {
    echo ($ok ? '[OK] ' : '[FAIL] ') . $label . PHP_EOL;
    if (!$ok) { $failed[] = $label; }
}
exit($failed ? 1 : 0);
