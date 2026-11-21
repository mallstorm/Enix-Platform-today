<?php
declare(strict_types=1);

/**
 * Rebuilds every release inventory in the correct order:
 *   1. tools/build_release.php  -> install/schema_current.manifest.json, filelist.txt, antivirus baseline
 *   2. enix-release.json["files"] and meta/manifest.json (hashes + counts)
 *
 * Usage: php tools/refresh_release_inventory.php
 * Run on a clean tree (no data/logs, no runtime state) right before packaging.
 */
$root = dirname(__DIR__);
passthru(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($root . '/tools/build_release.php'), $rc);
if ($rc !== 0) {
    fwrite(STDERR, "build_release.php failed\n");
    exit(1);
}

$list = array_values(array_filter(array_map('trim', explode("\n", (string)file_get_contents($root . '/filelist.txt')))));
$self = ['enix-release.json', 'meta/manifest.json'];
$files = [];
foreach ($list as $rel) {
    if (in_array($rel, $self, true) || !is_file($root . '/' . $rel)) { continue; }
    $files[$rel] = hash_file('sha256', $root . '/' . $rel);
}
// Files that build_release excludes from filelist but the release manifests do cover.
foreach (['filelist.txt', 'data/security/antivirus_baseline.json'] as $rel) {
    if (is_file($root . '/' . $rel)) { $files[$rel] = hash_file('sha256', $root . '/' . $rel); }
}
ksort($files, SORT_STRING);

$release = json_decode((string)file_get_contents($root . '/enix-release.json'), true);
if (!is_array($release)) { fwrite(STDERR, "enix-release.json is invalid\n"); exit(1); }
$schema = json_decode((string)file_get_contents($root . '/install/schema_current.manifest.json'), true);
$release['merged_migrations_count'] = (int)($schema['merged_migrations_count'] ?? $release['merged_migrations_count'] ?? 0);
$release['files'] = $files;
file_put_contents($root . '/enix-release.json', json_encode($release, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n");

$manifest = json_decode((string)file_get_contents($root . '/meta/manifest.json'), true);
if (!is_array($manifest)) { fwrite(STDERR, "meta/manifest.json is invalid\n"); exit(1); }
$rows = [];
foreach ($files as $rel => $hash) {
    $rows[] = ['path' => $rel, 'sha256' => $hash, 'size' => (int)filesize($root . '/' . $rel)];
}
$rows[] = ['path' => 'enix-release.json', 'sha256' => hash_file('sha256', $root . '/enix-release.json'), 'size' => (int)filesize($root . '/enix-release.json')];
usort($rows, static fn(array $a, array $b): int => strcmp($a['path'], $b['path']));
$release2 = json_decode((string)file_get_contents($root . '/RELEASE.json'), true);
$manifest['version'] = (string)($release2['version'] ?? $manifest['version']);
$manifest['build'] = (string)($release2['build'] ?? $manifest['build']);
$manifest['generated_at'] = (string)($release2['created_at'] ?? gmdate('Y-m-d\TH:i:s\Z'));
$manifest['file_count'] = count($rows);
$manifest['files'] = $rows;
file_put_contents($root . '/meta/manifest.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n");

echo json_encode(['inventory_files' => count($files), 'manifest_file_count' => $manifest['file_count']], JSON_UNESCAPED_UNICODE) . "\n";
