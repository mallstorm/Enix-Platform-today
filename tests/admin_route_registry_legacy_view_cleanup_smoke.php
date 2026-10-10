<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$finalAudit = file_get_contents($root . '/admin/views/utilities/final_audit.php');
$performance = file_get_contents($root . '/admin/views/utilities/performance.php');
$failures = [];

if (!is_string($finalAudit) || !str_contains($finalAudit, 'action="?page=final_audit"')) {
    $failures[] = 'Legacy utilities/final_audit forms must submit to the live FinalAuditController route.';
}
if (!is_string($performance) || preg_match('/<form\b[^>]*method=["\']post["\']/i', $performance)) {
    $failures[] = 'Legacy utilities/performance view must not keep a dead POST form.';
}
if (!is_string($performance) || !str_contains($performance, '?page=uptime_gate')) {
    $failures[] = 'Legacy performance view must point to ENIX Uptime Gate Monitor.';
}

if ($failures !== []) {
    fwrite(STDERR, implode(PHP_EOL, $failures) . PHP_EOL);
    exit(1);
}

echo "admin legacy route view cleanup: OK\n";
