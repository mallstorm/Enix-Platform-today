<?php
$root = dirname(__DIR__);
$sqlite = file_get_contents($root . '/core/Database/SQLiteDatabase.php');
$worker = file_get_contents($root . '/core/Database/FailoverMirrorWorker.php');
$database = file_get_contents($root . '/core/Database/FailoverDatabase.php');
$assert = static function (bool $ok, string $message): void {
    if (!$ok) { fwrite(STDERR, "FAIL: {$message}\n"); exit(1); }
};
$assert(is_string($sqlite) && str_contains($sqlite, "meta_key LIKE 'table_schema:%'"), 'logical table list reads schema catalog');
$assert(str_contains((string)$sqlite, 'array_keys($tables)'), 'row and schema table sets are unified');
$assert(substr_count((string)$worker, "Не удалось получить schema MySQL для обязательной таблицы") >= 2, 'authoritative refresh refuses missing schema');
$assert(str_contains((string)$database, 'RECOVERY_REBUILD_PENDING'), 'expected rebuild continuation has a dedicated code');
$assert(str_contains((string)$database, "'repair_queued' => true"), 'expected repair is returned as successful continuation');
echo "failover_empty_table_catalog_static_smoke: OK\n";
