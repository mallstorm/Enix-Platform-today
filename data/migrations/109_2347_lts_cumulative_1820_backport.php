<?php
/**
 * ENIX CMS 2.3.47 LTS — cumulative 1.8.20 feature backport.
 *
 * Idempotent update-only migration for live 2.3.46 installations.
 * It creates missing tables required by backported services, but never drops
 * existing tables or user data.
 */
$root = defined('ROOT_DIR') ? ROOT_DIR : dirname(__DIR__, 2);
$schemaFile = $root . '/install/schema_1_8_00.sql';
if (!is_file($schemaFile)) {
    throw new RuntimeException('Не найден install/schema_1_8_00.sql для backport schema bootstrap.');
}
$prefix = method_exists($db, 'getTablePrefix') ? (string)$db->getTablePrefix() : '';
if ($prefix !== '' && !preg_match('/^[A-Za-z0-9_]+$/', $prefix)) {
    throw new RuntimeException('Некорректный префикс таблиц.');
}
$schema = (string)file_get_contents($schemaFile);
$schema = preg_replace('/^\s*DROP\s+TABLE\s+IF\s+EXISTS\s+`?\{prefix\}[A-Za-z0-9_]+`?\s*;\s*/mi', '', $schema) ?? $schema;
$schema = preg_replace('/^\s*INSERT\s+INTO\s+`?\{prefix\}migrations`[\s\S]*?;\s*/mi', '', $schema) ?? $schema;
$schema = str_replace('CREATE TABLE `{prefix}', 'CREATE TABLE IF NOT EXISTS `{prefix}', $schema);
$schema = str_replace('CREATE TABLE {prefix}', 'CREATE TABLE IF NOT EXISTS {prefix}', $schema);
$schema = str_replace('{prefix}', $prefix, $schema);
$split = static function (string $sql): array {
    $statements = [];
    $buffer = '';
    $quote = null;
    $len = strlen($sql);
    for ($i = 0; $i < $len; $i++) {
        $ch = $sql[$i];
        $next = $i + 1 < $len ? $sql[$i + 1] : '';
        if ($quote === null && $ch === '-' && $next === '-') {
            while ($i < $len && $sql[$i] !== "\n") { $i++; }
            $buffer .= "\n";
            continue;
        }
        if ($quote === null && $ch === '#') {
            while ($i < $len && $sql[$i] !== "\n") { $i++; }
            $buffer .= "\n";
            continue;
        }
        if (($ch === "'" || $ch === '"' || $ch === '`') && ($i === 0 || $sql[$i - 1] !== '\\')) {
            $quote = $quote === null ? $ch : ($quote === $ch ? null : $quote);
        }
        if ($ch === ';' && $quote === null) {
            if (trim($buffer) !== '') { $statements[] = trim($buffer); }
            $buffer = '';
            continue;
        }
        $buffer .= $ch;
    }
    if (trim($buffer) !== '') { $statements[] = trim($buffer); }
    return $statements;
};
$executed = 0;
foreach ($split($schema) as $statement) {
    $trim = trim($statement);
    if ($trim === '' || stripos($trim, 'SET FOREIGN_KEY_CHECKS') === 0 || stripos($trim, 'SET NAMES') === 0) {
        continue;
    }
    try {
        $db->query($trim);
        $executed++;
    } catch (Throwable $e) {
        $msg = strtolower($e->getMessage());
        $code = (int)$e->getCode();
        // Existing tables/keys/columns are expected on upgraded 2.3.46 hosts.
        if ($code === 1050 || str_contains($msg, 'already exists') || str_contains($msg, 'duplicate')) {
            continue;
        }
        throw $e;
    }
}
foreach ([
    'data/extensions', 'data/extensions/packages', 'data/extensions/staging', 'data/extensions/logs', 'data/extensions/trash',
    'data/locks', 'data/module_contracts', 'data/diagnostics/reports', 'data/diagnostics/cleanup-plans', 'data/quarantine',
    'extensions/vendor', 'cron'
] as $rel) {
    $dir = $root . '/' . $rel;
    if (!is_dir($dir)) { @mkdir($dir, 0755, true); }
    if (str_starts_with($rel, 'data/') && !is_file($dir . '/.htaccess')) {
        @file_put_contents($dir . '/.htaccess', "Deny from all\n");
    }
}
// Mark bridge in settings where possible. Never fail update because of this marker.
try {
    $db->query("CREATE TABLE IF NOT EXISTS {settings} (`key` VARCHAR(190) NOT NULL PRIMARY KEY, `value` LONGTEXT NULL, `type` VARCHAR(50) NULL, `group_name` VARCHAR(100) NULL, `description` TEXT NULL, `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $db->query("INSERT INTO {settings} (`key`, `value`, `type`, `group_name`, `description`) VALUES ('cms_lts_backport_version', '2.3.47-lts-backport-1.8.20', 'string', 'system', 'ENIX CMS 2.3 LTS cumulative 1.8.20 backport') ON DUPLICATE KEY UPDATE `value`=VALUES(`value`), `updated_at`=CURRENT_TIMESTAMP");
} catch (Throwable $e) {}
return true;
