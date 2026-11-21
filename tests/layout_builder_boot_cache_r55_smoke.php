<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$errors = [];
$read = static fn(string $path): string => is_file($path) ? (string)file_get_contents($path) : '';
$expect = static function (bool $condition, string $message) use (&$errors): void { if (!$condition) $errors[] = $message; };
$contains = static function (string $source, string $needle, string $message) use ($expect): void { $expect($source !== '' && str_contains($source, $needle), $message); };

$studio = $read($root . '/admin/views/templates/builder_studio.php');
$js = $read($root . '/admin/assets/js/layout-composer.js');

$expect(str_contains($studio, 'assets/js/layout-composer.js?v=R58F1') || str_contains($studio, 'assets/js/layout-composer.js?v=R59F1') || str_contains($studio, 'layout-composer.js?v=U5'), 'current JavaScript cache marker missing');
$expect(!str_contains($studio, 'assets/js/layout-composer.js?v=R52F1'), 'stale R52 JavaScript cache marker remains');
$expect(str_contains($js, 'Layout Builder Studio R58F1: whole-card drag restored with stable token-aware moves') || str_contains($js, 'Layout Builder Studio R59F1: whole-card desktop drag plus long-press touch move'), 'current JavaScript release marker missing');
$contains($js, 'if (!root || !canvas || !form || !output) return;', 'Studio boot guard still depends on optional removed nodes');
$contains($js, "root.dataset.composerReady = '1';", 'successful boot diagnostic marker missing');
$contains($js, "document.querySelectorAll('[data-preset]').forEach", 'structure preset handlers missing');
$contains($js, "document.getElementById('composer-add-section')?.addEventListener", 'empty-section handler missing');
$contains($js, 'ensureState();', 'initial state normalization missing');
$contains($js, 'render();', 'initial canvas render missing');

if ($errors !== []) {
    fwrite(STDERR, "FAILED\n- " . implode("\n- ", $errors) . "\n");
    exit(1);
}

echo "OK: current Studio script keeps R55 boot protection and clickable preset/canvas handlers.\n";
