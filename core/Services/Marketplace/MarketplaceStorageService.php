<?php

namespace Enix\Services\Marketplace;

use Enix\Database\DatabaseInterface;

class MarketplaceStorageService
{
    private DatabaseInterface $db;
    private string $rootDir;
    private bool $schemaReady = false;

    public function __construct(DatabaseInterface $db, string $rootDir)
    {
        $this->db = $db;
        $this->rootDir = rtrim($rootDir, '/\\');
    }

    public function ensureSchema(): void
    {
        if ($this->schemaReady) {
            return;
        }

        if ($this->db->getType() === 'mysql') {
            $this->db->query("CREATE TABLE IF NOT EXISTS {marketplace_categories} (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                name VARCHAR(160) NOT NULL,
                slug VARCHAR(180) NOT NULL,
                description TEXT NULL,
                color VARCHAR(20) NOT NULL DEFAULT '#2f8fa3',
                sort_order INT NOT NULL DEFAULT 0,
                status ENUM('active','hidden') NOT NULL DEFAULT 'active',
                created_at DATETIME NOT NULL,
                updated_at DATETIME NULL,
                UNIQUE KEY uq_slug (slug),
                INDEX idx_status (status)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

            $this->db->query("CREATE TABLE IF NOT EXISTS {marketplace_migrations} (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                migration_key VARCHAR(160) NOT NULL,
                details_json TEXT NULL,
                created_at DATETIME NOT NULL,
                UNIQUE KEY uq_migration_key (migration_key)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

            $this->db->query("CREATE TABLE IF NOT EXISTS {marketplace_products} (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                legacy_id INT UNSIGNED NULL DEFAULT NULL,
                title VARCHAR(255) NOT NULL,
                slug VARCHAR(255) NOT NULL,
                category_id INT UNSIGNED NOT NULL DEFAULT 0,
                category VARCHAR(160) NOT NULL DEFAULT '',
                category_slug VARCHAR(180) NOT NULL DEFAULT '',
                short_description VARCHAR(500) NULL,
                description MEDIUMTEXT NULL,
                price DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                currency VARCHAR(12) NOT NULL DEFAULT 'RUB',
                image VARCHAR(600) NULL,
                cover_image VARCHAR(600) NULL,
                download_url VARCHAR(700) NULL,
                version VARCHAR(50) NOT NULL DEFAULT '2.1.0',
                compatibility VARCHAR(160) NOT NULL DEFAULT 'Enix Platform',
                license VARCHAR(120) NOT NULL DEFAULT 'Standard',
                author_id INT UNSIGNED NOT NULL DEFAULT 0,
                author_name VARCHAR(160) NOT NULL DEFAULT 'Enix Market',
                discount_percent TINYINT UNSIGNED NOT NULL DEFAULT 0,
                is_featured TINYINT(1) NOT NULL DEFAULT 0,
                sales_count INT UNSIGNED NOT NULL DEFAULT 0,
                downloads_count INT UNSIGNED NOT NULL DEFAULT 0,
                views_count INT UNSIGNED NOT NULL DEFAULT 0,
                rating_avg DECIMAL(3,2) NOT NULL DEFAULT 0.00,
                rating_count INT UNSIGNED NOT NULL DEFAULT 0,
                status ENUM('draft','pending','published','hidden','rejected','archived') NOT NULL DEFAULT 'draft',
                moderation_note TEXT NULL,
                meta_title VARCHAR(255) NULL,
                meta_description VARCHAR(500) NULL,
                meta_keywords VARCHAR(500) NULL,
                created_at DATETIME NOT NULL,
                updated_at DATETIME NULL,
                published_at DATETIME NULL,
                UNIQUE KEY uq_slug (slug),
                UNIQUE KEY uq_legacy_id (legacy_id),
                INDEX idx_category (category_id),
                INDEX idx_category_slug (category_slug),
                INDEX idx_author (author_id),
                INDEX idx_status (status),
                INDEX idx_featured (is_featured),
                INDEX idx_counts (sales_count, downloads_count, views_count)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

            $this->db->query("CREATE TABLE IF NOT EXISTS {marketplace_product_images} (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                product_id INT UNSIGNED NOT NULL,
                image_path VARCHAR(700) NOT NULL,
                title VARCHAR(255) NULL,
                description TEXT NULL,
                is_cover TINYINT(1) NOT NULL DEFAULT 0,
                sort_order INT NOT NULL DEFAULT 0,
                created_at DATETIME NOT NULL,
                INDEX idx_product (product_id),
                INDEX idx_cover (is_cover)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

            $this->db->query("CREATE TABLE IF NOT EXISTS {marketplace_product_files} (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                product_id INT UNSIGNED NOT NULL,
                version VARCHAR(50) NOT NULL DEFAULT '2.1.0',
                title VARCHAR(255) NOT NULL,
                file_path VARCHAR(600) NOT NULL,
                file_name VARCHAR(255) NOT NULL,
                file_size BIGINT UNSIGNED NOT NULL DEFAULT 0,
                mime_type VARCHAR(120) NULL,
                is_primary TINYINT(1) NOT NULL DEFAULT 1,
                is_active TINYINT(1) NOT NULL DEFAULT 1,
                sort_order INT NOT NULL DEFAULT 0,
                created_at DATETIME NOT NULL,
                updated_at DATETIME NULL,
                INDEX idx_product (product_id),
                INDEX idx_active (is_active)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

            $this->db->query("CREATE TABLE IF NOT EXISTS {marketplace_product_versions} (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                product_id INT UNSIGNED NOT NULL,
                version VARCHAR(50) NOT NULL,
                changelog TEXT NULL,
                file_id INT UNSIGNED NOT NULL DEFAULT 0,
                status ENUM('draft','published','archived') NOT NULL DEFAULT 'published',
                created_at DATETIME NOT NULL,
                INDEX idx_product (product_id),
                INDEX idx_status (status)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

            $this->db->query("CREATE TABLE IF NOT EXISTS {marketplace_orders} (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                order_code VARCHAR(40) NOT NULL,
                user_id INT UNSIGNED NOT NULL,
                product_id INT UNSIGNED NOT NULL,
                status ENUM('new','pending_payment','paid','completed','cancelled','failed','refunded','expired','manual_access') NOT NULL DEFAULT 'pending_payment',
                amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                currency VARCHAR(12) NOT NULL DEFAULT 'RUB',
                commission_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                author_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                customer_name VARCHAR(160) NULL,
                customer_email VARCHAR(255) NULL,
                payment_method VARCHAR(80) NULL,
                payment_status VARCHAR(80) NULL,
                payment_provider_payload MEDIUMTEXT NULL,
                download_token VARCHAR(80) NOT NULL,
                download_expires_at DATETIME NULL,
                download_limit INT UNSIGNED NOT NULL DEFAULT 10,
                download_count INT UNSIGNED NOT NULL DEFAULT 0,
                created_at DATETIME NOT NULL,
                paid_at DATETIME NULL,
                refunded_at DATETIME NULL,
                refund_reason VARCHAR(500) NULL,
                updated_at DATETIME NULL,
                UNIQUE KEY uq_order_code (order_code),
                INDEX idx_user (user_id),
                INDEX idx_product (product_id),
                INDEX idx_status (status)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

            $this->db->query("CREATE TABLE IF NOT EXISTS {marketplace_order_items} (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                order_id INT UNSIGNED NOT NULL,
                product_id INT UNSIGNED NOT NULL,
                product_title VARCHAR(255) NOT NULL,
                version VARCHAR(50) NULL,
                price DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                currency VARCHAR(12) NOT NULL DEFAULT 'RUB',
                created_at DATETIME NOT NULL,
                INDEX idx_order (order_id),
                INDEX idx_product (product_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

            $this->db->query("CREATE TABLE IF NOT EXISTS {marketplace_reviews} (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                product_id INT UNSIGNED NOT NULL,
                user_id INT UNSIGNED NOT NULL,
                user_name VARCHAR(160) NOT NULL,
                rating TINYINT UNSIGNED NOT NULL DEFAULT 5,
                title VARCHAR(255) NULL,
                body TEXT NOT NULL,
                status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'approved',
                created_at DATETIME NOT NULL,
                updated_at DATETIME NULL,
                INDEX idx_product (product_id),
                INDEX idx_user (user_id),
                INDEX idx_status (status)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

            $this->db->query("CREATE TABLE IF NOT EXISTS {marketplace_favorites} (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                product_id INT UNSIGNED NOT NULL,
                user_id INT UNSIGNED NOT NULL,
                created_at DATETIME NOT NULL,
                UNIQUE KEY uq_user_product (user_id, product_id),
                INDEX idx_product (product_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

            $this->db->query("CREATE TABLE IF NOT EXISTS {marketplace_authors} (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                user_id INT UNSIGNED NOT NULL DEFAULT 0,
                name VARCHAR(160) NOT NULL,
                slug VARCHAR(180) NOT NULL,
                bio TEXT NULL,
                website VARCHAR(255) NULL,
                avatar VARCHAR(500) NULL,
                status ENUM('active','hidden') NOT NULL DEFAULT 'active',
                created_at DATETIME NOT NULL,
                updated_at DATETIME NULL,
                INDEX idx_user (user_id),
                INDEX idx_slug (slug),
                INDEX idx_status (status)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

            $this->db->query("CREATE TABLE IF NOT EXISTS {marketplace_product_licenses} (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                product_id INT UNSIGNED NOT NULL,
                order_id INT UNSIGNED NOT NULL DEFAULT 0,
                user_id INT UNSIGNED NOT NULL DEFAULT 0,
                license_key VARCHAR(120) NOT NULL,
                status ENUM('available','reserved','issued','revoked') NOT NULL DEFAULT 'available',
                created_at DATETIME NOT NULL,
                issued_at DATETIME NULL,
                UNIQUE KEY uq_license_key (license_key),
                INDEX idx_product (product_id),
                INDEX idx_order (order_id),
                INDEX idx_user (user_id),
                INDEX idx_status (status)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

            $this->db->query("CREATE TABLE IF NOT EXISTS {marketplace_order_events} (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                order_id INT UNSIGNED NOT NULL DEFAULT 0,
                product_id INT UNSIGNED NOT NULL DEFAULT 0,
                user_id INT UNSIGNED NOT NULL DEFAULT 0,
                event_key VARCHAR(80) NOT NULL,
                message VARCHAR(500) NULL,
                payload MEDIUMTEXT NULL,
                created_at DATETIME NOT NULL,
                INDEX idx_order (order_id),
                INDEX idx_product (product_id),
                INDEX idx_event (event_key),
                INDEX idx_created (created_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

            $this->db->query("CREATE TABLE IF NOT EXISTS {marketplace_download_logs} (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                order_id INT UNSIGNED NOT NULL DEFAULT 0,
                product_id INT UNSIGNED NOT NULL DEFAULT 0,
                file_id INT UNSIGNED NOT NULL DEFAULT 0,
                user_id INT UNSIGNED NOT NULL DEFAULT 0,
                download_token VARCHAR(120) NULL,
                ip_address VARCHAR(64) NULL,
                user_agent TEXT NULL,
                status ENUM('success','denied','expired','limit_exceeded','file_not_found','invalid_token') NOT NULL DEFAULT 'success',
                error_message VARCHAR(500) NULL,
                created_at DATETIME NOT NULL,
                INDEX idx_order (order_id),
                INDEX idx_file (file_id),
                INDEX idx_user (user_id),
                INDEX idx_status (status),
                INDEX idx_created (created_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

            $this->db->query("CREATE TABLE IF NOT EXISTS {marketplace_payment_logs} (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                order_id INT UNSIGNED NOT NULL DEFAULT 0,
                payment_system VARCHAR(80) NOT NULL DEFAULT '',
                external_payment_id VARCHAR(160) NULL,
                amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                currency VARCHAR(12) NULL,
                status VARCHAR(80) NOT NULL DEFAULT '',
                raw_payload MEDIUMTEXT NULL,
                signature_valid TINYINT(1) NOT NULL DEFAULT 0,
                error_message VARCHAR(500) NULL,
                created_at DATETIME NOT NULL,
                INDEX idx_order (order_id),
                INDEX idx_system (payment_system),
                INDEX idx_status (status),
                INDEX idx_created (created_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

            $this->db->query("CREATE TABLE IF NOT EXISTS {marketplace_product_redirects} (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                product_id INT UNSIGNED NOT NULL,
                old_slug VARCHAR(255) NOT NULL,
                new_slug VARCHAR(255) NOT NULL,
                created_at DATETIME NOT NULL,
                UNIQUE KEY uq_product_old_slug (product_id, old_slug),
                INDEX idx_old_slug (old_slug)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

            $this->db->query("CREATE TABLE IF NOT EXISTS {marketplace_questions} (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                product_id INT UNSIGNED NOT NULL DEFAULT 0,
                order_id INT UNSIGNED NOT NULL DEFAULT 0,
                user_id INT UNSIGNED NOT NULL DEFAULT 0,
                user_name VARCHAR(160) NOT NULL DEFAULT '',
                subject VARCHAR(255) NULL,
                message TEXT NOT NULL,
                status ENUM('open','answered','closed') NOT NULL DEFAULT 'open',
                answer TEXT NULL,
                answered_by INT UNSIGNED NOT NULL DEFAULT 0,
                answered_at DATETIME NULL,
                created_at DATETIME NOT NULL,
                updated_at DATETIME NULL,
                INDEX idx_product (product_id),
                INDEX idx_order (order_id),
                INDEX idx_user (user_id),
                INDEX idx_status (status)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

            $this->ensureOrderColumns();
        }

        $this->schemaReady = true;
    }

    /**
     * Одноразовый импорт старого PHP-каталога. После отметки миграции файл
     * больше не участвует в работе Marketplace и остаётся только резервом
     * для обновления старых установок.
     */
    public function importLegacyCatalogOnce(array $legacyProducts, array $settings = []): array
    {
        $this->ensureSchema();
        $this->syncCategories((array)($settings['categories'] ?? []));

        $legacyMigrationKey = 'legacy_php_catalog';
        $showcaseMigrationKey = 'legacy_showcase_eco_products';
        $legacyAlreadyMigrated = (bool)$this->db->findOne('marketplace_migrations', ['migration_key' => $legacyMigrationKey]);
        $showcaseAlreadyMigrated = (bool)$this->db->findOne('marketplace_migrations', ['migration_key' => $showcaseMigrationKey]);
        $imported = 0;
        $showcaseImported = 0;

        if (!$legacyAlreadyMigrated) {
            foreach ($legacyProducts as $row) {
                if (!is_array($row)) {
                    continue;
                }
                $legacyId = (int)($row['id'] ?? 0);
                if ($legacyId > 0 && $this->db->findOne('marketplace_products', ['legacy_id' => $legacyId])) {
                    continue;
                }
                if ($this->saveProduct($row + ['legacy_id' => $legacyId], $settings) > 0) {
                    $imported++;
                }
            }
            $this->db->insert('marketplace_migrations', [
                'migration_key' => $legacyMigrationKey,
                'details_json' => json_encode(['imported_products' => $imported], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'created_at' => date('Y-m-d H:i:s'),
            ]);
        }

        // До 2.1.0 эко-магазин мог сохранять товары через старый Showcase CRUD.
        // Для надёжности перенос имеет отдельную отметку миграции: даже если импорт
        // PHP-каталога уже выполнялся, старые Showcase-записи не будут потеряны.
        if (!$showcaseAlreadyMigrated) {
            try {
                $showcaseRows = $this->db->findAll('showcase_items', [
                    'template_slug' => 'eco_artisan',
                    'item_type' => 'product',
                    'is_active' => 1,
                ], ['order' => 'id ASC']);
                foreach ($showcaseRows as $showcaseRow) {
                    if (!is_array($showcaseRow)) {
                        continue;
                    }
                    $title = trim((string)($showcaseRow['title'] ?? ''));
                    if ($title === '' || $this->db->findOne('marketplace_products', ['title' => $title])) {
                        continue;
                    }
                    $meta = json_decode((string)($showcaseRow['meta_json'] ?? '{}'), true);
                    $meta = is_array($meta) ? $meta : [];
                    $priceRaw = (string)($meta['price'] ?? '0');
                    $price = (float)str_replace(',', '.', (string)preg_replace('/[^0-9,.-]+/u', '', $priceRaw));
                    if ($this->saveProduct([
                        'title' => $title,
                        'description' => trim((string)($showcaseRow['description'] ?? '')),
                        'short_description' => trim((string)($showcaseRow['subtitle'] ?? '')),
                        'image' => trim((string)($showcaseRow['image'] ?? '')),
                        'download_url' => trim((string)($showcaseRow['url'] ?? '')),
                        'price' => max(0, $price),
                        'category' => 'Без категории',
                        'category_slug' => 'uncategorized',
                        'status' => 'published',
                        'is_active' => 1,
                    ], $settings) > 0) {
                        $showcaseImported++;
                    }
                }
            } catch (\Throwable $e) {
                // Старые установки без showcase_items не требуют переноса.
            }
            $this->db->insert('marketplace_migrations', [
                'migration_key' => $showcaseMigrationKey,
                'details_json' => json_encode(['imported_showcase_products' => $showcaseImported], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'created_at' => date('Y-m-d H:i:s'),
            ]);
        }

        return [
            'imported' => $imported + $showcaseImported,
            'already_migrated' => $legacyAlreadyMigrated && $showcaseAlreadyMigrated,
            'imported_products' => $imported,
            'imported_showcase_products' => $showcaseImported,
        ];
    }

    public function allProducts(array $settings = []): array
    {
        $this->ensureSchema();
        $rows = $this->db->findAll('marketplace_products', [], ['order' => 'id DESC']);
        foreach ($rows as &$row) {
            $row = $this->normalizeProductRow($row, $settings);
        }
        unset($row);
        return $rows;
    }

    public function publishedProducts(array $settings = []): array
    {
        $this->ensureSchema();
        $rows = $this->db->findAll('marketplace_products', ['status' => 'published'], ['order' => 'id DESC']);
        foreach ($rows as &$row) {
            $row = $this->normalizeProductRow($row, $settings);
        }
        unset($row);
        return $rows;
    }

    public function findProduct(int $productId, array $settings = []): ?array
    {
        if ($productId <= 0) {
            return null;
        }
        $row = $this->db->findOne('marketplace_products', ['id' => $productId]);
        return $row ? $this->normalizeProductRow($row, $settings) : null;
    }

    public function syncCategories(array $categories): void
    {
        $this->ensureSchema();
        foreach ($categories as $category) {
            if (is_string($category)) {
                $category = ['name' => $category];
            }
            if (!is_array($category)) {
                continue;
            }
            $name = trim((string)($category['name'] ?? ''));
            if ($name === '') {
                continue;
            }
            $slug = trim((string)($category['slug'] ?? '')) ?: $this->slugify($name);
            if ($slug === '') {
                continue;
            }
            $row = [
                'name' => $name,
                'slug' => $slug,
                'description' => trim((string)($category['description'] ?? '')),
                'color' => preg_match('/^#[0-9a-f]{6}$/i', (string)($category['color'] ?? '')) ? (string)$category['color'] : '#2f8fa3',
                'updated_at' => date('Y-m-d H:i:s'),
            ];
            $existing = $this->db->findOne('marketplace_categories', ['slug' => $slug]);
            if ($existing) {
                $this->db->update('marketplace_categories', $row, ['id' => (int)$existing['id']]);
            } else {
                $row['created_at'] = date('Y-m-d H:i:s');
                $this->db->insert('marketplace_categories', $row);
            }
        }
    }

    public function categories(bool $activeOnly = true): array
    {
        $this->ensureSchema();
        return $this->db->findAll('marketplace_categories', $activeOnly ? ['status' => 'active'] : [], ['order' => 'sort_order ASC, name ASC']);
    }

    public function saveCategory(array $category): int
    {
        $this->ensureSchema();
        $name = trim((string)($category['name'] ?? $category['category_name'] ?? ''));
        if ($name === '') {
            return 0;
        }
        $slug = trim((string)($category['slug'] ?? $category['category_slug'] ?? '')) ?: $this->slugify($name);
        $row = [
            'name' => $name,
            'slug' => $slug,
            'description' => trim((string)($category['description'] ?? $category['category_description'] ?? '')),
            'color' => preg_match('/^#[0-9a-f]{6}$/i', (string)($category['color'] ?? $category['category_color'] ?? '')) ? (string)($category['color'] ?? $category['category_color']) : '#2f8fa3',
            'status' => (string)($category['status'] ?? 'active'),
            'updated_at' => date('Y-m-d H:i:s'),
        ];
        $existing = $this->db->findOne('marketplace_categories', ['slug' => $slug]);
        if ($existing) {
            $this->db->update('marketplace_categories', $row, ['id' => (int)$existing['id']]);
            return (int)$existing['id'];
        }
        $row['created_at'] = date('Y-m-d H:i:s');
        return $this->db->insert('marketplace_categories', $row);
    }

    public function deleteCategory(string $slug): bool
    {
        $slug = trim($slug);
        if ($slug === '' || $slug === 'uncategorized') {
            return false;
        }
        $category = $this->db->findOne('marketplace_categories', ['slug' => $slug]);
        if (!$category) {
            return false;
        }

        $fallbackId = $this->saveCategory([
            'name' => 'Без категории',
            'slug' => 'uncategorized',
            'description' => 'Служебная категория для товаров после удаления исходной категории.',
            'color' => '#708090',
            'status' => 'active',
        ]);
        $now = date('Y-m-d H:i:s');
        $this->db->update('marketplace_products', [
            'category_id' => $fallbackId,
            'category' => 'Без категории',
            'category_slug' => 'uncategorized',
            'updated_at' => $now,
        ], ['category_slug' => $slug]);

        return $this->db->update('marketplace_categories', [
            'status' => 'hidden',
            'updated_at' => $now,
        ], ['id' => (int)$category['id']]) > 0;
    }

    public function saveProduct(array $data, array $settings = []): int
    {
        $this->ensureSchema();
        $id = (int)($data['id'] ?? $data['product_id'] ?? 0);
        $title = trim((string)($data['title'] ?? ''));
        if ($title === '') {
            return 0;
        }

        $categoryName = trim((string)($data['category'] ?? '')) ?: 'Без категории';
        $categorySlug = trim((string)($data['category_slug'] ?? '')) ?: $this->slugify($categoryName);
        $category = $categorySlug !== '' ? $this->db->findOne('marketplace_categories', ['slug' => $categorySlug]) : null;
        if ($category && (string)($category['status'] ?? 'active') === 'hidden') {
            // Не позволяем устаревшей форме вернуть удалённую категорию.
            $categoryName = 'Без категории';
            $categorySlug = 'uncategorized';
            $category = $this->db->findOne('marketplace_categories', ['slug' => $categorySlug]);
        }
        if (!$category) {
            $categoryId = $this->saveCategory([
                'name' => $categoryName,
                'slug' => $categorySlug !== '' ? $categorySlug : 'uncategorized',
                'color' => $categorySlug === 'uncategorized' ? '#708090' : '#2f8fa3',
                'status' => 'active',
            ]);
            $categorySlug = $categorySlug !== '' ? $categorySlug : 'uncategorized';
        } else {
            $categoryId = (int)$category['id'];
        }

        $slug = trim((string)($data['slug'] ?? ''));
        if ($slug === '') {
            $slug = $this->uniqueProductSlug($this->slugify($title) ?: 'product', $id);
        }
        $slug = $this->uniqueProductSlug($slug, $id);
        $old = $id > 0 ? $this->db->findOne('marketplace_products', ['id' => $id]) : null;
        if ($old && (string)($old['slug'] ?? '') !== $slug) {
            $this->rememberProductRedirect($id, (string)$old['slug'], $slug);
        }

        $isActive = array_key_exists('is_active', $data) ? !empty($data['is_active']) : (($data['status'] ?? 'draft') === 'published');
        $status = (string)($data['status'] ?? ($isActive ? 'published' : 'draft'));
        if ($status === 'hidden' || $status === 'draft' || $status === 'pending' || $status === 'rejected' || $status === 'archived') {
            $isActive = $status === 'published';
        } elseif ($isActive) {
            $status = 'published';
        }

        $now = date('Y-m-d H:i:s');
        $row = [
            'legacy_id' => (int)($data['legacy_id'] ?? 0) > 0 ? (int)$data['legacy_id'] : null,
            'title' => $title,
            'slug' => $slug,
            'category_id' => $categoryId,
            'category' => $categoryName,
            'category_slug' => $categorySlug,
            'short_description' => trim((string)($data['short_description'] ?? '')),
            'description' => trim((string)($data['description'] ?? '')),
            'price' => round(max(0, (float)str_replace(',', '.', (string)($data['price'] ?? 0))), 2),
            'currency' => strtoupper(trim((string)($data['currency'] ?? $settings['currency'] ?? 'RUB'))) ?: 'RUB',
            'image' => trim((string)($data['image'] ?? $data['image_url'] ?? '')),
            'cover_image' => trim((string)($data['cover_image'] ?? $data['image'] ?? '')),
            'download_url' => trim((string)($data['download_url'] ?? '')),
            'version' => trim((string)($data['version'] ?? '2.1.0')) ?: '2.1.0',
            'compatibility' => trim((string)($data['compatibility'] ?? 'Enix Platform')) ?: 'Enix Platform',
            'license' => trim((string)($data['license'] ?? 'Standard')) ?: 'Standard',
            'author_id' => max(0, (int)($data['author_id'] ?? 0)),
            'author_name' => trim((string)($data['author_name'] ?? 'Enix Market')) ?: 'Enix Market',
            'discount_percent' => max(0, min(99, (int)($data['discount_percent'] ?? 0))),
            'is_featured' => !empty($data['is_featured']) ? 1 : 0,
            'sales_count' => max(0, (int)($data['sales_count'] ?? 0)),
            'downloads_count' => max(0, (int)($data['downloads_count'] ?? 0)),
            'views_count' => max(0, (int)($data['views_count'] ?? 0)),
            'rating_avg' => max(0, min(5, (float)str_replace(',', '.', (string)($data['rating_avg'] ?? 0)))),
            'rating_count' => max(0, (int)($data['rating_count'] ?? 0)),
            'status' => $status,
            'moderation_note' => trim((string)($data['moderation_note'] ?? '')),
            'meta_title' => trim((string)($data['meta_title'] ?? '')),
            'meta_description' => trim((string)($data['meta_description'] ?? '')),
            'meta_keywords' => trim((string)($data['meta_keywords'] ?? '')),
            'updated_at' => $now,
            'published_at' => $status === 'published' ? (string)($data['published_at'] ?? $now) : null,
        ];

        if ($id > 0 && $old) {
            $this->db->update('marketplace_products', $row, ['id' => $id]);
            $this->syncCoverImage($id, $row);
            return $id;
        }

        $row['created_at'] = (string)($data['created_at'] ?? $now);
        $newId = $this->db->insert('marketplace_products', $row);
        $this->syncCoverImage($newId, $row);
        return $newId;
    }

    public function deleteProduct(int $productId): bool
    {
        if ($productId <= 0) {
            return false;
        }
        return $this->db->update('marketplace_products', [
            'status' => 'archived',
            'updated_at' => date('Y-m-d H:i:s'),
        ], ['id' => $productId]) > 0;
    }

    public function toggleProductStatus(int $productId): bool
    {
        $product = $this->findProduct($productId);
        if (!$product) {
            return false;
        }
        $status = (string)($product['status'] ?? 'draft') === 'published' ? 'hidden' : 'published';
        return $this->db->update('marketplace_products', [
            'status' => $status,
            'published_at' => $status === 'published' ? date('Y-m-d H:i:s') : null,
            'updated_at' => date('Y-m-d H:i:s'),
        ], ['id' => $productId]) > 0;
    }

    public function productFiles(int $productId, bool $activeOnly = true): array
    {
        $this->ensureSchema();
        $conditions = ['product_id' => $productId];
        if ($activeOnly) {
            $conditions['is_active'] = 1;
        }
        return $this->db->findAll('marketplace_product_files', $conditions, ['order' => 'sort_order ASC, id DESC']);
    }

    public function productImages(int $productId): array
    {
        $this->ensureSchema();
        return $this->db->findAll('marketplace_product_images', ['product_id' => $productId], ['order' => 'is_cover DESC, sort_order ASC, id ASC']);
    }

    public function addProductImage(int $productId, string $imagePath, string $title = '', string $description = '', bool $cover = false): int
    {
        $this->ensureSchema();
        if ($productId <= 0 || trim($imagePath) === '') {
            return 0;
        }
        if ($cover) {
            $this->db->update('marketplace_product_images', ['is_cover' => 0], ['product_id' => $productId]);
            $this->db->update('marketplace_products', [
                'image' => $imagePath,
                'cover_image' => $imagePath,
                'updated_at' => date('Y-m-d H:i:s'),
            ], ['id' => $productId]);
        }
        return $this->db->insert('marketplace_product_images', [
            'product_id' => $productId,
            'image_path' => $imagePath,
            'title' => trim($title),
            'description' => trim($description),
            'is_cover' => $cover ? 1 : 0,
            'sort_order' => 0,
            'created_at' => date('Y-m-d H:i:s'),
        ]);
    }

    public function deleteProductImage(int $imageId): bool
    {
        $this->ensureSchema();
        if ($imageId <= 0) {
            return false;
        }
        return $this->db->delete('marketplace_product_images', ['id' => $imageId]) > 0;
    }

    public function productVersions(int $productId, bool $publishedOnly = true): array
    {
        $this->ensureSchema();
        $conditions = ['product_id' => $productId];
        if ($publishedOnly) {
            $conditions['status'] = 'published';
        }
        return $this->db->findAll('marketplace_product_versions', $conditions, ['order' => 'created_at DESC, id DESC']);
    }

    public function productReviews(int $productId, bool $approvedOnly = true): array
    {
        $this->ensureSchema();
        $conditions = ['product_id' => $productId];
        if ($approvedOnly) {
            $conditions['status'] = 'approved';
        }
        return $this->db->findAll('marketplace_reviews', $conditions, ['order' => 'created_at DESC, id DESC']);
    }

    public function reviewSummary(int $productId): array
    {
        $reviews = $this->productReviews($productId, true);
        if (empty($reviews)) {
            return ['rating_avg' => 0.0, 'rating_count' => 0];
        }

        $sum = 0;
        foreach ($reviews as $review) {
            $sum += max(1, min(5, (int)($review['rating'] ?? 5)));
        }

        return [
            'rating_avg' => round($sum / count($reviews), 1),
            'rating_count' => count($reviews),
        ];
    }

    public function isFavorite(int $productId, int $userId): bool
    {
        if ($productId <= 0 || $userId <= 0) {
            return false;
        }
        $this->ensureSchema();
        return (bool)$this->db->findOne('marketplace_favorites', ['product_id' => $productId, 'user_id' => $userId]);
    }

    public function toggleFavorite(int $productId, int $userId): bool
    {
        $this->ensureSchema();
        $existing = $this->db->findOne('marketplace_favorites', ['product_id' => $productId, 'user_id' => $userId]);
        if ($existing) {
            $this->db->delete('marketplace_favorites', ['id' => (int)$existing['id']]);
            return false;
        }

        $this->db->insert('marketplace_favorites', [
            'product_id' => $productId,
            'user_id' => $userId,
            'created_at' => date('Y-m-d H:i:s'),
        ]);
        return true;
    }

    public function createOrder(array $product, array $user, string $paymentMethod = 'manual', string $preferredCurrency = '', array $paymentContext = []): array
    {
        $this->ensureSchema();
        return $this->createOrderFromProducts([$product], $user, $paymentMethod, $preferredCurrency, $paymentContext);
    }

    public function createOrderFromProducts(array $products, array $user, string $paymentMethod = 'manual', string $preferredCurrency = '', array $paymentContext = []): array
    {
        $this->ensureSchema();
        $products = array_values(array_filter($products, static fn($row): bool => is_array($row) && (int)($row['id'] ?? 0) > 0));
        if (empty($products) || (int)($user['id'] ?? 0) <= 0) {
            return [];
        }

        $physical=new PhysicalMarketplaceService($this->db);
        if ($physical->catalog(array_map(static fn($product)=>(int)$product['id'],$products))) { return []; }

        $firstProduct = $products[0];
        $currency = strtoupper(trim($preferredCurrency !== '' ? $preferredCurrency : (string)($firstProduct['currency'] ?? 'RUB')));
        if ($currency === '') {
            $currency = 'RUB';
        }
        $amount = 0.0;
        foreach ($products as $row) {
            $amount += max(0, (float)($row['price'] ?? 0));
        }
        $autoComplete = $amount <= 0;
        $status = 'pending_payment';
        $now = date('Y-m-d H:i:s');
        $downloadLimit = max(0, (int)($paymentContext['download_limit'] ?? 10));
        $downloadLifetimeDays = max(0, (int)($paymentContext['download_token_lifetime_days'] ?? 30));
        $downloadExpiresAt = $downloadLifetimeDays > 0 ? date('Y-m-d H:i:s', time() + ($downloadLifetimeDays * 86400)) : null;
        $orderId = $this->db->insert('marketplace_orders', [
            'order_code' => $this->generateOrderCode(),
            'user_id' => (int)$user['id'],
            'product_id' => (int)$firstProduct['id'],
            'status' => $status,
            'amount' => round($amount, 2),
            'currency' => $currency,
            'customer_name' => (string)($user['name'] ?? $user['username'] ?? ''),
            'customer_email' => (string)($user['email'] ?? ''),
            'payment_method' => $paymentMethod,
            'payment_status' => 'waiting',
            'payment_provider_payload' => !empty($paymentContext) ? json_encode($paymentContext, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null,
            'download_token' => bin2hex(random_bytes(20)),
            'download_limit' => $downloadLimit,
            'download_count' => 0,
            'download_expires_at' => $downloadExpiresAt,
            'created_at' => $now,
            'paid_at' => null,
            'updated_at' => $now,
        ]);

        foreach ($products as $product) {
            $price = max(0, (float)($product['price'] ?? 0));
            $this->db->insert('marketplace_order_items', [
                'order_id' => $orderId,
                'product_id' => (int)$product['id'],
                'product_title' => (string)($product['title'] ?? ''),
                'version' => (string)($product['version'] ?? ''),
                'price' => round($price, 2),
                'currency' => (string)($product['currency'] ?? $currency),
                'created_at' => $now,
            ]);
        }

        $this->logOrderEvent($orderId, (int)$firstProduct['id'], (int)$user['id'], 'order_created', 'Order created', [
            'products' => array_map(static fn(array $row): int => (int)$row['id'], $products),
            'amount' => round($amount, 2),
            'payment_method' => $paymentMethod,
        ]);

        if ($autoComplete) {
            $this->completeOrder($orderId, 'free_checkout');
        }

        return $this->findOrder($orderId) ?: [];
    }

    public function userHasAccess(int $productId, int $userId): bool
    {
        if ($productId <= 0 || $userId <= 0) {
            return false;
        }
        if ((new PhysicalMarketplaceService($this->db))->product($productId)) { return false; }
        $this->ensureSchema();
        $orders = $this->db->findAll('marketplace_orders', ['user_id' => $userId], ['order' => 'id DESC', 'limit' => 100]);
        foreach ($orders as $order) {
            if (!in_array((string)($order['status'] ?? ''), ['paid', 'completed', 'manual_access'], true)) {
                continue;
            }
            if ((int)($order['product_id'] ?? 0) === $productId) {
                return true;
            }
            foreach ($this->orderItems((int)($order['id'] ?? 0)) as $item) {
                if ((int)($item['product_id'] ?? 0) === $productId) {
                    return true;
                }
            }
        }

        return false;
    }

    public function findOrder(int $orderId): ?array
    {
        $this->ensureSchema();
        return $this->db->findOne('marketplace_orders', ['id' => $orderId]);
    }

    public function orderItems(int $orderId): array
    {
        $this->ensureSchema();
        return $this->db->findAll('marketplace_order_items', ['order_id' => $orderId], ['order' => 'id ASC']);
    }

    public function findFile(int $fileId): ?array
    {
        $this->ensureSchema();
        return $this->db->findOne('marketplace_product_files', ['id' => $fileId]);
    }

    public function addReview(array $product, array $user, int $rating, string $title, string $body, bool $moderate): int
    {
        $this->ensureSchema();
        return $this->db->insert('marketplace_reviews', [
            'product_id' => (int)$product['id'],
            'user_id' => (int)$user['id'],
            'user_name' => (string)($user['name'] ?? $user['username'] ?? 'User'),
            'rating' => max(1, min(5, $rating)),
            'title' => trim($title),
            'body' => trim($body),
            'status' => $moderate ? 'pending' : 'approved',
            'created_at' => date('Y-m-d H:i:s'),
            'updated_at' => date('Y-m-d H:i:s'),
        ]);
    }

    public function adminData(): array
    {
        $this->ensureSchema();
        return [
            'products' => $this->db->findAll('marketplace_products', [], ['order' => 'id DESC']),
            'categories' => $this->db->findAll('marketplace_categories', [], ['order' => 'sort_order ASC, name ASC']),
            'images' => $this->db->findAll('marketplace_product_images', [], ['order' => 'product_id ASC, sort_order ASC, id ASC']),
            'files' => $this->db->findAll('marketplace_product_files', [], ['order' => 'product_id ASC, sort_order ASC, id DESC']),
            'versions' => $this->db->findAll('marketplace_product_versions', [], ['order' => 'product_id ASC, created_at DESC, id DESC']),
            'orders' => $this->db->findAll('marketplace_orders', [], ['order' => 'id DESC', 'limit' => 200]),
            'reviews' => $this->db->findAll('marketplace_reviews', [], ['order' => 'id DESC', 'limit' => 200]),
            'favorites' => $this->db->findAll('marketplace_favorites', [], ['order' => 'id DESC', 'limit' => 500]),
            'authors' => $this->db->findAll('marketplace_authors', [], ['order' => 'name ASC']),
            'licenses' => $this->db->findAll('marketplace_product_licenses', [], ['order' => 'id DESC', 'limit' => 500]),
            'events' => $this->db->findAll('marketplace_order_events', [], ['order' => 'id DESC', 'limit' => 500]),
            'download_logs' => $this->db->findAll('marketplace_download_logs', [], ['order' => 'id DESC', 'limit' => 500]),
            'payment_logs' => $this->db->findAll('marketplace_payment_logs', [], ['order' => 'id DESC', 'limit' => 500]),
        ];
    }

    public function addFile(int $productId, string $version, string $title, string $filePath, string $fileName, int $fileSize = 0, string $mimeType = '', bool $primary = true): int
    {
        $this->ensureSchema();
        $now = date('Y-m-d H:i:s');
        $fileId = $this->db->insert('marketplace_product_files', [
            'product_id' => $productId,
            'version' => $version !== '' ? $version : '2.1.0',
            'title' => $title !== '' ? $title : $fileName,
            'file_path' => $filePath,
            'file_name' => $fileName,
            'file_size' => max(0, $fileSize),
            'mime_type' => $mimeType,
            'is_primary' => $primary ? 1 : 0,
            'is_active' => 1,
            'sort_order' => 0,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $this->db->insert('marketplace_product_versions', [
            'product_id' => $productId,
            'version' => $version !== '' ? $version : '2.1.0',
            'changelog' => '',
            'file_id' => $fileId,
            'status' => 'published',
            'created_at' => $now,
        ]);

        return $fileId;
    }

    public function updateOrderStatus(int $orderId, string $status): bool
    {
        $physical=new PhysicalMarketplaceService($this->db);
        if ($physical->order($orderId)) {
            try { return $physical->adminStatus($orderId,$status); }
            catch (\Throwable $e) { return false; }
        }
        $allowed = ['new', 'pending_payment', 'paid', 'completed', 'cancelled', 'failed', 'refunded', 'expired', 'manual_access'];
        if (!in_array($status, $allowed, true)) {
            return false;
        }

        $oldOrder = $this->findOrder($orderId) ?: [];
        $oldStatus = (string)($oldOrder['status'] ?? '');

        $data = [
            'status' => $status,
            'payment_status' => in_array($status, ['paid', 'completed', 'manual_access'], true) ? 'paid' : $status,
            'updated_at' => date('Y-m-d H:i:s'),
        ];
        if ($status === 'refunded') {
            $data['refunded_at'] = date('Y-m-d H:i:s');
            $data['refund_reason'] = 'Admin refund';
        }
        if (in_array($status, ['paid', 'completed', 'manual_access'], true)) {
            return $this->completeOrder($orderId, 'admin_status_' . $status, $status === 'manual_access' ? 'manual_access' : 'paid');
        }

        $updated = $this->db->update('marketplace_orders', $data, ['id' => $orderId]) > 0;
        if ($updated) {
            $order = $this->findOrder($orderId) ?: [];
            $this->logOrderEvent($orderId, (int)($order['product_id'] ?? 0), (int)($order['user_id'] ?? 0), 'order_status_' . $status, 'Order status changed', [
                'old_status' => $oldStatus,
                'new_status' => $status,
            ]);
        }
        return $updated;
    }

    public function completeOrder(int $orderId, string $source = 'payment', string $finalStatus = 'paid'): bool
    {
        if ((new PhysicalMarketplaceService($this->db))->order($orderId)) { return false; }
        $this->ensureSchema();
        $order = $this->findOrder($orderId);
        if (!$order) {
            return false;
        }

        $wasPaid = in_array((string)($order['status'] ?? ''), ['paid', 'completed', 'manual_access'], true);
        $now = date('Y-m-d H:i:s');
        $finalStatus = in_array($finalStatus, ['paid', 'completed', 'manual_access'], true) ? $finalStatus : 'paid';
        $update = [
            'status' => $finalStatus,
            'payment_status' => 'paid',
            'paid_at' => !empty($order['paid_at']) ? $order['paid_at'] : $now,
            'updated_at' => $now,
        ];
        if ($wasPaid) {
            $updated = $this->db->update('marketplace_orders', $update, ['id' => $orderId]) > 0;
        } else {
            // Compare-and-set on the previous status: only the caller whose UPDATE actually flips
            // the row issues licenses and counters, so concurrent callbacks cannot double-issue.
            $updated = $this->db->update('marketplace_orders', $update, ['id' => $orderId, 'status' => (string)($order['status'] ?? '')]) > 0;
            if (!$updated) {
                $fresh = $this->findOrder($orderId);
                $wasPaid = $fresh && in_array((string)($fresh['status'] ?? ''), ['paid', 'completed', 'manual_access'], true);
            }
        }

        if (!$wasPaid && $updated) {
            foreach ($this->orderItems($orderId) as $item) {
                $productId = (int)($item['product_id'] ?? 0);
                if ($productId > 0) {
                    $this->incrementProductCounter($productId, 'sales_count');
                    $this->issueLicenseForOrder($productId, $orderId, (int)($order['user_id'] ?? 0));
                }
            }
            $this->logOrderEvent($orderId, (int)($order['product_id'] ?? 0), (int)($order['user_id'] ?? 0), 'payment_completed', 'Payment completed', ['source' => $source, 'final_status' => $finalStatus]);
        } else {
            $this->logOrderEvent($orderId, (int)($order['product_id'] ?? 0), (int)($order['user_id'] ?? 0), 'payment_duplicate', 'Duplicate payment callback ignored', ['source' => $source]);
        }

        return $updated || $wasPaid;
    }

    public function validateDownload(array $order, array $file, array $user, string $token): array
    {
        $this->ensureSchema();
        $orderId = (int)($order['id'] ?? 0);
        $fileId = (int)($file['id'] ?? 0);
        $userId = (int)($user['id'] ?? 0);
        $productId = (int)($file['product_id'] ?? 0);

        $deny = function (string $status, string $message) use ($orderId, $productId, $fileId, $userId, $token): array {
            $this->recordDownloadLog($orderId, $productId, $fileId, $userId, $token, $status, $message);
            return ['ok' => false, 'status' => $status, 'message' => $message];
        };

        if (empty($order['download_token']) || (new PhysicalMarketplaceService($this->db))->order($orderId)) { return $deny('denied','Физический заказ не выдаёт файлы.'); }
        if ($orderId <= 0 || $fileId <= 0 || $userId <= 0) {
            return $deny('denied', 'Некорректный запрос скачивания.');
        }
        if ((int)($order['user_id'] ?? 0) !== $userId) {
            return $deny('denied', 'Заказ принадлежит другому пользователю.');
        }
        if (!hash_equals((string)($order['download_token'] ?? ''), $token)) {
            return $deny('invalid_token', 'Недействительный токен скачивания.');
        }
        if (!in_array((string)($order['status'] ?? ''), ['paid', 'completed', 'manual_access'], true)) {
            return $deny('denied', 'Заказ ещё не оплачен или доступ отозван.');
        }

        $orderProductId = (int)($order['product_id'] ?? 0);
        $itemMatch = $orderProductId === $productId;
        if (!$itemMatch) {
            foreach ($this->orderItems($orderId) as $item) {
                if ((int)($item['product_id'] ?? 0) === $productId) {
                    $itemMatch = true;
                    break;
                }
            }
        }
        if (!$itemMatch) {
            return $deny('denied', 'Файл не относится к купленному товару.');
        }

        $expiresAt = trim((string)($order['download_expires_at'] ?? ''));
        if ($expiresAt !== '' && strtotime($expiresAt) !== false && strtotime($expiresAt) < time()) {
            return $deny('expired', 'Срок действия ссылки для скачивания истёк.');
        }

        $limit = (int)($order['download_limit'] ?? 0);
        $count = (int)($order['download_count'] ?? 0);
        if ($limit > 0 && $count >= $limit) {
            return $deny('limit_exceeded', 'Лимит скачиваний по этому заказу исчерпан.');
        }

        return ['ok' => true, 'status' => 'success', 'message' => ''];
    }

    public function recordDownload(int $orderId, int $fileId, int $userId, string $token = ''): void
    {
        $file = $this->findFile($fileId);
        if (!$file) {
            $this->recordDownloadLog($orderId, 0, $fileId, $userId, $token, 'file_not_found', 'Файл не найден.');
            return;
        }
        $productId = (int)($file['product_id'] ?? 0);
        $this->incrementProductCounter($productId, 'downloads_count');
        $this->db->query("UPDATE {marketplace_orders} SET download_count = download_count + 1, updated_at = ? WHERE id = ?", [
            date('Y-m-d H:i:s'),
            $orderId,
        ]);
        $this->recordDownloadLog($orderId, $productId, $fileId, $userId, $token, 'success', '');
        $this->logOrderEvent($orderId, $productId, $userId, 'file_downloaded', 'File downloaded', ['file_id' => $fileId]);
    }

    public function recordDownloadLog(int $orderId, int $productId, int $fileId, int $userId, string $token, string $status, string $errorMessage = ''): void
    {
        $this->ensureSchema();
        $this->db->insert('marketplace_download_logs', [
            'order_id' => max(0, $orderId),
            'product_id' => max(0, $productId),
            'file_id' => max(0, $fileId),
            'user_id' => max(0, $userId),
            'download_token' => $token !== '' ? $token : null,
            'ip_address' => (string)($_SERVER['REMOTE_ADDR'] ?? ''),
            'user_agent' => mb_substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 1000),
            'status' => in_array($status, ['success','denied','expired','limit_exceeded','file_not_found','invalid_token'], true) ? $status : 'denied',
            'error_message' => $errorMessage !== '' ? mb_substr($errorMessage, 0, 500) : null,
            'created_at' => date('Y-m-d H:i:s'),
        ]);
    }

    public function recordPaymentLog(int $orderId, string $gateway, array $payload, bool $signatureValid, string $status, string $errorMessage = ''): void
    {
        $amount = (float)($payload['OutSum'] ?? $payload['out_sum'] ?? $payload['amount'] ?? $payload['AMOUNT'] ?? $payload['m_amount'] ?? $payload['LMI_PAYMENT_AMOUNT'] ?? $payload['sum'] ?? $payload['Amount'] ?? 0);
        $currency = strtoupper((string)($payload['currency'] ?? $payload['Currency'] ?? $payload['m_curr'] ?? $payload['PAYMENT_UNITS'] ?? ''));
        $externalId = (string)($payload['operation_id'] ?? $payload['m_operation_id'] ?? $payload['invoiceId'] ?? $payload['transactionId'] ?? $payload['MERCHANT_ORDER_ID'] ?? $payload['InvId'] ?? '');
        $this->db->insert('marketplace_payment_logs', [
            'order_id' => max(0, $orderId),
            'payment_system' => mb_substr($gateway, 0, 80),
            'external_payment_id' => $externalId !== '' ? mb_substr($externalId, 0, 160) : null,
            'amount' => round($amount, 2),
            'currency' => $currency !== '' ? mb_substr($currency, 0, 12) : null,
            'status' => mb_substr($status, 0, 80),
            'raw_payload' => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'signature_valid' => $signatureValid ? 1 : 0,
            'error_message' => $errorMessage !== '' ? mb_substr($errorMessage, 0, 500) : null,
            'created_at' => date('Y-m-d H:i:s'),
        ]);
    }

    public function regenerateOrderDownloadToken(int $orderId, int $lifetimeDays = 30): bool
    {
        if ((new PhysicalMarketplaceService($this->db))->order($orderId)) { return false; }

        $order = $this->findOrder($orderId);
        if (!$order) {
            return false;
        }
        $expiresAt = $lifetimeDays > 0 ? date('Y-m-d H:i:s', time() + ($lifetimeDays * 86400)) : null;
        $token = bin2hex(random_bytes(20));
        $updated = $this->db->update('marketplace_orders', [
            'download_token' => $token,
            'download_expires_at' => $expiresAt,
            'download_count' => 0,
            'updated_at' => date('Y-m-d H:i:s'),
        ], ['id' => $orderId]) > 0;
        if ($updated) {
            $this->logOrderEvent($orderId, (int)($order['product_id'] ?? 0), (int)($order['user_id'] ?? 0), 'download_token_regenerated', 'Download token regenerated');
        }
        return $updated;
    }

    public function incrementProductCounter(int $productId, string $counter): void
    {
        if ($productId <= 0 || !in_array($counter, ['sales_count', 'downloads_count', 'views_count'], true)) {
            return;
        }
        $this->db->query("UPDATE {marketplace_products} SET {$counter} = {$counter} + 1, updated_at = ? WHERE id = ?", [
            date('Y-m-d H:i:s'),
            $productId,
        ]);
    }

    public function licensesForUser(int $userId): array
    {
        $this->ensureSchema();
        return $this->db->findAll('marketplace_product_licenses', ['user_id' => $userId], ['order' => 'id DESC', 'limit' => 500]);
    }

    public function eventsForOrder(int $orderId): array
    {
        $this->ensureSchema();
        return $this->db->findAll('marketplace_order_events', ['order_id' => $orderId], ['order' => 'id DESC', 'limit' => 100]);
    }

    public function updateReviewStatus(int $reviewId, string $status): bool
    {
        if ($status === 'delete') {
            return $this->db->delete('marketplace_reviews', ['id' => $reviewId]) > 0;
        }
        if (!in_array($status, ['pending', 'approved', 'rejected'], true)) {
            return false;
        }
        return $this->db->update('marketplace_reviews', [
            'status' => $status,
            'updated_at' => date('Y-m-d H:i:s'),
        ], ['id' => $reviewId]) > 0;
    }

    public function deleteFile(int $fileId): bool
    {
        $file = $this->findFile($fileId);
        if (!$file) {
            return false;
        }
        $path = (string)($file['file_path'] ?? '');
        if ($path !== '' && str_starts_with($path, '/uploads/marketplace/files/')) {
            $local = $this->rootDir . str_replace('/', DIRECTORY_SEPARATOR, $path);
            if (is_file($local)) {
                @unlink($local);
            }
        }
        $this->db->delete('marketplace_product_versions', ['file_id' => $fileId]);
        return $this->db->delete('marketplace_product_files', ['id' => $fileId]) > 0;
    }

    public function saveAuthor(array $data): int
    {
        $this->ensureSchema();
        $id = (int)($data['id'] ?? 0);
        $row = [
            'user_id' => max(0, (int)($data['user_id'] ?? 0)),
            'name' => trim((string)($data['name'] ?? '')),
            'slug' => trim((string)($data['slug'] ?? '')),
            'bio' => trim((string)($data['bio'] ?? '')),
            'website' => trim((string)($data['website'] ?? '')),
            'avatar' => trim((string)($data['avatar'] ?? '')),
            'status' => !empty($data['status']) ? (string)$data['status'] : 'active',
            'updated_at' => date('Y-m-d H:i:s'),
        ];
        if ($row['name'] === '') {
            return 0;
        }
        if ($row['slug'] === '') {
            $row['slug'] = $this->slugify($row['name']);
        }

        if ($id > 0 && $this->db->findOne('marketplace_authors', ['id' => $id])) {
            $this->db->update('marketplace_authors', $row, ['id' => $id]);
            return $id;
        }

        $row['created_at'] = date('Y-m-d H:i:s');
        return $this->db->insert('marketplace_authors', $row);
    }

    public function userOrders(int $userId): array
    {
        $this->ensureSchema();
        return $this->db->findAll('marketplace_orders', ['user_id' => $userId], ['order' => 'id DESC', 'limit' => 100]);
    }

    public function userFavoriteIds(int $userId): array
    {
        $this->ensureSchema();
        $rows = $this->db->findAll('marketplace_favorites', ['user_id' => $userId], ['order' => 'id DESC', 'limit' => 500]);
        return array_values(array_map(static fn(array $row): int => (int)($row['product_id'] ?? 0), $rows));
    }

    public function resolveLocalPath(array $file): string
    {
        $path = (string)($file['file_path'] ?? '');
        if ($path === '' || preg_match('#^https?://#i', $path)) {
            return '';
        }
        return $this->rootDir . DIRECTORY_SEPARATOR . ltrim(str_replace('/', DIRECTORY_SEPARATOR, $path), DIRECTORY_SEPARATOR);
    }

    public function findRedirect(int $productId, string $oldSlug): ?array
    {
        $this->ensureSchema();
        if ($productId <= 0 || $oldSlug === '') {
            return null;
        }
        return $this->db->findOne('marketplace_product_redirects', ['product_id' => $productId, 'old_slug' => $oldSlug]);
    }

    private function normalizeProductRow(array $row, array $settings = []): array
    {
        $row['id'] = (int)($row['id'] ?? 0);
        $row['legacy_id'] = (int)($row['legacy_id'] ?? 0);
        $row['title'] = trim((string)($row['title'] ?? 'Товар'));
        $row['slug'] = trim((string)($row['slug'] ?? '')) ?: $this->slugify($row['title']);
        $row['category'] = trim((string)($row['category'] ?? '')) ?: 'Без категории';
        $row['category_slug'] = trim((string)($row['category_slug'] ?? '')) ?: $this->slugify($row['category']);
        $row['status'] = (string)($row['status'] ?? 'draft');
        $row['is_active'] = $row['status'] === 'published';
        $row['price'] = (float)($row['price'] ?? 0);
        $row['currency'] = (string)($row['currency'] ?? $settings['currency'] ?? 'RUB');
        $row['short_description'] = trim((string)($row['short_description'] ?? ''));
        $row['description'] = trim((string)($row['description'] ?? ''));
        $row['version'] = trim((string)($row['version'] ?? '2.1.0')) ?: '2.1.0';
        $row['compatibility'] = trim((string)($row['compatibility'] ?? 'Enix Platform')) ?: 'Enix Platform';
        $row['license'] = trim((string)($row['license'] ?? 'Standard')) ?: 'Standard';
        $row['author_id'] = (int)($row['author_id'] ?? 0);
        $row['author_name'] = trim((string)($row['author_name'] ?? 'Enix Market')) ?: 'Enix Market';
        $row['discount_percent'] = max(0, min(99, (int)($row['discount_percent'] ?? 0)));
        $row['is_featured'] = !empty($row['is_featured']);
        $row['sales_count'] = (int)($row['sales_count'] ?? 0);
        $row['downloads_count'] = (int)($row['downloads_count'] ?? 0);
        $row['views_count'] = (int)($row['views_count'] ?? 0);
        $row['rating_avg'] = (float)($row['rating_avg'] ?? 0);
        $row['rating_count'] = (int)($row['rating_count'] ?? 0);
        $row['product_url'] = function_exists('url') ? \url('marketplace/product/' . $row['id'] . ($row['slug'] !== '' ? '-' . $row['slug'] : '')) : '/marketplace/product/' . $row['id'];
        return $row;
    }

    private function ensureOrderColumns(): void
    {
        $columns = [
            'commission_amount' => "ALTER TABLE {marketplace_orders} ADD COLUMN commission_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00",
            'author_amount' => "ALTER TABLE {marketplace_orders} ADD COLUMN author_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00",
            'payment_provider_payload' => "ALTER TABLE {marketplace_orders} ADD COLUMN payment_provider_payload MEDIUMTEXT NULL",
            'refunded_at' => "ALTER TABLE {marketplace_orders} ADD COLUMN refunded_at DATETIME NULL",
            'refund_reason' => "ALTER TABLE {marketplace_orders} ADD COLUMN refund_reason VARCHAR(500) NULL",
            'download_expires_at' => "ALTER TABLE {marketplace_orders} ADD COLUMN download_expires_at DATETIME NULL",
            'download_limit' => "ALTER TABLE {marketplace_orders} ADD COLUMN download_limit INT UNSIGNED NOT NULL DEFAULT 10",
            'download_count' => "ALTER TABLE {marketplace_orders} ADD COLUMN download_count INT UNSIGNED NOT NULL DEFAULT 0",
        ];
        foreach ($columns as $column => $sql) {
            if (!$this->columnExists('marketplace_orders', $column)) {
                $this->db->query($sql);
            }
        }

        try {
            $this->db->query("ALTER TABLE {marketplace_orders} MODIFY COLUMN status ENUM('new','pending_payment','paid','completed','cancelled','failed','refunded','expired','manual_access') NOT NULL DEFAULT 'pending_payment'");
        } catch (\Throwable $e) {
            // Older MySQL variants or limited DB users can skip this; existing statuses keep working.
        }
    }

    private function columnExists(string $table, string $column): bool
    {
        try {
            $result = $this->db->query("SHOW COLUMNS FROM {{$table}} LIKE ?", [$column]);
            return is_object($result) && isset($result->num_rows) && (int)$result->num_rows > 0;
        } catch (\Throwable $e) {
            return false;
        }
    }

    private function uniqueProductSlug(string $base, int $ignoreId = 0): string
    {
        $base = trim($base, '-') ?: 'product';
        $slug = $base;
        $i = 2;
        while (true) {
            $existing = $this->db->findOne('marketplace_products', ['slug' => $slug]);
            if (!$existing || (int)($existing['id'] ?? 0) === $ignoreId) {
                return $slug;
            }
            $slug = $base . '-' . $i;
            $i++;
        }
    }

    private function rememberProductRedirect(int $productId, string $oldSlug, string $newSlug): void
    {
        $oldSlug = trim($oldSlug);
        $newSlug = trim($newSlug);
        if ($productId <= 0 || $oldSlug === '' || $newSlug === '' || $oldSlug === $newSlug) {
            return;
        }
        if ($this->db->findOne('marketplace_product_redirects', ['product_id' => $productId, 'old_slug' => $oldSlug])) {
            return;
        }
        $this->db->insert('marketplace_product_redirects', [
            'product_id' => $productId,
            'old_slug' => $oldSlug,
            'new_slug' => $newSlug,
            'created_at' => date('Y-m-d H:i:s'),
        ]);
    }

    private function syncCoverImage(int $productId, array $product): void
    {
        $image = trim((string)($product['image'] ?? $product['cover_image'] ?? ''));
        if ($productId <= 0 || $image === '') {
            return;
        }
        if ($this->db->findOne('marketplace_product_images', ['product_id' => $productId, 'image_path' => $image])) {
            return;
        }
        $this->db->insert('marketplace_product_images', [
            'product_id' => $productId,
            'image_path' => $image,
            'title' => (string)($product['title'] ?? ''),
            'description' => '',
            'is_cover' => 1,
            'sort_order' => 0,
            'created_at' => date('Y-m-d H:i:s'),
        ]);
    }

    private function issueLicenseForOrder(int $productId, int $orderId, int $userId): void
    {
        if ($productId <= 0 || $orderId <= 0 || $userId <= 0) {
            return;
        }
        if ($this->db->findOne('marketplace_product_licenses', ['product_id' => $productId, 'order_id' => $orderId, 'user_id' => $userId])) {
            return;
        }
        $available = $this->db->findOne('marketplace_product_licenses', ['product_id' => $productId, 'status' => 'available']);
        if ($available) {
            $this->db->update('marketplace_product_licenses', [
                'order_id' => $orderId,
                'user_id' => $userId,
                'status' => 'issued',
                'issued_at' => date('Y-m-d H:i:s'),
            ], ['id' => (int)$available['id']]);
            return;
        }
        $this->db->insert('marketplace_product_licenses', [
            'product_id' => $productId,
            'order_id' => $orderId,
            'user_id' => $userId,
            'license_key' => $this->generateLicenseKey($productId, $orderId),
            'status' => 'issued',
            'created_at' => date('Y-m-d H:i:s'),
            'issued_at' => date('Y-m-d H:i:s'),
        ]);
    }

    private function logOrderEvent(int $orderId, int $productId, int $userId, string $eventKey, string $message = '', array $payload = []): void
    {
        $this->db->insert('marketplace_order_events', [
            'order_id' => max(0, $orderId),
            'product_id' => max(0, $productId),
            'user_id' => max(0, $userId),
            'event_key' => $eventKey,
            'message' => $message,
            'payload' => !empty($payload) ? json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null,
            'created_at' => date('Y-m-d H:i:s'),
        ]);
    }

    private function generateLicenseKey(int $productId, int $orderId): string
    {
        return 'MP-' . str_pad((string)$productId, 4, '0', STR_PAD_LEFT) . '-' . str_pad((string)$orderId, 6, '0', STR_PAD_LEFT) . '-' . strtoupper(bin2hex(random_bytes(5)));
    }

    private function generateOrderCode(): string
    {
        return 'MP-' . date('ymd') . '-' . strtoupper(bin2hex(random_bytes(4)));
    }

    private function slugify(string $value): string
    {
        return function_exists('slugify') ? slugify($value) : trim((string)preg_replace('/[^a-z0-9]+/i', '-', strtolower($value)), '-');
    }
}
