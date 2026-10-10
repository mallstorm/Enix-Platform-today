<?php
namespace Enix\Import;

use Enix\Database\DatabaseInterface;
use Throwable;

class ImportStateService
{
    private DatabaseInterface $db;
    private bool $schemaReady = false;

    public function __construct(DatabaseInterface $db)
    {
        $this->db = $db;
    }

    public function ensureSchema(): void
    {
        if ($this->schemaReady) return;
        $this->schemaReady = true;
        if ($this->db->getType() !== 'mysql') return;
        $this->db->query("CREATE TABLE IF NOT EXISTS {import_runs} (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            source_key VARCHAR(80) NOT NULL,
            source_name VARCHAR(160) NOT NULL,
            status ENUM('running','completed','failed','rolled_back') NOT NULL DEFAULT 'running',
            options_json LONGTEXT NULL,
            stats_json LONGTEXT NULL,
            warnings_json LONGTEXT NULL,
            error_message TEXT NULL,
            started_at DATETIME NOT NULL,
            finished_at DATETIME NULL,
            rolled_back_at DATETIME NULL,
            INDEX idx_source (source_key), INDEX idx_status (status), INDEX idx_started (started_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $this->db->query("CREATE TABLE IF NOT EXISTS {import_source_map} (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            run_id INT UNSIGNED NOT NULL,
            source_key VARCHAR(80) NOT NULL,
            source_entity VARCHAR(80) NOT NULL,
            source_id VARCHAR(191) NOT NULL,
            target_table VARCHAR(100) NOT NULL,
            target_id INT NOT NULL,
            was_created TINYINT(1) NOT NULL DEFAULT 1,
            payload_hash CHAR(64) NULL,
            created_at DATETIME NOT NULL,
            UNIQUE KEY uq_source_entity (source_key, source_entity, source_id),
            INDEX idx_run (run_id), INDEX idx_target (target_table, target_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $this->db->query("CREATE TABLE IF NOT EXISTS {post_category_links} (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            post_id INT UNSIGNED NOT NULL,
            category_id INT UNSIGNED NOT NULL,
            is_primary TINYINT(1) NOT NULL DEFAULT 0,
            source_key VARCHAR(80) NOT NULL DEFAULT '',
            created_at DATETIME NOT NULL,
            UNIQUE KEY uq_post_category (post_id, category_id),
            INDEX idx_category (category_id), INDEX idx_post (post_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $this->db->query("CREATE TABLE IF NOT EXISTS {import_entity_extra_fields} (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            run_id INT UNSIGNED NOT NULL,
            source_key VARCHAR(80) NOT NULL,
            entity_type VARCHAR(32) NOT NULL,
            target_id INT UNSIGNED NOT NULL,
            field_key VARCHAR(191) NOT NULL,
            field_value LONGTEXT NULL,
            created_at DATETIME NOT NULL,
            INDEX idx_entity (entity_type, target_id), INDEX idx_run (run_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $this->db->query("CREATE TABLE IF NOT EXISTS {import_copy_directories} (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            run_id INT UNSIGNED NOT NULL,
            source_key VARCHAR(80) NOT NULL,
            source_directory VARCHAR(1000) NOT NULL,
            destination_directory VARCHAR(1000) NOT NULL,
            status VARCHAR(32) NOT NULL DEFAULT 'required_copy',
            detected_count INT UNSIGNED NOT NULL DEFAULT 0,
            details_json LONGTEXT NULL,
            created_at DATETIME NOT NULL,
            UNIQUE KEY uq_run_directory (run_id, source_directory(191)),
            INDEX idx_run (run_id), INDEX idx_status (status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $this->db->query("CREATE TABLE IF NOT EXISTS {import_media_manifest} (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            run_id INT UNSIGNED NOT NULL,
            source_key VARCHAR(80) NOT NULL,
            relation_type VARCHAR(32) NOT NULL,
            relation_source_id VARCHAR(191) NOT NULL,
            target_table VARCHAR(100) NOT NULL,
            target_id INT UNSIGNED NOT NULL,
            media_type VARCHAR(32) NOT NULL,
            source_path VARCHAR(1000) NOT NULL,
            original_name VARCHAR(255) NOT NULL DEFAULT '',
            meta_json LONGTEXT NULL,
            status VARCHAR(32) NOT NULL DEFAULT 'pending_copy',
            created_at DATETIME NOT NULL,
            INDEX idx_run (run_id), INDEX idx_target (target_table, target_id), INDEX idx_status (status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }

    public function createRun(string $sourceKey, string $sourceName, array $options = []): int
    {
        $this->ensureSchema();
        return $this->db->insert('import_runs', [
            'source_key' => $sourceKey,
            'source_name' => $sourceName,
            'status' => 'running',
            'options_json' => json_encode($this->sanitizeOptions($options), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'stats_json' => '{}',
            'warnings_json' => '[]',
            'error_message' => null,
            'started_at' => date('Y-m-d H:i:s'),
            'finished_at' => null,
            'rolled_back_at' => null,
        ]);
    }

    public function finishRun(int $runId, array $stats, array $warnings = []): void
    {
        $this->db->update('import_runs', [
            'status' => 'completed',
            'stats_json' => json_encode($stats, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'warnings_json' => json_encode(array_values($warnings), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'finished_at' => date('Y-m-d H:i:s'),
        ], ['id' => $runId]);
    }

    public function failRun(int $runId, string $message): void
    {
        $this->db->update('import_runs', [
            'status' => 'failed',
            'error_message' => substr($message, 0, 5000),
            'finished_at' => date('Y-m-d H:i:s'),
        ], ['id' => $runId]);
    }

    public function recordMap(int $runId, string $sourceKey, string $entity, string|int $sourceId, string $targetTable, int $targetId, bool $created, array $payload = []): int
    {
        $this->ensureSchema();
        $sourceId = (string)$sourceId;
        if ($sourceId === '') $sourceId = hash('sha256', json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: uniqid('', true));
        $existing = $this->findMap($sourceKey, $entity, $sourceId);
        if ($existing) return (int)($existing['id'] ?? 0);
        return $this->db->insert('import_source_map', [
            'run_id' => $runId,
            'source_key' => $sourceKey,
            'source_entity' => $entity,
            'source_id' => $sourceId,
            'target_table' => $targetTable,
            'target_id' => $targetId,
            'was_created' => $created ? 1 : 0,
            'payload_hash' => hash('sha256', json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: ''),
            'created_at' => date('Y-m-d H:i:s'),
        ]);
    }

    public function findMap(string $sourceKey, string $entity, string|int $sourceId): ?array
    {
        $this->ensureSchema();
        return $this->db->findOne('import_source_map', [
            'source_key' => $sourceKey,
            'source_entity' => $entity,
            'source_id' => (string)$sourceId,
        ]);
    }

    public function targetId(string $sourceKey, string $entity, string|int|null $sourceId): int
    {
        if ($sourceId === null || (string)$sourceId === '') return 0;
        $map = $this->findMap($sourceKey, $entity, (string)$sourceId);
        return (int)($map['target_id'] ?? 0);
    }

    public function listRuns(int $limit = 100): array
    {
        $this->ensureSchema();
        $rows = $this->db->findAll('import_runs', [], ['order' => 'id DESC', 'limit' => max(1, min(500, $limit))]);
        foreach ($rows as &$row) {
            $row['stats'] = $this->json((string)($row['stats_json'] ?? '{}'), []);
            $row['warnings'] = $this->json((string)($row['warnings_json'] ?? '[]'), []);
            $row['copy_directories'] = $this->listCopyDirectories((int)($row['id'] ?? 0));
        }
        unset($row);
        return $rows;
    }

    public function rollbackRun(int $runId): array
    {
        $this->ensureSchema();
        $run = $this->db->findOne('import_runs', ['id' => $runId]);
        if (!$run) throw new \RuntimeException('Запуск импорта не найден.');
        if ((string)($run['status'] ?? '') === 'rolled_back') return ['deleted' => 0, 'already_rolled_back' => true];
        $maps = $this->db->findAll('import_source_map', ['run_id' => $runId], ['order' => 'id DESC']);
        $deleted = 0;
        $safeTables = [
            'forum_posts','forum_topics','forum_sections','comments','post_tags','post_category_links','import_entity_extra_fields','import_copy_directories','import_media_manifest','posts','pages','marketplace_products','tags','categories','redirects','users'
        ];
        $this->db->beginTransaction();
        try {
            foreach ($maps as $map) {
                if (empty($map['was_created'])) continue;
                $table = (string)($map['target_table'] ?? '');
                $id = (int)($map['target_id'] ?? 0);
                if ($id <= 0 || !in_array($table, $safeTables, true)) continue;
                if ($table === 'posts') {
                    $this->db->delete('post_tags', ['post_id' => $id]);
                    $this->db->delete('post_category_links', ['post_id' => $id]);
                    $this->db->delete('import_entity_extra_fields', ['entity_type' => 'post', 'target_id' => $id]);
                    $this->db->delete('import_media_manifest', ['target_table' => 'posts', 'target_id' => $id]);
                }
                if ($table === 'pages') {
                    $this->db->delete('import_entity_extra_fields', ['entity_type' => 'page', 'target_id' => $id]);
                    $this->db->delete('import_media_manifest', ['target_table' => 'pages', 'target_id' => $id]);
                }
                if ($table === 'marketplace_products') {
                    // MarketplaceStorageService автоматически создаёт строку обложки.
                    // При откате не оставляем сиротские изображения и служебные связи товара.
                    foreach ([
                        'marketplace_product_images', 'marketplace_product_files', 'marketplace_product_versions',
                        'marketplace_product_redirects', 'marketplace_reviews', 'marketplace_favorites',
                        'marketplace_questions', 'marketplace_product_licenses'
                    ] as $relatedTable) {
                        $this->db->delete($relatedTable, ['product_id' => $id]);
                    }
                }
                $deleted += max(0, $this->db->delete($table, ['id' => $id]));
            }
            // После отката удаляем соответствия этого запуска: повторный импорт должен быть возможен.
            $this->db->delete('import_source_map', ['run_id' => $runId]);
            $this->db->update('import_runs', ['status' => 'rolled_back', 'rolled_back_at' => date('Y-m-d H:i:s')], ['id' => $runId]);
            $this->db->commit();
        } catch (Throwable $e) {
            $this->db->rollback();
            throw $e;
        }
        return ['deleted' => $deleted, 'already_rolled_back' => false];
    }

    /** @return array<int,array> */
    public function listCopyDirectories(int $runId): array
    {
        if ($runId <= 0) return [];
        $this->ensureSchema();
        $rows = $this->db->findAll('import_copy_directories', ['run_id' => $runId], ['order' => 'source_directory ASC']);
        foreach ($rows as &$row) {
            $details = $this->json((string)($row['details_json'] ?? '{}'), []);
            $row['nested_directories'] = array_values((array)($details['nested_directories'] ?? []));
            $row['sample_paths'] = array_values((array)($details['sample_paths'] ?? []));
            $row['origins'] = array_values((array)($details['origins'] ?? []));
        }
        unset($row);
        return $rows;
    }

    private function json(string $raw, array $default): array
    {
        $value = json_decode($raw, true);
        return is_array($value) ? $value : $default;
    }

    private function sanitizeOptions(array $options): array
    {
        unset($options['pass'], $options['password'], $options['db_pass']);
        return $options;
    }
}
