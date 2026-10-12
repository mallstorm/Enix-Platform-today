<?php
$root = dirname(__DIR__);
$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
};

foreach (['tools/core_final_audit.php', 'tools/install_self_test.php', 'tools/release_gate.php'] as $relative) {
    $path = $root . '/' . $relative;
    $source = is_file($path) ? (string)file_get_contents($path) : '';
    $assert($source !== '', $relative . ' must exist');
    $assert(str_contains($source, '/core/Autoloader.php'), $relative . ' must bootstrap through core Autoloader');
    $assert(str_contains($source, 'Autoloader::register()'), $relative . ' must register the platform autoloader');
}

$coreAudit = (string)file_get_contents($root . '/tools/core_final_audit.php');
$installSelfTest = (string)file_get_contents($root . '/tools/install_self_test.php');
$assert(!str_contains($coreAudit, '1.8.x'), 'core audit CLI must not expose stale product version');
$assert(!str_contains($installSelfTest, '1.8.x'), 'install self-test CLI must not expose stale product version');

$release = (string)file_get_contents($root . '/RELEASE.json');
$decoded = json_decode($release, true);
$assert(is_array($decoded) && ($decoded['product'] ?? '') === 'Enix Platform', 'RELEASE.json must remain canonical product identity');

fwrite(STDOUT, "OK diagnostic CLI bootstrap and branding\n");
