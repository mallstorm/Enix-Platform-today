<?php
declare(strict_types=1);

/**
 * Enix Platform release metadata builder.
 * Rebuilds schema_current.manifest.json first, then filelist.txt and antivirus baseline.
 */
$root = dirname(__DIR__);
$releasePath = $root . '/RELEASE.json';
$release = is_file($releasePath) ? json_decode((string)file_get_contents($releasePath), true) : [];
if (!is_array($release)) { $release = []; }
$version = (string)($release['version'] ?? 'dev');

// 1. Generate the ordered schema manifest before hashing release files.
$migrations = [];
foreach (glob($root . '/data/migrations/*') ?: [] as $path) {
    $base = basename($path);
    if (!is_file($path) || !preg_match('/^(\d{3})_.+\.(sql|php)$/i', $base, $m)) { continue; }
    $migrations[] = [
        'sequence' => (int)$m[1],
        'file' => 'data/migrations/' . $base,
        'type' => strtolower((string)$m[2]),
        'sha256' => hash_file('sha256', $path),
    ];
}
usort($migrations, static fn(array $a, array $b): int => $a['sequence'] <=> $b['sequence']);
$schemaManifest = [
    'product' => 'Enix Platform',
    'release_version' => $version,
    'generated_at' => date('Y-m-d H:i:s'),
    'install_strategy' => 'install/schema_1_8_00.sql + bundled migration ledger baseline',
    'mysql_base_schemas' => ['install/schema_1_8_00.sql'],
    'migrations' => $migrations,
    'latest_sequence' => $migrations ? (int)end($migrations)['sequence'] : 0,
    'merged_migrations_count' => count($migrations),
    'note_ru' => 'Чистый установщик применяет слитую schema_1_8_00.sql и регистрирует поставляемые миграции в ledger без повторного выполнения. После установки pending_count=0 и changed_count=0.',
];
file_put_contents($root . '/install/schema_current.manifest.json', json_encode($schemaManifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n");

// 2. Generate a neutral file inventory and antivirus baseline.
$excludeExact = [
    'data/config.php', 'data/config.enc', 'data/security/antivirus_baseline.json', 'filelist.txt',
    'database/backup.sql', 'database/sqlite/emergency.sqlite', 'database/sqlite/emergency.sqlite.enc',
    'cache/maintenance-last-run.txt',
];
$runtimeDataRoots = [
    'cache', 'diagnostics', 'exports', 'extensions', 'failover', 'keys', 'locks', 'logs',
    'media_center', 'quarantine', 'rss_inbound', 'runtime', 'sqlite', 'support_uploads',
    'system', 'updates', 'uptime_gate',
];
$excludePrefixes = ['.git/', 'build/', 'dist/'];
$excludeSuffixes = ['.pyc', '.pyo', '.log', '.tmp', '.bak', '.old', '.orig', '~'];
$normalize = static fn(string $path): string => str_replace('\\', '/', $path);
$relative = static function(string $full) use ($root, $normalize): string {
    $rootNorm = rtrim($normalize($root), '/'); $fullNorm = $normalize($full);
    return str_starts_with($fullNorm, $rootNorm . '/') ? substr($fullNorm, strlen($rootNorm) + 1) : $fullNorm;
};
$shouldSkip = static function(string $rel) use ($excludeExact, $excludePrefixes, $excludeSuffixes, $runtimeDataRoots): bool {
    if (in_array($rel, $excludeExact, true)) { return true; }
    foreach ($excludePrefixes as $prefix) { if (str_starts_with($rel, $prefix)) { return true; } }
    if (str_contains($rel, '/__pycache__/') || str_starts_with($rel, '__pycache__/')) { return true; }
    foreach ($excludeSuffixes as $suffix) { if (str_ends_with($rel, $suffix)) { return true; } }
    if (str_starts_with($rel, 'uploads/') && basename($rel) !== '.htaccess') { return true; }
    if (str_starts_with($rel, 'data/')) {
        $parts = explode('/', $rel, 3);
        $bucket = $parts[1] ?? '';
        if (in_array($bucket, $runtimeDataRoots, true) && basename($rel) !== '.htaccess') { return true; }
    }
    return false;
};
$files = [];
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
foreach ($it as $info) {
    if (!$info instanceof SplFileInfo || !$info->isFile()) { continue; }
    $rel = $relative($info->getPathname());
    if ($shouldSkip($rel)) { continue; }
    $files[] = $rel;
}
sort($files, SORT_STRING);
file_put_contents($root . '/filelist.txt', implode("\n", $files) . "\n");
$scannerRoots = ['admin','core','templates','assets','data','install','agents','workers','cron'];
$allowedExt = ['php','phtml','inc','js','css','html','htm','sql','json','svg','mq4','mq5','py','txt','bat','service'];
$baselineFiles = [];
foreach ($files as $rel) {
    $top = strtok($rel, '/');
    if (!in_array((string)$top, $scannerRoots, true)) { continue; }
    $ext = strtolower((string)pathinfo($rel, PATHINFO_EXTENSION));
    if (!in_array($ext, $allowedExt, true)) { continue; }
    $full = $root . '/' . $rel;
    if (!is_file($full) || filesize($full) === 0) { continue; }
    $baselineFiles[$rel] = ['sha256'=>hash_file('sha256',$full),'size'=>(int)filesize($full),'mtime'=>(int)filemtime($full)];
}
ksort($baselineFiles, SORT_STRING);
$baseline = ['generated_at'=>date('Y-m-d H:i:s'),'root'=>'.','release_version'=>$version,'files'=>$baselineFiles];
@mkdir($root . '/data/security', 0755, true);
file_put_contents($root . '/data/security/antivirus_baseline.json', json_encode($baseline, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n");

echo json_encode(['release_version'=>$version,'filelist_count'=>count($files),'antivirus_baseline_count'=>count($baselineFiles),'migration_count'=>count($migrations),'latest_migration'=>$schemaManifest['latest_sequence']], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
