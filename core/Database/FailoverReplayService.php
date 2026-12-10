<?php
/**
 * Enix Platform Failover Storage - replay emergency outbox into MySQL.
 */
namespace Enix\Database;

use RuntimeException;

class FailoverReplayService
{
    private MySQLDatabase $mysql;
    private FailoverOutbox $outbox;
    private array $foreignKeys;
    /** @var string[]|null */
    private ?array $logicalTables = null;
    private string $conflictPolicy;

    public function __construct(MySQLDatabase $mysql, FailoverOutbox $outbox, array $foreignKeys = [], string $conflictPolicy = 'sqlite_wins')
    {
        $this->mysql = $mysql;
        $this->outbox = $outbox;
        $discovered = [];
        try {
            $discovered = $mysql->listForeignKeyMap();
        } catch (\Throwable $e) {
            // Some legacy schemas do not expose FK metadata. Naming fallback
            // and explicit configuration still keep replay operational.
            $discovered = [];
        }
        // Explicit installation mapping wins over schema discovery, while
        // discovery wins over conservative legacy defaults.
        $this->foreignKeys = array_replace($this->defaultForeignKeys(), $discovered, $foreignKeys);
        $policy = strtolower(trim($conflictPolicy));
        $this->conflictPolicy = in_array($policy, ['sqlite_wins', 'mysql_wins', 'manual'], true) ? $policy : 'sqlite_wins';
    }

    public function replay(int $batchSize = 500): array
    {
        $this->ensureSupportTables();
        $summary = [
            'applied' => 0, 'conflicts' => 0, 'deferred' => 0, 'errors' => 0, 'passes' => 0,
            'auto_resolved' => 0, 'auto_kept_sqlite' => 0, 'auto_kept_mysql' => 0, 'auto_quarantined' => 0,
            'auto_idempotent_schema' => 0, 'auto_duplicate_limiter' => 0,
        ];

        // Re-prove narrowly supported duplicates previously blocked for manual review.
        // Other conflicts remain subject to the existing replay policy.
        $this->resolveBlockedIdempotentEvents(max(500, min(5000, $batchSize * 4)), $summary);

        $includeConflicts = $this->conflictPolicy !== 'manual';
        $remaining = $this->outbox->replayable($batchSize, $includeConflicts);
        $maxPasses = 12;

        while (!empty($remaining) && $summary['passes'] < $maxPasses) {
            $summary['passes']++;
            $progress = 0;
            foreach ($remaining as $event) {
                $eventId = (string)($event['event_id'] ?? '');
                if ($eventId === '') {
                    continue;
                }
                $existingStatus = (string)($event['_outbox_status'] ?? $this->outbox->getStatus($eventId));
                unset($event['_outbox_status']);
                try {
                    if ($this->wasApplied($eventId)) {
                        $this->outbox->mark($eventId, 'applied', 'already_applied');
                        $summary['applied']++;
                        $progress++;
                        continue;
                    }
                    if ($existingStatus === 'conflict' && $this->conflictPolicy !== 'manual') {
                        try {
                            $this->applyAutomaticResolution($event, 'previously_blocked_conflict', $summary);
                            $progress++;
                        } catch (FailoverReplayDeferredException $e) {
                            $this->outbox->mark($eventId, 'pending', $e->getMessage());
                            $summary['deferred']++;
                        } catch (\Throwable $e) {
                            $this->quarantineUnreplayableEvent($event, 'auto_resolution_failed: ' . $e->getMessage(), $summary);
                        }
                        continue;
                    }
                    $this->applyAndRecordEvent($event);
                    $this->outbox->mark($eventId, 'applied');
                    $summary['applied']++;
                    $progress++;
                } catch (FailoverReplayDeferredException $e) {
                    $this->outbox->mark($eventId, 'pending', $e->getMessage());
                    $summary['deferred']++;
                } catch (FailoverReplayConflictException $e) {
                    $this->recordConflict($event, $e->getMessage());
                    $summary['conflicts']++;
                    if ($this->conflictPolicy === 'manual') {
                        $this->outbox->mark($eventId, 'conflict', $e->getMessage());
                    } else {
                        try {
                            $this->applyAutomaticResolution($event, $e->getMessage(), $summary);
                        } catch (FailoverReplayDeferredException $deferred) {
                            $this->outbox->mark($eventId, 'pending', $deferred->getMessage());
                            $summary['deferred']++;
                        } catch (\Throwable $autoError) {
                            $this->quarantineUnreplayableEvent($event, 'auto_resolution_failed: ' . $autoError->getMessage(), $summary);
                        }
                    }
                    $progress++;
                } catch (\Throwable $e) {
                    if ($this->acknowledgeIdenticalLimiterAttempt($event, $e->getMessage(), $summary)
                        || $this->acknowledgeIdempotentSchemaAlreadyPresent($event, $e->getMessage(), $summary)) {
                        $progress++;
                        continue;
                    }
                    if ($this->conflictPolicy === 'manual') {
                        $this->outbox->mark($eventId, 'pending', 'replay_error: ' . $e->getMessage());
                        $summary['errors']++;
                    } else {
                        $this->quarantineUnreplayableEvent($event, 'replay_error: ' . $e->getMessage(), $summary);
                        $progress++;
                    }
                }
            }
            if ($progress === 0) {
                break;
            }
            $remaining = $this->outbox->replayable($batchSize, $includeConflicts);
        }

        $summary['pending'] = $this->outbox->countPending();
        $summary['conflicts_total'] = $this->outbox->countConflicts();
        return $summary;
    }

    /**
     * Verify the actual MySQL effects of every acknowledged emergency event
     * before SQLite is refreshed from MySQL and the active role is switched.
     * This prevents a replay-log-only success from hiding a missing row change.
     *
     * @return array<string,mixed>
     */
    public function verifyAppliedEvents(int $limit = 10000): array
    {
        $this->ensureSupportTables();
        $events = $this->outbox->eventsWithStatus(['applied'], max(1, $limit));
        $summary = [
            'checked' => 0,
            'ledger_verified' => 0,
            'terminal_checked' => 0,
            'terminal_verified' => 0,
            'superseded' => 0,
            'table_fallback' => 0,
            'log_only' => 0,
            'errors' => [],
        ];

        // A replay stream is an ordered mutation log. Verifying every historical
        // row image against the current MySQL row is incorrect: a later update
        // or delete legitimately supersedes the earlier state. First validate
        // the durable replay ledger for every acknowledged event, then verify
        // only the final deterministic state of each touched row.
        $opaqueTables = [];
        foreach ($events as $event) {
            $summary['checked']++;
            $eventId = (string)($event['event_id'] ?? '');
            $table = (string)($event['table'] ?? '');
            $operation = strtolower(trim((string)($event['operation'] ?? '')));
            try {
                if ($eventId === '') {
                    throw new RuntimeException('У события отсутствует event_id.');
                }
                $log = $this->mysql->findOne('failover_replay_log', ['event_id' => $eventId]);
                if (!is_array($log)) {
                    throw new RuntimeException('Событие отсутствует в failover_replay_log.');
                }
                $expectedHash = (string)($event['checksum'] ?? '');
                $actualHash = (string)($log['payload_hash'] ?? '');
                if ($expectedHash === '' || !hash_equals($expectedHash, $actualHash)) {
                    throw new RuntimeException('Контрольная сумма события не совпадает с журналом replay.');
                }
                if ((string)($log['entity_table'] ?? '') !== $table
                    || strtolower((string)($log['operation'] ?? '')) !== $operation
                ) {
                    throw new RuntimeException('Тип или таблица события не совпадает с журналом replay.');
                }
                $summary['ledger_verified']++;

                if (in_array($operation, ['raw_sql', 'schema_touch'], true)) {
                    $summary['log_only']++;
                    // Arbitrary SQL can change any row in the table. The replay
                    // ledger proves execution, while the mandatory full mirror
                    // rebuild verifies the resulting table as a whole.
                    if ($table !== '') {
                        $opaqueTables[$table] = true;
                    }
                    continue;
                }
                if ($this->eventVerificationTargets($event) === []) {
                    if ($table !== '') {
                        $opaqueTables[$table] = true;
                    }
                    $summary['table_fallback']++;
                }
            } catch (\Throwable $e) {
                $summary['errors'][] = [
                    'event_id' => $eventId,
                    'table' => $table,
                    'operation' => $operation,
                    'stage' => 'ledger',
                    'error' => $e->getMessage(),
                ];
            }
        }

        $targets = [];
        foreach ($events as $event) {
            $table = (string)($event['table'] ?? '');
            $operation = strtolower(trim((string)($event['operation'] ?? '')));
            if ($table === '' || isset($opaqueTables[$table])
                || in_array($operation, ['raw_sql', 'schema_touch'], true)
            ) {
                continue;
            }
            foreach ($this->eventVerificationTargets($event) as $target) {
                $key = (string)($target['key'] ?? '');
                if ($key === '') {
                    continue;
                }
                if (isset($targets[$key])) {
                    $summary['superseded']++;
                    $targets[$key] = $this->mergeTerminalTargets($targets[$key], $target);
                } else {
                    $targets[$key] = $target;
                }
            }
        }

        foreach ($targets as $target) {
            $summary['terminal_checked']++;
            try {
                $this->verifyTerminalTarget($target);
                $summary['terminal_verified']++;
            } catch (\Throwable $e) {
                $summary['errors'][] = [
                    'event_id' => (string)($target['event_id'] ?? ''),
                    'table' => (string)($target['table'] ?? ''),
                    'operation' => (string)($target['operation'] ?? ''),
                    'row_id' => $target['row_id'] ?? null,
                    'stage' => 'terminal_state',
                    'error' => $e->getMessage(),
                ];
            }
        }

        $summary['ok'] = $summary['errors'] === [];
        return $summary;
    }

    /**
     * Convert one ordered event into row-level final-state assertions. Returning
     * an empty list means that the event cannot be verified portably and must be
     * covered by the full touched-table rebuild/checksum instead.
     *
     * @return array<int,array<string,mixed>>
     */
    private function eventVerificationTargets(array $event): array
    {
        $table = $this->sanitizeIdentifier((string)($event['table'] ?? ''));
        $operation = strtolower(trim((string)($event['operation'] ?? '')));
        $data = is_array($event['data'] ?? null) ? $event['data'] : [];
        $conditions = is_array($event['conditions'] ?? null) ? $event['conditions'] : [];
        $meta = is_array($event['meta'] ?? null) ? $event['meta'] : [];
        $context = is_array($event['_outbox_context'] ?? null) ? $event['_outbox_context'] : [];
        if (is_array($context['final_data'] ?? null)) {
            $data = $context['final_data'];
        }
        if (is_array($context['final_conditions'] ?? null)) {
            $conditions = $context['final_conditions'];
        }
        if (is_array($context['final_meta'] ?? null)) {
            $meta = array_replace_recursive($meta, $context['final_meta']);
        }
        $eventId = (string)($event['event_id'] ?? '');
        $targets = [];

        if ($operation === 'insert') {
            if (!array_key_exists('id', $data) || !is_numeric($data['id'])) {
                return [];
            }
            $expected = $this->translateRowForVerification($table, $data);
            $rowId = (int)($expected['id'] ?? 0);
            if ($rowId <= 0) {
                return [];
            }
            return [[
                'key' => $table . ':id:' . $rowId,
                'event_id' => $eventId,
                'table' => $table,
                'operation' => 'upsert',
                'row_id' => $rowId,
                'expected' => $expected,
            ]];
        }

        if ($operation === 'update') {
            // Verify only the columns written by this UPDATE. A full row image
            // contains database-managed columns (for example updated_at with
            // ON UPDATE CURRENT_TIMESTAMP) whose final MySQL value is allowed
            // to differ from the SQLite snapshot even when replay succeeded.
            $writeSet = $this->translateRowForVerification($table, $data);
            unset($writeSet['id']);
            if ($writeSet === []) {
                return [];
            }
            $afterRows = is_array($meta['after_rows'] ?? null) ? $meta['after_rows'] : [];
            foreach ($afterRows as $snapshot) {
                if (!isset($snapshot['id']) || !is_numeric($snapshot['id'])) {
                    continue;
                }
                $rowId = $this->translateId($table, (int)$snapshot['id']);
                if ($rowId <= 0) {
                    continue;
                }
                $targets[] = [
                    'key' => $table . ':id:' . $rowId,
                    'event_id' => $eventId,
                    'table' => $table,
                    'operation' => 'upsert',
                    'row_id' => $rowId,
                    'expected' => array_replace(['id' => $rowId], $writeSet),
                ];
            }
            if ($targets !== []) {
                return $targets;
            }
            if (count($conditions) === 1 && array_key_exists('id', $conditions) && is_numeric($conditions['id'])) {
                $rowId = $this->translateId($table, (int)$conditions['id']);
                return [[
                    'key' => $table . ':id:' . $rowId,
                    'event_id' => $eventId,
                    'table' => $table,
                    'operation' => 'upsert',
                    'row_id' => $rowId,
                    'expected' => array_replace(['id' => $rowId], $writeSet),
                ]];
            }
            return [];
        }

        if ($operation === 'delete') {
            $affected = is_array($meta['affected_rows'] ?? null) ? $meta['affected_rows'] : [];
            foreach ($affected as $snapshot) {
                if (!isset($snapshot['id']) || !is_numeric($snapshot['id'])) {
                    continue;
                }
                $rowId = $this->translateId($table, (int)$snapshot['id']);
                if ($rowId <= 0) {
                    continue;
                }
                $targets[] = [
                    'key' => $table . ':id:' . $rowId,
                    'event_id' => $eventId,
                    'table' => $table,
                    'operation' => 'delete',
                    'row_id' => $rowId,
                ];
            }
            if ($targets !== []) {
                return $targets;
            }
            if (count($conditions) === 1 && array_key_exists('id', $conditions) && is_numeric($conditions['id'])) {
                $rowId = $this->translateId($table, (int)$conditions['id']);
                return [[
                    'key' => $table . ':id:' . $rowId,
                    'event_id' => $eventId,
                    'table' => $table,
                    'operation' => 'delete',
                    'row_id' => $rowId,
                ]];
            }
            return [];
        }

        return [];
    }

    /**
     * Merge ordered final-state assertions for the same row. Later UPDATE
     * write-sets override only the columns they actually changed, preserving
     * deterministic fields written by an earlier INSERT/UPDATE. DELETE resets
     * the row state; a later upsert after DELETE starts a new state.
     *
     * @param array<string,mixed> $previous
     * @param array<string,mixed> $next
     * @return array<string,mixed>
     */
    private function mergeTerminalTargets(array $previous, array $next): array
    {
        $nextOperation = (string)($next['operation'] ?? '');
        $previousOperation = (string)($previous['operation'] ?? '');
        if ($nextOperation === 'delete' || $previousOperation === 'delete') {
            return $next;
        }
        $previousExpected = is_array($previous['expected'] ?? null) ? $previous['expected'] : [];
        $nextExpected = is_array($next['expected'] ?? null) ? $next['expected'] : [];
        $next['expected'] = array_replace($previousExpected, $nextExpected);
        return $next;
    }

    /** @param array<string,mixed> $target */
    private function verifyTerminalTarget(array $target): void
    {
        $table = $this->sanitizeIdentifier((string)($target['table'] ?? ''));
        $rowId = (int)($target['row_id'] ?? 0);
        if ($rowId <= 0) {
            throw new RuntimeException('Не удалось определить итоговый идентификатор строки.');
        }
        $row = $this->mysql->findOne($table, ['id' => $rowId]);
        if ((string)($target['operation'] ?? '') === 'delete') {
            if ($row !== null) {
                throw new RuntimeException('DELETE не подтверждён для id=' . $rowId . '.');
            }
            return;
        }
        $expected = is_array($target['expected'] ?? null) ? $target['expected'] : [];
        if (!is_array($row)) {
            throw new RuntimeException('Итоговая строка id=' . $rowId . ' отсутствует в MySQL.');
        }
        $mismatches = $this->rowMismatchColumns($row, $expected);
        if ($mismatches !== []) {
            throw new RuntimeException(
                'Итоговое состояние строки id=' . $rowId . ' не подтверждено в MySQL: отличаются поля '
                . implode(', ', array_slice($mismatches, 0, 8)) . '.'
            );
        }
    }

    public function translateRowForVerification(string $table, array $row): array
    {
        foreach ($row as $column => $value) {
            $refTable = $column === 'id' ? $table : $this->resolveReferencedTable($table, (string)$column);
            if ($refTable !== null && is_numeric($value) && (int)$value < 0) {
                $row[$column] = $this->translateId($refTable, (int)$value);
            }
        }
        return $row;
    }

    private function findRowMatchingSubset(string $table, array $expected): bool
    {
        if (isset($expected['id'])) {
            $row = $this->mysql->findOne($table, ['id' => $expected['id']]);
            return is_array($row) && $this->rowContainsExpected($row, $expected);
        }
        foreach ($this->mysql->findAll($table) as $row) {
            if (is_array($row) && $this->rowContainsExpected($row, $expected)) {
                return true;
            }
        }
        return false;
    }

    /** @return string[] */
    private function rowMismatchColumns(array $actual, array $expected): array
    {
        $mismatches = [];
        foreach ($expected as $column => $value) {
            if (!array_key_exists($column, $actual)
                || !$this->valuesEquivalent($actual[$column], $value)
            ) {
                $mismatches[] = (string)$column;
            }
        }
        return $mismatches;
    }

    private function rowContainsExpected(array $actual, array $expected): bool
    {
        foreach ($expected as $column => $value) {
            if (!array_key_exists($column, $actual)) {
                return false;
            }
            if (!$this->valuesEquivalent($actual[$column], $value)) {
                return false;
            }
        }
        return true;
    }

    private function valuesEquivalent(mixed $actual, mixed $expected): bool
    {
        if ($actual === null || $expected === null) {
            return $actual === null && $expected === null;
        }
        if (is_array($expected) && is_string($actual)) {
            $decoded = json_decode($actual, true);
            if (is_array($decoded)) {
                $actual = $decoded;
            }
        }
        if (is_array($actual) || is_array($expected)) {
            return $this->canonicalValue($actual) === $this->canonicalValue($expected);
        }
        if (is_bool($actual) || is_bool($expected)) {
            return (bool)$actual === (bool)$expected;
        }
        if (is_numeric($actual) && is_numeric($expected)) {
            return (string)(0 + $actual) === (string)(0 + $expected);
        }
        return (string)$actual === (string)$expected;
    }

    private function canonicalValue(mixed $value): string
    {
        if (is_array($value)) {
            if (!array_is_list($value)) {
                ksort($value);
            }
            foreach ($value as $key => $item) {
                if (is_array($item)) {
                    $value[$key] = json_decode($this->canonicalValue($item), true);
                }
            }
        }
        return (string)json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION);
    }

    /**
     * Hands-off policy for unattended MySQL recovery.
     * sqlite_wins is the default because SQLite accepted the write while MySQL
     * was offline. mysql_wins is available for installations where the primary
     * database must always dominate. checksum mismatches never reach this path.
     */
    private function applyAutomaticResolution(array $event, string $reason, array &$summary): void
    {
        $eventId = (string)($event['event_id'] ?? '');
        if ($this->conflictPolicy === 'mysql_wins') {
            $this->outbox->mark($eventId, 'ignored', 'auto_keep_mysql: ' . $reason, ['resolved_by' => 'auto_mysql_wins']);
            $this->markConflictResolved($eventId);
            $summary['auto_resolved']++;
            $summary['auto_kept_mysql']++;
            return;
        }

        $this->applyAndRecordEvent($event, true);
        $this->outbox->mark($eventId, 'applied', 'auto_keep_sqlite: ' . $reason, ['resolved_by' => 'auto_sqlite_wins']);
        $this->markConflictResolved($eventId);
        $summary['applied']++;
        $summary['auto_resolved']++;
        $summary['auto_kept_sqlite']++;
    }

    /**
     * Only close blocked events whose existing MySQL effect can be proved.
     */
    private function resolveBlockedIdempotentEvents(int $limit, array &$summary): void
    {
        foreach ($this->outbox->eventsWithStatus(['conflict'], max(1, $limit)) as $event) {
            $context = is_array($event['_outbox_context'] ?? null) ? $event['_outbox_context'] : [];
            $reason = (string)($context['reason'] ?? $context['error'] ?? '');
            if (!$this->acknowledgeIdenticalLimiterAttempt($event, $reason, $summary)) {
                $this->acknowledgeIdempotentSchemaAlreadyPresent($event, $reason, $summary);
            }
        }
    }

    /**
     * The existing limiter schema allows one row per action, identifier and second.
     * Only acknowledge a known duplicate after proving that the entire attempted
     * row is already there. Keep other tables, rows and SQL errors blocking.
     */
    private function acknowledgeIdenticalLimiterAttempt(array $event, string $reason, array &$summary): bool
    {
        if (($event['table'] ?? '') !== 'rate_limiting_log'
            || !preg_match("/Duplicate entry .+ for key ['`\"](?:[A-Za-z0-9_.]+\\.)?unique_action_identifier['`\"]/i", $reason)
            || !$this->outbox->isIntact($event)
        ) {
            return false;
        }
        $eventId = (string)($event['event_id'] ?? '');
        $data = $this->limiterAttemptData($event);
        if ($eventId === '' || $data === null) {
            return false;
        }
        try {
            $row = $this->mysql->findOne('rate_limiting_log', array_intersect_key($data, array_flip(['action', 'identifier', 'created_at'])));
            if ($row === null || (int)($row['attempts'] ?? 0) !== 1) {
                return false;
            }
            foreach ($data as $column => $value) {
                if (!isset($row[$column]) || (string)$row[$column] !== $value) {
                    return false;
                }
            }
            if (!$this->wasApplied($eventId)) {
                $this->recordApplied($event);
            }
            $this->markConflictResolved($eventId);
            $this->outbox->mark($eventId, 'applied', 'identical_rate_limit_attempt_already_present', [
                'auto_resolved' => true, 'resolved_at' => date('c'),
            ]);
        } catch (\Throwable $e) {
            return false;
        }
        $summary['applied']++;
        $summary['auto_resolved']++;
        $summary['auto_duplicate_limiter']++;
        return true;
    }

    private function limiterAttemptData(array $event): ?array
    {
        $columns = ['action', 'identifier', 'ip_address', 'created_at'];
        $context = $event['_outbox_context'] ?? [];
        if (isset($context['final_data']) || isset($context['final_meta'])) {
            return null; // Narrowly support immutable writes from RateLimitingService only.
        }
        if (($event['operation'] ?? '') === 'insert') {
            $data = $event['data'] ?? [];
            if (!is_array($data) || count($data) !== 4 || count(array_intersect_key($data, array_flip($columns))) !== 4) {
                return null;
            }
        } elseif (($event['operation'] ?? '') === 'raw_sql') {
            $sql = (string)($event['meta']['sql'] ?? '');
            $params = $event['meta']['params'] ?? [];
            $table = preg_quote($this->mysql->getTablePrefix() . 'rate_limiting_log', '~');
            $head = '~^INSERT\s+INTO\s+(?:`?' . $table . '`?|\{rate_limiting_log\})\s*'
                . '\(\s*`?action`?\s*,\s*`?identifier`?\s*,\s*`?ip_address`?\s*,\s*`?created_at`?\s*\)\s+VALUES\s*';
            if (is_array($params) && array_is_list($params) && count($params) === 4
                && preg_match($head . '\(\s*\?\s*,\s*\?\s*,\s*\?\s*,\s*\?\s*\)\s*;?\s*$~iD', $sql)
            ) {
                $data = array_combine($columns, $params);
            } elseif ($params === [] && preg_match($head . $this->limiterLiteralValuesPattern(), $sql, $m)) {
                // Escaped legacy literals stay blocked rather than guessing at SQL modes.
                $data = array_combine($columns, array_slice($m, 1));
            } else {
                return null;
            }
        } else {
            return null;
        }

        foreach ($data as $value) {
            if (!is_string($value)) {
                return null;
            }
        }
        return $data;
    }

    private function limiterLiteralValuesPattern(): string
    {
        return <<<'REGEX'
\(\s*'([^'\\]*)'\s*,\s*'([^'\\]*)'\s*,\s*'([^'\\]*)'\s*,\s*'([^'\\]*)'\s*\)\s*;?\s*$~iD
REGEX;
    }

    private function acknowledgeIdempotentSchemaAlreadyPresent(array $event, string $reason, array &$summary): bool
    {
        if (!$this->isIdempotentSchemaAlreadyPresent($event, $reason)) {
            return false;
        }

        $eventId = (string)($event['event_id'] ?? '');
        if ($eventId === '') {
            return false;
        }

        if (!$this->wasApplied($eventId)) {
            $this->recordApplied($event);
        }
        $this->outbox->mark($eventId, 'applied', 'schema_already_present', [
            'resolved_by' => 'idempotent_schema_already_present',
            'auto_resolved' => true,
            'resolved_at' => date('c'),
            'original_error' => $reason,
        ]);
        $this->markConflictResolved($eventId);
        $summary['applied']++;
        $summary['auto_resolved']++;
        $summary['auto_idempotent_schema']++;
        return true;
    }

    private function isIdempotentSchemaAlreadyPresent(array $event, string $error): bool
    {
        $operation = strtolower(trim((string)($event['operation'] ?? '')));
        if (!in_array($operation, ['raw_sql', 'schema_touch'], true)) {
            return false;
        }

        $meta = is_array($event['meta'] ?? null) ? $event['meta'] : [];
        $context = is_array($event['_outbox_context'] ?? null) ? $event['_outbox_context'] : [];
        if (is_array($context['final_meta'] ?? null)) {
            $meta = array_replace($meta, $context['final_meta']);
        }
        $sql = trim((string)($meta['sql'] ?? ''));
        if ($sql === '') {
            return false;
        }
        $sql = (string)preg_replace('/\s+/u', ' ', $sql);

        if (preg_match("/Duplicate column name ['`]?([^'`]+)['`]?/i", $error, $match) === 1) {
            if (preg_match('/^ALTER\s+TABLE\b/i', $sql) !== 1) {
                return false;
            }
            $column = preg_quote((string)$match[1], '/');
            return preg_match('/\bADD\s+(?:COLUMN\s+)?(?:IF\s+NOT\s+EXISTS\s+)?(?:`' . $column . '`|' . $column . '\b)/i', $sql) === 1;
        }

        if (preg_match("/Duplicate key name ['`]?([^'`]+)['`]?/i", $error, $match) === 1) {
            if (preg_match('/^(?:ALTER\s+TABLE\b|CREATE\s+(?:UNIQUE\s+)?INDEX\b)/i', $sql) !== 1) {
                return false;
            }
            $key = preg_quote((string)$match[1], '/');
            return preg_match('/(?:`' . $key . '`|' . $key . '\b)/i', $sql) === 1;
        }

        if (preg_match('/Table .+ already exists/i', $error) === 1) {
            return preg_match('/^CREATE\s+TABLE\b/i', $sql) === 1;
        }

        return false;
    }

    private function quarantineUnreplayableEvent(array $event, string $reason, array &$summary): void
    {
        $eventId = (string)($event['event_id'] ?? '');
        if ($eventId === '') {
            $summary['errors']++;
            return;
        }

        // Never acknowledge or discard an event that could not be rebuilt.
        // Recovery must remain on SQLite until an administrator fixes the
        // payload/compatibility issue or explicitly resolves the conflict.
        $this->outbox->mark($eventId, 'conflict', 'replay_blocked: ' . $reason, [
            'reason' => $reason,
            'policy' => $this->conflictPolicy,
            'requires_manual_resolution' => true,
        ]);
        $summary['errors']++;
        $summary['conflicts']++;
        $summary['auto_quarantined']++;
    }

    /**
     * Resolve one previously blocked conflict. Strategies:
     * - retry: re-check after installing a replay fix;
     * - keep_mysql: discard the emergency event;
     * - keep_sqlite: deliberately apply the SQLite event over MySQL.
     */
    public function resolveConflict(string $eventId, string $strategy): array
    {
        $this->ensureSupportTables();
        $eventId = trim($eventId);
        $event = $this->outbox->findEvent($eventId);
        if ($eventId === '' || $event === null) {
            throw new RuntimeException('Событие outbox не найдено: ' . $eventId);
        }

        if ($strategy === 'retry') {
            $this->outbox->requeueConflict($eventId);
            $this->markConflictResolved($eventId);
            return ['event_id' => $eventId, 'resolution' => 'retry', 'status' => 'pending'];
        }
        if ($strategy === 'keep_mysql') {
            $this->outbox->ignoreConflict($eventId);
            $this->markConflictResolved($eventId);
            return ['event_id' => $eventId, 'resolution' => 'keep_mysql', 'status' => 'ignored'];
        }
        if ($strategy === 'keep_sqlite') {
            if (!$this->wasApplied($eventId)) {
                $this->applyAndRecordEvent($event, true);
            }
            $this->outbox->mark($eventId, 'applied', 'manual_keep_sqlite', ['resolved_by' => 'keep_sqlite']);
            $this->markConflictResolved($eventId);
            return ['event_id' => $eventId, 'resolution' => 'keep_sqlite', 'status' => 'applied'];
        }
        throw new RuntimeException('Неизвестная стратегия разбора конфликта: ' . $strategy);
    }

    /**
     * A replay receipt must commit with the domain row and negative-ID mapping.
     * Otherwise SIGKILL after INSERT can leave an acknowledged row without its
     * receipt, causing a duplicate or a quarantined event on the next recovery.
     * DDL keeps its separate idempotent path because MySQL implicitly commits it.
     */
    private function applyAndRecordEvent(array $event, bool $force = false): void
    {
        $transactional = in_array((string)($event['operation'] ?? ''), ['insert', 'update', 'delete'], true);
        if ($transactional && !$this->mysql->beginTransaction()) {
            throw new RuntimeException('Cannot begin atomic failover replay transaction.');
        }
        try {
            $this->applyEvent($event, $force);
            $this->recordApplied($event);
            if ($transactional && !$this->mysql->commit()) {
                throw new RuntimeException('Cannot commit atomic failover replay transaction.');
            }
        } catch (\Throwable $e) {
            if ($transactional) {
                try { $this->mysql->rollback(); } catch (\Throwable $ignored) {}
            }
            throw $e;
        }
    }

    private function applyEvent(array $event, bool $force = false): void
    {
        $table = $this->sanitizeIdentifier((string)($event['table'] ?? ''));
        $operation = (string)($event['operation'] ?? '');
        $data = is_array($event['data'] ?? null) ? $event['data'] : [];
        $conditions = is_array($event['conditions'] ?? null) ? $event['conditions'] : [];
        $meta = is_array($event['meta'] ?? null) ? $event['meta'] : [];
        $context = is_array($event['_outbox_context'] ?? null) ? $event['_outbox_context'] : [];
        if (is_array($context['final_data'] ?? null)) $data = $context['final_data'];
        if (is_array($context['final_conditions'] ?? null)) $conditions = $context['final_conditions'];
        if (is_array($context['final_meta'] ?? null)) $meta = array_replace($meta, $context['final_meta']);

        if ($operation === 'insert') {
            $this->applyInsert($table, $data, $force);
            return;
        }
        if ($operation === 'update') {
            $this->applyUpdate($table, $data, $conditions, $meta, $force);
            return;
        }
        if ($operation === 'delete') {
            $this->applyDelete($table, $conditions, $meta, $force);
            return;
        }
        if ($operation === 'raw_sql' || $operation === 'schema_touch') {
            $sql = (string)($meta['sql'] ?? '');
            $params = is_array($meta['params'] ?? null) ? $meta['params'] : [];
            if ($sql === '') {
                throw new RuntimeException('Пустое SQL-событие аварийного outbox.');
            }
            $this->mysql->query($sql, $params);
            return;
        }
        throw new RuntimeException('Неизвестная операция outbox: ' . $operation);
    }

    private function applyInsert(string $table, array $data, bool $force = false): void
    {
        $localId = isset($data['id']) ? (int)$data['id'] : 0;
        $translated = $this->translateData($table, $data);

        if ($localId < 0) {
            unset($translated['id']);
            $mysqlId = $this->mysql->insert($table, $translated);
            $this->saveIdMap($table, $localId, $mysqlId);
            return;
        }

        if ($localId > 0) {
            $existing = $this->mysql->findOne($table, ['id' => $localId]);
            if ($existing !== null) {
                if (SQLiteDatabase::hashRow($existing) !== SQLiteDatabase::hashRow($translated)) {
                    if ($force) {
                        $this->mysql->update($table, $translated, ['id' => $localId]);
                        return;
                    }
                    throw new FailoverReplayConflictException("Insert conflict: {$table}.id={$localId} уже существует в MySQL.");
                }
                return;
            }
        }
        $this->mysql->insert($table, $translated);
    }

    private function applyUpdate(string $table, array $data, array $conditions, array $meta, bool $force = false): void
    {
        $translatedData = $this->translateData($table, $data);
        $affected = is_array($meta['affected_rows'] ?? null) ? $meta['affected_rows'] : [];
        if (!empty($affected)) {
            foreach ($affected as $snapshot) {
                $localId = (int)($snapshot['id'] ?? 0);
                if ($localId === 0) {
                    continue;
                }
                $mysqlId = $this->translateId($table, $localId);
                if (!$force) {
                    $this->assertBeforeHash($table, $mysqlId, (string)($snapshot['before_hash'] ?? ''), (int)($snapshot['hash_version'] ?? 1));
                } elseif ($this->mysql->findOne($table, ['id' => $mysqlId]) === null) {
                    $replacement = $this->replacementRowForUpdate($meta, $localId, $data);
                    if ($replacement === null) {
                        throw new RuntimeException("Автоматическое применение невозможно: {$table}.id={$mysqlId} отсутствует в MySQL и нет снимка строки.");
                    }
                    $replacement['id'] = $mysqlId;
                    $this->applyInsert($table, $replacement, true);
                    continue;
                }
                $this->mysql->update($table, $translatedData, ['id' => $mysqlId]);
            }
            return;
        }
        $this->mysql->update($table, $translatedData, $this->translateConditions($table, $conditions));
    }

    private function replacementRowForUpdate(array $meta, int $localId, array $data): ?array
    {
        $afterRows = is_array($meta['after_rows'] ?? null) ? $meta['after_rows'] : [];
        foreach ($afterRows as $snapshot) {
            if ((int)($snapshot['id'] ?? 0) === $localId && is_array($snapshot['row'] ?? null)) {
                return $snapshot['row'];
            }
        }
        $beforeRows = is_array($meta['affected_rows'] ?? null) ? $meta['affected_rows'] : [];
        foreach ($beforeRows as $snapshot) {
            if ((int)($snapshot['id'] ?? 0) === $localId && is_array($snapshot['row'] ?? null)) {
                return array_merge($snapshot['row'], $data);
            }
        }
        return null;
    }

    private function applyDelete(string $table, array $conditions, array $meta, bool $force = false): void
    {
        $affected = is_array($meta['affected_rows'] ?? null) ? $meta['affected_rows'] : [];
        if (!empty($affected)) {
            foreach ($affected as $snapshot) {
                $localId = (int)($snapshot['id'] ?? 0);
                if ($localId === 0) {
                    continue;
                }
                $mysqlId = $this->translateId($table, $localId);
                if (!$force) {
                    $this->assertBeforeHash($table, $mysqlId, (string)($snapshot['before_hash'] ?? ''), (int)($snapshot['hash_version'] ?? 1));
                }
                $this->mysql->delete($table, ['id' => $mysqlId]);
            }
            return;
        }
        $this->mysql->delete($table, $this->translateConditions($table, $conditions));
    }

    private function assertBeforeHash(string $table, int $id, string $expected, int $hashVersion = 1): void
    {
        if ($expected === '') {
            return;
        }
        $existing = $this->mysql->findOne($table, ['id' => $id]);
        if ($existing === null) {
            throw new FailoverReplayConflictException("Conflict: {$table}.id={$id} отсутствует в MySQL.");
        }
        $matches = match (true) {
            $hashVersion >= 3 => hash_equals($expected, SQLiteDatabase::hashRow($existing)),
            $hashVersion === 2 => hash_equals($expected, SQLiteDatabase::hashRowV2($existing)),
            default => hash_equals($expected, SQLiteDatabase::legacyHashRow($existing))
                || hash_equals($expected, SQLiteDatabase::hashRowV2($existing)),
        };
        if (!$matches) {
            throw new FailoverReplayConflictException("Conflict: {$table}.id={$id} изменён в MySQL после создания аварийного зеркала.");
        }
    }

    private function translateData(string $table, array $data): array
    {
        foreach ($data as $column => $value) {
            if ($column === 'id' && is_numeric($value) && (int)$value < 0) {
                unset($data[$column]);
                continue;
            }
            $referencedTable = $this->resolveReferencedTable($table, (string)$column);
            if ($referencedTable !== null && is_numeric($value) && (int)$value < 0) {
                $data[$column] = $this->translateId($referencedTable, (int)$value);
            }
        }
        return $data;
    }

    private function translateConditions(string $table, array $conditions): array
    {
        foreach ($conditions as $column => $value) {
            $refTable = $column === 'id' ? $table : $this->resolveReferencedTable($table, (string)$column);
            if ($refTable === null) {
                continue;
            }
            if (is_array($value)) {
                $conditions[$column] = array_map(fn($item) => (is_numeric($item) && (int)$item < 0) ? $this->translateId($refTable, (int)$item) : $item, $value);
            } elseif (is_numeric($value) && (int)$value < 0) {
                $conditions[$column] = $this->translateId($refTable, (int)$value);
            }
        }
        return $conditions;
    }

    private function translateId(string $table, int $localId): int
    {
        if ($localId >= 0) {
            return $localId;
        }
        $row = $this->mysql->findOne('failover_id_map', ['entity_table' => $table, 'local_id' => $localId]);
        if ($row === null) {
            throw new FailoverReplayDeferredException("Ожидается ID mapping для {$table}.local_id={$localId}.");
        }
        return (int)$row['mysql_id'];
    }

    private function saveIdMap(string $table, int $localId, int $mysqlId): void
    {
        $existing = $this->mysql->findOne('failover_id_map', ['entity_table' => $table, 'local_id' => $localId]);
        if ($existing !== null) {
            return;
        }
        $this->mysql->insert('failover_id_map', [
            'entity_table' => $table,
            'local_id' => $localId,
            'mysql_id' => $mysqlId,
            'created_at' => date('Y-m-d H:i:s'),
        ]);
    }

    private function resolveReferencedTable(string $table, string $column): ?string
    {
        $specific = $table . '.' . $column;
        if (isset($this->foreignKeys[$specific])) {
            return (string)$this->foreignKeys[$specific];
        }
        if (isset($this->foreignKeys[$column])) {
            return (string)$this->foreignKeys[$column];
        }

        if (!str_ends_with($column, '_id')) {
            return null;
        }
        $stem = substr($column, 0, -3);
        if ($stem === '') {
            return null;
        }
        try {
            if ($this->logicalTables === null) {
                $this->logicalTables = $this->mysql->listLogicalTables();
            }
        } catch (\Throwable $e) {
            $this->logicalTables = [];
        }
        $available = array_fill_keys($this->logicalTables ?? [], true);
        foreach ($this->tableNameCandidates($stem) as $candidate) {
            if (isset($available[$candidate])) {
                $this->foreignKeys[$specific] = $candidate;
                return $candidate;
            }
        }
        return null;
    }

    /** @return string[] */
    private function tableNameCandidates(string $stem): array
    {
        $known = [
            'person' => 'people', 'category' => 'categories', 'company' => 'companies',
            'country' => 'countries', 'city' => 'cities', 'entry' => 'entries',
            'reply' => 'replies', 'status' => 'statuses', 'address' => 'addresses',
        ];
        $candidates = [];
        if (isset($known[$stem])) {
            $candidates[] = $known[$stem];
        }
        if (preg_match('/[^aeiou]y$/i', $stem)) {
            $candidates[] = substr($stem, 0, -1) . 'ies';
        } elseif (preg_match('/(?:s|x|z|ch|sh)$/i', $stem)) {
            $candidates[] = $stem . 'es';
        } else {
            $candidates[] = $stem . 's';
        }
        $candidates[] = $stem;
        return array_values(array_unique($candidates));
    }

    private function wasApplied(string $eventId): bool
    {
        return $this->mysql->findOne('failover_replay_log', ['event_id' => $eventId]) !== null;
    }

    private function recordApplied(array $event): void
    {
        $this->mysql->insert('failover_replay_log', [
            'event_id' => (string)$event['event_id'],
            'entity_table' => (string)$event['table'],
            'operation' => (string)$event['operation'],
            'payload_hash' => (string)($event['checksum'] ?? ''),
            'applied_at' => date('Y-m-d H:i:s'),
        ]);
    }

    private function recordConflict(array $event, string $message): void
    {
        $this->mysql->insert('failover_conflicts', [
            'event_id' => (string)($event['event_id'] ?? ''),
            'entity_table' => (string)($event['table'] ?? ''),
            'operation' => (string)($event['operation'] ?? ''),
            'message' => $message,
            'payload_json' => (string)json_encode($event, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'created_at' => date('Y-m-d H:i:s'),
            'resolved_at' => null,
        ]);
    }

    private function markConflictResolved(string $eventId): void
    {
        $this->mysql->query(
            'UPDATE {failover_conflicts} SET resolved_at = ? WHERE event_id = ? AND resolved_at IS NULL',
            [date('Y-m-d H:i:s'), $eventId]
        );
    }

    private function ensureSupportTables(): void
    {
        $this->mysql->query("CREATE TABLE IF NOT EXISTS {failover_replay_log} (
            event_id CHAR(36) PRIMARY KEY,
            entity_table VARCHAR(100) NOT NULL,
            operation VARCHAR(20) NOT NULL,
            payload_hash CHAR(64) NOT NULL,
            applied_at DATETIME NOT NULL,
            INDEX idx_failover_replay_applied_at (applied_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $this->mysql->query("CREATE TABLE IF NOT EXISTS {failover_id_map} (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            entity_table VARCHAR(100) NOT NULL,
            local_id BIGINT NOT NULL,
            mysql_id BIGINT UNSIGNED NOT NULL,
            created_at DATETIME NOT NULL,
            UNIQUE KEY uniq_failover_id_map (entity_table, local_id),
            INDEX idx_failover_mysql_id (entity_table, mysql_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $this->mysql->query("CREATE TABLE IF NOT EXISTS {failover_conflicts} (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            event_id CHAR(36) NOT NULL,
            entity_table VARCHAR(100) NOT NULL,
            operation VARCHAR(20) NOT NULL,
            message TEXT NOT NULL,
            payload_json LONGTEXT NULL,
            created_at DATETIME NOT NULL,
            resolved_at DATETIME NULL,
            INDEX idx_failover_conflicts_resolved (resolved_at),
            INDEX idx_failover_conflicts_event (event_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }

    private function defaultForeignKeys(): array
    {
        return [
            'user_id' => 'users', 'author_id' => 'users', 'created_by' => 'users', 'updated_by' => 'users',
            'group_id' => 'user_groups', 'category_id' => 'categories', 'post_id' => 'posts', 'tag_id' => 'tags',
            'comment_id' => 'comments', 'topic_id' => 'forum_topics', 'section_id' => 'forum_sections',
            'poll_id' => 'forum_polls', 'option_id' => 'forum_poll_options',
            'comments.parent_id' => 'comments', 'forum_posts.parent_id' => 'forum_posts',
        ];
    }

    private function sanitizeIdentifier(string $identifier): string
    {
        if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $identifier)) {
            throw new RuntimeException('Некорректный SQL identifier: ' . $identifier);
        }
        return $identifier;
    }
}

class FailoverReplayDeferredException extends RuntimeException {}
class FailoverReplayConflictException extends RuntimeException {}
