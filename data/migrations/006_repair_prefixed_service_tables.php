<?php
/**
 * Восстановление таблиц, созданных раннером до исправления маркера {prefix}.
 *
 * Старый MigrationRunner передавал SQL вида `{prefix}support_conversations`
 * напрямую в MySQLDatabase. Адаптер принимал {prefix} за имя таблицы и создавал
 * `enix_prefixsupport_conversations`. Эта миграция создаёт корректные таблицы
 * и безопасно переносит данные из ошибочных и старых беспрефиксных вариантов.
 */

if (!method_exists($db, 'getTablePrefix')) {
    throw new RuntimeException('Драйвер БД не предоставляет префикс таблиц.');
}

$prefix = (string)$db->getTablePrefix();
if ($prefix !== '' && !preg_match('/^[A-Za-z0-9_]+$/', $prefix)) {
    throw new RuntimeException('Некорректный префикс таблиц.');
}

$quoteIdentifier = static function (string $identifier): string {
    if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $identifier)) {
        throw new RuntimeException('Некорректный SQL-идентификатор: ' . $identifier);
    }
    return '`' . $identifier . '`';
};

$tableExists = static function (string $table) use ($db): bool {
    $safe = str_replace(['\\', "'", '_', '%'], ['\\\\', "\\'", '\\_', '\\%'], $table);
    $result = $db->query("SHOW TABLES LIKE '" . $safe . "'");
    return is_object($result) && isset($result->num_rows) && (int)$result->num_rows > 0;
};

$splitSqlStatements = static function (string $sql): array {
    $statements = [];
    $buffer = '';
    $quote = null;
    $length = strlen($sql);
    for ($i = 0; $i < $length; $i++) {
        $char = $sql[$i];
        $next = $i + 1 < $length ? $sql[$i + 1] : '';
        if ($quote === null && $char === '-' && $next === '-') {
            while ($i < $length && $sql[$i] !== "\n") { $i++; }
            $buffer .= "\n";
            continue;
        }
        if ($quote === null && $char === '#') {
            while ($i < $length && $sql[$i] !== "\n") { $i++; }
            $buffer .= "\n";
            continue;
        }
        if (($char === "'" || $char === '"' || $char === '`') && ($i === 0 || $sql[$i - 1] !== '\\')) {
            $quote = $quote === null ? $char : ($quote === $char ? null : $quote);
        }
        if ($char === ';' && $quote === null) {
            if (trim($buffer) !== '') { $statements[] = trim($buffer); }
            $buffer = '';
            continue;
        }
        $buffer .= $char;
    }
    if (trim($buffer) !== '') { $statements[] = trim($buffer); }
    return $statements;
};

// Создаём правильные таблицы Support Center и Telegram независимо от того,
// была ли миграция 005 ранее ошибочно отмечена выполненной.
$supportSchema = file_get_contents(__DIR__ . '/005_support_center_telegram.sql');
if ($supportSchema === false) {
    throw new RuntimeException('Не удалось прочитать 005_support_center_telegram.sql.');
}
foreach ($splitSqlStatements(str_replace('{prefix}', $prefix, $supportSchema)) as $statement) {
    $db->query($statement);
}

// Миграция 003 страдала от той же ошибки. Создаём правильные failover-таблицы.
$failoverSchema = file_get_contents(__DIR__ . '/003_create_failover_storage.sql');
if ($failoverSchema === false) {
    throw new RuntimeException('Не удалось прочитать 003_create_failover_storage.sql.');
}
foreach ($splitSqlStatements(str_replace('{prefix}', $prefix, $failoverSchema)) as $statement) {
    $db->query($statement);
}

$logicalTables = [
    'failover_replay_log',
    'failover_id_map',
    'failover_conflicts',
    'support_conversations',
    'support_messages',
    'support_rate_limits',
    'telegram_notification_queue',
    'telegram_delivery_log',
    'telegram_webhook_updates',
    'support_delivery_queue',
    'support_delivery_log',
];

foreach ($logicalTables as $logicalTable) {
    $target = $prefix . $logicalTable;
    $sources = array_values(array_unique([
        $prefix . 'prefix' . $logicalTable, // результат старого MigrationRunner
        $logicalTable,                     // совместимость с ранними overlay-сборками
    ]));

    foreach ($sources as $source) {
        if ($source === $target || !$tableExists($source)) {
            continue;
        }
        // Сохраняем исходную таблицу как резервную. INSERT IGNORE делает
        // повторный запуск безопасным и не перезаписывает уже существующие строки.
        $db->query(
            'INSERT IGNORE INTO ' . $quoteIdentifier($target) .
            ' SELECT * FROM ' . $quoteIdentifier($source)
        );
    }
}

return true;
