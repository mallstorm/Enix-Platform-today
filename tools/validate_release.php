<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$errors = [];

$required = [
    'RELEASE.json',
    'enix-release.json',
    'meta/manifest.json',
    'meta/schema.json',
    'filelist.txt',
    'data/security/antivirus_baseline.json',
    'cache/templates/.gitkeep',
    'cache/data/.gitkeep',
];
foreach ($required as $rel) {
    if (!is_file($root . '/' . $rel)) {
        $errors[] = 'missing: ' . $rel;
    }
}

$release = json_decode((string)@file_get_contents($root . '/RELEASE.json'), true);
$enix = json_decode((string)@file_get_contents($root . '/enix-release.json'), true);
$manifest = json_decode((string)@file_get_contents($root . '/meta/manifest.json'), true);
$schema = json_decode((string)@file_get_contents($root . '/meta/schema.json'), true);
$baseline = json_decode((string)@file_get_contents($root . '/data/security/antivirus_baseline.json'), true);

if (!is_array($release) || ($release['version'] ?? '') === '') {
    $errors[] = 'invalid RELEASE.json';
}
if (!is_array($enix) || ($enix['version'] ?? '') === '') {
    $errors[] = 'invalid enix-release.json';
}
if (is_array($release) && is_array($enix) && (string)($release['version'] ?? '') !== (string)($enix['version'] ?? '')) {
    $errors[] = 'release version mismatch';
}
if (!empty($release['clean_release'])) {
    $version = (string)($release['version'] ?? '');
    if (($enix['target_version'] ?? '') !== $version
        || !in_array($version, (array)($release['target_versions'] ?? []), true)
        || ($release['base_release_package'] ?? '') !== 'enix-platform-' . $version . '-clean.zip'
        || ($release['package_type'] ?? '') !== 'full_clean_release') {
        $errors[] = 'clean release package metadata is inconsistent';
    }
    foreach (['ops', 'deploy', 'scripts', 'examples', 'tests', '.github', '.devcontainer', 'node_modules'] as $directory) {
        if (is_dir($root . '/' . $directory)) {
            $errors[] = 'installation contains development directory: ' . $directory;
        }
    }
    foreach (['composer.json', 'package.json', 'Dockerfile', 'railway.json', 'RELEASE_SOURCE.sha256',
        'tools/build_release.php', 'tools/prepare_release.py', 'tools/wait_release_checks.py'] as $path) {
        if (is_file($root . '/' . $path)) {
            $errors[] = 'installation contains development file: ' . $path;
        }
    }
}
$migrationFiles=array_merge(glob($root.'/data/migrations/[0-9][0-9][0-9]_*.sql') ?: [],glob($root.'/data/migrations/[0-9][0-9][0-9]_*.php') ?: []);
sort($migrationFiles);
$expectedMigrations=[];
foreach ($migrationFiles as $path) { $expectedMigrations['data/migrations/'.basename($path)]=hash_file('sha256',$path); }
$actualMigrations=[];
foreach ((array)($schema['migrations'] ?? []) as $entry) { $actualMigrations[(string)($entry['file'] ?? '')]=(string)($entry['sha256'] ?? ''); }
if (!is_array($schema) || ($schema['mysql_base_schemas'] ?? []) !== ['install/schema.sql'] || (int)($schema['latest_sequence'] ?? -1) !== count($migrationFiles) || $actualMigrations!==$expectedMigrations) {
    $errors[] = 'schema manifest is not current';
}
if (!is_array($baseline) || ($baseline['root'] ?? null) !== '.') {
    $errors[] = 'antivirus baseline root must be neutral';
}
if (!is_array($manifest) || ($manifest['version'] ?? '') === '' || !is_array($manifest['files'] ?? null)) {
    $errors[] = 'invalid meta/manifest.json';
}

$forbiddenFiles = [
    'data/config.php',
    'data/config.enc',
    'data/keys/config.key',
    'data/keys/ai_content_center.key',
    'database/backup.sql',
    'database/sqlite/emergency.sqlite',
    'database/sqlite/emergency.sqlite.enc',
];
foreach ($forbiddenFiles as $rel) {
    if (is_file($root . '/' . $rel)) {
        $errors[] = 'release contains runtime/secret file: ' . $rel;
    }
}

$forbiddenPatterns = [
    'data/logs/*.log',
    'data/logs/*.jsonl',
    'data/failover/**/*.enc',
    'data/failover/**/*.json',
    'data/failover/**/*.jsonl',
    'data/failover/**/*.lock',
    'uploads/**/*',
];
$iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
foreach ($iterator as $file) {
    if (!$file->isFile()) { continue; }
    $rel = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));
    $base = basename($rel);
    if (in_array($base, ['.gitkeep', '.htaccess'], true)) { continue; }
    if (str_starts_with($rel, 'data/logs/')) {
        $errors[] = 'release contains log payload: ' . $rel;
    }
    if (str_starts_with($rel, 'data/failover/') && preg_match('/\.(enc|json|jsonl|lock|sqlite)$/i', $rel)) {
        $errors[] = 'release contains failover runtime state: ' . $rel;
    }
    if (str_starts_with($rel, 'uploads/')) {
        $errors[] = 'release contains upload payload: ' . $rel;
    }
}

$filelist = (string)@file_get_contents($root . '/filelist.txt');
foreach (['index.php', 'install/index.php', 'core/Core/Router.php', 'admin/index.php', 'README_RU.md'] as $rel) {
    if (!str_contains($filelist, $rel)) {
        $errors[] = 'filelist missing core file: ' . $rel;
    }
}

// Validate quick-action icon integrity for all registered static/structured dashboard icons.
$iconSources = [
    (string)@file_get_contents($root . '/core/Modules/TemplateContentRegistry.php'),
    (string)@file_get_contents($root . '/core/Modules/StructuredVerticalCatalog.php'),
    (string)@file_get_contents($root . '/core/Modules/VerticalTemplateCatalog.php'),
];
$icons = ['default'];
foreach ($iconSources as $source) {
    if (preg_match_all("/'icon'\\s*=>\\s*'([a-z0-9-]+)'/", $source, $m)) {
        foreach ($m[1] as $icon) { $icons[] = (string)$icon; }
    }
    if (preg_match_all("/quickAction\\([^\\n]*?'([a-z0-9-]+)'\\s*\\)/", $source, $m)) {
        foreach ($m[1] as $icon) { $icons[] = (string)$icon; }
    }
}
foreach (array_values(array_unique($icons)) as $icon) {
    if (!is_file($root . '/admin/assets/icons/quick-actions/' . $icon . '.svg')) {
        $errors[] = 'quick-action icon missing: ' . $icon;
    }
}

foreach ((array)($baseline['files'] ?? []) as $rel => $meta) {
    $path = $root . '/' . $rel;
    if (!is_file($path)) {
        $errors[] = 'baseline missing file: ' . $rel;
        continue;
    }
    $expected = (string)($meta['sha256'] ?? '');
    $actual = hash_file('sha256', $path);
    if ($expected === '' || !hash_equals($expected, $actual)) {
        $errors[] = 'baseline hash mismatch: ' . $rel;
    }
}

foreach ((array)($manifest['files'] ?? []) as $entry) {
    $relative = (string)($entry['path'] ?? '');
    $file = $root . '/' . $relative;
    if ($relative === '' || str_contains($relative, '..') || !is_file($file)
        || !hash_equals((string)($entry['sha256'] ?? ''), (string)hash_file('sha256', $file))) {
        $errors[] = 'manifest hash mismatch: ' . $relative;
    }
}

if ($errors) {
    fwrite(STDERR, implode(PHP_EOL, array_values(array_unique($errors))) . PHP_EOL);
    exit(1);
}

echo "RELEASE VALIDATION: PASS\n";
