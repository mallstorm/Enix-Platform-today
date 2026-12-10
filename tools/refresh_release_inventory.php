<?php
declare(strict_types=1);

/**
 * Rebuilds all release inventories for the 2.3.x clean-package format:
 *   meta/schema.json, filelist.txt, enix-release.json["files"], meta/manifest.json,
 *   data/security/antivirus_baseline.json.
 *
 * The artifact file set is the source tree minus development directories (tests, scripts,
 * deploy, .github) and runtime state, i.e. exactly what an installation package contains.
 *
 * Usage:
 *   php tools/refresh_release_inventory.php            # rewrite inventories in place
 *   php tools/refresh_release_inventory.php --check    # verify only, exit 1 on drift
 *   php tools/refresh_release_inventory.php --list     # print artifact file set
 */
$root = dirname(__DIR__);
$mode = in_array('--check', $argv ?? [], true) ? 'check' : (in_array('--list', $argv ?? [], true) ? 'list' : 'write');

const DEV_DIRS = ['.git', '.github', 'tests', 'scripts', 'deploy', 'node_modules'];
const DEV_FILES = ['.gitignore', 'package.json'];
const SCANNER_ROOTS = ['admin', 'core', 'templates', 'assets', 'data', 'install', 'agents', 'workers', 'cron'];
const SCANNER_EXT = ['php', 'phtml', 'inc', 'js', 'css', 'html', 'htm', 'sql', 'json', 'svg', 'mq4', 'mq5', 'py', 'txt', 'bat', 'service'];
const SELF_GENERATED = ['filelist.txt', 'data/security/antivirus_baseline.json', 'enix-release.json', 'meta/manifest.json'];

function artifact_files(string $root): array
{
    $files = [];
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $info) {
        if (!$info->isFile()) { continue; }
        $rel = str_replace('\\', '/', substr($info->getPathname(), strlen($root) + 1));
        $top = strtok($rel, '/');
        if (in_array($top, DEV_DIRS, true) || in_array($rel, DEV_FILES, true)) { continue; }
        $base = basename($rel);
        // Runtime state never belongs to a package; protective .htaccess/.gitkeep files do.
        if (str_starts_with($rel, 'data/keys/') && $base !== '.htaccess') { continue; }
        if (str_starts_with($rel, 'data/logs/') && !in_array($base, ['.htaccess', '.gitkeep'], true)) { continue; }
        if (str_starts_with($rel, 'data/forum_attachments/')) { continue; }
        if (str_starts_with($rel, 'uploads/') && !in_array($base, ['.htaccess', '.gitkeep'], true)) { continue; }
        if (in_array($rel, ['data/config.php', 'data/config.enc', 'data/config.enc.bak'], true)) { continue; }
        if (preg_match('/\.(log|tmp|bak|orig|swp)$/', $rel) || $base === '.DS_Store') { continue; }
        $files[] = $rel;
    }
    sort($files, SORT_STRING);
    return $files;
}

function write_json(string $path, array $data, int $indent = 4): void
{
    $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    file_put_contents($path, $json . "\n");
}

$files = artifact_files($root);
if ($mode === 'list') { echo implode("\n", $files) . "\n"; exit(0); }

$release = json_decode((string)file_get_contents($root . '/RELEASE.json'), true);
if (!is_array($release) || empty($release['version'])) { fwrite(STDERR, "RELEASE.json is invalid\n"); exit(1); }
$version = (string)$release['version'];
$stamp = (string)($release['created_at'] ?? gmdate('Y-m-d\TH:i:s\Z'));
$build = (string)($release['build'] ?? 'dev');

if ($mode === 'check') {
    $copy = sys_get_temp_dir() . '/enix_inventory_check_' . bin2hex(random_bytes(4));
    mkdir($copy, 0700, true);
    foreach (['RELEASE.json', 'enix-release.json', 'meta/manifest.json', 'meta/schema.json', 'filelist.txt', 'data/security/antivirus_baseline.json'] as $rel) {
        @mkdir(dirname($copy . '/' . $rel), 0700, true);
        copy($root . '/' . $rel, $copy . '/' . $rel);
    }
    $before = [];
    foreach (SELF_GENERATED as $rel) { $before[$rel] = hash_file('sha256', $root . '/' . $rel); }
    $before['meta/schema.json'] = hash_file('sha256', $root . '/meta/schema.json');
}

// 1. meta/schema.json — baseline schema + declared post-baseline migrations.
$migrations = [];
foreach (glob($root . '/data/migrations/*') ?: [] as $path) {
    $base = basename($path);
    if (!is_file($path) || !preg_match('/^(\d{3})_.+\.(sql|php)$/i', $base, $m)) { continue; }
    $migrations[] = ['sequence' => (int)$m[1], 'file' => 'data/migrations/' . $base, 'type' => strtolower($m[2]), 'sha256' => hash_file('sha256', $path)];
}
usort($migrations, static fn(array $a, array $b): int => $a['sequence'] <=> $b['sequence']);
$schemaMeta = json_decode((string)file_get_contents($root . '/meta/schema.json'), true) ?: [];
$schemaMeta = array_replace($schemaMeta, [
    'product' => 'Enix Platform', 'release_version' => $version, 'generated_at' => $stamp,
    'migrations' => $migrations, 'latest_sequence' => $migrations ? (int)end($migrations)['sequence'] : 0,
    'merged_migrations_count' => count($migrations),
]);
// 2. post_baseline.json — declared migrations must carry the current checksums.
$declPath = $root . '/data/migrations/post_baseline.json';
if (is_file($declPath)) {
    $decl = json_decode((string)file_get_contents($declPath), true);
    foreach ((array)($decl['migrations'] ?? []) as $i => $row) {
        $p = $root . '/data/migrations/' . $row['file'];
        if (is_file($p)) { $decl['migrations'][$i]['sha256'] = hash_file('sha256', $p); }
    }
    if ($mode === 'write') { write_json($declPath, $decl); }
}
if ($mode === 'write') { write_json($root . '/meta/schema.json', $schemaMeta); }

// 3. antivirus baseline.
$baselineFiles = [];
foreach ($files as $rel) {
    if (in_array($rel, SELF_GENERATED, true)) { continue; }
    if (!in_array((string)strtok($rel, '/'), SCANNER_ROOTS, true)) { continue; }
    if (!in_array(strtolower((string)pathinfo($rel, PATHINFO_EXTENSION)), SCANNER_EXT, true)) { continue; }
    $full = $root . '/' . $rel;
    if (filesize($full) === 0) { continue; }
    $baselineFiles[$rel] = ['sha256' => hash_file('sha256', $full), 'size' => (int)filesize($full), 'mtime' => (int)filemtime($full)];
}
ksort($baselineFiles, SORT_STRING);
if ($mode === 'write') {
    write_json($root . '/data/security/antivirus_baseline.json', ['generated_at' => $stamp, 'root' => '.', 'release_version' => $version, 'files' => $baselineFiles]);
}

// 4. filelist.txt (without itself and the baseline, which are listed by the other manifests).
$listed = array_values(array_filter($files, static fn($f) => !in_array($f, ['filelist.txt', 'data/security/antivirus_baseline.json'], true)));
if ($mode === 'write') { file_put_contents($root . '/filelist.txt', implode("\n", $listed) . "\n"); }

// 5. enix-release.json and meta/manifest.json.
$hashed = [];
foreach ($files as $rel) {
    if (in_array($rel, ['enix-release.json', 'meta/manifest.json'], true)) { continue; }
    $hashed[$rel] = hash_file('sha256', $root . '/' . $rel);
}
if ($mode === 'write') {
    $enix = json_decode((string)file_get_contents($root . '/enix-release.json'), true);
    $enix['version'] = $version; $enix['target_version'] = $version;
    $enix['merged_migrations_count'] = count($migrations);
    $enix['files'] = $hashed;
    write_json($root . '/enix-release.json', $enix);
    $rows = [];
    foreach ($hashed as $rel => $hash) { $rows[] = ['path' => $rel, 'sha256' => $hash, 'size' => (int)filesize($root . '/' . $rel)]; }
    $rows[] = ['path' => 'enix-release.json', 'sha256' => hash_file('sha256', $root . '/enix-release.json'), 'size' => (int)filesize($root . '/enix-release.json')];
    usort($rows, static fn(array $a, array $b): int => strcmp($a['path'], $b['path']));
    write_json($root . '/meta/manifest.json', ['product' => 'Enix Platform', 'version' => $version, 'build' => $build, 'generated_at' => $stamp, 'clean_release' => true, 'file_count' => count($rows), 'self_excluded' => 'meta/manifest.json', 'files' => $rows]);
    echo json_encode(['artifact_files' => count($files), 'baseline_files' => count($baselineFiles), 'migrations' => count($migrations)], JSON_UNESCAPED_UNICODE) . "\n";
    exit(0);
}

// --check: compare recomputed values with the committed ones.
$drift = [];
$enix = json_decode((string)file_get_contents($root . '/enix-release.json'), true);
foreach ($hashed as $rel => $hash) { if (($enix['files'][$rel] ?? null) !== $hash) { $drift[] = 'enix-release.json: ' . $rel; } }
foreach (array_diff(array_keys((array)($enix['files'] ?? [])), array_keys($hashed)) as $rel) { $drift[] = 'enix-release.json lists missing: ' . $rel; }
$base = json_decode((string)file_get_contents($root . '/data/security/antivirus_baseline.json'), true);
foreach ($baselineFiles as $rel => $meta) { if (($base['files'][$rel]['sha256'] ?? null) !== $meta['sha256']) { $drift[] = 'baseline: ' . $rel; } }
foreach (array_diff(array_keys((array)($base['files'] ?? [])), array_keys($baselineFiles)) as $rel) { $drift[] = 'baseline lists missing: ' . $rel; }
$listedNow = array_values(array_filter(array_map('trim', explode("\n", (string)file_get_contents($root . '/filelist.txt')))));
if ($listedNow !== $listed) { $drift[] = 'filelist.txt differs'; }
foreach ($drift as $line) { echo $line . "\n"; }
echo $drift ? "INVENTORY DRIFT: " . count($drift) . " item(s)\n" : "INVENTORY OK\n";
exit($drift ? 1 : 0);
