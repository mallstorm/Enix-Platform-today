<?php
$root = dirname(__DIR__);
$file = $root . '/core/Diagnostics/CmsDiagnosticsService.php';
if (!is_file($file)) {
    fwrite(STDERR, "missing CmsDiagnosticsService.php\n");
    exit(1);
}
$src = file_get_contents($file) ?: '';
$checks = [
    'has rel method' => str_contains($src, 'private function rel(string $path): string'),
    'has relative alias' => str_contains($src, 'private function relative(string $path): string'),
    'schema uses rel' => str_contains($src, '$this->rel($schemaFile)'),
    'no schema relative call' => !str_contains($src, '$this->relative($schemaFile)'),
    'revision text' => str_contains($src, '2.3.46n16'),
];
$fail = false;
foreach ($checks as $name => $ok) {
    echo ($ok ? '[OK] ' : '[FAIL] ') . $name . PHP_EOL;
    if (!$ok) { $fail = true; }
}
exit($fail ? 1 : 0);
