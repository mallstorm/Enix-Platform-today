<?php
/**
 * Enix Platform Failover Storage protocol 3 - encrypted append-only JSONL outbox.
 */
namespace Enix\Database;

use RuntimeException;

class FailoverOutbox
{
    private string $dir;
    private string $eventsFile;
    private string $statusFile;
    private string $statusJournalFile;
    private string $lockFile;
    /** @var array<string,array<string,mixed>>|null */
    private ?array $statusCache = null;
    /** @var list<string>|null */
    private ?array $eventLineCache = null;

    public function __construct(string $dir)
    {
        $this->dir = rtrim($dir, '/\\');
        $this->eventsFile = $this->dir . '/events.jsonl';
        $this->statusFile = $this->dir . '/status.json';
        $this->statusJournalFile = $this->dir . '/status.log.jsonl';
        $this->lockFile = $this->dir . '/outbox.lock';
        $this->ensureDir();
    }

    public function append(string $table, string $operation, array $data = [], array $conditions = [], array $meta = [], string $initialStatus = 'pending'): array
    {
        $initialStatus = $this->sanitizeStatus($initialStatus);
        $event = [
            'event_id' => self::uuidV4(),
            'schema_version' => 1,
            'created_at' => date('c'),
            'table' => $this->sanitizeTable($table),
            'operation' => $operation,
            'data' => $data,
            'conditions' => $conditions,
            'meta' => $meta,
            // The immutable event carries its initial state as the crash-safe
            // fallback when a process dies between JSONL append and status index update.
            'initial_status' => $initialStatus,
        ];
        $event['checksum'] = $this->checksum($event);
        $payload = json_encode($event, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (!is_string($payload)) {
            throw new RuntimeException('Не удалось сериализовать событие outbox.');
        }
        // The immutable JSONL record already contains initial_status. Do not
        // rewrite the complete status index during enqueue: on large queues that
        // turns every normal MySQL write into an O(n) filesystem operation.
        // The first real transition (mysql_applied, conflict, ignored, etc.) is
        // persisted by mark().
        $this->withLock(function () use ($payload): void {
            FailoverVault::appendText($this->eventsFile, $payload . "\n");
            if (is_array($this->eventLineCache)) {
                $this->eventLineCache[] = $payload;
            }
        });
        return $event;
    }

    public function pending(int $limit = 500): array
    {
        return $this->replayable($limit, false);
    }

    /** Drop only in-process decrypted snapshots; durable files are untouched. */
    public function refreshRuntimeSnapshot(): void
    {
        $this->statusCache = null;
        $this->eventLineCache = null;
    }


    /**
     * Read the encrypted queue once and return a bounded replay batch together
     * with truthful counters. Worker code must not decrypt the same multi-MB
     * event/status files four or five times during one short maintenance pulse.
     *
     * @return array{events:array<int,array<string,mixed>>,pending:int,unresolved:int,conflicts:int}
     */
    public function pendingBatch(int $limit = 500, bool $includeConflicts = false): array
    {
        $limit = max(1, $limit);
        $statuses = $this->loadStatuses();
        $events = [];
        $pending = 0;
        $unresolved = 0;
        $conflicts = 0;
        if (!FailoverVault::exists($this->eventsFile)) {
            return ['events' => [], 'pending' => 0, 'unresolved' => 0, 'conflicts' => 0];
        }

        foreach ($this->readEventLines() as $line) {
            $event = json_decode(trim($line), true);
            if (!is_array($event) || empty($event['event_id'])) {
                continue;
            }
            $eventId = (string)$event['event_id'];
            $status = $this->effectiveStatus($event, $statuses);
            if (!in_array($status, ['applied', 'ignored'], true)) {
                $unresolved++;
            }
            if ($status === 'conflict') {
                $conflicts++;
            }
            if (in_array($status, [
                'applied', 'ignored', 'transaction_pending',
                'sqlite_pending', 'sqlite_transaction_pending',
                'mysql_pending', 'mysql_transaction_pending'
            ], true)) {
                continue;
            }
            if ($status === 'conflict') {
                $context = is_array($statuses[$eventId]['context'] ?? null) ? $statuses[$eventId]['context'] : [];
                if (!$includeConflicts || !empty($context['requires_manual_resolution']) || !empty($context['auto_resolution_blocked'])) {
                    continue;
                }
            }
            $pending++;
            if (count($events) >= $limit) {
                continue;
            }
            if (($event['checksum'] ?? '') !== $this->checksum($event)) {
                $this->mark($eventId, 'conflict', 'checksum_mismatch', [
                    'auto_resolution_blocked' => true,
                    'requires_manual_resolution' => true,
                ]);
                $conflicts++;
                $pending--;
                continue;
            }
            $event['_outbox_status'] = $status;
            $event['_outbox_context'] = is_array($statuses[$eventId]['context'] ?? null)
                ? $statuses[$eventId]['context']
                : [];
            $events[] = $event;
        }

        return [
            'events' => $events,
            'pending' => $pending,
            'unresolved' => $unresolved,
            'conflicts' => $conflicts,
        ];
    }

    /**
     * Return events in immutable JSONL order. During hands-off recovery an
     * already blocked conflict must be replayable again; otherwise pending=0
     * while conflict statuses permanently keep the CMS inside SQLite mode.
     * Corrupted checksum events are never auto-applied.
     */
    public function replayable(int $limit = 500, bool $includeConflicts = false): array
    {
        $statuses = $this->loadStatuses();
        $events = [];
        if (!FailoverVault::exists($this->eventsFile)) {
            return [];
        }

        foreach ($this->readEventLines() as $line) {
            if (count($events) >= $limit) {
                break;
            }
            $event = json_decode(trim($line), true);
            if (!is_array($event) || empty($event['event_id'])) {
                continue;
            }
            $eventId = (string)$event['event_id'];
            $status = $this->effectiveStatus($event, $statuses);
            if (in_array($status, [
                'applied', 'ignored', 'transaction_pending',
                'sqlite_pending', 'sqlite_transaction_pending',
                'mysql_pending', 'mysql_transaction_pending'
            ], true)) {
                continue;
            }
            if ($status === 'conflict') {
                $context = is_array($statuses[$eventId]['context'] ?? null) ? $statuses[$eventId]['context'] : [];
                if (!$includeConflicts || !empty($context['requires_manual_resolution']) || !empty($context['auto_resolution_blocked'])) {
                    continue;
                }
            }
            if (($event['checksum'] ?? '') !== $this->checksum($event)) {
                // An immutable event with a broken checksum is never discarded.
                // It blocks cut-back to MySQL until explicitly investigated.
                $this->mark($eventId, 'conflict', 'checksum_mismatch', [
                    'auto_resolution_blocked' => true,
                    'requires_manual_resolution' => true,
                ]);
                continue;
            }
            $event['_outbox_status'] = $status;
            $event['_outbox_context'] = is_array($statuses[$eventId]['context'] ?? null)
                ? $statuses[$eventId]['context']
                : [];
            $events[] = $event;
        }

        return $events;
    }

    public function getStatus(string $eventId): string
    {
        $entry = $this->getStatusEntry($eventId);
        return (string)($entry['status'] ?? 'pending');
    }

    /** @return array<string,mixed> */
    public function getStatusEntry(string $eventId): array
    {
        $statuses = $this->loadStatuses();
        if (is_array($statuses[$eventId] ?? null)) {
            return $statuses[$eventId];
        }
        $event = $this->findEvent($eventId);
        return [
            'status' => is_array($event) ? $this->effectiveStatus($event, []) : 'pending',
            'message' => 'status_index_missing',
            'context' => [],
        ];
    }

    public function mark(string $eventId, string $status, string $message = '', array $context = []): void
    {
        $this->withLock(function () use ($eventId, $status, $message, $context): void {
            $transition = [
                'event_id' => $eventId,
                'status' => $this->sanitizeStatus($status),
                'message' => $message,
                // Store only the delta. loadStatusesUnlocked() merges it with
                // the previous canonical context, so a worker transition never
                // decrypts and rewrites the complete multi-megabyte status map.
                'context_delta' => $context,
                'updated_at' => date('c'),
            ];
            $json = json_encode($transition, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if (!is_string($json)) {
                throw new RuntimeException('Не удалось сериализовать переход статуса outbox.');
            }
            FailoverVault::appendText($this->statusJournalFile, $json . "\n");
            if (is_array($this->statusCache)) {
                $previous = is_array($this->statusCache[$eventId] ?? null) ? $this->statusCache[$eventId] : [];
                $previousContext = is_array($previous['context'] ?? null) ? $previous['context'] : [];
                $this->statusCache[$eventId] = [
                    'status' => $transition['status'],
                    'message' => $message,
                    'context' => array_replace_recursive($previousContext, $context),
                    'updated_at' => $transition['updated_at'],
                ];
            }

            // Periodic bounded checkpoint. Most transitions are append-only;
            // only a sizeable journal is folded into the encrypted snapshot.
            if (FailoverVault::size($this->statusJournalFile) >= 524288) {
                $this->writeStatusesSnapshot($this->loadStatusesUnlocked());
            }
        });
    }

    /**
     * Return a single immutable outbox event by UUID.
     */
    public function findEvent(string $eventId): ?array
    {
        $eventId = trim($eventId);
        if ($eventId === '' || !FailoverVault::exists($this->eventsFile)) {
            return null;
        }

        foreach ($this->readEventLines() as $line) {
            $event = json_decode(trim($line), true);
            if (is_array($event) && (string)($event['event_id'] ?? '') === $eventId) {
                return $event;
            }
        }

        return null;
    }

    /**
     * Conflict details for the admin recovery screen. The JSONL event file is
     * the source of truth; status.json only contains the administrator decision
     * and the replay diagnostic.
     */
    public function listConflicts(int $limit = 100): array
    {
        $statuses = $this->loadStatuses();
        $rows = [];
        foreach ($statuses as $eventId => $status) {
            if (($status['status'] ?? '') !== 'conflict') {
                continue;
            }
            $event = $this->findEvent((string)$eventId);
            $rows[] = [
                'event_id' => (string)$eventId,
                'message' => (string)($status['message'] ?? ''),
                'context' => is_array($status['context'] ?? null) ? $status['context'] : [],
                'updated_at' => (string)($status['updated_at'] ?? ''),
                'event' => is_array($event) ? $event : [],
            ];
            if (count($rows) >= max(1, $limit)) {
                break;
            }
        }
        usort($rows, static fn(array $a, array $b): int => strcmp((string)($a['updated_at'] ?? ''), (string)($b['updated_at'] ?? '')));
        return $rows;
    }

    /**
     * Resolve only provably idempotent DDL failures. A duplicate-column/table
     * error means MySQL already has the requested schema, so keeping the intent
     * as a permanent conflict would block mirror completion forever.
     */
    public function resolveBenignSchemaConflicts(int $limit = 5000): int
    {
        $limit = max(1, $limit);
        return $this->withLock(function () use ($limit): int {
            $this->refreshRuntimeSnapshot();
            $statuses = $this->loadStatusesUnlocked();
            if (!$statuses || !FailoverVault::exists($this->eventsFile)) {
                return 0;
            }
            $changed = 0;
            foreach ($this->readEventLines() as $line) {
                if ($changed >= $limit) {
                    break;
                }
                $event = json_decode(trim($line), true);
                if (!is_array($event) || empty($event['event_id'])) {
                    continue;
                }
                $eventId = (string)$event['event_id'];
                $entry = is_array($statuses[$eventId] ?? null) ? $statuses[$eventId] : [];
                if ((string)($entry['status'] ?? '') !== 'conflict'
                    || (string)($entry['message'] ?? '') !== 'mysql_apply_failed'
                    || (string)($event['operation'] ?? '') !== 'schema_touch'
                ) {
                    continue;
                }
                $context = is_array($entry['context'] ?? null) ? $entry['context'] : [];
                $error = (string)($context['error'] ?? '');
                if (preg_match('/(?:Duplicate column name|Duplicate key name|Table .+ already exists)/i', $error) !== 1) {
                    continue;
                }
                $statuses[$eventId] = [
                    'status' => 'ignored',
                    'message' => 'schema_already_applied',
                    'context' => array_replace($context, [
                        'auto_resolved' => true,
                        'resolved_at' => date('c'),
                        'resolution' => 'idempotent_schema_already_present',
                    ]),
                    'updated_at' => date('c'),
                ];
                $changed++;
            }
            if ($changed > 0) {
                $this->writeStatusesSnapshot($statuses);
            }
            return $changed;
        });
    }

    public function requeueConflict(string $eventId): void
    {
        if ($this->findEvent($eventId) === null) {
            throw new RuntimeException('Событие outbox не найдено: ' . $eventId);
        }
        $this->mark($eventId, 'pending', 'manual_retry', ['resolved_by' => 'retry']);
    }

    public function ignoreConflict(string $eventId): void
    {
        if ($this->findEvent($eventId) === null) {
            throw new RuntimeException('Событие outbox не найдено: ' . $eventId);
        }
        $this->mark($eventId, 'ignored', 'manual_keep_mysql', ['resolved_by' => 'keep_mysql']);
    }

    public function countPending(): int
    {
        return count($this->pending(PHP_INT_MAX));
    }

    /**
     * A process may disappear after MySQL committed but before the final
     * outbox status was persisted. Treating an old transaction intent as
     * ignored can therefore lose a committed change from the SQLite mirror.
     * Requeue it as a deterministic table refresh: the worker reads the
     * authoritative MySQL table and atomically replaces the SQLite copy.
     */
    public function expireTransactionPending(int $olderThanSeconds = 3600): int
    {
        $olderThanSeconds = max(60, $olderThanSeconds);
        return $this->withLock(function () use ($olderThanSeconds): int {
            $statuses = $this->loadStatusesUnlocked();
            $now = time();
            $changed = 0;
            foreach ($statuses as $eventId => &$entry) {
                if ((string)($entry['status'] ?? '') !== 'transaction_pending') {
                    continue;
                }
                $updatedAt = strtotime((string)($entry['updated_at'] ?? '')) ?: 0;
                if ($updatedAt > 0 && ($now - $updatedAt) < $olderThanSeconds) {
                    continue;
                }
                $entry = [
                    'status' => 'pending',
                    'message' => 'transaction_outcome_requires_refresh',
                    'context' => array_replace(
                        is_array($entry['context'] ?? null) ? $entry['context'] : [],
                        [
                            'force_table_refresh' => true,
                            'reconciled_by' => 'transaction_timeout',
                            'reconciled_at' => date('c'),
                        ]
                    ),
                    'updated_at' => date('c'),
                ];
                $changed++;
            }
            unset($entry);
            if ($changed > 0) {
                $this->writeStatusesSnapshot($statuses);
            }
            return $changed;
        });
    }

    public function countConflicts(): int
    {
        $count = 0;
        foreach ($this->loadStatuses() as $entry) {
            if (($entry['status'] ?? '') === 'conflict') {
                $count++;
            }
        }
        return $count;
    }

    public function archiveApplied(): ?string
    {
        if (!FailoverVault::exists($this->eventsFile)) {
            return null;
        }
        $archiveDir = $this->dir . '/archive';
        if (!is_dir($archiveDir)) {
            @mkdir($archiveDir, 0750, true);
        }
        $target = $archiveDir . '/events_' . date('Ymd_His') . '.jsonl';
        try {
            FailoverVault::writeText($target, FailoverVault::readText($this->eventsFile));
            return FailoverVault::encryptedPath($target);
        } catch (\Throwable $e) {
            return null;
        }
    }

    public function protectExistingFiles(): array
    {
        return [
            'events' => FailoverVault::protectTextFile($this->eventsFile),
            'status' => FailoverVault::protectTextFile($this->statusFile),
            'status_journal' => FailoverVault::protectTextFile($this->statusJournalFile),
        ];
    }

    public function getProtectionDiagnostics(): array
    {
        return [
            'events' => FailoverVault::protectionStatus($this->eventsFile),
            'status' => FailoverVault::protectionStatus($this->statusFile),
            'status_journal' => FailoverVault::protectionStatus($this->statusJournalFile),
        ];
    }

    /** @return string[] */
    public function touchedTables(bool $includeApplied = true): array
    {
        $statuses = $this->loadStatuses();
        $tables = [];
        if (!FailoverVault::exists($this->eventsFile)) {
            return [];
        }
        foreach ($this->readEventLines() as $line) {
            $event = json_decode(trim($line), true);
            if (!is_array($event)) {
                continue;
            }
            $eventId = (string)($event['event_id'] ?? '');
            $status = $this->effectiveStatus($event, $statuses);
            if (!$includeApplied && in_array($status, ['applied', 'ignored'], true)) {
                continue;
            }
            $table = trim((string)($event['table'] ?? ''));
            if ($table !== '' && preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $table)) {
                $tables[$table] = true;
            }
        }
        return array_keys($tables);
    }

    /** @return array<string,bool> table name => true */
    public function unresolvedTableSet(string $operation = '', string $source = ''): array
    {
        $operation = trim($operation);
        $source = trim($source);
        $statuses = $this->loadStatuses();
        $tables = [];
        foreach ($this->readEventLines() as $line) {
            $event = json_decode(trim($line), true);
            if (!is_array($event) || empty($event['event_id'])) {
                continue;
            }
            if ($operation !== '' && (string)($event['operation'] ?? '') !== $operation) {
                continue;
            }
            $meta = is_array($event['meta'] ?? null) ? $event['meta'] : [];
            if ($source !== '' && (string)($meta['source'] ?? '') !== $source) {
                continue;
            }
            if (in_array($this->effectiveStatus($event, $statuses), ['applied', 'ignored'], true)) {
                continue;
            }
            $table = trim((string)($event['table'] ?? ''));
            if ($table !== '' && preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $table) === 1) {
                $tables[$table] = true;
            }
        }
        return $tables;
    }

    /** @return array<string,bool> table name => true */
    public function unresolvedAuthoritativeRefreshTableSet(): array
    {
        $statuses = $this->loadStatuses();
        $tables = [];
        foreach ($this->readEventLines() as $line) {
            $event = json_decode(trim($line), true);
            if (!is_array($event) || empty($event['event_id'])) {
                continue;
            }
            if (in_array($this->effectiveStatus($event, $statuses), ['applied', 'ignored'], true)) {
                continue;
            }
            $eventId = (string)$event['event_id'];
            $operation = (string)($event['operation'] ?? '');
            $context = is_array($statuses[$eventId]['context'] ?? null)
                ? $statuses[$eventId]['context']
                : [];
            if ($operation !== 'table_refresh' && empty($context['force_table_refresh'])) {
                continue;
            }
            $table = trim((string)($event['table'] ?? ''));
            if ($table !== '' && preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $table) === 1) {
                $tables[$table] = true;
            }
        }
        return $tables;
    }

    public function hasUnresolvedEvent(string $operation, string $source = ''): bool
    {
        $operation = trim($operation);
        $source = trim($source);
        $statuses = $this->loadStatuses();
        foreach ($this->readEventLines() as $line) {
            $event = json_decode(trim($line), true);
            if (!is_array($event) || empty($event['event_id'])) {
                continue;
            }
            if ($operation !== '' && (string)($event['operation'] ?? '') !== $operation) {
                continue;
            }
            $meta = is_array($event['meta'] ?? null) ? $event['meta'] : [];
            if ($source !== '' && (string)($meta['source'] ?? '') !== $source) {
                continue;
            }
            if (!in_array($this->effectiveStatus($event, $statuses), ['applied', 'ignored'], true)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Return table names already represented by an event family in the active
     * immutable stream. Applied rows are included so an interrupted queue-plan
     * cannot enqueue duplicate full-table refreshes after process restart.
     *
     * @return array<string,bool>
     */
    public function tableSetByMeta(string $operation, string $source = '', string $generationId = ''): array
    {
        $set = [];
        if (!FailoverVault::exists($this->eventsFile)) {
            return $set;
        }
        foreach ($this->readEventLines() as $line) {
            $event = json_decode(trim((string)$line), true);
            if (!is_array($event)) {
                continue;
            }
            if ($operation !== '' && (string)($event['operation'] ?? '') !== $operation) {
                continue;
            }
            $meta = is_array($event['meta'] ?? null) ? $event['meta'] : [];
            if ($source !== '' && (string)($meta['source'] ?? '') !== $source) {
                continue;
            }
            if ($generationId !== '' && (string)($meta['recovery_generation_id'] ?? '') !== $generationId) {
                continue;
            }
            $table = trim((string)($event['table'] ?? ''));
            if ($table !== '') {
                $set[$table] = true;
            }
        }
        return $set;
    }

    public function countAllUnresolved(): int
    {
        $statuses = $this->loadStatuses();
        $count = 0;
        if (!FailoverVault::exists($this->eventsFile)) {
            return 0;
        }
        foreach ($this->readEventLines() as $line) {
            $event = json_decode(trim($line), true);
            if (!is_array($event) || empty($event['event_id'])) {
                continue;
            }
            $status = $this->effectiveStatus($event, $statuses);
            if (!in_array($status, ['applied', 'ignored'], true)) {
                $count++;
            }
        }
        return $count;
    }

    /**
     * Retire the whole active queue as an immutable generation.
     *
     * Recovery uses this when MySQL comes back after SQLite was authoritative:
     * the old MySQL -> SQLite stream belongs to the pre-failover generation and
     * must never be applied on top of newer emergency writes. The encrypted
     * events and their final status map are preserved for audit, then the live
     * queue is atomically reset for the new post-recovery mirror generation.
     *
     * @param array<string,mixed> $context
     * @return array<string,mixed>
     */
    public function retireGeneration(string $generationId, string $reason, array $context = []): array
    {
        return $this->withLock(function () use ($generationId, $reason, $context): array {
            $this->refreshRuntimeSnapshot();
            $safeGeneration = preg_replace('/[^A-Za-z0-9_.-]+/', '_', trim($generationId)) ?: ('generation_' . date('Ymd_His'));
            $statuses = $this->loadStatusesUnlocked();
            $rawEvents = FailoverVault::exists($this->eventsFile)
                ? FailoverVault::readText($this->eventsFile)
                : '';

            $summary = [
                'generation_id' => $safeGeneration,
                'reason' => $reason,
                'retired_at' => date('c'),
                'events' => 0,
                'resolved' => 0,
                'unresolved' => 0,
                'conflicts' => 0,
                'archive_dir' => '',
                'context' => $context,
            ];

            foreach ($this->readEventLines() as $line) {
                $event = json_decode(trim((string)$line), true);
                if (!is_array($event) || empty($event['event_id'])) {
                    continue;
                }
                $summary['events']++;
                $status = $this->effectiveStatus($event, $statuses);
                if ($status === 'conflict') {
                    $summary['conflicts']++;
                }
                if (in_array($status, ['applied', 'ignored'], true)) {
                    $summary['resolved']++;
                } else {
                    $summary['unresolved']++;
                }
            }

            $archiveDir = $this->dir . '/archive/generations/' . $safeGeneration;
            if (!is_dir($archiveDir) && !@mkdir($archiveDir, 0750, true) && !is_dir($archiveDir)) {
                throw new RuntimeException('Не удалось создать архив поколения failover-очереди.');
            }
            $summary['archive_dir'] = $archiveDir;

            // Write every audit artifact before touching the live queue. If any
            // write fails, the current generation remains active and intact.
            FailoverVault::writeText($archiveDir . '/events.jsonl', $rawEvents);
            FailoverVault::writeText(
                $archiveDir . '/status.json',
                (string)json_encode($statuses, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n"
            );
            FailoverVault::writeText(
                $archiveDir . '/generation.json',
                (string)json_encode($summary, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n"
            );

            FailoverVault::writeText($this->eventsFile, '');
            $this->eventLineCache = [];
            $this->writeStatusesSnapshot([]);
            return $summary;
        });
    }

    /**
     * Archive the current immutable stream and start a fresh queue once every
     * event is resolved. This keeps long-running shared-hosting installations
     * from rereading an ever-growing JSONL file.
     */
    public function compactResolved(): bool
    {
        return $this->withLock(function (): bool {
            // The compactor rewrites the durable stream, therefore it must see
            // events/status changes committed by concurrent request objects.
            $this->refreshRuntimeSnapshot();
            if (!FailoverVault::exists($this->eventsFile)) {
                return true;
            }
            $statuses = $this->loadStatusesUnlocked();
            $remainingLines = [];
            $remainingIds = [];
            $resolvedCount = 0;
            $allRaw = FailoverVault::readText($this->eventsFile);
            foreach ($this->readEventLines() as $line) {
                $event = json_decode(trim($line), true);
                if (!is_array($event) || empty($event['event_id'])) {
                    continue;
                }
                $eventId = (string)$event['event_id'];
                $status = $this->effectiveStatus($event, $statuses);
                if (in_array($status, ['applied', 'ignored'], true)) {
                    $resolvedCount++;
                    continue;
                }
                $remainingLines[] = trim($line);
                $remainingIds[$eventId] = true;
            }

            // Avoid rewriting the queue after every tiny worker pass. Once a
            // meaningful batch is resolved, archive the immutable source and
            // retain only unresolved events. When the queue is empty, compact
            // immediately regardless of batch size.
            if ($resolvedCount === 0 || ($remainingLines && $resolvedCount < 250)) {
                return $remainingLines === [];
            }

            $archiveDir = $this->dir . '/archive';
            if (!is_dir($archiveDir) && !@mkdir($archiveDir, 0750, true) && !is_dir($archiveDir)) {
                return false;
            }
            $stamp = date('Ymd_His') . '_' . bin2hex(random_bytes(3));
            try {
                FailoverVault::writeText($archiveDir . '/events_' . $stamp . '.jsonl', $allRaw);
                FailoverVault::writeText(
                    $archiveDir . '/status_' . $stamp . '.json',
                    (string)json_encode($statuses, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n"
                );
                FailoverVault::writeText(
                    $this->eventsFile,
                    $remainingLines ? implode("\n", $remainingLines) . "\n" : ''
                );
                $this->eventLineCache = array_values($remainingLines);
                $remainingStatuses = [];
                foreach ($remainingIds as $eventId => $_) {
                    if (is_array($statuses[$eventId] ?? null)) {
                        $remainingStatuses[$eventId] = $statuses[$eventId];
                    }
                }
                $this->writeStatusesSnapshot($remainingStatuses);
                return true;
            } catch (\Throwable $e) {
                return false;
            }
        });
    }

    /**
     * Remove redundant direct archive snapshots created by compactResolved().
     *
     * Only timestamped events_*.jsonl/status_*.json pairs located directly in
     * mirror_queue/archive are eligible. Recovery generations, active queue
     * files, locks and unknown operator files are deliberately ignored.
     *
     * The newest $keepSets snapshots are always preserved. Older snapshots are
     * pruned by the hard count limit, age limit or archive byte ceiling. This
     * makes an already processed queue self-cleaning without weakening replay.
     *
     * @return array<string,mixed>
     */
    public function cleanupArchive(
        int $keepSets = 20,
        int $retentionSeconds = 259200,
        int $maxBytes = 104857600
    ): array {
        $keepSets = max(5, min(200, $keepSets));
        $retentionSeconds = max(3600, min(2592000, $retentionSeconds));
        $maxBytes = max(10485760, min(2147483648, $maxBytes));

        return $this->withLock(function () use ($keepSets, $retentionSeconds, $maxBytes): array {
            $archiveDir = $this->dir . '/archive';
            $report = [
                'archive_dir' => $archiveDir,
                'scanned_sets' => 0,
                'kept_sets' => 0,
                'deleted_sets' => 0,
                'deleted_files' => 0,
                'freed_bytes' => 0,
                'before_bytes' => 0,
                'after_bytes' => 0,
                'keep_sets' => $keepSets,
                'retention_seconds' => $retentionSeconds,
                'max_bytes' => $maxBytes,
                'reasons' => [
                    'count_limit' => 0,
                    'retention_expired' => 0,
                    'size_limit' => 0,
                ],
                'errors' => [],
                'cleaned_at' => date('c'),
            ];
            if (!is_dir($archiveDir)) {
                return $report;
            }

            /** @var array<string,array{stamp:string,created_at:int,files:array<string,int>,bytes:int}> $sets */
            $sets = [];
            foreach ((array)glob($archiveDir . '/*') as $candidate) {
                if (!is_file($candidate) || is_link($candidate)) {
                    continue;
                }
                $name = basename($candidate);
                if (preg_match('/^(events|status)_([0-9]{8}_[0-9]{6}(?:_[A-Za-z0-9-]+)?)\.(jsonl|json)(?:\.enc)?$/D', $name, $match) !== 1) {
                    continue;
                }
                $stamp = (string)$match[2];
                $timestamp = $this->archiveStampTimestamp($stamp);
                if (!isset($sets[$stamp])) {
                    $sets[$stamp] = [
                        'stamp' => $stamp,
                        'created_at' => $timestamp > 0 ? $timestamp : max(0, (int)@filemtime($candidate)),
                        'files' => [],
                        'bytes' => 0,
                    ];
                }
                $size = max(0, (int)@filesize($candidate));
                $sets[$stamp]['files'][$candidate] = $size;
                $sets[$stamp]['bytes'] += $size;
                if ($sets[$stamp]['created_at'] <= 0) {
                    $sets[$stamp]['created_at'] = max(0, (int)@filemtime($candidate));
                }
            }

            if ($sets === []) {
                return $report;
            }

            uasort($sets, static function (array $left, array $right): int {
                $byTime = ((int)$left['created_at']) <=> ((int)$right['created_at']);
                return $byTime !== 0 ? $byTime : strcmp((string)$left['stamp'], (string)$right['stamp']);
            });
            $report['scanned_sets'] = count($sets);
            $report['before_bytes'] = array_sum(array_map(
                static fn(array $set): int => (int)$set['bytes'],
                $sets
            ));

            $now = time();
            $remainingBytes = (int)$report['before_bytes'];
            $remainingCount = count($sets);
            $newestProtected = array_fill_keys(
                array_slice(array_keys($sets), -$keepSets),
                true
            );

            foreach ($sets as $stamp => $set) {
                if (isset($newestProtected[$stamp])) {
                    continue;
                }
                $countExceeded = $remainingCount > $keepSets;
                $ageExceeded = (int)$set['created_at'] > 0
                    && ($now - (int)$set['created_at']) >= $retentionSeconds;
                $sizeExceeded = $remainingBytes > $maxBytes;
                if (!$countExceeded && !$ageExceeded && !$sizeExceeded) {
                    continue;
                }

                $reason = $countExceeded
                    ? 'count_limit'
                    : ($ageExceeded ? 'retention_expired' : 'size_limit');
                $setDeletedFiles = 0;
                $setFreedBytes = 0;
                $setFailed = false;
                foreach ($set['files'] as $path => $size) {
                    $error = '';
                    if (!$this->deleteArchivedPhysicalFile($path, $error)) {
                        $setFailed = true;
                        $report['errors'][] = $error !== '' ? $error : ('Не удалось удалить ' . basename($path));
                        continue;
                    }
                    $setDeletedFiles++;
                    $setFreedBytes += (int)$size;
                }

                $report['deleted_files'] += $setDeletedFiles;
                $report['freed_bytes'] += $setFreedBytes;
                $remainingBytes = max(0, $remainingBytes - $setFreedBytes);
                if (!$setFailed && $setDeletedFiles === count($set['files'])) {
                    $report['deleted_sets']++;
                    $report['reasons'][$reason]++;
                    $remainingCount = max(0, $remainingCount - 1);
                }
            }

            $report['kept_sets'] = max(0, $report['scanned_sets'] - $report['deleted_sets']);
            $report['after_bytes'] = $remainingBytes;
            return $report;
        });
    }

    /**
     * Return immutable events whose effective state matches one of the supplied
     * states. Used by the SQLite receipt repair pass after an interrupted request.
     *
     * @param string[] $wantedStatuses
     * @return array<int,array<string,mixed>>
     */
    public function eventsWithStatus(array $wantedStatuses, int $limit = 500): array
    {
        $wanted = array_fill_keys(array_map([$this, 'sanitizeStatus'], $wantedStatuses), true);
        if (!$wanted || !FailoverVault::exists($this->eventsFile)) {
            return [];
        }
        $statuses = $this->loadStatuses();
        $rows = [];
        foreach ($this->readEventLines() as $line) {
            $event = json_decode(trim($line), true);
            if (!is_array($event) || empty($event['event_id'])) {
                continue;
            }
            $status = $this->effectiveStatus($event, $statuses);
            if (!isset($wanted[$status])) {
                continue;
            }
            $event['_outbox_status'] = $status;
            $event['_outbox_context'] = is_array($statuses[(string)$event['event_id']]['context'] ?? null)
                ? $statuses[(string)$event['event_id']]['context']
                : [];
            $rows[] = $event;
            if (count($rows) >= max(1, $limit)) {
                break;
            }
        }
        return $rows;
    }

    public function getDir(): string
    {
        return $this->dir;
    }

    private function archiveStampTimestamp(string $stamp): int
    {
        $prefix = substr($stamp, 0, 15);
        $date = \DateTimeImmutable::createFromFormat('!Ymd_His', $prefix);
        return $date instanceof \DateTimeImmutable ? $date->getTimestamp() : 0;
    }

    private function deleteArchivedPhysicalFile(string $path, string &$error): bool
    {
        $error = '';
        $archiveDir = realpath($this->dir . '/archive');
        $parent = realpath(dirname($path));
        if ($archiveDir === false || $parent === false || $archiveDir !== $parent) {
            $error = 'Failover archive cleanup отклонил путь вне archive: ' . basename($path);
            return false;
        }
        if (!is_file($path) || is_link($path)) {
            return true;
        }

        try {
            $suffix = '.deleting.' . getmypid() . '.' . bin2hex(random_bytes(3));
        } catch (\Throwable $e) {
            $suffix = '.deleting.' . getmypid() . '.' . uniqid('', true);
        }
        $quarantine = $path . $suffix;
        if (!@rename($path, $quarantine)) {
            $error = 'Не удалось атомарно подготовить к удалению ' . basename($path) . '.';
            return false;
        }
        if (@unlink($quarantine)) {
            return true;
        }

        @rename($quarantine, $path);
        $error = 'Не удалось удалить архивный failover-файл ' . basename($path) . '.';
        return false;
    }

    private function readEventLines(): array
    {
        if (is_array($this->eventLineCache)) {
            return $this->eventLineCache;
        }
        try {
            $raw = FailoverVault::readText($this->eventsFile);
        } catch (\Throwable $e) {
            return [];
        }
        $lines = preg_split('/\R/u', trim($raw));
        $this->eventLineCache = is_array($lines)
            ? array_values(array_filter($lines, static fn($line): bool => trim((string)$line) !== ''))
            : [];
        return $this->eventLineCache;
    }

    /** Verify the immutable payload of a status-decorated event before retrying it. */
    public function isIntact(array $event): bool
    {
        unset($event['_outbox_status'], $event['_outbox_context']);
        $checksum = $event['checksum'] ?? null;
        return is_string($checksum) && hash_equals($checksum, $this->checksum($event));
    }

    private function checksum(array $event): string
    {
        unset($event['checksum']);
        return hash('sha256', (string)json_encode($event, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    private function loadStatuses(): array
    {
        return $this->withLock(fn(): array => $this->loadStatusesUnlocked());
    }

    private function loadStatusesUnlocked(): array
    {
        if (is_array($this->statusCache)) {
            return $this->statusCache;
        }
        $statuses = [];
        try {
            if (FailoverVault::exists($this->statusFile)) {
                $decoded = json_decode(FailoverVault::readText($this->statusFile), true);
                $statuses = is_array($decoded) ? $decoded : [];
            }
            if (FailoverVault::exists($this->statusJournalFile)) {
                $lines = preg_split('/\R/u', trim(FailoverVault::readText($this->statusJournalFile)));
                foreach (is_array($lines) ? $lines : [] as $line) {
                    if (trim((string)$line) === '') {
                        continue;
                    }
                    $transition = json_decode((string)$line, true);
                    if (!is_array($transition) || trim((string)($transition['event_id'] ?? '')) === '') {
                        continue;
                    }
                    $eventId = (string)$transition['event_id'];
                    $previous = is_array($statuses[$eventId] ?? null) ? $statuses[$eventId] : [];
                    $previousContext = is_array($previous['context'] ?? null) ? $previous['context'] : [];
                    $delta = is_array($transition['context_delta'] ?? null) ? $transition['context_delta'] : [];
                    $statuses[$eventId] = [
                        'status' => $this->sanitizeStatus((string)($transition['status'] ?? 'pending')),
                        'message' => (string)($transition['message'] ?? ''),
                        'context' => array_replace_recursive($previousContext, $delta),
                        'updated_at' => (string)($transition['updated_at'] ?? date('c')),
                    ];
                }
            }
            $this->statusCache = $statuses;
            return $this->statusCache;
        } catch (\Throwable $e) {
            $this->statusCache = $statuses;
            return $this->statusCache;
        }
    }

    private function writeStatusesSnapshot(array $statuses): void
    {
        $this->writeJsonAtomic($this->statusFile, $statuses);
        FailoverVault::writeText($this->statusJournalFile, '');
        $this->statusCache = $statuses;
    }

    private function writeJsonAtomic(string $path, array $payload): void
    {
        $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        if (!is_string($json)) {
            throw new RuntimeException('Не удалось сериализовать JSON.');
        }
        FailoverVault::writeText($path, $json . "\n");
    }

    private function withLock(callable $callback): mixed
    {
        $handle = fopen($this->lockFile, 'c+');
        if ($handle === false) {
            throw new RuntimeException('Не удалось открыть outbox lock.');
        }
        try {
            if (!flock($handle, LOCK_EX)) {
                throw new RuntimeException('Не удалось заблокировать outbox.');
            }
            return $callback();
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    /** @param array<string,mixed> $statuses */
    private function effectiveStatus(array $event, array $statuses): string
    {
        $eventId = (string)($event['event_id'] ?? '');
        $indexed = $eventId !== '' ? ($statuses[$eventId]['status'] ?? null) : null;
        $status = is_string($indexed) && $indexed !== ''
            ? $indexed
            : (string)($event['initial_status'] ?? 'pending');
        return $this->sanitizeStatus($status);
    }

    private function sanitizeStatus(string $status): string
    {
        $status = strtolower(trim($status));
        if ($status === '' || preg_match('/^[a-z][a-z0-9_]{0,63}$/', $status) !== 1) {
            throw new RuntimeException('Некорректный статус outbox.');
        }
        return $status;
    }

    private function sanitizeTable(string $table): string
    {
        if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $table)) {
            throw new RuntimeException('Некорректное имя таблицы outbox: ' . $table);
        }
        return $table;
    }

    private function ensureDir(): void
    {
        if (!is_dir($this->dir) && !@mkdir($this->dir, 0750, true)) {
            throw new RuntimeException('Не удалось создать outbox: ' . $this->dir);
        }
        $htaccess = $this->dir . '/.htaccess';
        if (!is_file($htaccess)) {
            @file_put_contents($htaccess, "Deny from all\n");
        }
        if (function_exists('chmod')) {
            @chmod($this->dir, 0750);
        }
    }

    public static function uuidV4(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }
}
