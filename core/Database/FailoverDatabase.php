<?php
/**
 * ENIX PLATFORM asynchronous active-passive database failover.
 *
 * Normal mode:
 *   durable local intent -> MySQL commit -> bounded worker -> SQLite.
 * Emergency mode:
 *   durable local event -> SQLite commit; the complete CMS keeps using SQLite.
 * Recovery:
 *   SQLite remains active while events replay to MySQL; touched tables are
 *   refreshed and verified before the state atomically returns to MYSQL_ACTIVE.
 *
 * SELECT/read paths never rebuild the mirror and never synchronously replay.
 */
namespace Enix\Database;

use RuntimeException;

class FailoverDatabase implements DatabaseInterface
{
    private const RECOVERY_REBUILD_PENDING = 4601;
    private MySQLDatabase $mysqlDatabase;
    private SQLiteDatabase $sqliteDatabase;
    private FailoverStateStore $stateStore;
    private FailoverOutbox $outbox;
    private FailoverOutbox $mirrorQueue;
    private array $config;
    private array $state;
    private string $failoverDir;
    private string $freshRestoreRequestPath;
    private bool $failoverEnabled;
    private bool $writeEnabled;
    private bool $replayEnabled;
    private bool $syncEnabled;
    private bool $syncOnRead = false;
    private string $syncProfile = 'async_full_schema_events';
    private int $pingInterval;
    private int $pingMaxInterval;
    private int $recoveryProbeCap;
    private int $replayBatchSize;
    private int $mirrorBatchSize;
    private string $conflictPolicy;
    private array $syncTables = [];
    private bool $restoreInProgress = false;
    private bool $workerScheduled = false;
    private string $scheduledTrigger = '';
    private $workerLockHandle = null;
    private $recoveryWriteGateHandle = null;
    private bool $recoveryWriteGateTransaction = false;
    private int $transactionDepth = 0;
    private string $currentTransactionId = '';
    /** @var array<int,array{event_id:string,context:array}> */
    private array $transactionMirrorEvents = [];
    private int $sqliteTransactionDepth = 0;
    private string $sqliteTransactionId = '';
    /** @var array<int,array{event_id:string,context:array}> */
    private array $sqliteTransactionEvents = [];

    public function __construct(array $config)
    {
        $this->config = $config;
        $this->failoverEnabled = array_key_exists('failover_enabled', $config) ? (bool)$config['failover_enabled'] : false;
        $this->writeEnabled = array_key_exists('failover_write_enabled', $config) ? (bool)$config['failover_write_enabled'] : true;
        $this->replayEnabled = array_key_exists('failover_replay_enabled', $config) ? (bool)$config['failover_replay_enabled'] : true;
        $this->syncEnabled = array_key_exists('failover_sync_enabled', $config) ? (bool)$config['failover_sync_enabled'] : true;
        // Deliberately ignore legacy true values. Stage 0/1/2/5 requires zero
        // mirror/state I/O from SELECT and ordinary read requests.
        $this->syncOnRead = false;
        $this->syncProfile = 'async_full_schema_events';
        $this->syncTables = array_values(array_unique(array_filter(array_map('strval', (array)($config['failover_sync_tables'] ?? [])), static fn(string $v): bool => $v !== '')));
        $this->pingInterval = max(5, (int)($config['failover_ping_interval'] ?? 20));
        $this->pingMaxInterval = max($this->pingInterval, (int)($config['failover_ping_max_interval'] ?? 180));
        $this->recoveryProbeCap = max(5, (int)($config['failover_recovery_probe_cap'] ?? 45));
        $this->replayBatchSize = max(1, min(1000, (int)($config['failover_replay_batch_size'] ?? 100)));
        $this->mirrorBatchSize = max(1, min(100, (int)($config['failover_mirror_batch_size'] ?? 20)));
        $policy = strtolower(trim((string)($config['failover_conflict_policy'] ?? 'sqlite_wins')));
        $this->conflictPolicy = in_array($policy, ['sqlite_wins', 'mysql_wins', 'manual'], true) ? $policy : 'sqlite_wins';

        $failoverDir = (string)($config['failover_dir'] ?? (DATA_DIR . '/failover'));
        $this->failoverDir = rtrim($failoverDir, '/\\');
        $this->freshRestoreRequestPath = $this->failoverDir . '/bootstrap/fresh-restore-request.json';
        $sqliteConfig = $config;
        $sqliteConfig['failover_sqlite_path'] = (string)($config['failover_sqlite_path'] ?? ($failoverDir . '/emergency.sqlite'));

        $this->mysqlDatabase = new MySQLDatabase($config);
        $this->sqliteDatabase = new SQLiteDatabase($sqliteConfig);
        $this->stateStore = new FailoverStateStore($failoverDir);
        $this->outbox = new FailoverOutbox($failoverDir . '/outbox');
        $this->mirrorQueue = new FailoverOutbox($failoverDir . '/mirror_queue');
        $this->state = $this->stateStore->load();
        if (!in_array((string)($this->state['mode'] ?? ''), ['mysql', 'sqlite', 'recovery', 'degraded'], true)) {
            $this->state['mode'] = 'mysql';
        }
        // Do not decrypt multi-megabyte queues in every ordinary CMS request.
        // Mutations maintain lightweight queue hints; exact counters are loaded
        // only by diagnostics, recovery, or the bounded worker.
        $this->state['pending_events'] = max(0, (int)($this->state['pending_events'] ?? 0));
        $this->state['conflicts'] = max(0, (int)($this->state['conflicts'] ?? 0));
        $this->state['mirror_queue_pending'] = max(0, (int)($this->state['mirror_queue_pending'] ?? 0));
    }

    public function connect(): bool
    {
        if ($this->isEmergencyMode()) {
            $connected = $this->sqliteDatabase->connect();
            // Recovery probes remain outside the current SELECT/GET request.
            // A due probe is only registered for the bounded after-response worker.
            if ((int)($this->state['next_ping_at'] ?? 0) <= time()) {
                $this->scheduleWorker('emergency_read_heartbeat');
            }
            return $connected;
        }

        try {
            $connected = $this->mysqlDatabase->connect();
            if ((string)($this->state['mode'] ?? 'mysql') !== 'mysql') {
                $this->state['mode'] = 'mysql';
                $this->state['last_error'] = '';
                $this->persistState();
            }
            $this->processFreshRestoreBootstrap();
            return $connected;
        } catch (\Throwable $e) {
            if (!$this->shouldFallback($e)) {
                throw $e;
            }
            $this->switchToSqlite($e);
            return true;
        }
    }

    /**
     * Consume the one-shot marker produced by Cloud Sync fresh restore.
     * The live source host never receives this marker: it exists only inside
     * the restored target tree. Until the complete MySQL -> SQLite refresh is
     * healthy, emergency fallback stays intentionally blocked so an empty or
     * partial mirror can never become authoritative.
     */
    private function processFreshRestoreBootstrap(): void
    {
        $this->state = $this->stateStore->load();
        $pendingFlag = !empty($this->state['fresh_restore_sync_pending']);
        $requestExists = is_file($this->freshRestoreRequestPath);

        if (!$requestExists && !$pendingFlag) {
            return;
        }

        $bootstrapDir = dirname($this->freshRestoreRequestPath);
        if (!is_dir($bootstrapDir) && !@mkdir($bootstrapDir, 0700, true) && !is_dir($bootstrapDir)) {
            return;
        }
        @chmod($bootstrapDir, 0700);
        $lockPath = $bootstrapDir . '/fresh-restore-bootstrap.lock';
        $lock = @fopen($lockPath, 'c+');
        if ($lock === false || !@flock($lock, LOCK_EX | LOCK_NB)) {
            if (is_resource($lock)) {
                @fclose($lock);
            }
            return;
        }
        @chmod($lockPath, 0600);

        try {
            $this->state = $this->stateStore->load();
            if ($this->freshRestoreMirrorIsHealthy()) {
                $this->completeFreshRestoreBootstrap();
                return;
            }

            if (!is_file($this->freshRestoreRequestPath)) {
                if (!empty($this->state['fresh_restore_sync_pending'])) {
                    $this->scheduleWorker('fresh_restore_bootstrap_continue');
                }
                return;
            }

            $request = $this->readFreshRestoreRequest();
            if ((string)($request['mode'] ?? '') !== 'fresh'
                || empty($request['generate_new_keyring'])
                || empty($request['initialize_empty_encrypted_sqlite'])
                || empty($request['queue_full_mysql_to_failover_sync'])
                || !array_key_exists('replay_archived_outbox', $request)
                || !empty($request['replay_archived_outbox'])
            ) {
                $this->recordFreshRestoreBootstrapFailure($request, 'Некорректный fresh-restore-request.json.');
                return;
            }

            $nextAttemptAt = (int)($request['next_attempt_at'] ?? 0);
            if ($nextAttemptAt > time()) {
                return;
            }

            $phase = (string)($request['phase'] ?? 'requested');
            if ($phase === 'requested' || $phase === '') {
                $this->state['mode'] = 'mysql';
                $this->state['fresh_restore_sync_pending'] = true;
                $this->state['fresh_restore_requested_at'] = (string)($request['prepared_at'] ?? $request['generated_at'] ?? date('c'));
                $this->state['fresh_restore_started_at'] = date('c');
                $this->state['fresh_restore_last_error'] = '';
                $this->state['last_mirror_sync_at'] = 0;
                $this->state['mirror_initialized_at'] = '';
                $this->state['mirror_skipped_tables'] = [];
                $this->persistState();

                // With data/keys absent, diagnostics creates a brand-new active
                // keyring atomically. Existing key material is never imported.
                $keyring = FailoverVault::keyringDiagnostics();
                $storage = $this->sqliteDatabase->recoverCorruptStorage('fresh_restore_bootstrap');
                $this->sqliteDatabase->connect();
                if (method_exists($this->sqliteDatabase, 'protectAtRestNow')) {
                    $this->sqliteDatabase->protectAtRestNow();
                }

                $request['phase'] = 'storage_initialized';
                $request['storage_initialized_at'] = date('c');
                $request['new_keyring_kid'] = (string)($keyring['active_kid'] ?? '');
                $request['new_keyring_version'] = (int)($keyring['active_version'] ?? 0);
                $request['storage_recovery'] = $storage;
                $request['attempts'] = max(0, (int)($request['attempts'] ?? 0));
                $request['next_attempt_at'] = 0;
                $this->writeFreshRestoreRequest($request);
                $this->stateStore->appendHistory('fresh_restore_storage_initialized', [
                    'keyring_kid' => (string)($keyring['active_kid'] ?? ''),
                    'keyring_version' => (int)($keyring['active_version'] ?? 0),
                    'archived_outbox_replayed' => false,
                ]);
            }

            $this->state = $this->stateStore->load();
            $this->state['fresh_restore_sync_pending'] = true;
            $this->persistState();

            $sync = $this->forceMirrorSync();
            if ((string)($sync['skipped'] ?? '') === 'worker_locked') {
                $request = $this->readFreshRestoreRequest();
                $request['phase'] = 'sync_waiting';
                $request['last_attempt_at'] = date('c');
                $request['next_attempt_at'] = time() + 10;
                $this->writeFreshRestoreRequest($request);
                return;
            }

            $request = $this->readFreshRestoreRequest();
            $request['phase'] = 'syncing';
            $request['sync_queued_at'] = (string)($request['sync_queued_at'] ?? date('c'));
            $request['last_sync_summary'] = $sync;
            $request['next_attempt_at'] = 0;
            $this->writeFreshRestoreRequest($request);
            $this->stateStore->appendHistory('fresh_restore_full_sync_queued', [
                'queued' => (int)($sync['queued'] ?? 0),
                'pending_after' => (int)($sync['pending_after'] ?? 0),
                'archived_outbox_replayed' => false,
            ]);

            $this->state = $this->stateStore->load();
            if ($this->freshRestoreMirrorIsHealthy()) {
                $this->completeFreshRestoreBootstrap();
            } else {
                $this->scheduleWorker('fresh_restore_bootstrap_continue');
            }
        } catch (\Throwable $e) {
            $request = $this->readFreshRestoreRequest(false);
            $this->recordFreshRestoreBootstrapFailure($request, $e->getMessage());
        } finally {
            @flock($lock, LOCK_UN);
            @fclose($lock);
        }
    }

    /** @return array<string,mixed> */
    private function readFreshRestoreRequest(bool $requireFile = true): array
    {
        if (!is_file($this->freshRestoreRequestPath)) {
            if ($requireFile) {
                throw new RuntimeException('Fresh restore bootstrap marker отсутствует.');
            }
            return [];
        }
        $raw = @file_get_contents($this->freshRestoreRequestPath);
        $decoded = is_string($raw) ? json_decode($raw, true) : null;
        if (!is_array($decoded)) {
            if ($requireFile) {
                throw new RuntimeException('Fresh restore bootstrap marker повреждён.');
            }
            return [];
        }
        return $decoded;
    }

    /** @param array<string,mixed> $request */
    private function writeFreshRestoreRequest(array $request): void
    {
        $request['updated_at'] = date('c');
        $json = json_encode($request, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (!is_string($json)) {
            throw new RuntimeException('Не удалось сериализовать fresh restore bootstrap marker.');
        }
        $tmp = $this->freshRestoreRequestPath . '.tmp.' . getmypid() . '.' . bin2hex(random_bytes(4));
        if (@file_put_contents($tmp, $json . "\n", LOCK_EX) === false) {
            @unlink($tmp);
            throw new RuntimeException('Не удалось обновить fresh restore bootstrap marker.');
        }
        @chmod($tmp, 0600);
        if (!@rename($tmp, $this->freshRestoreRequestPath)) {
            @unlink($tmp);
            throw new RuntimeException('Не удалось атомарно заменить fresh restore bootstrap marker.');
        }
        @chmod($this->freshRestoreRequestPath, 0600);
    }

    private function freshRestoreMirrorIsHealthy(): bool
    {
        $this->state = $this->stateStore->load();
        if (empty($this->state['fresh_restore_sync_pending'])) {
            return false;
        }
        if ($this->mirrorQueue->countPending() !== 0
            || $this->mirrorQueue->countAllUnresolved() !== 0
            || !empty($this->state['manual_full_sync_active'])) {
            return false;
        }
        $initialized = trim((string)($this->state['mirror_initialized_at'] ?? ''));
        $lastSyncAt = (int)($this->state['last_mirror_sync_at'] ?? 0);
        return $initialized !== '' && $lastSyncAt > 0 && trim((string)($this->state['mirror_last_error'] ?? '')) === '';
    }

    private function completeFreshRestoreBootstrap(): void
    {
        $request = $this->readFreshRestoreRequest(false);
        $completedAt = date('c');
        $this->state = $this->stateStore->load();
        $this->state['fresh_restore_sync_pending'] = false;
        $this->state['fresh_restore_completed_at'] = $completedAt;
        $this->state['fresh_restore_last_error'] = '';
        $this->persistState();

        $donePath = dirname($this->freshRestoreRequestPath) . '/fresh-restore-completed.json';
        $done = [
            'schema_version' => 1,
            'mode' => 'fresh',
            'completed_at' => $completedAt,
            'source_archive' => (string)($request['source_archive'] ?? ''),
            'new_keyring_kid' => (string)($request['new_keyring_kid'] ?? ''),
            'new_keyring_version' => (int)($request['new_keyring_version'] ?? 0),
            'mirror_initialized_at' => (string)($this->state['mirror_initialized_at'] ?? ''),
            'last_mirror_sync_at' => (int)($this->state['last_mirror_sync_at'] ?? 0),
            'archived_outbox_replayed' => false,
            'failover_enabled_after_full_sync' => true,
        ];
        $json = json_encode($done, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (is_string($json)) {
            @file_put_contents($donePath . '.tmp', $json . "\n", LOCK_EX);
            @chmod($donePath . '.tmp', 0600);
            @rename($donePath . '.tmp', $donePath);
            @chmod($donePath, 0600);
        }
        @unlink($this->freshRestoreRequestPath);
        $this->stateStore->appendHistory('fresh_restore_bootstrap_completed', $done);
    }

    /** @param array<string,mixed> $request */
    private function recordFreshRestoreBootstrapFailure(array $request, string $error): void
    {
        $safeError = $this->redactDatabaseError($error);
        $attempts = max(0, (int)($request['attempts'] ?? 0)) + 1;
        if (is_file($this->freshRestoreRequestPath)) {
            $request['phase'] = (string)($request['phase'] ?? 'requested');
            $request['attempts'] = $attempts;
            $request['last_attempt_at'] = date('c');
            $request['last_error'] = $safeError;
            $request['next_attempt_at'] = time() + min(300, max(10, 10 * $attempts));
            try {
                $this->writeFreshRestoreRequest($request);
            } catch (\Throwable $ignored) {
            }
        }
        $this->state = $this->stateStore->load();
        $this->state['fresh_restore_sync_pending'] = true;
        $this->state['fresh_restore_last_error'] = $safeError;
        $this->state['fresh_restore_last_attempt_at'] = date('c');
        try {
            $this->persistState();
            $this->stateStore->appendHistory('fresh_restore_bootstrap_failed', [
                'attempts' => $attempts,
                'error' => $safeError,
            ]);
        } catch (\Throwable $ignored) {
        }
    }

    public function close(): void
    {
        $this->mysqlDatabase->close();
        $this->sqliteDatabase->close();
    }

    public function query(string $sql, array $params = []): mixed
    {
        $mutation = $this->isMutationSql($sql);
        if ($this->isEmergencyMode()) {
            if (!$mutation) {
                return $this->sqliteDatabase->query($sql, $params);
            }
            $this->assertEmergencyWriteAllowed();
            $table = $this->extractMutationTable($sql) ?: 'system_events';
            try {
                return $this->executeEmergencyMutation(
                    $table,
                    'raw_sql',
                    [],
                    [],
                    [
                        'sql' => $sql,
                        'params' => $params,
                        'runtime_mode' => $this->getRuntimeMode(false),
                        'journal_first' => true,
                    ],
                    fn() => $this->sqliteDatabase->query($sql, $params),
                    static fn(mixed $result): array => ['applied_at' => date('c')]
                );
            } catch (FailoverRecoveryCutoverRetryException $retry) {
                return $this->query($sql, $params);
            }
        }

        $intent = null;
        if ($mutation && $this->syncEnabled) {
            $table = $this->extractMutationTable($sql) ?: 'system_events';
            $intent = $this->createMirrorIntent($table, $this->isSchemaSql($sql) ? 'schema_touch' : 'raw_sql', [], [], [
                'sql' => $sql,
                'params' => $params,
                'source' => 'mysql_query',
                'journal_first' => true,
                'identity_may_change' => preg_match('/^\s*(?:INSERT|REPLACE)\b/i', $sql) === 1,
            ]);
        }

        try {
            $result = $this->mysqlDatabase->query($sql, $params);
            if ($mutation && $this->syncEnabled) {
                if ($this->transactionDepth > 0 && is_array($intent)) {
                    $this->updateTransactionIntent($intent, [
                        'final_meta' => [
                            'sql' => $sql,
                            'params' => $params,
                            'mysql_insert_id' => $this->mysqlDatabase->lastInsertId(),
                        ],
                        'statement_applied_at' => date('c'),
                    ]);
                } elseif (is_array($intent)) {
                    $this->mirrorQueue->mark((string)$intent['event_id'], 'mysql_applied', 'mysql_commit', [
                        'final_meta' => [
                            'sql' => $sql,
                            'params' => $params,
                            'mysql_insert_id' => $this->mysqlDatabase->lastInsertId(),
                        ],
                        'committed_at' => date('c'),
                    ]);
                    $this->bumpMirrorQueueHint();
                    $this->scheduleWorker('mysql_mutation');
                }
            }
            return $result;
        } catch (\Throwable $e) {
            $fallback = $this->handleMirrorIntentFailure($intent, $e);
            if (!$fallback) {
                throw $e;
            }
            $this->switchToSqlite($e);
            return $this->query($sql, $params);
        }
    }

    public function findOne(string $table, array $conditions = []): ?array
    {
        return $this->callWithFailover(
            fn() => $this->mysqlDatabase->findOne($table, $conditions),
            fn() => $this->sqliteDatabase->findOne($table, $conditions)
        );
    }

    public function findAll(string $table, array $conditions = [], array $options = []): array
    {
        return $this->callWithFailover(
            fn() => $this->mysqlDatabase->findAll($table, $conditions, $options),
            fn() => $this->sqliteDatabase->findAll($table, $conditions, $options)
        );
    }

    public function insert(string $table, array $data): int
    {
        if ($this->isEmergencyMode()) {
            $this->assertEmergencyWriteAllowed();
            $prepared = $this->sqliteDatabase->prepareInsertData($table, $data);
            try {
                return (int)$this->executeEmergencyMutation(
                    $table,
                    'insert',
                    $prepared,
                    [],
                    [
                        'runtime_mode' => $this->getRuntimeMode(false),
                        'journal_first' => true,
                    ],
                    fn(): int => $this->sqliteDatabase->insert($table, $prepared),
                    static fn(mixed $id): array => [
                        'final_data' => array_replace($prepared, (int)$id !== 0 ? ['id' => (int)$id] : []),
                        'applied_at' => date('c'),
                    ]
                );
            } catch (FailoverRecoveryCutoverRetryException $retry) {
                return $this->insert($table, $data);
            }
        }

        // Outside an explicit transaction the local intent is durable before
        // MySQL changes. An unconfirmed insert is repaired by a bounded table
        // refresh, so a process crash cannot silently lose mirror work.
        $intent = null;
        if ($this->syncEnabled) {
            $intent = $this->createMirrorIntent($table, 'insert', $data, [], [
                'source' => 'mysql_crud',
                'journal_first' => true,
                'identity_may_change' => !array_key_exists('id', $data),
            ]);
        }
        try {
            $id = $this->mysqlDatabase->insert($table, $data);
            $final = $data;
            if ($id !== 0) {
                $final['id'] = $id;
            }
            if ($this->transactionDepth > 0 && is_array($intent)) {
                $this->updateTransactionIntent($intent, [
                    'final_data' => $final,
                    'statement_applied_at' => date('c'),
                ]);
            } elseif (is_array($intent)) {
                $this->mirrorQueue->mark((string)$intent['event_id'], 'mysql_applied', 'mysql_commit', [
                    'final_data' => $final,
                    'committed_at' => date('c'),
                ]);
                $this->bumpMirrorQueueHint();
                $this->scheduleWorker('mysql_mutation');
            }
            return $id;
        } catch (\Throwable $e) {
            $fallback = $this->handleMirrorIntentFailure($intent, $e);
            if (!$fallback) {
                throw $e;
            }
            $this->switchToSqlite($e);
            return $this->insert($table, $data);
        }
    }

    public function update(string $table, array $data, array $conditions): int
    {
        if ($this->isEmergencyMode()) {
            $this->assertEmergencyWriteAllowed();
            $before = $this->sqliteDatabase->findAll($table, $conditions);
            $after = [];
            foreach ($before as $row) {
                if (is_array($row)) {
                    $after[] = array_replace($row, $data);
                }
            }
            try {
                return (int)$this->executeEmergencyMutation(
                    $table,
                    'update',
                    $data,
                    $conditions,
                    [
                        'affected_rows' => $this->snapshotRows($before, true),
                        'after_rows' => $this->snapshotRows($after, true),
                        'runtime_mode' => $this->getRuntimeMode(false),
                        'journal_first' => true,
                    ],
                    fn(): int => $this->sqliteDatabase->update($table, $data, $conditions),
                    static fn(mixed $count): array => ['affected_count' => (int)$count, 'applied_at' => date('c')]
                );
            } catch (FailoverRecoveryCutoverRetryException $retry) {
                return $this->update($table, $data, $conditions);
            }
        }

        $intent = null;
        if ($this->syncEnabled) {
            $intent = $this->createMirrorIntent($table, 'update', $data, $conditions, [
                'source' => 'mysql_crud', 'journal_first' => true,
            ]);
        }
        try {
            $before = $this->mysqlDatabase->findAll($table, $conditions);
            $count = $this->mysqlDatabase->update($table, $data, $conditions);
            $afterRows = [];
            if ($count > 0) {
                foreach ($before as $row) {
                    if (!is_array($row)) continue;
                    if (isset($row['id'])) {
                        $fresh = $this->mysqlDatabase->findOne($table, ['id' => $row['id']]);
                        if (is_array($fresh)) $afterRows[] = $fresh;
                    } else {
                        $afterRows[] = array_replace($row, $data);
                    }
                }
            }
            $meta = ['after_rows' => $afterRows, 'source' => 'mysql_crud'];
            if ($this->transactionDepth > 0 && is_array($intent)) {
                if ($count > 0) {
                    $this->updateTransactionIntent($intent, [
                        'final_meta' => $meta,
                        'statement_applied_at' => date('c'),
                    ]);
                } else {
                    $this->cancelTransactionIntent($intent, 'mysql_noop');
                }
            } elseif (is_array($intent)) {
                if ($count > 0) {
                    $this->mirrorQueue->mark((string)$intent['event_id'], 'mysql_applied', 'mysql_commit', [
                        'final_meta' => $meta,
                        'committed_at' => date('c'),
                    ]);
                    $this->scheduleWorker('mysql_mutation');
                } else {
                    $this->mirrorQueue->mark((string)$intent['event_id'], 'ignored', 'mysql_noop');
                }
            }
            return $count;
        } catch (\Throwable $e) {
            $fallback = $this->handleMirrorIntentFailure($intent, $e);
            if (!$fallback) throw $e;
            $this->switchToSqlite($e);
            return $this->update($table, $data, $conditions);
        }
    }

    public function delete(string $table, array $conditions): int
    {
        if ($this->isEmergencyMode()) {
            $this->assertEmergencyWriteAllowed();
            $before = $this->sqliteDatabase->findAll($table, $conditions);
            try {
                return (int)$this->executeEmergencyMutation(
                    $table,
                    'delete',
                    [],
                    $conditions,
                    [
                        'affected_rows' => $this->snapshotRows($before, true),
                        'runtime_mode' => $this->getRuntimeMode(false),
                        'journal_first' => true,
                    ],
                    fn(): int => $this->sqliteDatabase->delete($table, $conditions),
                    static fn(mixed $count): array => ['affected_count' => (int)$count, 'applied_at' => date('c')]
                );
            } catch (FailoverRecoveryCutoverRetryException $retry) {
                return $this->delete($table, $conditions);
            }
        }

        $intent = null;
        if ($this->syncEnabled) {
            $intent = $this->createMirrorIntent($table, 'delete', [], $conditions, [
                'source' => 'mysql_crud', 'journal_first' => true,
            ]);
        }
        try {
            $before = $this->mysqlDatabase->findAll($table, $conditions);
            $count = $this->mysqlDatabase->delete($table, $conditions);
            $ids = [];
            foreach ($before as $row) if (is_array($row) && isset($row['id'])) $ids[] = $row['id'];
            $meta = ['deleted_ids' => $ids, 'source' => 'mysql_crud'];
            if ($this->transactionDepth > 0 && is_array($intent)) {
                if ($count > 0) {
                    $this->updateTransactionIntent($intent, [
                        'final_meta' => $meta,
                        'statement_applied_at' => date('c'),
                    ]);
                } else {
                    $this->cancelTransactionIntent($intent, 'mysql_noop');
                }
            } elseif (is_array($intent)) {
                if ($count > 0) {
                    $this->mirrorQueue->mark((string)$intent['event_id'], 'mysql_applied', 'mysql_commit', [
                        'final_meta' => $meta,
                        'committed_at' => date('c'),
                    ]);
                    $this->scheduleWorker('mysql_mutation');
                } else {
                    $this->mirrorQueue->mark((string)$intent['event_id'], 'ignored', 'mysql_noop');
                }
            }
            return $count;
        } catch (\Throwable $e) {
            $fallback = $this->handleMirrorIntentFailure($intent, $e);
            if (!$fallback) throw $e;
            $this->switchToSqlite($e);
            return $this->delete($table, $conditions);
        }
    }

    public function count(string $table, array $conditions = []): int
    {
        return $this->callWithFailover(
            fn() => $this->mysqlDatabase->count($table, $conditions),
            fn() => $this->sqliteDatabase->count($table, $conditions)
        );
    }

    public function beginTransaction(): bool
    {
        if ($this->isEmergencyMode()) {
            if ($this->sqliteTransactionDepth === 0) {
                $this->acquireRecoveryWriteGate(true);
                $this->state = $this->stateStore->load();
                if (!$this->isEmergencyMode()) {
                    $this->releaseRecoveryWriteGate();
                } else {
                    if (!$this->sqliteDatabase->beginTransaction()) {
                        $this->releaseRecoveryWriteGate();
                        return false;
                    }
                    $this->sqliteTransactionId = FailoverOutbox::uuidV4();
                    $this->sqliteTransactionEvents = [];
                }
            }
            if ($this->isEmergencyMode()) {
                $this->sqliteTransactionDepth++;
                return true;
            }
        }
        $ok = $this->mysqlDatabase->beginTransaction();
        if ($ok) {
            if ($this->transactionDepth === 0) {
                $this->currentTransactionId = FailoverOutbox::uuidV4();
                $this->transactionMirrorEvents = [];
            }
            $this->transactionDepth++;
        }
        return $ok;
    }

    public function commit(): bool
    {
        if ($this->isEmergencyMode()) {
            if ($this->sqliteTransactionDepth <= 0) {
                return true;
            }
            $this->sqliteTransactionDepth--;
            if ($this->sqliteTransactionDepth > 0) {
                return true;
            }
            $events = $this->sqliteTransactionEvents;
            $transactionId = $this->sqliteTransactionId;
            try {
                $ok = $this->sqliteDatabase->commit();
                if (!$ok) {
                    return false;
                }
                foreach ($events as $event) {
                    $this->outbox->mark((string)$event['event_id'], 'sqlite_applied', 'sqlite_transaction_commit', array_replace(
                        is_array($event['context'] ?? null) ? $event['context'] : [],
                        ['transaction_id' => $transactionId, 'committed_at' => date('c')]
                    ));
                }
                $this->sqliteTransactionEvents = [];
                $this->sqliteTransactionId = '';
                $this->refreshQueueStats(true);
                if ($events) {
                    $this->scheduleWorker('sqlite_transaction_commit');
                }
                return true;
            } catch (\Throwable $e) {
                // The receipt table allows the next worker to determine whether
                // SQLite committed before this PHP process lost control.
                $this->sqliteTransactionEvents = [];
                $this->sqliteTransactionId = '';
                throw $e;
            } finally {
                $this->releaseRecoveryWriteGate();
            }
        }
        try {
            $ok = $this->mysqlDatabase->commit();
        } catch (\Throwable $e) {
            if (!$this->shouldFallback($e) || $this->transactionDepth <= 0) {
                throw $e;
            }
            // The COMMIT outcome may be unknown after a broken connection.
            // Replaying the complete deterministic transaction through SQLite
            // preserves availability; replay idempotency/conflict checks later
            // make an already-committed MySQL outcome safe.
            $this->handoffOpenMySqlTransactionToSqlite('mysql_commit_outcome_unknown');
            $this->switchToSqlite($e);
            return $this->commit();
        }
        if (!$ok) {
            return false;
        }
        $this->transactionDepth = max(0, $this->transactionDepth - 1);
        if ($this->transactionDepth === 0) {
            $events = $this->transactionMirrorEvents;
            $this->transactionMirrorEvents = [];
            $transactionId = $this->currentTransactionId;
            $this->currentTransactionId = '';
            foreach ($events as $event) {
                $this->mirrorQueue->mark((string)$event['event_id'], 'mysql_applied', 'mysql_transaction_commit', array_replace(
                    is_array($event['context'] ?? null) ? $event['context'] : [],
                    [
                        'transaction_id' => $transactionId,
                        'committed_at' => date('c'),
                    ]
                ));
            }
            if ($events) {
                $this->bumpMirrorQueueHint();
                $this->scheduleWorker('mysql_transaction_commit');
            }
        }
        return true;
    }

    public function rollback(): bool
    {
        if ($this->isEmergencyMode()) {
            try {
                $ok = $this->sqliteDatabase->rollback();
                foreach ($this->sqliteTransactionEvents as $event) {
                    $this->outbox->mark((string)$event['event_id'], 'ignored', 'sqlite_transaction_rollback', [
                        'transaction_id' => $this->sqliteTransactionId,
                        'rolled_back_at' => date('c'),
                    ]);
                }
                $this->sqliteTransactionDepth = 0;
                $this->sqliteTransactionId = '';
                $this->sqliteTransactionEvents = [];
                $this->refreshQueueStats(true);
                return $ok;
            } finally {
                $this->releaseRecoveryWriteGate();
            }
        }
        $ok = $this->mysqlDatabase->rollback();
        foreach ($this->transactionMirrorEvents as $event) {
            $this->mirrorQueue->mark((string)$event['event_id'], 'ignored', 'mysql_transaction_rollback', [
                'transaction_id' => $this->currentTransactionId,
                'rolled_back_at' => date('c'),
            ]);
        }
        $this->transactionDepth = 0;
        $this->currentTransactionId = '';
        $this->transactionMirrorEvents = [];
        return $ok;
    }

    public function escape($value): string
    {
        return $this->isEmergencyMode() ? $this->sqliteDatabase->escape($value) : $this->mysqlDatabase->escape($value);
    }

    public function getAffectedRows(): int
    {
        $db = $this->isEmergencyMode() ? $this->sqliteDatabase : $this->mysqlDatabase;
        return method_exists($db, 'getAffectedRows') ? (int)$db->getAffectedRows() : 0;
    }

    public function lastInsertId(): int
    {
        return $this->isEmergencyMode() ? $this->sqliteDatabase->lastInsertId() : $this->mysqlDatabase->lastInsertId();
    }

    public function getTablePrefix(): string
    {
        return $this->mysqlDatabase->getTablePrefix();
    }

    public function getType(): string
    {
        // Preserve the logical SQL contract for legacy modules. The physical
        // engine is exposed by getRuntimeMode(); reporting `mysql` here keeps
        // full admin/services enabled while SQLiteSqlCompat translates the
        // MySQL-shaped queries during SQLITE_ACTIVE/RECOVERY.
        return 'mysql';
    }

    public function getPhysicalType(): string
    {
        return $this->isEmergencyMode() ? 'sqlite' : 'mysql';
    }

    public function getRuntimeMode(bool $probe = true): string
    {
        return (string)($this->state['mode'] ?? 'mysql');
    }

    public function getRuntimeLabel(): string
    {
        return $this->labelWithoutProbe();
    }

    public function isFailoverEnabled(): bool
    {
        return $this->failoverEnabled;
    }

    public function isFallbackActive(): bool
    {
        return $this->isEmergencyMode();
    }

    public function getLastError(): string
    {
        return (string)($this->state['last_error'] ?? '');
    }

    /** @return array<string,mixed> */
    public function getDiagnostics(): array
    {
        $this->refreshQueueStats(false);
        $sqlite = $this->sqliteDatabase->getDiagnostics();
        $tables = [];
        try { $tables = $this->sqliteDatabase->listLogicalTables(); } catch (\Throwable $e) { $tables = []; }
        $mirrorSyncedAt = (int)($this->state['last_mirror_sync_at'] ?? 0);
        $lag = $mirrorSyncedAt > 0 ? max(0, time() - $mirrorSyncedAt) : null;
        $workerAtRaw = (string)($this->state['mirror_worker_last_at'] ?? '');
        $workerAt = $workerAtRaw !== '' ? (strtotime($workerAtRaw) ?: 0) : 0;
        $pulseInterval = max(15, min(600, (int)($this->config['failover_pulse_interval'] ?? 60)));
        $pulseAutoTune = array_key_exists('failover_pulse_auto_tune', $this->config)
            ? (bool)$this->config['failover_pulse_auto_tune']
            : true;
        $pulseConfiguredBatch = max(1, min(100, (int)($this->config['failover_mirror_batch_size'] ?? 20)));
        $pulseConfiguredBudget = max(50, min(3000, (int)($this->config['failover_pulse_budget_ms'] ?? 750)));
        $workerAge = $workerAt > 0 ? max(0, time() - $workerAt) : null;
        $workerFresh = $workerAt > 0 && $workerAge <= max(180, $pulseInterval * 3);
        return array_replace($this->state, [
            'label' => $this->getRuntimeLabel(),
            'sqlite_supported' => SQLiteDatabase::isSupported(),
            'failover_enabled' => $this->failoverEnabled,
            'write_enabled' => $this->writeEnabled,
            'replay_enabled' => $this->replayEnabled,
            'conflict_policy' => $this->conflictPolicy,
            'auto_resolve_conflicts' => $this->conflictPolicy !== 'manual',
            'sync_enabled' => $this->syncEnabled,
            'sync_profile' => $this->syncProfile,
            'sync_tables_count' => count($tables),
            'sync_tables' => $tables,
            'mirror_total_rows' => $this->countMirroredRows(),
            'mirror_public_ready' => $this->isPublicMirrorReady(),
            'sync_on_read' => false,
            'worker_only_sync' => true,
            'mirror_queue_pending' => (int)($this->state['mirror_queue_pending'] ?? 0),
            'mirror_queue_unresolved' => (int)($this->state['mirror_queue_unresolved'] ?? 0),
            'mirror_queue_conflicts' => (int)($this->state['mirror_queue_conflicts'] ?? 0),
            'mirror_lag_seconds' => $lag,
            'pulse_interval' => $pulseInterval,
            'pulse_auto_tune' => $pulseAutoTune,
            'pulse_configured_batch_size' => $pulseConfiguredBatch,
            'pulse_configured_budget_ms' => $pulseConfiguredBudget,
            'mirror_worker_last_timestamp' => $workerAt,
            'mirror_worker_age_seconds' => $workerAge,
            'mirror_worker_fresh' => $workerFresh,
            'write_through_all_tables' => true,
            'write_through_scope' => 'async_full_schema_events',
            'recovery_probe_cap' => $this->recoveryProbeCap,
            'emergency_auth_ready' => in_array('users', $tables, true) && $this->sqliteDatabase->count('users') > 0,
            'mirror_initialized_at' => (string)($this->sqliteDatabase->getMetaValue('mirror_initialized_at') ?? ''),
            'mirror_skipped_tables' => (array)($this->state['mirror_skipped_tables'] ?? []),
            'mirror_last_error' => (string)($this->state['mirror_last_error'] ?? ''),
            'outbox_dir' => $this->outbox->getDir(),
            'mirror_queue_dir' => $this->mirrorQueue->getDir(),
            'failover_vault_available' => FailoverVault::isAvailable(),
            'failover_vault_enabled' => FailoverVault::isEnabled(),
            'failover_protection' => [
                'state' => $this->stateStore->getProtectionDiagnostics(),
                'outbox' => $this->outbox->getProtectionDiagnostics(),
                'mirror_queue' => $this->mirrorQueue->getProtectionDiagnostics(),
                'sqlite' => [
                    'enabled' => (bool)($sqlite['sqlite_encryption_enabled'] ?? false),
                    'available' => (bool)($sqlite['sqlite_encryption_available'] ?? false),
                    'plaintext_exists' => (bool)($sqlite['sqlite_plaintext_exists'] ?? false),
                    'encrypted_exists' => (bool)($sqlite['sqlite_encrypted_exists'] ?? false),
                    'encrypted_path' => (string)($sqlite['sqlite_encrypted_path'] ?? ''),
                    'encrypted_size_bytes' => (int)($sqlite['sqlite_encrypted_size_bytes'] ?? 0),
                ],
            ],
            'sqlite_encryption_enabled' => (bool)($sqlite['sqlite_encryption_enabled'] ?? false),
            'sqlite_encrypted_exists' => (bool)($sqlite['sqlite_encrypted_exists'] ?? false),
            'sqlite_plaintext_exists' => (bool)($sqlite['sqlite_plaintext_exists'] ?? false),
            'sqlite_encrypted_size_bytes' => (int)($sqlite['sqlite_encrypted_size_bytes'] ?? 0),
            'sqlite_path' => (string)($sqlite['sqlite_path'] ?? ''),
            'sqlite_exists' => (bool)($sqlite['sqlite_exists'] ?? false),
            'sqlite_size_bytes' => (int)($sqlite['sqlite_size_bytes'] ?? 0),
            'wal_exists' => (bool)($sqlite['wal_exists'] ?? false),
            'wal_size_bytes' => (int)($sqlite['wal_size_bytes'] ?? 0),
            'sqlite_integrity_ok' => $sqlite['sqlite_integrity_ok'] ?? null,
            'sqlite_integrity_error' => (string)($sqlite['sqlite_integrity_error'] ?? ''),
            'sqlite_integrity_corrupt' => !empty($sqlite['sqlite_integrity_corrupt']),
        ]);
    }

    /**
     * Queue a complete MySQL -> SQLite refresh and execute only one bounded
     * worker pass. A full snapshot must never run inside one admin POST on a
     * shared host: a long table list can exceed max_execution_time and produce
     * an uncatchable HTTP 500. The ordinary heartbeat completes the queue.
     *
     * @return array<string,mixed>
     */
    public function forceMirrorSync(): array
    {
        if ($this->getRuntimeMode(false) !== 'mysql') {
            throw new RuntimeException('Зеркало можно обновить только в MySQL-режиме.');
        }
        if (!$this->acquireWorkerLock()) {
            return [
                'ok' => true,
                'skipped' => 'worker_locked',
                'queued' => 0,
                'processed' => 0,
                'errors' => 0,
                'pending_after' => $this->mirrorQueue->countPending(),
            ];
        }

        try {
            $this->mysqlDatabase->connect();
            $this->state = $this->stateStore->load();
            $pendingBefore = $this->mirrorQueue->countPending();
            $queuedFullRefreshExists = $this->mirrorQueue->hasUnresolvedEvent('table_refresh', 'manual_full_sync');
            $alreadyActive = $pendingBefore > 0
                && (!empty($this->state['manual_full_sync_active']) || $queuedFullRefreshExists);
            if ($queuedFullRefreshExists && empty($this->state['manual_full_sync_active'])) {
                // Repair a stale state flag instead of enqueueing another full
                // copy of every logical table.
                $this->state['manual_full_sync_active'] = true;
                $this->state['manual_full_sync_recovered_at'] = date('c');
                $this->persistState();
            }
            $queued = 0;

            if (!$alreadyActive) {
                if ($pendingBefore === 0) {
                    $this->mirrorQueue->compactResolved();
                }
                $excluded = array_fill_keys(array_map('strval', (array)($this->config['failover_excluded_tables'] ?? [])), true);
                $scope = FailoverTableScope::classify($this->config, $this->mysqlDatabase->listLogicalTables());
                foreach ($scope['required_tables'] as $table) {
                    $table = trim((string)$table);
                    if ($table === '' || isset($excluded[$table])) {
                        continue;
                    }
                    $this->mirrorQueue->append($table, 'table_refresh', [], [], [
                        'source' => 'manual_full_sync',
                        'queued_at' => date('c'),
                    ]);
                    $queued++;
                }
                $this->state['manual_full_sync_active'] = true;
                $this->state['manual_full_sync_requested_at'] = date('c');
                $this->state['manual_full_sync_queued_tables'] = $queued;
                $this->state['mirror_queue_pending'] = $pendingBefore + $queued;
                $this->persistState();
                $this->stateStore->appendHistory('mirror_full_sync_queued', [
                    'queued_tables' => $queued,
                    'pending_before' => $pendingBefore,
                    'site_mode' => (string)($scope['site_mode'] ?? 'standard'),
                    'active_vertical' => $scope['active_vertical'] ?? null,
                    'inactive_vertical_tables_skipped' => count((array)($scope['inactive_vertical_tables'] ?? [])),
                ]);
            }

            // Exactly one event is attempted in the initiating POST. Even when
            // a table is relatively large, this avoids the former 100-pass loop.
            $summary = $this->runMirrorWorker(1, 'manual_full_sync_first_pass', true);
            $pendingAfter = (int)($summary['pending_after'] ?? $this->mirrorQueue->countPending());
            if ($pendingAfter > 0) {
                $this->scheduleWorker('manual_full_sync_continue');
            }

            return array_replace($summary, [
                'ok' => (int)($summary['errors'] ?? 0) === 0,
                'queued' => $queued,
                'already_active' => $alreadyActive,
                'pending_before' => $pendingBefore,
                'pending_after' => $pendingAfter,
            ]);
        } finally {
            $this->releaseWorkerLock();
        }
    }

    public function repairMirrorStorage(string $reason = 'manual'): array
    {
        if ($this->getRuntimeMode(false) !== 'mysql') {
            throw new RuntimeException('Пересоздание SQLite-зеркала доступно только при работающей MySQL.');
        }
        $result = $this->sqliteDatabase->recoverCorruptStorage($reason);
        $this->state['last_mirror_sync_at'] = 0;
        $this->state['mirror_initialized_at'] = '';
        $this->state['mirror_skipped_tables'] = [];
        $this->stateStore->appendHistory('mirror_storage_repaired', $result);
        $this->persistState();
        $result['sync'] = $this->forceMirrorSync();
        return $result;
    }

    public function protectFailoverStorage(): array
    {
        $sqliteProtected = method_exists($this->sqliteDatabase, 'protectAtRestNow') ? (bool)$this->sqliteDatabase->protectAtRestNow() : false;
        $state = $this->stateStore->protectExistingFiles();
        $outbox = $this->outbox->protectExistingFiles();
        $mirror = $this->mirrorQueue->protectExistingFiles();
        $result = ['sqlite_encrypted' => $sqliteProtected, 'state' => $state, 'outbox' => $outbox, 'mirror_queue' => $mirror];
        $this->stateStore->appendHistory('failover_storage_protected', $result);
        return $result;
    }

    public function getHistoryTail(int $limit = 40): array
    {
        return $this->stateStore->tailHistory($limit);
    }

    public function getConflictDetails(int $limit = 100): array
    {
        return $this->outbox->listConflicts($limit);
    }

    public function resolveConflict(string $eventId, string $strategy): array
    {
        if (!$this->acquireWorkerLock()) {
            throw new RuntimeException('Failover worker уже выполняется другим процессом.');
        }
        try {
            $this->mysqlDatabase->connect();
            $service = new FailoverReplayService($this->mysqlDatabase, $this->outbox, (array)($this->config['failover_foreign_keys'] ?? []), $this->conflictPolicy);
            $resolution = $service->resolveConflict($eventId, $strategy);
            $summary = $service->replay($this->replayBatchSize);
            $this->state['mode'] = 'recovery';
            $this->state['last_replay_at'] = time();
            $this->state['last_replay_result'] = (string)json_encode($summary, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $this->refreshQueueStats(false);
            $this->state['recovery_phase'] = 'replay';
            $this->state['recovery_pending_reason'] = $this->recoveryComplete($summary)
                ? 'Конфликт устранён. Готовится новое зеркало перед переключением на MySQL.'
                : 'Конфликт устранён. Replay SQLite → MySQL продолжается.';
            $this->scheduleNextPing(false);
            $this->persistState();
            $this->scheduleWorker('conflict_resolved_recovery_continue');
            $this->stateStore->appendHistory('conflict_resolved_recovery_continue', [
                'event_id' => $eventId,
                'strategy' => $strategy,
                'summary' => $summary,
            ]);
            return ['resolution' => $resolution, 'summary' => $summary];
        } finally {
            $this->releaseWorkerLock();
        }
    }

    public function forceReplay(): array
    {
        if (!$this->acquireWorkerLock()) {
            throw new RuntimeException('Failover worker уже выполняется другим процессом.');
        }
        try {
            return $this->runRecoveryPass('manual_replay', true);
        } finally {
            $this->releaseWorkerLock();
        }
    }

    /** Register a bounded after-response pass without doing failover I/O in the current request. */
    public function scheduleAsyncWorker(string $trigger = 'external_heartbeat'): void
    {
        $this->scheduleWorker($trigger);
    }

    /**
     * Public bounded worker entry used by cron/admin heartbeat/shutdown.
     * @return array<string,mixed>
     */
    public function runAsyncWorker(string $trigger = 'manual'): array
    {
        if (!$this->failoverEnabled) {
            return ['ok' => true, 'skipped' => 'failover_disabled'];
        }
        if (!$this->acquireWorkerLock()) {
            return ['ok' => true, 'skipped' => 'worker_locked'];
        }
        try {
            $this->state = $this->stateStore->load();
            if ($this->isEmergencyMode() || (string)($this->state['mode'] ?? '') === 'degraded') {
                return $this->runRecoveryPass($trigger, false);
            }
            return $this->runMirrorWorker($this->mirrorBatchSize, $trigger, true);
        } finally {
            $this->releaseWorkerLock();
        }
    }

    /** @return array<string,mixed> */
    private function runRecoveryPass(string $trigger, bool $force): array
    {
        $now = time();
        if (!$force && (int)($this->state['next_ping_at'] ?? 0) > $now) {
            return ['ok' => true, 'skipped' => 'probe_backoff', 'next_ping_at' => (int)$this->state['next_ping_at']];
        }
        $this->restoreInProgress = true;
        $this->state['last_ping_at'] = $now;
        try {
            $preparedRepair = $this->repairPreparedSqliteEvents(500);
            $this->mysqlDatabase->connect();
            $this->mysqlDatabase->query('SELECT 1');

            $generation = $this->beginRecoveryGeneration($trigger);
            $phase = (string)($this->state['recovery_phase'] ?? 'replay');
            $result = [
                'generation' => $generation,
                'phase_before' => $phase,
                'prepared_repair' => $preparedRepair,
            ];

            // Stage 1: only emergency SQLite -> MySQL events are replayed. The
            // pre-failover MySQL -> SQLite stream was archived as a historical
            // generation and is never poured back into its source database.
            if (in_array($phase, ['replay', 'replay_delta', ''], true)) {
                $this->state['mode'] = 'recovery';
                $this->state['recovery_phase'] = 'replay';
                $this->state['recovery_pending_reason'] = 'Возвращаются изменения, созданные во время аварийного SQLite-режима.';
                $this->persistState();

                $service = new FailoverReplayService(
                    $this->mysqlDatabase,
                    $this->outbox,
                    (array)($this->config['failover_foreign_keys'] ?? []),
                    $this->conflictPolicy
                );
                $summary = $service->replay($this->replayBatchSize);
                $summary['prepared_repair'] = $preparedRepair;
                $this->state['last_replay_at'] = time();
                $this->state['last_replay_result'] = (string)json_encode($summary, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                $this->state['recovery_replay_applied_total'] = max(0, (int)($this->state['recovery_replay_applied_total'] ?? 0))
                    + max(0, (int)($summary['applied'] ?? 0));
                $this->refreshQueueStats(false);
                $result['replay'] = $summary;

                if (!$this->recoveryComplete($summary)) {
                    $this->state['mode'] = 'recovery';
                    $this->state['recovery_phase'] = 'replay';
                    $this->state['last_error'] = '';
                    $this->state['recovery_pending_reason'] = 'SQLite остаётся активной: replay SQLite → MySQL ещё не завершён.';
                    $this->scheduleNextPing(false);
                    $this->persistState();
                    $this->scheduleWorker('recovery_replay_continue');
                    $result['phase_after'] = 'replay';
                    return ['ok' => true, 'summary' => $result];
                }

                $eventVerification = $service->verifyAppliedEvents(10000);
                $this->state['recovery_event_verification'] = $eventVerification;
                if (empty($eventVerification['ok'])) {
                    $this->state['recovery_pending_reason'] = $this->eventVerificationFailureMessage($eventVerification);
                    $this->persistState();
                    throw new RuntimeException($this->state['recovery_pending_reason']);
                }
                $queued = $this->queueRecoveryFullMirror($generation);
                $this->state['recovery_phase'] = 'rebuild';
                $this->state['recovery_pending_reason'] = 'Строится новое SQLite-зеркало из итоговой MySQL.';
                $this->persistState();
                $result['event_verification'] = $eventVerification;
                $result['rebuild_queued'] = $queued;
                $phase = 'rebuild';
            }

            // Stage 2: construct a new mirror generation from the already
            // updated MySQL. This is bounded by the same adaptive worker limits
            // and therefore remains safe for shared hosting.
            if ($phase === 'rebuild') {
                $mirror = $this->runMirrorWorker($this->mirrorBatchSize, 'recovery_full_rebuild', true);
                $result['rebuild'] = $mirror;
                $this->state = $this->stateStore->load();
                $this->state['mode'] = 'recovery';
                $this->state['recovery_phase'] = 'rebuild';
                $this->state['recovery_rebuild_processed_total'] = max(0, (int)($this->state['recovery_rebuild_processed_total'] ?? 0))
                    + max(0, (int)($mirror['applied'] ?? 0));

                if ((int)($mirror['errors'] ?? 0) > 0
                    || (int)($mirror['unresolved_after'] ?? 0) > 0
                    || (int)($mirror['pending_after'] ?? 0) > 0
                ) {
                    $this->state['recovery_pending_reason'] = 'Новое SQLite-зеркало ещё строится.';
                    $this->scheduleNextPing(false);
                    $this->persistState();
                    $this->scheduleWorker('recovery_rebuild_continue');
                    $result['phase_after'] = 'rebuild';
                    return ['ok' => (int)($mirror['errors'] ?? 0) === 0, 'summary' => $result];
                }

                $this->state['recovery_phase'] = 'cutover';
                $this->state['recovery_rebuild_completed_at'] = date('c');
                $this->state['recovery_pending_reason'] = 'Ожидается короткая атомарная проверка и переключение на MySQL.';
                $this->persistState();
                $phase = 'cutover';
            }

            // Stage 3: briefly block new emergency writes. Existing SQLite
            // transactions finish first; then the finite late tail is replayed,
            // all outage-touched tables are refreshed, verified and the mode is
            // atomically changed to MYSQL_ACTIVE before the gate is released.
            if ($phase === 'cutover') {
                $cutoverLock = $this->acquireRecoveryCutoverLock();
                if (!is_resource($cutoverLock)) {
                    $this->state['mode'] = 'recovery';
                    $this->state['recovery_phase'] = 'cutover';
                    $this->state['recovery_pending_reason'] = 'Ожидается завершение текущей SQLite-записи перед переключением.';
                    $this->scheduleNextPing(false);
                    $this->persistState();
                    $this->scheduleWorker('recovery_cutover_wait');
                    $result['phase_after'] = 'cutover';
                    $result['cutover'] = ['ok' => true, 'skipped' => 'write_gate_busy'];
                    return ['ok' => true, 'summary' => $result];
                }

                try {
                    $this->state = $this->stateStore->load();
                    $this->mysqlDatabase->connect();
                    $this->mysqlDatabase->query('SELECT 1');
                    $service = new FailoverReplayService(
                        $this->mysqlDatabase,
                        $this->outbox,
                        (array)($this->config['failover_foreign_keys'] ?? []),
                        $this->conflictPolicy
                    );
                    $lateReplay = $service->replay(max($this->replayBatchSize, 1000));
                    $result['late_replay'] = $lateReplay;
                    $this->state['last_replay_at'] = time();
                    $this->state['last_replay_result'] = (string)json_encode($lateReplay, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                    $this->refreshQueueStats(false);

                    if (!$this->recoveryComplete($lateReplay)) {
                        $this->state['mode'] = 'recovery';
                        $this->state['recovery_phase'] = 'cutover';
                        $this->state['recovery_pending_reason'] = 'Появился поздний хвост SQLite → MySQL; он будет доперенесён перед переключением.';
                        $this->scheduleNextPing(false);
                        $this->persistState();
                        $this->scheduleWorker('recovery_cutover_tail');
                        $result['phase_after'] = 'cutover';
                        return ['ok' => true, 'summary' => $result];
                    }

                    $verify = $this->verifyAndSwitchToMySql();
                    $result['verification'] = $verify;
                    $result['phase_after'] = 'completed';
                    return ['ok' => true, 'summary' => $result];
                } finally {
                    $this->releaseRecoveryCutoverLock($cutoverLock);
                }
            }

            $result['phase_after'] = (string)($this->state['recovery_phase'] ?? $phase);
            return ['ok' => true, 'summary' => $result];
        } catch (\Throwable $e) {
            $hasGeneration = trim((string)($this->state['recovery_generation_id'] ?? '')) !== '';
            $this->state['mode'] = $this->sqliteAvailable()
                ? ($hasGeneration ? 'recovery' : 'sqlite')
                : 'degraded';

            // Missing required tables are an expected bounded continuation,
            // not a failed MySQL recovery probe. Recording them as
            // recovery_probe_failed made a healthy rebuild look like an error
            // and obscured the real empty-table catalog loop.
            if ((int)$e->getCode() === self::RECOVERY_REBUILD_PENDING) {
                $this->state['last_error'] = '';
                $this->scheduleNextPing(false);
                $this->persistState();
                return [
                    'ok' => true,
                    'summary' => [
                        'phase_after' => 'rebuild',
                        'repair_queued' => true,
                        'pending_reason' => (string)($this->state['recovery_pending_reason'] ?? ''),
                        'missing_tables' => (array)($this->state['recovery_required_tables_missing'] ?? []),
                        'queued_now' => (int)($this->state['recovery_required_tables_queued'] ?? 0),
                    ],
                ];
            }

            $this->state['last_error'] = $this->redactDatabaseError($e->getMessage());
            $this->state['recovery_pending_reason'] = $this->state['last_error'];
            $this->scheduleNextPing(false);
            $this->stateStore->appendHistory('recovery_probe_failed', [
                'trigger' => $trigger,
                'phase' => (string)($this->state['recovery_phase'] ?? ''),
                'generation_id' => (string)($this->state['recovery_generation_id'] ?? ''),
                'error' => $this->state['last_error'],
            ]);
            $this->persistState();
            return ['ok' => false, 'error' => $this->state['last_error']];
        } finally {
            $this->restoreInProgress = false;
        }
    }

    /** @return array<string,mixed> */
    private function beginRecoveryGeneration(string $trigger): array
    {
        $sourceSwitchAt = (string)($this->state['last_switch_at'] ?? '');
        $existingId = trim((string)($this->state['recovery_generation_id'] ?? ''));
        $existingSource = (string)($this->state['recovery_source_switch_at'] ?? '');
        if ($existingId !== '' && $existingSource === $sourceSwitchAt) {
            return [
                'generation_id' => $existingId,
                'resumed' => true,
                'retired_mirror' => (array)($this->state['recovery_retired_mirror_generation'] ?? []),
            ];
        }

        try {
            $suffix = bin2hex(random_bytes(4));
        } catch (\Throwable $e) {
            $suffix = substr(hash('sha256', microtime(true) . '|' . getmypid()), 0, 8);
        }
        $generationId = 'recovery_' . date('Ymd_His') . '_' . $suffix;
        $retired = $this->mirrorQueue->retireGeneration(
            'pre_' . $generationId,
            'superseded_by_sqlite_authoritative_recovery',
            [
                'trigger' => $trigger,
                'source_switch_at' => $sourceSwitchAt,
                'note' => 'События уже возникли в MySQL и не replay-ятся обратно в MySQL.',
            ]
        );

        $this->state['mode'] = 'recovery';
        $this->state['recovery_generation_id'] = $generationId;
        $this->state['recovery_source_switch_at'] = $sourceSwitchAt;
        $this->state['recovery_started_at'] = date('c');
        $this->state['recovery_phase'] = 'replay';
        $this->state['recovery_retired_mirror_generation'] = $retired;
        $this->state['recovery_replay_applied_total'] = 0;
        $this->state['recovery_rebuild_processed_total'] = 0;
        $this->state['recovery_rebuild_total_tables'] = 0;
        $this->state['recovery_rebuild_queued_at'] = '';
        $this->state['recovery_rebuild_completed_at'] = '';
        $this->state['recovery_completed_at'] = '';
        $this->state['recovery_event_verification'] = [];
        $this->state['recovery_mirror_verification'] = [];
        $this->state['mirror_resolved_since_compaction'] = 0;
        $this->state['manual_full_sync_active'] = false;
        $this->state['mirror_queue_pending'] = 0;
        $this->state['mirror_queue_unresolved'] = 0;
        $this->state['mirror_queue_conflicts'] = 0;
        $this->state['last_error'] = '';
        $this->state['recovery_pending_reason'] = 'Начат replay SQLite → MySQL.';
        $this->persistState();
        $this->stateStore->appendHistory('recovery_generation_started', [
            'generation_id' => $generationId,
            'source_switch_at' => $sourceSwitchAt,
            'retired_mirror' => $retired,
        ]);

        return [
            'generation_id' => $generationId,
            'resumed' => false,
            'retired_mirror' => $retired,
        ];
    }

    /** @param array<string,mixed> $generation @return array<string,mixed> */
    private function queueRecoveryFullMirror(array $generation): array
    {
        $generationId = (string)($generation['generation_id'] ?? $this->state['recovery_generation_id'] ?? '');
        $excluded = array_fill_keys(array_map('strval', (array)($this->config['failover_excluded_tables'] ?? [])), true);
        $scope = FailoverTableScope::classify($this->config, $this->mysqlDatabase->listLogicalTables());
        $planned = $this->mirrorQueue->tableSetByMeta('table_refresh', 'recovery_full_sync', $generationId);
        $queuedNow = 0;
        $total = 0;
        foreach ($scope['required_tables'] as $table) {
            $table = trim((string)$table);
            if ($table === '' || isset($excluded[$table])) {
                continue;
            }
            $total++;
            if (isset($planned[$table])) {
                continue;
            }
            $this->mirrorQueue->append($table, 'table_refresh', [], [], [
                'source' => 'recovery_full_sync',
                'recovery_generation_id' => $generationId,
                'queued_at' => date('c'),
            ]);
            $planned[$table] = true;
            $queuedNow++;
        }
        $this->state['recovery_rebuild_total_tables'] = $total;
        $this->state['recovery_rebuild_queued_at'] = (string)($this->state['recovery_rebuild_queued_at'] ?? date('c'));
        $this->refreshQueueStats(false);
        $this->stateStore->appendHistory('recovery_full_mirror_queued', [
            'generation_id' => $generationId,
            'total_tables' => $total,
            'already_planned' => max(0, count($planned) - $queuedNow),
            'queued_now' => $queuedNow,
            'site_mode' => (string)($scope['site_mode'] ?? 'standard'),
            'active_vertical' => $scope['active_vertical'] ?? null,
            'inactive_vertical_tables_skipped' => count((array)($scope['inactive_vertical_tables'] ?? [])),
        ]);
        return [
            'generation_id' => $generationId,
            'already_queued' => $queuedNow === 0,
            'queued_tables' => $total,
            'queued_now' => $queuedNow,
            'pending' => (int)($this->state['mirror_queue_pending'] ?? $total),
        ];
    }

    /** @param array<string,mixed> $verification */
    private function eventVerificationFailureMessage(array $verification): string
    {
        $errors = is_array($verification['errors'] ?? null) ? $verification['errors'] : [];
        $first = is_array($errors[0] ?? null) ? $errors[0] : [];
        $eventId = trim((string)($first['event_id'] ?? ''));
        $table = trim((string)($first['table'] ?? ''));
        $stage = trim((string)($first['stage'] ?? ''));
        $error = trim((string)($first['error'] ?? ''));
        $details = [];
        if ($stage !== '') {
            $details[] = $stage;
        }
        if ($table !== '') {
            $details[] = $table;
        }
        if ($eventId !== '') {
            $details[] = substr($eventId, 0, 8);
        }
        $suffix = $details !== [] ? ' [' . implode(' · ', $details) . ']' : '';
        if ($error !== '') {
            return 'Событийная сверка SQLite → MySQL не пройдена' . $suffix . ': ' . $this->redactDatabaseError($error);
        }
        return 'Событийная сверка SQLite → MySQL не пройдена' . $suffix . '.';
    }

    /** @return array<string,mixed> */
    private function verifyAndSwitchToMySql(): array
    {
        $service = new FailoverReplayService(
            $this->mysqlDatabase,
            $this->outbox,
            (array)($this->config['failover_foreign_keys'] ?? []),
            $this->conflictPolicy
        );
        $eventVerification = $service->verifyAppliedEvents(10000);
        $this->state['recovery_event_verification'] = $eventVerification;
        if (empty($eventVerification['ok'])) {
            $this->state['recovery_pending_reason'] = $this->eventVerificationFailureMessage($eventVerification);
            $this->persistState();
            throw new RuntimeException($this->state['recovery_pending_reason']);
        }
        if ($this->mirrorQueue->countAllUnresolved() !== 0) {
            throw new RuntimeException('Новое SQLite-зеркало ещё не завершено.');
        }
        $mirrorVerification = $this->verifyRecoveryMirrorCompleteness();

        $tables = $this->outbox->touchedTables(true);
        $verified = [];
        foreach ($tables as $table) {
            if ($table === 'system_events') {
                continue;
            }
            $rows = $this->mysqlDatabase->findAll($table);
            $this->sqliteDatabase->replaceTable($table, $rows);
            $mysqlCount = count($rows);
            $sqliteCount = $this->sqliteDatabase->count($table);
            $mysqlChecksum = $this->mysqlDatabase->tableChecksum($table);
            $sqliteChecksum = $this->sqliteDatabase->tableChecksum($table);
            if ($mysqlCount !== $sqliteCount || !hash_equals($mysqlChecksum, $sqliteChecksum)) {
                throw new RuntimeException('Сверка после replay не пройдена для таблицы ' . $table . '.');
            }
            $verified[] = ['table' => $table, 'rows' => $mysqlCount, 'checksum' => $mysqlChecksum];
        }
        $completedGeneration = (string)($this->state['recovery_generation_id'] ?? '');
        $this->state['mode'] = 'mysql';
        $this->state['last_error'] = '';
        $this->state['recovery_pending_reason'] = '';
        $this->state['recovery_phase'] = 'completed';
        $this->state['recovery_completed_at'] = date('c');
        $this->state['recovery_last_completed_generation_id'] = $completedGeneration;
        $this->state['last_verified_at'] = date('c');
        $this->state['last_verified_tables'] = count($verified);
        $this->state['recovery_mirror_verification'] = $mirrorVerification;
        $this->scheduleNextPing(true);
        $this->outbox->compactResolved();
        $this->mirrorQueue->compactResolved();
        $this->persistState();
        $this->stateStore->appendHistory('switch_to_mysql_after_verify', [
            'generation_id' => $completedGeneration,
            'mirror_verification' => $mirrorVerification,
            'tables' => $verified,
        ]);
        return [
            'ok' => true,
            'generation_id' => $completedGeneration,
            'event_verification' => $eventVerification,
            'mirror_verification' => $mirrorVerification,
            'tables' => $verified,
        ];
    }

    private function recoveryComplete(array $summary): bool
    {
        // Only the emergency SQLite -> MySQL outbox decides whether replay is
        // complete. The old MySQL -> SQLite generation is archived separately
        // and can never block or echo data back into its source database.
        return (int)($summary['pending'] ?? 0) === 0
            && (int)($summary['conflicts_total'] ?? 0) === 0
            && (int)($summary['errors'] ?? 0) === 0
            && $this->outbox->countAllUnresolved() === 0;
    }

    /** @return array<string,mixed> */
    private function verifyRecoveryMirrorCompleteness(): array
    {
        $excluded = array_fill_keys(array_map('strval', (array)($this->config['failover_excluded_tables'] ?? [])), true);
        $scope = FailoverTableScope::classify($this->config, $this->mysqlDatabase->listLogicalTables());
        $requiredTables = [];
        foreach ((array)($scope['required_tables'] ?? []) as $table) {
            $table = trim((string)$table);
            if ($table !== '' && !isset($excluded[$table])) {
                $requiredTables[$table] = true;
            }
        }

        $sqliteTables = array_fill_keys(array_map('strval', $this->sqliteDatabase->listLogicalTables()), true);
        $missing = array_values(array_diff(array_keys($requiredTables), array_keys($sqliteTables)));
        sort($missing, SORT_STRING);
        $this->state['recovery_rebuild_total_tables'] = count($requiredTables);
        $this->state['recovery_rebuild_processed_total'] = max(0, count($requiredTables) - count($missing));
        $this->state['recovery_inactive_vertical_tables_skipped'] = count((array)($scope['inactive_vertical_tables'] ?? []));

        if ($missing !== []) {
            $queued = $this->queueMissingRecoveryTables($missing, (string)($this->state['recovery_generation_id'] ?? ''));
            $this->state['mode'] = 'recovery';
            $this->state['recovery_phase'] = 'rebuild';
            $this->state['recovery_pending_reason'] = 'Новое SQLite-зеркало достраивается: обязательные таблицы поставлены в очередь.';
            $this->state['recovery_required_tables_missing'] = $missing;
            $this->state['recovery_required_tables_queued'] = (int)($queued['queued_now'] ?? 0);
            $this->state['recovery_inactive_vertical_tables_skipped'] = count((array)($scope['inactive_vertical_tables'] ?? []));
            $this->refreshQueueStats(false);
            $this->scheduleNextPing(false);
            $this->persistState();
            $this->scheduleWorker('recovery_required_tables_continue');
            $this->stateStore->appendHistory('recovery_required_tables_queued', [
                'missing_tables' => $missing,
                'queued_now' => (int)($queued['queued_now'] ?? 0),
                'already_queued' => (int)($queued['already_queued'] ?? 0),
                'site_mode' => (string)($scope['site_mode'] ?? 'standard'),
                'active_vertical' => $scope['active_vertical'] ?? null,
                'inactive_vertical_tables_skipped' => count((array)($scope['inactive_vertical_tables'] ?? [])),
            ]);
            throw new RuntimeException(
                'Новое SQLite-зеркало неполное: обязательные таблицы '
                . implode(', ', array_slice($missing, 0, 10))
                . ' поставлены в очередь достройки.',
                self::RECOVERY_REBUILD_PENDING
            );
        }

        return [
            'ok' => true,
            'site_mode' => (string)($scope['site_mode'] ?? 'standard'),
            'active_vertical' => $scope['active_vertical'] ?? null,
            'mysql_tables' => count($requiredTables),
            'required_mysql_tables' => count($requiredTables),
            'sqlite_tables' => count($sqliteTables),
            'inactive_vertical_tables_skipped' => count((array)($scope['inactive_vertical_tables'] ?? [])),
            'missing_tables' => [],
            'verified_at' => date('c'),
        ];
    }

    /**
     * Queue only still-missing operational tables. Inactive vertical tables are
     * intentionally absent from this list and cannot delay the recovery cutover.
     *
     * @param list<string> $missingTables
     * @return array{queued_now:int,already_queued:int}
     */
    private function queueMissingRecoveryTables(array $missingTables, string $generationId): array
    {
        $alreadyPlanned = $this->mirrorQueue->unresolvedAuthoritativeRefreshTableSet();
        $queuedNow = 0;
        $alreadyQueued = 0;
        foreach ($missingTables as $table) {
            $table = trim((string)$table);
            if ($table === '') {
                continue;
            }
            if (isset($alreadyPlanned[$table])) {
                $alreadyQueued++;
                continue;
            }
            $this->mirrorQueue->append($table, 'table_refresh', [], [], [
                'source' => 'recovery_required_table',
                'recovery_generation_id' => $generationId,
                'queued_at' => date('c'),
                'schema_columns' => $this->mysqlDatabase->describeTable($table),
            ]);
            $alreadyPlanned[$table] = true;
            $queuedNow++;
        }
        return ['queued_now' => $queuedNow, 'already_queued' => $alreadyQueued];
    }

    private function callWithFailover(callable $mysqlCall, callable $sqliteCall): mixed
    {
        if ($this->isEmergencyMode()) {
            return $sqliteCall();
        }
        try {
            return $mysqlCall();
        } catch (\Throwable $e) {
            if (!$this->shouldFallback($e)) {
                throw $e;
            }
            $this->switchToSqlite($e);
            return $sqliteCall();
        }
    }

    private function switchToSqlite(\Throwable $e): void
    {
        if (!$this->failoverEnabled) {
            throw $e;
        }
        try {
            $this->sqliteDatabase->connect();
            // Pending normal-mode events contain full row/raw mutation data and
            // can be applied without MySQL before traffic switches. When an
            // open MySQL transaction has already been handed off, its SQLite
            // transaction must remain isolated until the caller commits it.
            if ($this->sqliteTransactionDepth === 0) {
                $localDrain = $this->runMirrorWorker(5000, 'failover_local_drain', false);
                if ((int)($localDrain['errors'] ?? 0) > 0) {
                    $this->stateStore->appendHistory('failover_local_drain_incomplete', $localDrain);
                }
            }
        } catch (\Throwable $sqliteError) {
            $this->state['mode'] = 'degraded';
            $this->state['last_error'] = 'MySQL и SQLite недоступны.';
            $this->stateStore->appendHistory('failover_degraded', [
                'mysql_error' => $this->redactDatabaseError($e->getMessage()),
                'sqlite_error' => $sqliteError->getMessage(),
            ]);
            $this->persistState();
            throw new RuntimeException($this->state['last_error'], 0, $e);
        }
        $this->mysqlDatabase->close();
        $this->state['mode'] = 'sqlite';
        $this->state['last_error'] = $this->redactDatabaseError($e->getMessage());
        $this->state['last_switch_at'] = date('c');
        $this->state['recovery_phase'] = '';
        $this->state['recovery_generation_id'] = '';
        $this->state['recovery_source_switch_at'] = '';
        $this->state['recovery_pending_reason'] = '';
        $this->scheduleNextPing(false);
        $this->stateStore->appendHistory('switch_to_sqlite', ['error' => $this->state['last_error']]);
        $this->persistState();
        $this->scheduleWorker('mysql_failure');
    }

    /**
     * Execute one emergency mutation with a durable intent and a SQLite receipt
     * committed atomically with the domain write.
     */
    private function executeEmergencyMutation(
        string $table,
        string $operation,
        array $data,
        array $conditions,
        array $meta,
        callable $apply,
        ?callable $contextBuilder = null
    ): mixed {
        $insideTransaction = $this->sqliteTransactionDepth > 0;
        $gateAcquiredHere = false;
        if (!$insideTransaction && !is_resource($this->recoveryWriteGateHandle)) {
            $gateAcquiredHere = $this->acquireRecoveryWriteGate(false);
        }

        // A request object may have been created while RECOVERY was active and
        // reach its mutation just after another worker completed the atomic
        // cut-over. Reload under the shared gate and retry through the normal
        // MySQL path instead of creating one last orphan SQLite event.
        $this->state = $this->stateStore->load();
        if (!$this->isEmergencyMode()) {
            if ($gateAcquiredHere) {
                $this->releaseRecoveryWriteGate();
            }
            throw new FailoverRecoveryCutoverRetryException('Recovery cut-over completed; retry mutation on MySQL.');
        }

        $initialStatus = $insideTransaction ? 'sqlite_transaction_pending' : 'sqlite_pending';
        $event = $this->outbox->append($table, $operation, $data, $conditions, array_replace($meta, [
            'transaction_id' => $insideTransaction ? $this->sqliteTransactionId : '',
            'direction' => 'sqlite_to_mysql',
            'recovery_generation_id' => (string)($this->state['recovery_generation_id'] ?? ''),
        ]), $initialStatus);
        $eventId = (string)$event['event_id'];
        $ownedTransaction = !$insideTransaction;

        try {
            if ($ownedTransaction) {
                $this->sqliteDatabase->beginTransaction();
            }
            $result = $apply();
            $context = $contextBuilder !== null ? (array)$contextBuilder($result) : ['applied_at' => date('c')];
            $this->sqliteDatabase->recordEventReceipt($eventId);
            if ($ownedTransaction) {
                $this->sqliteDatabase->commit();
                $this->outbox->mark($eventId, 'sqlite_applied', 'emergency_sqlite_commit', $context);
            } else {
                $this->sqliteTransactionEvents[] = [
                    'event_id' => $eventId,
                    'context' => array_replace($context, ['transaction_id' => $this->sqliteTransactionId]),
                ];
            }
            $this->refreshQueueStats(true);
            $this->scheduleWorker($insideTransaction ? 'sqlite_transaction_mutation' : 'sqlite_mutation');
            return $result;
        } catch (\Throwable $e) {
            if ($ownedTransaction) {
                try {
                    $this->sqliteDatabase->rollback();
                } catch (\Throwable $ignored) {
                }
            }
            $this->outbox->mark($eventId, 'ignored', 'sqlite_apply_rolled_back', [
                'error' => $this->redactDatabaseError($e->getMessage()),
                'rolled_back_at' => date('c'),
            ]);
            $this->refreshQueueStats(true);
            throw $e;
        } finally {
            if ($gateAcquiredHere) {
                $this->releaseRecoveryWriteGate();
            }
        }
    }

    /** @return array<string,mixed> */
    private function repairPreparedSqliteEvents(int $limit): array
    {
        $summary = ['checked' => 0, 'repaired' => 0, 'committed' => 0, 'rolled_back' => 0, 'errors' => 0];
        $events = $this->outbox->eventsWithStatus(['sqlite_pending', 'sqlite_transaction_pending'], $limit);
        foreach ($events as $event) {
            $summary['checked']++;
            $eventId = (string)($event['event_id'] ?? '');
            $status = (string)($event['_outbox_status'] ?? 'sqlite_pending');
            if ($eventId === '') {
                continue;
            }
            try {
                if ($this->sqliteDatabase->hasEventReceipt($eventId)) {
                    $this->outbox->mark($eventId, 'sqlite_applied', 'receipt_recovered_after_process_exit', [
                        'recovered_at' => date('c'),
                    ]);
                    $summary['committed']++;
                    continue;
                }
                if ($status === 'sqlite_transaction_pending') {
                    // SQLite rolls back an unfinished transaction when the
                    // connection/process disappears. No receipt proves that
                    // this event was never committed.
                    $this->outbox->mark($eventId, 'ignored', 'uncommitted_sqlite_transaction_recovered', [
                        'recovered_at' => date('c'),
                    ]);
                    $summary['rolled_back']++;
                    continue;
                }
                $this->sqliteDatabase->beginTransaction();
                $this->applyPreparedEventToSqlite($event);
                $this->sqliteDatabase->recordEventReceipt($eventId);
                $this->sqliteDatabase->commit();
                $this->outbox->mark($eventId, 'sqlite_applied', 'prepared_event_reapplied', [
                    'recovered_at' => date('c'),
                ]);
                $summary['repaired']++;
            } catch (\Throwable $e) {
                try {
                    $this->sqliteDatabase->rollback();
                } catch (\Throwable $ignored) {
                }
                $this->outbox->mark($eventId, 'conflict', 'prepared_event_repair_failed', [
                    'error' => $this->redactDatabaseError($e->getMessage()),
                    'requires_manual_resolution' => true,
                ]);
                $summary['errors']++;
            }
        }
        $this->refreshQueueStats(false);
        return $summary;
    }

    private function applyPreparedEventToSqlite(array $event): void
    {
        $table = (string)($event['table'] ?? '');
        $operation = (string)($event['operation'] ?? '');
        $data = is_array($event['data'] ?? null) ? $event['data'] : [];
        $conditions = is_array($event['conditions'] ?? null) ? $event['conditions'] : [];
        $meta = is_array($event['meta'] ?? null) ? $event['meta'] : [];
        if ($operation === 'insert') {
            $this->sqliteDatabase->insert($table, $data);
            return;
        }
        if ($operation === 'update') {
            $this->sqliteDatabase->update($table, $data, $conditions);
            return;
        }
        if ($operation === 'delete') {
            $this->sqliteDatabase->delete($table, $conditions);
            return;
        }
        if ($operation === 'raw_sql') {
            $sql = (string)($meta['sql'] ?? '');
            $params = is_array($meta['params'] ?? null) ? $meta['params'] : [];
            if ($sql === '') {
                throw new RuntimeException('Подготовленное raw_sql событие не содержит SQL.');
            }
            $this->sqliteDatabase->query($sql, $params);
            return;
        }
        throw new RuntimeException('Неподдерживаемая подготовленная SQLite-операция: ' . $operation);
    }

    private function handleMirrorIntentFailure(?array $intent, \Throwable $error): bool
    {
        $fallback = $this->shouldFallback($error);
        if (!is_array($intent)) {
            if ($fallback && $this->transactionDepth > 0) {
                $this->handoffOpenMySqlTransactionToSqlite('mysql_transaction_connection_failure');
            }
            return $fallback;
        }

        if ($this->transactionDepth > 0) {
            $this->cancelTransactionIntent($intent, $fallback ? 'mysql_statement_not_committed' : 'mysql_apply_failed');
            if ($fallback) {
                // MySQL rolls back an open transaction when its connection is
                // lost. Move every earlier deterministic intent into one SQLite
                // transaction so the caller can still commit or roll back it.
                $this->handoffOpenMySqlTransactionToSqlite('mysql_transaction_connection_failure');
            }
            return $fallback;
        }

        $eventId = (string)($intent['event_id'] ?? '');
        if (!$fallback && $this->isIdempotentSchemaAlreadyApplied($intent, $error)) {
            $this->mirrorQueue->mark($eventId, 'ignored', 'schema_already_applied', [
                'error' => $this->redactDatabaseError($error->getMessage()),
                'auto_resolved' => true,
                'resolved_at' => date('c'),
            ]);
            return false;
        }

        $this->mirrorQueue->mark($eventId, $fallback ? 'ignored' : 'conflict', $fallback ? 'promoted_to_emergency' : 'mysql_apply_failed', [
            'error' => $this->redactDatabaseError($error->getMessage()),
            'failed_at' => date('c'),
        ]);
        return $fallback;
    }

    private function isIdempotentSchemaAlreadyApplied(array $intent, \Throwable $error): bool
    {
        if ((string)($intent['operation'] ?? '') !== 'schema_touch') {
            return false;
        }
        return preg_match('/(?:Duplicate column name|Duplicate key name|Table .+ already exists)/i', $error->getMessage()) === 1;
    }

    private function createMirrorIntent(string $table, string $operation, array $data, array $conditions, array $meta): ?array
    {
        if (!$this->syncEnabled) {
            return null;
        }
        $event = $this->mirrorQueue->append($table, $operation, $data, $conditions, array_replace($meta, [
            'direction' => 'mysql_to_sqlite',
            'queued_at' => date('c'),
            'transaction_id' => $this->transactionDepth > 0 ? $this->currentTransactionId : '',
        ]));
        if ($this->transactionDepth > 0) {
            $context = [
                'transaction_id' => $this->currentTransactionId,
                'intent_at' => date('c'),
            ];
            $this->mirrorQueue->mark((string)$event['event_id'], 'transaction_pending', 'mysql_transaction_intent', $context);
            $this->transactionMirrorEvents[] = [
                'event_id' => (string)$event['event_id'],
                'context' => $context,
            ];
        }
        return $event;
    }

    private function updateTransactionIntent(array $event, array $context): void
    {
        $eventId = (string)($event['event_id'] ?? '');
        if ($eventId === '') {
            return;
        }
        foreach ($this->transactionMirrorEvents as &$entry) {
            if ((string)($entry['event_id'] ?? '') !== $eventId) {
                continue;
            }
            $entry['context'] = array_replace(
                is_array($entry['context'] ?? null) ? $entry['context'] : [],
                $context
            );
            $this->mirrorQueue->mark($eventId, 'transaction_pending', 'mysql_transaction_statement_applied', $entry['context']);
            unset($entry);
            return;
        }
        unset($entry);
    }

    private function cancelTransactionIntent(array $event, string $reason): void
    {
        $eventId = (string)($event['event_id'] ?? '');
        if ($eventId === '') {
            return;
        }
        $this->mirrorQueue->mark($eventId, 'ignored', $reason, [
            'transaction_id' => $this->currentTransactionId,
            'resolved_at' => date('c'),
        ]);
        $this->transactionMirrorEvents = array_values(array_filter(
            $this->transactionMirrorEvents,
            static fn(array $entry): bool => (string)($entry['event_id'] ?? '') !== $eventId
        ));
    }

    private function handoffOpenMySqlTransactionToSqlite(string $reason): void
    {
        if ($this->transactionDepth <= 0) {
            return;
        }
        $events = $this->transactionMirrorEvents;
        $sourceDepth = $this->transactionDepth;
        $sourceTransactionId = $this->currentTransactionId !== ''
            ? $this->currentTransactionId
            : FailoverOutbox::uuidV4();

        $this->sqliteDatabase->connect();
        // Bring all already committed normal-mode events into SQLite before the
        // handed-off transaction starts. transaction_pending events are skipped.
        $drain = $this->runMirrorWorker(5000, 'pre_transaction_handoff', false);
        if ((int)($drain['errors'] ?? 0) > 0) {
            throw new RuntimeException('Невозможно передать транзакцию в SQLite: зеркало не согласовано.');
        }

        $this->sqliteDatabase->beginTransaction();
        $this->sqliteTransactionDepth = $sourceDepth;
        $this->sqliteTransactionId = $sourceTransactionId;
        $this->sqliteTransactionEvents = [];
        try {
            foreach ($events as $entry) {
                $mirrorEventId = (string)($entry['event_id'] ?? '');
                $mirrorEvent = $this->mirrorQueue->findEvent($mirrorEventId);
                if (!is_array($mirrorEvent)) {
                    throw new RuntimeException('Не найден transaction intent ' . $mirrorEventId . '.');
                }
                $context = is_array($entry['context'] ?? null) ? $entry['context'] : [];
                $table = (string)($mirrorEvent['table'] ?? '');
                $operation = (string)($mirrorEvent['operation'] ?? '');
                $data = is_array($context['final_data'] ?? null)
                    ? $context['final_data']
                    : (is_array($mirrorEvent['data'] ?? null) ? $mirrorEvent['data'] : []);
                $conditions = is_array($context['final_conditions'] ?? null)
                    ? $context['final_conditions']
                    : (is_array($mirrorEvent['conditions'] ?? null) ? $mirrorEvent['conditions'] : []);
                $meta = is_array($mirrorEvent['meta'] ?? null) ? $mirrorEvent['meta'] : [];
                if (is_array($context['final_meta'] ?? null)) {
                    $meta = array_replace_recursive($meta, $context['final_meta']);
                }
                $meta = array_replace_recursive($meta, [
                    'direction' => 'sqlite_to_mysql',
                    'handoff_reason' => $reason,
                    'source_mirror_event_id' => $mirrorEventId,
                    'transaction_id' => $sourceTransactionId,
                ]);
                $outboxEvent = $this->outbox->append(
                    $table,
                    $operation,
                    $data,
                    $conditions,
                    $meta,
                    'sqlite_transaction_pending'
                );
                $this->applyPreparedEventToSqlite($outboxEvent);
                $this->sqliteDatabase->recordEventReceipt((string)$outboxEvent['event_id']);
                $this->sqliteTransactionEvents[] = [
                    'event_id' => (string)$outboxEvent['event_id'],
                    'context' => [
                        'transaction_id' => $sourceTransactionId,
                        'source_mirror_event_id' => $mirrorEventId,
                        'handed_off_at' => date('c'),
                    ],
                ];
                $this->mirrorQueue->mark($mirrorEventId, 'ignored', 'handed_off_to_sqlite', [
                    'outbox_event_id' => (string)$outboxEvent['event_id'],
                    'transaction_id' => $sourceTransactionId,
                    'reason' => $reason,
                ]);
            }
        } catch (\Throwable $e) {
            try {
                $this->sqliteDatabase->rollback();
            } catch (\Throwable $ignored) {
            }
            foreach ($this->sqliteTransactionEvents as $event) {
                $this->outbox->mark((string)$event['event_id'], 'ignored', 'sqlite_handoff_rollback', [
                    'transaction_id' => $sourceTransactionId,
                    'error' => $this->redactDatabaseError($e->getMessage()),
                ]);
            }
            $this->sqliteTransactionDepth = 0;
            $this->sqliteTransactionId = '';
            $this->sqliteTransactionEvents = [];
            throw $e;
        } finally {
            $this->transactionDepth = 0;
            $this->currentTransactionId = '';
            $this->transactionMirrorEvents = [];
        }
    }

    private function appendMirrorEvent(string $table, string $operation, array $data, array $conditions, array $meta): void
    {
        $event = $this->createMirrorIntent($table, $operation, $data, $conditions, $meta);
        if (is_array($event) && $this->transactionDepth === 0) {
            $this->mirrorQueue->mark((string)$event['event_id'], 'mysql_applied', 'mysql_commit', [
                'committed_at' => date('c'),
            ]);
            $this->bumpMirrorQueueHint();
            $this->scheduleWorker('mysql_mutation');
        }
    }

    /** @return array<string,mixed> */
    private function runMirrorWorker(int $limit, string $trigger, bool $allowMySql): array
    {
        $worker = new FailoverMirrorWorker($this->mysqlDatabase, $this->sqliteDatabase, $this->mirrorQueue, $this->stateStore, $this->config);
        $summary = $worker->run($limit, $trigger, $allowMySql);
        $this->state = $this->stateStore->load();
        return $summary;
    }

    private function scheduleWorker(string $trigger): void
    {
        if (!$this->failoverEnabled || $this->workerScheduled || PHP_SAPI === 'cli') {
            return;
        }

        $this->workerScheduled = true;
        $this->scheduledTrigger = $trigger;

        // A normal HTTP mutation must never execute mirror replay in shutdown.
        // On shared hosting fastcgi_finish_request() is not a guarantee of a free
        // PHP-FPM slot: the process remains busy and several POST requests can
        // exhaust the pool or be killed by the host. Leave only a tiny wake-up
        // marker for cron/admin heartbeat/manual diagnostics.
        $marker = $this->stateStore->getDir() . '/mirror-worker.wakeup.json';
        $payload = json_encode([
            'trigger' => $trigger,
            'queued_at' => date('c'),
            'pid' => function_exists('getmypid') ? (int)getmypid() : 0,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (is_string($payload)) {
            @file_put_contents($marker . '.tmp', $payload, LOCK_EX);
            @rename($marker . '.tmp', $marker);
        }

        // Legacy shutdown execution is now explicit opt-in only. It is disabled
        // by default even when fastcgi_finish_request() exists.
        $allowShutdownWorker = !empty($this->config['failover_http_shutdown_worker'])
            && function_exists('fastcgi_finish_request');
        if (!$allowShutdownWorker) {
            return;
        }

        register_shutdown_function(function (): void {
            try {
                @fastcgi_finish_request();
                if ($this->sqliteTransactionDepth > 0) {
                    $this->rollback();
                }
                $this->runAsyncWorker($this->scheduledTrigger !== '' ? $this->scheduledTrigger : 'shutdown');
            } catch (\Throwable $e) {
                try {
                    $this->stateStore->appendHistory('async_worker_shutdown_error', ['error' => $e->getMessage()]);
                } catch (\Throwable $ignored) {
                }
            } finally {
                $this->close();
            }
        });
    }

    private function bumpMirrorQueueHint(): void
    {
        $current = (int)($this->state['mirror_queue_pending'] ?? 0);
        $this->state['mirror_queue_pending'] = max(1, $current + 1);
    }

    /**
     * Shared gate for every emergency mutation. The final recovery cut-over
     * takes an exclusive lock, waits for open SQLite transactions to finish,
     * replays the finite tail, refreshes touched tables and switches mode.
     */
    private function acquireRecoveryWriteGate(bool $transaction): bool
    {
        if (is_resource($this->recoveryWriteGateHandle)) {
            if ($transaction) {
                $this->recoveryWriteGateTransaction = true;
            }
            return true;
        }
        $path = $this->stateStore->getDir() . '/recovery-cutover.lock';
        $handle = @fopen($path, 'c+');
        if ($handle === false || !@flock($handle, LOCK_SH)) {
            if (is_resource($handle)) {
                @fclose($handle);
            }
            throw new RuntimeException('Не удалось открыть защитный шлюз recovery.');
        }
        @chmod($path, 0600);
        $this->recoveryWriteGateHandle = $handle;
        $this->recoveryWriteGateTransaction = $transaction;
        return true;
    }

    private function releaseRecoveryWriteGate(): void
    {
        if (is_resource($this->recoveryWriteGateHandle)) {
            @flock($this->recoveryWriteGateHandle, LOCK_UN);
            @fclose($this->recoveryWriteGateHandle);
        }
        $this->recoveryWriteGateHandle = null;
        $this->recoveryWriteGateTransaction = false;
    }

    private function acquireRecoveryCutoverLock()
    {
        $path = $this->stateStore->getDir() . '/recovery-cutover.lock';
        $handle = @fopen($path, 'c+');
        if ($handle === false || !@flock($handle, LOCK_EX | LOCK_NB)) {
            if (is_resource($handle)) {
                @fclose($handle);
            }
            return null;
        }
        @chmod($path, 0600);
        return $handle;
    }

    private function releaseRecoveryCutoverLock($handle): void
    {
        if (is_resource($handle)) {
            @flock($handle, LOCK_UN);
            @fclose($handle);
        }
    }

    private function acquireWorkerLock(): bool
    {
        $path = $this->stateStore->getDir() . '/async-worker.lock';
        $handle = @fopen($path, 'c+');
        if ($handle === false || !@flock($handle, LOCK_EX | LOCK_NB)) {
            if (is_resource($handle)) fclose($handle);
            return false;
        }
        $this->workerLockHandle = $handle;
        return true;
    }

    private function releaseWorkerLock(): void
    {
        if (is_resource($this->workerLockHandle)) {
            @flock($this->workerLockHandle, LOCK_UN);
            @fclose($this->workerLockHandle);
        }
        $this->workerLockHandle = null;
    }

    private function shouldFallback(\Throwable $e): bool
    {
        if (!$this->failoverEnabled || !empty($this->state['fresh_restore_sync_pending'])) return false;
        $current = $e;
        while ($current instanceof \Throwable) {
            if ($this->isConnectionException($current)) return true;
            $current = $current->getPrevious();
        }
        return false;
    }

    private function isConnectionException(\Throwable $e): bool
    {
        $code = (int)$e->getCode();
        if (in_array($code, [1040,1042,1045,1049,2002,2003,2006,2013,2055], true)) return true;
        $message = function_exists('mb_strtolower') ? mb_strtolower((string)$e->getMessage()) : strtolower((string)$e->getMessage());
        foreach (['ошибка подключения','подключение не установлено','не удалось подключиться','connection refused','server has gone away','lost connection',"can't connect",'could not connect','no connection','timed out','php_network_getaddresses','access denied for user'] as $pattern) {
            if (str_contains($message, $pattern)) return true;
        }
        return false;
    }

    private function isMutationSql(string $sql): bool
    {
        $verb = strtoupper((string)(preg_split('/\s+/', ltrim(preg_replace('/^(?:\s*\/\*.*?\*\/\s*)+/s', '', $sql) ?? $sql))[0] ?? ''));
        return in_array($verb, ['INSERT','REPLACE','UPDATE','DELETE','CREATE','ALTER','DROP','TRUNCATE','RENAME'], true);
    }

    private function isSchemaSql(string $sql): bool
    {
        $verb = strtoupper((string)(preg_split('/\s+/', ltrim($sql))[0] ?? ''));
        return in_array($verb, ['CREATE','ALTER','DROP','RENAME'], true);
    }

    private function extractMutationTable(string $sql): string
    {
        $patterns = [
            '/^\s*(?:INSERT|REPLACE)\s+(?:IGNORE\s+)?INTO\s+([^\s(]+)/i',
            '/^\s*UPDATE\s+([^\s]+)/i',
            '/^\s*DELETE\s+FROM\s+([^\s]+)/i',
            '/^\s*(?:CREATE|ALTER|DROP|TRUNCATE|RENAME)\s+(?:TABLE\s+)?(?:IF\s+(?:NOT\s+)?EXISTS\s+)?([^\s(]+)/i',
        ];
        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $sql, $m)) {
                $table = str_replace(['`','"'], '', trim((string)$m[1]));
                $prefix = $this->mysqlDatabase->getTablePrefix();
                if ($prefix !== '' && str_starts_with($table, $prefix)) $table = substr($table, strlen($prefix));
                if (preg_match('/^\{([A-Za-z_][A-Za-z0-9_]*)\}$/', $table, $tm)) $table = $tm[1];
                return preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $table) ? $table : '';
            }
        }
        return '';
    }

    private function scheduleNextPing(bool $restored): void
    {
        if ($restored) {
            $this->state['ping_backoff_step'] = 0;
            $this->state['next_ping_at'] = 0;
            return;
        }
        $step = (int)($this->state['ping_backoff_step'] ?? 0) + 1;
        $this->state['ping_backoff_step'] = $step;
        $delay = (int)min($this->pingInterval * (2 ** max(0, $step - 1)), $this->pingMaxInterval, $this->recoveryProbeCap);
        $this->state['next_ping_at'] = time() + max(5, $delay);
    }

    private function persistState(): void
    {
        $this->refreshQueueStats(false);
        $this->state['updated_at'] = date('c');
        $this->stateStore->save($this->state);
        if (session_status() === PHP_SESSION_ACTIVE) {
            $_SESSION['db_runtime_mode'] = (string)($this->state['mode'] ?? 'mysql');
            $_SESSION['db_runtime_label'] = $this->labelWithoutProbe();
            $_SESSION['db_runtime_last_error'] = (string)($this->state['last_error'] ?? '');
            $_SESSION['db_runtime_next_ping_at'] = !empty($this->state['next_ping_at']) ? date('Y-m-d H:i:s', (int)$this->state['next_ping_at']) : '';
            $_SESSION['db_runtime_pending_events'] = (int)($this->state['pending_events'] ?? 0);
            $_SESSION['db_runtime_conflicts'] = (int)($this->state['conflicts'] ?? 0);
        }
    }

    private function refreshQueueStats(bool $persist = false): void
    {
        $replayStats = $this->outbox->pendingBatch(1);
        $mirrorStats = $this->mirrorQueue->pendingBatch(1);
        $this->state['pending_events'] = (int)($replayStats['pending'] ?? 0);
        $this->state['conflicts'] = (int)($replayStats['conflicts'] ?? 0);
        $this->state['mirror_queue_pending'] = (int)($mirrorStats['pending'] ?? 0);
        $this->state['mirror_queue_unresolved'] = (int)($mirrorStats['unresolved'] ?? 0);
        $this->state['mirror_queue_conflicts'] = (int)($mirrorStats['conflicts'] ?? 0);
        if ($persist) $this->persistState();
    }

    private function labelWithoutProbe(): string
    {
        $mode = (string)($this->state['mode'] ?? 'mysql');
        if ($mode === 'recovery') {
            return match ((string)($this->state['recovery_phase'] ?? 'replay')) {
                'rebuild' => 'SQLite активна — строится новое зеркало из MySQL',
                'cutover' => 'SQLite активна — финальная сверка перед MySQL',
                default => 'SQLite активна — аварийные изменения возвращаются в MySQL',
            };
        }
        return match ($mode) {
            'mysql' => 'MySQL (основной)',
            'degraded' => 'MySQL и SQLite недоступны',
            default => 'SQLite (полный аварийный режим)',
        };
    }

    private function isEmergencyMode(): bool
    {
        return in_array((string)($this->state['mode'] ?? ''), ['sqlite','recovery'], true);
    }

    private function assertEmergencyWriteAllowed(): void
    {
        if (!$this->writeEnabled) {
            throw new RuntimeException('Запись в аварийную SQLite отключена конфигурацией.');
        }
    }

    private function sqliteAvailable(): bool
    {
        try { return $this->sqliteDatabase->connect(); } catch (\Throwable $e) { return false; }
    }

    private function snapshotRows(array $rows, bool $includeRow = false): array
    {
        $snapshots = [];
        foreach ($rows as $row) {
            if (!is_array($row) || !isset($row['id'])) continue;
            $snapshot = ['id' => (int)$row['id'], 'before_hash' => SQLiteDatabase::hashRow($row), 'hash_version' => 3];
            if ($includeRow) $snapshot['row'] = $row;
            $snapshots[] = $snapshot;
        }
        return $snapshots;
    }

    private function countMirroredRows(): int
    {
        $total = 0;
        try {
            foreach ($this->sqliteDatabase->listLogicalTables() as $table) $total += $this->sqliteDatabase->count($table);
        } catch (\Throwable $e) { return 0; }
        return $total;
    }

    private function isPublicMirrorReady(): bool
    {
        if (!$this->failoverEnabled || !$this->syncEnabled) return false;
        try {
            return $this->sqliteDatabase->getMetaValue('mirror_initialized_at') !== null
                && $this->sqliteDatabase->count('users') > 0
                && $this->mirrorQueue->countPending() === 0
                && empty($this->state['mirror_last_error'] ?? '');
        } catch (\Throwable $e) { return false; }
    }

    private function redactDatabaseError(string $message): string
    {
        $message = preg_replace("/(Access denied for user\s+)[^\s]+/i", '$1[redacted]', $message) ?? $message;
        $message = preg_replace('/password\s*[:=]\s*[^\s|]+/i', 'password=[redacted]', $message) ?? $message;
        return mb_substr(trim($message), 0, 500);
    }
}

final class FailoverRecoveryCutoverRetryException extends RuntimeException
{
}
