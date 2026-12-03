<?php
declare(strict_types=1);

/**
 * Builds a files-only update package for the admin Update Center.
 *
 * The package contains every artifact file that changed between BASE_REF and
 * the working tree's HEAD, files deleted since BASE_REF in remove_files, and a
 * strict enix-release.json manifest (exact SHA-256 inventory, update_class
 * files_only, local-owner signature — the site owner confirms it with the
 * separate checkbox in the Update Center). Runtime data paths are never
 * shipped.
 *
 * Usage:
 *   php tools/build_update_package.php BASE_REF OUT.zip [--source=2.3.56,2.3.55] [--id=suffix] [--title="..."]
 */

$root = dirname(__DIR__);
$args = array_slice($argv, 1);
$positional = array_values(array_filter($args, static fn(string $a): bool => !str_starts_with($a, '--')));
$options = [];
foreach ($args as $arg) {
    if (preg_match('/^--([a-z_-]+)=(.*)$/', $arg, $m)) {
        $options[$m[1]] = $m[2];
    }
}
if (count($positional) < 2) {
    fwrite(STDERR, "usage: php tools/build_update_package.php BASE_REF OUT.zip [--source=2.3.56] [--id=suffix] [--title=...]\n");
    exit(2);
}
[$baseRef, $out] = $positional;

$run = static function (string $cmd) use ($root): string {
    $output = [];
    $code = 0;
    exec('cd ' . escapeshellarg($root) . ' && ' . $cmd . ' 2>&1', $output, $code);
    if ($code !== 0) {
        fwrite(STDERR, "command failed: {$cmd}\n" . implode("\n", $output) . "\n");
        exit(1);
    }
    return implode("\n", $output);
};

$release = json_decode((string)file_get_contents($root . '/RELEASE.json'), true);
if (!is_array($release) || empty($release['version'])) {
    fwrite(STDERR, "RELEASE.json is invalid\n");
    exit(1);
}
$version = (string)$release['version'];
$branch = preg_match('/^(\d+\.\d+)/', $version, $m) ? $m[1] : $version;

// Current artifact file list (same allowlist as the clean installation ZIP).
$artifact = array_values(array_filter(array_map('trim', explode("\n", $run('php tools/refresh_release_inventory.php --list')))));
$artifactSet = array_fill_keys($artifact, true);

// Artifact file list at BASE_REF (to know which deleted files were shipped there).
$baseFilelist = array_filter(array_map('trim', explode("\n", $run('git show ' . escapeshellarg($baseRef . ':filelist.txt')))));
$baseSet = array_fill_keys($baseFilelist, true);

$changed = array_filter(array_map('trim', explode("\n", $run('git diff --name-only --diff-filter=ACMRT ' . escapeshellarg($baseRef) . ' HEAD'))));
$deleted = array_filter(array_map('trim', explode("\n", $run('git diff --name-only --diff-filter=D ' . escapeshellarg($baseRef) . ' HEAD'))));
// Renames: old paths count as deleted.
foreach (array_filter(array_map('trim', explode("\n", $run('git diff --name-status --diff-filter=R ' . escapeshellarg($baseRef) . ' HEAD')))) as $line) {
    $parts = preg_split('/\t+/', $line);
    if (isset($parts[1])) {
        $deleted[] = $parts[1];
    }
}

$isRuntime = static fn(string $path): bool => str_starts_with($path, 'data/') && !str_starts_with($path, 'data/migrations/');
$manifestNames = ['enix-release.json', 'release.json', 'manifest.json', 'meta/manifest.json'];

$files = [];
foreach ($changed as $path) {
    if (!isset($artifactSet[$path]) || $isRuntime($path) || in_array($path, $manifestNames, true)) {
        continue;
    }
    $files[] = $path;
}
// Release markers always travel with the package.
foreach (['RELEASE.json', 'filelist.txt'] as $marker) {
    if (isset($artifactSet[$marker]) && !in_array($marker, $files, true)) {
        $files[] = $marker;
    }
}
sort($files);

$remove = [];
foreach (array_unique($deleted) as $path) {
    if (isset($baseSet[$path]) && !isset($artifactSet[$path]) && !$isRuntime($path)) {
        $remove[] = $path;
    }
}
sort($remove);

$inventory = [];
foreach ($files as $path) {
    $absolute = $root . '/' . $path;
    if (!is_file($absolute)) {
        fwrite(STDERR, "missing file: {$path}\n");
        exit(1);
    }
    $inventory[$path] = hash_file('sha256', $absolute);
}

$sources = array_values(array_filter(array_map('trim', explode(',', (string)($options['source'] ?? $version)))));
$suffix = preg_replace('/[^A-Za-z0-9_.-]/', '', (string)($options['id'] ?? gmdate('Ymd-His'))) ?: gmdate('Ymd-His');
$commit = trim($run('git rev-parse --short HEAD'));
$log = array_filter(array_map('trim', explode("\n", $run('git log --format=%s ' . escapeshellarg($baseRef) . '..HEAD'))));

$manifest = [
    'name' => 'Enix Platform update package',
    'title' => (string)($options['title'] ?? ('Enix Platform ' . $version . ' — обновление ' . $suffix)),
    'summary' => 'Files-only update: ' . count($inventory) . ' files, ' . count($remove) . ' removed. Built from ' . $baseRef . '..' . $commit . '.',
    'package_id' => 'enix-platform-' . $version . '-update-' . $suffix,
    'package_type' => 'hotfix',
    'clean_release' => false,
    'version' => $version,
    'revision' => (string)($release['revision'] ?? ''),
    'build' => (string)($release['build'] ?? ''),
    'source_version' => $sources,
    'target_version' => $version,
    'release_branch' => $branch,
    'target_branch' => $branch,
    'branch' => $branch,
    'min_php' => '8.1',
    'max_php' => '8.5',
    'required_extensions' => ['json', 'mbstring'],
    'files' => $inventory,
    'remove_files' => $remove,
    'migrations' => [],
    'affected_tables' => [],
    'required_free_disk' => 67108864,
    'estimated_operation_class' => 'small',
    'rollback_strategy' => 'file_snapshot',
    'update_class' => 'files_only',
    'source_commit' => $commit,
    'base_ref' => $baseRef,
    'changes' => array_values($log),
    'signature' => ['algorithm' => 'local-owner', 'key_id' => 'site-owner', 'value' => 'explicit-confirmation'],
];

$work = sys_get_temp_dir() . '/enix_update_pkg_' . bin2hex(random_bytes(4));
mkdir($work, 0755, true);
foreach ($files as $path) {
    $target = $work . '/' . $path;
    if (!is_dir(dirname($target))) {
        mkdir(dirname($target), 0755, true);
    }
    copy($root . '/' . $path, $target);
}
file_put_contents($work . '/enix-release.json', json_encode($manifest, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) . "\n");

if (!str_starts_with($out, '/')) {
    $out = getcwd() . '/' . $out;
}
@unlink($out);
$zip = new ZipArchive();
if ($zip->open($out, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
    fwrite(STDERR, "cannot create {$out}\n");
    exit(1);
}
$zip->addFile($work . '/enix-release.json', 'enix-release.json');
foreach ($files as $path) {
    $zip->addFile($work . '/' . $path, $path);
}
$zip->close();

$rm = static function (string $dir) use (&$rm): void {
    foreach (scandir($dir) ?: [] as $item) {
        if ($item === '.' || $item === '..') { continue; }
        $p = $dir . '/' . $item;
        is_dir($p) ? $rm($p) : @unlink($p);
    }
    @rmdir($dir);
};
$rm($work);

echo json_encode([
    'package' => $out,
    'package_id' => $manifest['package_id'],
    'files' => count($inventory),
    'remove_files' => $remove,
    'source_version' => $sources,
    'sha256' => hash_file('sha256', $out),
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) . "\n";
