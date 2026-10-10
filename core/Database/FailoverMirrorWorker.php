<?php
namespace Enix\Database;

use RuntimeException;

/**
 * Bounded asynchronous MySQL -> SQLite event worker.
 * It never runs inside the business POST that produced the event. Automatic
 * maintenance pulses call it through a separate HTTP request with hard limits.
 */
final class FailoverMirrorWorker
{
    private MySQLDatabase $mysql;
    private SQLiteDatabase $sqlite;
    private FailoverOutbox $queue;
    private FailoverStateStore $stateStore;
    private array $config;
    private bool $allowMySql = true;

    public function __construct(
        MySQLDatabase $mysql,
        SQLiteDatabase $sqlite,
        FailoverOutbox $queue,
        FailoverStateStore $stateStore,
        array $config = []
    ) {
        $this->mysql = $mysql;
        $this->sqlite = $sqlite;
        $this->queue = $queue;
        $this->stateStore = $stateStore;
        $this->config = $config;
    }

    /** @return array<string,mixed> */
    public function run(int $limit = 50, string $trigger = 'worker', bool $allowMySql = true): array
    {
        $requestedLimit = max(1, min(100, $limit));
        $this->allowMySql = $allowMySql;
        $started = microtime(true);
        $manualBudgetMs = max(50, min(3000, (int)($this->config['failover_pulse_budget_ms'] ?? 750)));
        $autoTuneConfigured = array_key_exists('failover_pulse_auto_tune', $this->config)
            ? (bool)$this->config['failover_pulse_auto_tune']
            : true;
        $autoTune = $autoTuneConfigured && $this->isAdaptiveTrigger($trigger);
        $state = $this->stateStore->load();
        $autoResolvedSchemaConflicts = $this->queue->resolveBenignSchemaConflicts();
        $expiredTransactions = $this->queue->expireTransactionPending((int)($this->config['failover_transaction_intent_ttl'] ?? 3600));
        $summary = [
            'trigger' => $trigger,
            'processed' => 0,
            'applied' => 0,
            'errors' => 0,
            'queued_bootstrap' => 0,
            'expired_transactions' => $expiredTransactions,
            'auto_resolved_schema_conflicts' => $autoResolvedSchemaConflicts,
            'pending_before' => 0,
            'pending_after' => 0,
            'unresolved_before' => 0,
            'unresolved_after' => 0,
            'conflicts' => 0,
            'last_table' => '',
            'duration_ms' => 0,
            'preflight_duration_ms' => 0,
            'processing_duration_ms' => 0,
            'mode' => $autoTune ? 'automatic' : 'manual',
            'configured_batch_size' => $requestedLimit,
            'configured_budget_ms' => $manualBudgetMs,
            'effective_batch_size' => $requestedLimit,
            'effective_budget_ms' => $manualBudgetMs,
            'adaptive_tier' => $autoTune ? 'pending' : 'manual',
            'adaptive_downshift_reason' => '',
            'budget_ms' => $manualBudgetMs,
            'budget_exhausted' => false,
            'archive_cleanup' => [
                'ran' => false,
                'deleted_sets' => 0,
                'deleted_files' => 0,
                'freed_bytes' => 0,
                'errors' => [],
            ],
        ];

        if ($allowMySql) {
            $this->mysql->connect();
        }
        $this->sqlite->connect();

        // Loading and decrypting a durable queue is setup work, not event-work.
        // Starting the bounded processing budget before this preflight caused a
        // large encrypted queue to exhaust the budget before event #1.
        // Auto mode loads at most 100 event references once, then chooses a
        // smaller effective slice from the exact pending count. The encrypted
        // queue is not decrypted a second time merely to select a profile.
        $queueReadLimit = $autoTune ? 100 : $requestedLimit;
        $batch = $this->queue->pendingBatch($queueReadLimit);
        $bootstrapPlan = ['missing_total' => 0, 'already_queued' => 0, 'queued' => 0, 'unqueued' => 0];
        if ($allowMySql) {
            $missingTables = $this->missingBootstrapTables();
            if ($missingTables) {
                // Queue only a small number of missing full-table snapshots per
                // pulse. This repairs a partial 14-table mirror without issuing
                // hundreds of DESCRIBE/append operations in one PHP request.
                $bootstrapPlan = $this->queueBootstrapTables($missingTables, 10);
                $summary['queued_bootstrap'] = (int)$bootstrapPlan['queued'];
                if ($summary['queued_bootstrap'] > 0) {
                    $batch = $this->queue->pendingBatch($queueReadLimit);
                }
            }
        }
        $summary['bootstrap_missing_total'] = (int)$bootstrapPlan['missing_total'];
        $summary['bootstrap_already_queued'] = (int)$bootstrapPlan['already_queued'];
        $summary['bootstrap_unqueued'] = (int)$bootstrapPlan['unqueued'];
        $summary['pending_before'] = (int)($batch['pending'] ?? 0);
        $summary['unresolved_before'] = (int)($batch['unresolved'] ?? 0);
        $summary['conflicts'] = (int)($batch['conflicts'] ?? 0);

        $profile = $autoTune
            ? $this->adaptiveProfile($summary['pending_before'], $state)
            : [
                'batch_size' => $requestedLimit,
                'budget_ms' => $manualBudgetMs,
                'tier' => 'manual',
                'downshift_reason' => '',
            ];
        $effectiveLimit = max(1, min(100, (int)$profile['batch_size']));
        $budgetMs = max(50, min(3000, (int)$profile['budget_ms']));
        $summary['effective_batch_size'] = $effectiveLimit;
        $summary['effective_budget_ms'] = $budgetMs;
        $summary['adaptive_tier'] = (string)$profile['tier'];
        $summary['adaptive_downshift_reason'] = (string)$profile['downshift_reason'];
        $summary['budget_ms'] = $budgetMs;
        $summary['preflight_duration_ms'] = (int)round((microtime(true) - $started) * 1000);

        $processingStarted = microtime(true);
        $deadline = $processingStarted + ($budgetMs / 1000);
        $batchEvents = array_slice(
            is_array($batch['events'] ?? null) ? $batch['events'] : [],
            0,
            $effectiveLimit
        );
        foreach ($batchEvents as $eventIndex => $event) {
            if ($eventIndex > 0 && microtime(true) >= $deadline) {
                $summary['budget_exhausted'] = true;
                break;
            }
            $eventId = (string)($event['event_id'] ?? '');
            if ($eventId === '') {
                continue;
            }
            try {
                $this->apply($event);
                $this->queue->mark($eventId, 'applied', 'mirror_applied', [
                    'trigger' => $trigger,
                    'applied_at' => date('c'),
                ]);
                $summary['processed']++;
                $summary['applied']++;
                $summary['last_table'] = (string)($event['table'] ?? '');
            } catch (\Throwable $e) {
                $summary['processed']++;
                $summary['errors']++;
                $this->queue->mark($eventId, 'pending', 'mirror_retry', [
                    'trigger' => $trigger,
                    'error' => $e->getMessage(),
                    'failed_at' => date('c'),
                ]);
                $state['mirror_last_error'] = $e->getMessage();
                $this->stateStore->appendHistory('mirror_event_retry', [
                    'event_id' => $eventId,
                    'table' => (string)($event['table'] ?? ''),
                    'operation' => (string)($event['operation'] ?? ''),
                    'error' => $e->getMessage(),
                ]);
                // Preserve ordering: a later event for the same entity must not
                // overtake a failed earlier event.
                break;
            }
        }
        $summary['processing_duration_ms'] = (int)round((microtime(true) - $processingStarted) * 1000);

        // Do not decrypt the complete queue again after every tiny batch. For a
        // non-empty backlog, applied events are the only statuses this worker
        // changed. When the estimate reaches zero, perform one exact recount so
        // cut-over/completion decisions remain strict even with concurrent writes.
        $summary['pending_after'] = max(0, $summary['pending_before'] - $summary['applied']);
        $summary['unresolved_after'] = max(0, $summary['unresolved_before'] - $summary['applied']);
        if ($summary['pending_after'] === 0) {
            // New requests may have appended while this worker was applying the
            // last visible event. Refresh the in-process snapshot before making
            // the strict queue-empty decision.
            $this->queue->refreshRuntimeSnapshot();
            $after = $this->queue->pendingBatch(1);
            $summary['pending_after'] = (int)($after['pending'] ?? 0);
            $summary['unresolved_after'] = (int)($after['unresolved'] ?? 0);
            $summary['conflicts'] = (int)($after['conflicts'] ?? $summary['conflicts']);
        }
        if (!$summary['budget_exhausted']
            && count($batchEvents) > $summary['processed']
            && microtime(true) >= $deadline
        ) {
            $summary['budget_exhausted'] = true;
        }
        $summary['duration_ms'] = (int)round((microtime(true) - $started) * 1000);

        $resolvedSinceCompaction = max(0, (int)($state['mirror_resolved_since_compaction'] ?? 0))
            + max(0, (int)$summary['applied']);
        $compacted = false;
        if ($summary['pending_after'] === 0
            && $summary['errors'] === 0
            && $summary['unresolved_after'] === 0
            && (int)$summary['bootstrap_unqueued'] === 0
        ) {
            $now = date('c');
            $this->sqlite->setMetaValue('mirror_initialized_at', $this->sqlite->getMetaValue('mirror_initialized_at') ?: $now);
            $this->sqlite->setMetaValue('mirror_synced_at', $now);
            $this->sqlite->setMetaValue('mirror_sync_profile', 'async_full_schema_events');
            $state['mirror_initialized_at'] = (string)$this->sqlite->getMetaValue('mirror_initialized_at');
            $state['last_mirror_sync_at'] = time();
            $state['mirror_last_error'] = '';
            $state['mirror_lag_seconds'] = 0;
            $state['manual_full_sync_active'] = false;
            $state['manual_full_sync_completed_at'] = $now;
            $compacted = $this->queue->compactResolved();
            $resolvedSinceCompaction = 0;
        } elseif ($summary['errors'] === 0 && $resolvedSinceCompaction >= 250) {
            if ($this->queue->compactResolved()) {
                $compacted = true;
                $resolvedSinceCompaction = 0;
            }
        }
        $state['mirror_resolved_since_compaction'] = $resolvedSinceCompaction;

        // Processed archive snapshots are diagnostic copies, not replay input.
        // Prune them only after an error-free worker pass, and never touch the
        // archive/generations recovery tree or the active queue.
        $cleanupEnabled = array_key_exists('failover_archive_cleanup_enabled', $this->config)
            ? (bool)$this->config['failover_archive_cleanup_enabled']
            : true;
        $cleanupInterval = max(300, min(86400, (int)($this->config['failover_archive_cleanup_interval'] ?? 3600)));
        $lastCleanupAt = max(0, (int)($state['mirror_archive_cleanup_last_timestamp'] ?? 0));
        $cleanupDue = $cleanupEnabled
            && $summary['errors'] === 0
            && ($compacted || $lastCleanupAt === 0 || (time() - $lastCleanupAt) >= $cleanupInterval);
        if ($cleanupDue) {
            $keepSets = max(5, min(200, (int)($this->config['failover_archive_keep_sets'] ?? 20)));
            $retentionHours = max(1, min(720, (int)($this->config['failover_archive_retention_hours'] ?? 72)));
            $maxSizeMb = max(10, min(2048, (int)($this->config['failover_archive_max_size_mb'] ?? 100)));
            try {
                $cleanup = $this->queue->cleanupArchive(
                    $keepSets,
                    $retentionHours * 3600,
                    $maxSizeMb * 1048576
                );
                $cleanup['ran'] = true;
                $summary['archive_cleanup'] = $cleanup;
                $state['mirror_archive_cleanup_last_timestamp'] = time();
                $state['mirror_archive_cleanup_last_at'] = date('c');
                $state['mirror_archive_cleanup_deleted_sets'] = (int)($cleanup['deleted_sets'] ?? 0);
                $state['mirror_archive_cleanup_deleted_files'] = (int)($cleanup['deleted_files'] ?? 0);
                $state['mirror_archive_cleanup_freed_bytes'] = (int)($cleanup['freed_bytes'] ?? 0);
                $state['mirror_archive_cleanup_error'] = !empty($cleanup['errors'])
                    ? implode(' | ', array_slice(array_map('strval', (array)$cleanup['errors']), 0, 5))
                    : '';
                if ((int)($cleanup['deleted_files'] ?? 0) > 0 || !empty($cleanup['errors'])) {
                    $this->stateStore->appendHistory('mirror_archive_cleanup', $cleanup);
                }
            } catch (\Throwable $e) {
                $summary['archive_cleanup'] = [
                    'ran' => true,
                    'deleted_sets' => 0,
                    'deleted_files' => 0,
                    'freed_bytes' => 0,
                    'errors' => [$e->getMessage()],
                ];
                $state['mirror_archive_cleanup_last_timestamp'] = time();
                $state['mirror_archive_cleanup_last_at'] = date('c');
                $state['mirror_archive_cleanup_error'] = $e->getMessage();
                $this->stateStore->appendHistory('mirror_archive_cleanup_error', [
                    'error' => $e->getMessage(),
                    'trigger' => $trigger,
                ]);
            }
        }

        $summary['duration_ms'] = (int)round((microtime(true) - $started) * 1000);

        $passCount = max(0, (int)($state['mirror_worker_total_passes'] ?? 0)) + 1;
        $previousAverage = max(0, (int)($state['mirror_worker_avg_duration_ms'] ?? 0));
        $state['mirror_queue_pending'] = $summary['pending_after'];
        $state['mirror_queue_unresolved'] = $summary['unresolved_after'];
        $state['mirror_queue_conflicts'] = $summary['conflicts'];
        $state['mirror_bootstrap_missing_total'] = (int)$summary['bootstrap_missing_total'];
        $state['mirror_bootstrap_unqueued'] = (int)$summary['bootstrap_unqueued'];
        $state['mirror_worker_last_at'] = date('c');
        $state['mirror_worker_last_success_at'] = $summary['errors'] === 0 ? date('c') : (string)($state['mirror_worker_last_success_at'] ?? '');
        $state['mirror_worker_last_trigger'] = $trigger;
        $state['mirror_worker_last_duration_ms'] = $summary['duration_ms'];
        $state['mirror_worker_last_preflight_ms'] = $summary['preflight_duration_ms'];
        $state['mirror_worker_last_processing_ms'] = $summary['processing_duration_ms'];
        $state['mirror_worker_last_processed'] = $summary['processed'];
        $state['mirror_worker_last_applied'] = $summary['applied'];
        $state['mirror_worker_last_errors'] = $summary['errors'];
        $state['mirror_worker_last_budget_exhausted'] = $summary['budget_exhausted'];
        $state['mirror_worker_last_table'] = $summary['last_table'];
        $state['mirror_worker_mode'] = $summary['mode'];
        $state['mirror_worker_effective_batch_size'] = $summary['effective_batch_size'];
        $state['mirror_worker_effective_budget_ms'] = $summary['effective_budget_ms'];
        $state['mirror_worker_adaptive_tier'] = $summary['adaptive_tier'];
        $state['mirror_worker_adaptive_downshift_reason'] = $summary['adaptive_downshift_reason'];
        $state['mirror_worker_total_passes'] = $passCount;
        $state['mirror_worker_total_processed'] = max(0, (int)($state['mirror_worker_total_processed'] ?? 0)) + $summary['processed'];
        $state['mirror_worker_total_applied'] = max(0, (int)($state['mirror_worker_total_applied'] ?? 0)) + $summary['applied'];
        $state['mirror_worker_consecutive_zero_passes'] = $summary['processed'] === 0
            ? max(0, (int)($state['mirror_worker_consecutive_zero_passes'] ?? 0)) + 1
            : 0;
        $state['mirror_worker_avg_duration_ms'] = (int)round(
            (($previousAverage * max(0, $passCount - 1)) + $summary['duration_ms']) / max(1, $passCount)
        );
        $state['updated_at'] = date('c');
        $this->stateStore->save($state);
        $this->stateStore->appendHistory('mirror_worker_pass', $summary);

        return $summary;
    }

    private function isAdaptiveTrigger(string $trigger): bool
    {
        return in_array($trigger, [
            'automatic_http_pulse',
            'admin_heartbeat',
            'cron',
            'manual',
            'shutdown',
            'external_heartbeat',
            'recovery_full_rebuild',
        ], true);
    }

    /**
     * Select a bounded shared-hosting profile from the exact queue size.
     * A stressed previous pass temporarily shifts one level down, preventing
     * an oscillating backlog from monopolising a PHP-FPM worker.
     *
     * @param array<string,mixed> $state
     * @return array{batch_size:int,budget_ms:int,tier:string,downshift_reason:string}
     */
    private function adaptiveProfile(int $pending, array $state): array
    {
        $profiles = [
            ['batch_size' => 1, 'budget_ms' => 100, 'tier' => 'idle'],
            ['batch_size' => 10, 'budget_ms' => 300, 'tier' => 'maintenance'],
            ['batch_size' => 25, 'budget_ms' => 750, 'tier' => 'balanced'],
            ['batch_size' => 40, 'budget_ms' => 1200, 'tier' => 'intensive'],
            ['batch_size' => 60, 'budget_ms' => 1800, 'tier' => 'turbo'],
        ];

        $index = 0;
        if ($pending > 2000) {
            $index = 4;
        } elseif ($pending > 500) {
            $index = 3;
        } elseif ($pending > 100) {
            $index = 2;
        } elseif ($pending > 0) {
            $index = 1;
        }

        $reason = '';
        $lastErrors = max(0, (int)($state['mirror_worker_last_errors'] ?? 0));
        $lastBudgetExhausted = !empty($state['mirror_worker_last_budget_exhausted']);
        $lastProcessingMs = max(0, (int)($state['mirror_worker_last_processing_ms'] ?? 0));
        $lastBudgetMs = max(0, (int)($state['mirror_worker_effective_budget_ms'] ?? 0));
        $lastProcessed = max(0, (int)($state['mirror_worker_last_processed'] ?? 0));
        $lastEffectiveBatch = max(0, (int)($state['mirror_worker_effective_batch_size'] ?? 0));
        // A pass that completed its whole intended batch is healthy even when it
        // used most of its budget. Downshift only when the near-limit pass could
        // not finish the selected batch, or when the worker marked exhaustion.
        $nearBudget = $lastBudgetMs > 0
            && $lastProcessingMs >= (int)floor($lastBudgetMs * 0.85)
            && $lastEffectiveBatch > 0
            && $lastProcessed < $lastEffectiveBatch;

        if ($pending > 0 && $index > 1 && ($lastErrors > 0 || $lastBudgetExhausted || $nearBudget)) {
            $index--;
            if ($lastErrors > 0) {
                $reason = 'previous_errors';
            } elseif ($lastBudgetExhausted) {
                $reason = 'previous_budget_exhausted';
            } else {
                $reason = 'previous_budget_above_85_percent';
            }
        }

        $profile = $profiles[$index];
        $profile['downshift_reason'] = $reason;
        return $profile;
    }

    /** @param array<string,mixed> $event */
    private function apply(array $event): void
    {
        $table = (string)($event['table'] ?? '');
        $operation = (string)($event['operation'] ?? '');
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
            $meta = array_replace($meta, $context['final_meta']);
        }
        if (!empty($context['force_table_refresh'])) {
            if (!$this->allowMySql) {
                throw new RuntimeException('Сверка исхода транзакции ожидает доступную MySQL.');
            }
            $schema = $this->mysql->describeTable($table);
            if ($schema === []) {
                throw new RuntimeException('Не удалось получить schema MySQL для обязательной таблицы ' . $table . '.');
            }
            $this->sqlite->setTableSchema($table, $schema);
            $this->sqlite->replaceTable($table, $this->mysql->findAll($table));
            return;
        }
        // A process may die after the MySQL commit but before it can persist
        // the final generated ID into status.json. While MySQL is available,
        // refresh the touched table instead of guessing an identity.
        if (($event['_outbox_status'] ?? 'pending') === 'pending'
            && !empty($meta['journal_first'])
            && !empty($meta['identity_may_change'])
            && $this->allowMySql
        ) {
            $this->sqlite->replaceTable($table, $this->mysql->findAll($table));
            return;
        }

        if ($operation === 'insert' || $operation === 'upsert') {
            $this->sqlite->insert($table, $data);
            return;
        }
        if ($operation === 'update') {
            $rows = is_array($meta['after_rows'] ?? null) ? $meta['after_rows'] : [];
            if ($rows) {
                foreach ($rows as $row) {
                    if (is_array($row)) {
                        $this->sqlite->insert($table, $row);
                    }
                }
                return;
            }
            $this->sqlite->update($table, $data, $conditions);
            return;
        }
        if ($operation === 'delete') {
            $ids = is_array($meta['deleted_ids'] ?? null) ? $meta['deleted_ids'] : [];
            if ($ids) {
                foreach ($ids as $id) {
                    $this->sqlite->delete($table, ['id' => $id]);
                }
                return;
            }
            $this->sqlite->delete($table, $conditions);
            return;
        }
        if ($operation === 'raw_sql') {
            $sql = (string)($meta['sql'] ?? '');
            $params = is_array($meta['params'] ?? null) ? $meta['params'] : [];
            if ($sql === '') {
                throw new RuntimeException('Пустое raw_sql событие зеркала.');
            }
            $this->sqlite->query($sql, $params);
            return;
        }
        if ($operation === 'table_refresh') {
            if (!$this->allowMySql) {
                throw new RuntimeException('table_refresh ожидает доступную MySQL.');
            }
            $schema = is_array($meta['schema_columns'] ?? null) ? $meta['schema_columns'] : $this->mysql->describeTable($table);
            if ($schema === []) {
                throw new RuntimeException('Не удалось получить schema MySQL для обязательной таблицы ' . $table . '.');
            }
            $this->sqlite->setTableSchema($table, $schema);
            $this->sqlite->replaceTable($table, $this->mysql->findAll($table));
            return;
        }
        if ($operation === 'schema_touch') {
            $sql = (string)($meta['sql'] ?? '');
            if ($sql !== '') {
                $this->sqlite->query($sql, []);
            }
            return;
        }
        throw new RuntimeException('Неизвестная операция mirror queue: ' . $operation);
    }

    /** @return list<string> */
    private function missingBootstrapTables(): array
    {
        try {
            $excluded = array_fill_keys(array_map('strval', (array)($this->config['failover_excluded_tables'] ?? [])), true);
            $required = [];
            foreach (FailoverTableScope::requiredTables($this->config, $this->mysql->listLogicalTables()) as $table) {
                $table = trim((string)$table);
                if ($table !== '' && !isset($excluded[$table])) {
                    $required[$table] = true;
                }
            }
            $sqliteTables = array_fill_keys(array_map('strval', $this->sqlite->listLogicalTables()), true);
            $missing = array_values(array_diff(array_keys($required), array_keys($sqliteTables)));
            sort($missing, SORT_STRING);
            return $missing;
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * @param list<string> $missingTables
     * @return array{missing_total:int,already_queued:int,queued:int,unqueued:int}
     */
    private function queueBootstrapTables(array $missingTables, int $maxPerPass = 10): array
    {
        $maxPerPass = max(1, min(25, $maxPerPass));
        $alreadyQueuedTables = $this->queue->unresolvedAuthoritativeRefreshTableSet();
        $queued = 0;
        $alreadyQueued = 0;
        $unqueued = 0;
        foreach ($missingTables as $table) {
            $table = trim((string)$table);
            if ($table === '') {
                continue;
            }
            if (isset($alreadyQueuedTables[$table])) {
                $alreadyQueued++;
                continue;
            }
            if ($queued >= $maxPerPass) {
                $unqueued++;
                continue;
            }
            $this->queue->append($table, 'table_refresh', [], [], [
                'source' => 'bootstrap_missing_table',
                'queued_at' => date('c'),
                'schema_columns' => $this->mysql->describeTable($table),
            ]);
            $alreadyQueuedTables[$table] = true;
            $queued++;
        }
        return [
            'missing_total' => count($missingTables),
            'already_queued' => $alreadyQueued,
            'queued' => $queued,
            'unqueued' => $unqueued,
        ];
    }

}
