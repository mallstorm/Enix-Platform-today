<?php
$root = dirname(__DIR__);
$files = glob($root . '/templates/*/user.php') ?: [];
if (count($files) !== 14) {
    fwrite(STDERR, "Expected 14 profile templates, got " . count($files) . PHP_EOL);
    exit(1);
}
foreach ($files as $file) {
    $src = file_get_contents($file);
    $style = strpos($src, '<style>');
    $shell = strpos($src, '<section class="profile-shell">');
    $script = strpos($src, '<script>');
    if ($style === false || $shell === false || $script === false || !($style < $shell && $shell < $script)) {
        fwrite(STDERR, "First-frame order failed: {$file}" . PHP_EOL);
        exit(2);
    }
    if (substr_count($src, '<style>') !== 1 || substr_count($src, '</style>') !== 1) {
        fwrite(STDERR, "Unexpected style count: {$file}" . PHP_EOL);
        exit(3);
    }
    if (strpos($src, '<h2>Статистика</h2>') !== false) {
        fwrite(STDERR, "Duplicate statistics returned: {$file}" . PHP_EOL);
        exit(4);
    }
    if (strpos($src, 'profile-card--facts') === false || strpos($src, 'font-size:calc(1em - 1px)') === false) {
        fwrite(STDERR, "Compact profile rules missing: {$file}" . PHP_EOL);
        exit(5);
    }
}
echo "OK: first-frame CSS precedes profile markup in all templates" . PHP_EOL;
