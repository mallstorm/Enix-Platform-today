<?php
/**
 * Enix Platform - Footer Controller
 * Управление секциями футера сайта
 */

class FooterController
{
    private $db;
    private array $config;
    private array $fullConfig = [];
    private string $rootDir;

    public function __construct($configOrDb, $unusedConfig = null)
    {
        $this->rootDir = dirname(__DIR__, 2);
        // Support both patterns:
        // 1. Receive config array - will use PDO for database access
        // 2. Receive db object - will use it directly
        
        if (is_array($configOrDb)) {
            // Received config array
            $this->fullConfig = $configOrDb;
            $this->config = (array)($configOrDb['database'] ?? $configOrDb);
            $this->db = new FooterDbWrapper($this->config);
        } else {
            // Received db instance. The generic admin dispatcher passes only the
            // database to legacy controllers, therefore resolve the public
            // template configuration from the current request scope as well.
            $this->db = $configOrDb;
            $resolvedConfig = is_array($unusedConfig) ? $unusedConfig : [];
            if (empty($resolvedConfig)) {
                global $config;
                if (isset($config) && is_array($config)) {
                    $resolvedConfig = $config;
                }
            }
            if (empty($resolvedConfig)) {
                $configFile = $this->rootDir . '/data/config.php';
                if (is_file($configFile)) {
                    try {
                        $loadedConfig = require $configFile;
                        if (is_array($loadedConfig)) {
                            $resolvedConfig = $loadedConfig;
                        }
                    } catch (Throwable $e) {
                        $resolvedConfig = [];
                    }
                }
            }
            $this->fullConfig = $resolvedConfig;
            $this->config = (array)($this->fullConfig['database'] ?? $this->fullConfig);
        }
        
        $this->createTableIfNotExists();
        $this->ensureDefaultSections();
    }

    public function index($id = null): array
    {
        $this->createTableIfNotExists();
        $this->ensureStyleColumns();

        $message = '';
        $error = '';
        $activeTemplate = preg_replace('/[^a-z0-9_-]/i', '', (string)($this->fullConfig['template'] ?? $this->fullConfig['theme'] ?? 'default')) ?: 'default';
        $shell = [];
        $engine = class_exists('\\Enix\\Modules\\LayoutCompositionEngine')
            ? new \Enix\Modules\LayoutCompositionEngine($this->rootDir)
            : null;

        if ($engine) {
            $state = $engine->state($activeTemplate, 'home');
            $shell = (array)($state['shell'] ?? []);
        }

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && (string)($_POST['footer_layout_action'] ?? '') === 'save_geometry') {
            $raw = json_decode((string)($_POST['footer_shell_json'] ?? ''), true);
            if (!$engine || !is_array($raw)) {
                $error = 'Не удалось прочитать параметры геометрии футера.';
            } else {
                $state = $engine->state($activeTemplate, 'home');
                $fullShell = (array)($state['shell'] ?? []);
                $fullShell['footer'] = (array)($raw['footer'] ?? $raw);
                $result = $engine->saveShell($activeTemplate, $fullShell);
                if (!empty($result['success'])) {
                    $message = 'Геометрия футера сохранена. Содержимое секций не изменено.';
                    $shell = $engine->state($activeTemplate, 'home')['shell'] ?? $fullShell;
                    $this->clearTemplateCache();
                } else {
                    $error = (string)($result['error'] ?? 'Не удалось сохранить геометрию футера.');
                }
            }
        }

        $postedAction = (string)($_POST['footer_layout_action'] ?? '');
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && $postedAction === 'save_brand') {
            $result = $this->saveBrandSettings($_POST);
            $message = !empty($result['success']) ? 'Фирменный блок, соцсети, copyright и видимость элементов сохранены.' : '';
            $error = empty($result['success']) ? (string)($result['error'] ?? 'Не удалось сохранить настройки футера.') : '';
        } elseif (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && $postedAction === 'seed_mockup_columns') {
            $created = $this->seedMockupColumns();
            $message = $created > 0
                ? 'Создано колонок по макету: ' . $created . '. Проверьте ссылки на статические страницы (page/…) и отредактируйте пункты под свой сайт.'
                : 'Колонки макета уже есть в библиотеке секций — ничего не добавлено.';
        }

        $sections = $this->db->findAll('footer_sections', [], ['order' => 'position ASC']);

        return [
            'sections' => $sections,
            'footerBrand' => \Enix\Modules\FooterBrandSettings::fromConfig($this->loadSiteConfig()),
            'footerBrandNetworks' => \Enix\Modules\FooterBrandSettings::networks(),
            'footerActiveSectionCount' => count(array_filter((array)$sections, static fn($row): bool => !empty($row['is_active']))),
            'actions' => [],
            'activeTemplate' => $activeTemplate,
            'footerShell' => (array)($shell['footer'] ?? []),
            'message' => $message,
            'error' => $error,
        ];
    }

    public function create($id = null): array
    {
        $this->ensureStyleColumns();
        
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            return $this->save();
        }

        return [
            'section' => [
                'id' => null,
                'title' => '',
                'key' => '',
                'position' => $this->getNextPosition(),
                'content_type' => 'links',
                'config' => '[]',
                'is_active' => 1,
                // Стили
                'font_size' => '14px',
                'padding_vertical' => '8px',
                'padding_horizontal' => '0px',
                'line_height' => '1.6',
                'text_color' => '#333333',
                'link_color' => '#0066cc',
            ],
            'contentTypes' => $this->getContentTypes(),
            'stylePresets' => $this->getStylePresets()
        ];
    }

    public function edit($id = null): array
    {
        $this->ensureStyleColumns();
        
        $id = (int)($id ?? ($_GET['id'] ?? 0));
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            return $this->save($id);
        }

        $section = $this->db->selectOne('footer_sections', 'id', $id);
        if (!$section) {
            return ['error' => 'Секция не найдена'];
        }

        // Добавляем значения стилей по умолчанию если отсутствуют (для обратной совместимости)
        if (empty($section['font_size'])) {
            $section['font_size'] = '14px';
        }
        if (empty($section['padding_vertical'])) {
            $section['padding_vertical'] = '8px';
        }
        if (empty($section['padding_horizontal'])) {
            $section['padding_horizontal'] = '0px';
        }
        if (empty($section['line_height'])) {
            $section['line_height'] = '1.6';
        }
        if (empty($section['text_color'])) {
            $section['text_color'] = '#333333';
        }
        if (empty($section['link_color'])) {
            $section['link_color'] = '#0066cc';
        }

        return [
            'section' => $section,
            'contentTypes' => $this->getContentTypes(),
            'stylePresets' => $this->getStylePresets()
        ];
    }

    public function delete($id = null): void
    {
        $id = (int)($id ?? ($_GET['id'] ?? 0));
        if ($id > 0) {
            // Delete the section
            $this->deleteFooterSectionById($id);
            $this->clearTemplateCache();
        }

        header('Location: ?page=footer&deleted=1');
        exit;
    }

    public function reset_defaults($id = null): void
    {
        // Полное опустошение таблицы footer_sections.
        // Позволяет администратору вернуть чистый футер и начать с нуля.
        try {
            $this->resetFooterSectionsTable();
            // Таблица теперь полностью пуста (без стартовых секций).
            // Админ должен создать первую секцию вручную через Footer Builder.
            $this->clearTemplateCache();
        } catch (Throwable $e) {
            // If reset fails, return to the builder; the regular index page will still be usable.
        }

        header('Location: ?page=footer&reset=1');
        exit;
    }

    private function resetFooterSectionsTable(): void
    {
        // Preferred path for the built-in PDO wrapper used by this controller.
        if (method_exists($this->db, 'resetTable')) {
            $this->db->resetTable('footer_sections');
            return;
        }

        // Preferred path for AdminDb/MySQLDatabase: {footer_sections} is expanded
        // to the real prefixed table name by the database layer.
        if (method_exists($this->db, 'query')) {
            try {
                $this->db->query('DELETE FROM {footer_sections}');
                $this->db->query('ALTER TABLE {footer_sections} AUTO_INCREMENT = 1');
                return;
            } catch (Throwable $e) {
                // Non-MySQL adapters may not support raw SQL placeholders/ALTER.
                // Fall back to row-by-row deletion below.
            }
        }

        // Universal fallback: delete rows one by one. This keeps the reset usable
        // even on adapters where AUTO_INCREMENT reset is not available.
        $sections = $this->db->select('footer_sections', [], 'id ASC');
        foreach ($sections as $section) {
            $sectionId = (int)($section['id'] ?? 0);
            if ($sectionId > 0) {
                $this->deleteFooterSectionById($sectionId);
            }
        }
    }

    private function deleteFooterSectionById(int $id): void
    {
        if ($id <= 0) {
            return;
        }

        // FooterDbWrapper::delete($table, $id)
        if ($this->db instanceof FooterDbWrapper) {
            $this->db->delete('footer_sections', $id);
            return;
        }

        // AdminDb::delete($table, $column, $value)
        try {
            $this->db->delete('footer_sections', 'id', $id);
        } catch (Throwable $e) {
            // Legacy/fallback signature.
            $this->db->delete('footer_sections', $id);
        }
    }


    private function save(?int $id = null): array
    {
        // Ensure style columns exist before saving
        $this->ensureStyleColumns();
        
        $postedPosition = $_POST['position'] ?? null;
        $data = [
            'title' => trim((string)($_POST['title'] ?? '')),
            'key' => trim((string)($_POST['key'] ?? '')),
            'position' => ($id === null && ($postedPosition === null || $postedPosition === '')) ? $this->getNextPosition() : (int)$postedPosition,
            'content_type' => trim((string)($_POST['content_type'] ?? 'links')),
            'config' => trim((string)($_POST['config'] ?? '[]')),
            'is_active' => !empty($_POST['is_active']) ? 1 : 0,
            // Параметры стилизации
            'font_size' => $this->sanitizeCSSValue($_POST['font_size'] ?? '14px', 'font-size'),
            'padding_vertical' => $this->sanitizeCSSValue($_POST['padding_vertical'] ?? '8px', 'size'),
            'padding_horizontal' => $this->sanitizeCSSValue($_POST['padding_horizontal'] ?? '0px', 'size'),
            'line_height' => $this->sanitizeCSSValue($_POST['line_height'] ?? '1.6', 'line-height'),
            'text_color' => $this->sanitizeColor($_POST['text_color'] ?? '#333333'),
            'link_color' => $this->sanitizeColor($_POST['link_color'] ?? '#0066cc'),
        ];

        if ($data['title'] === '') {
            return [
                'section' => array_merge(['id' => $id], $data),
                'contentTypes' => $this->getContentTypes(),
                'stylePresets' => $this->getStylePresets(),
                'error' => 'Укажите название секции'
            ];
        }

        if ($data['key'] === '') {
            $data['key'] = $this->slugify($data['title']);
        }

        // Валидация типа контента
        $validTypes = array_keys($this->getContentTypes());
        if (!in_array($data['content_type'], $validTypes, true)) {
            return [
                'section' => array_merge(['id' => $id], $data),
                'contentTypes' => $this->getContentTypes(),
                'stylePresets' => $this->getStylePresets(),
                'error' => 'Выберите корректный тип контента (Ссылки, Текст или HTML)'
            ];
        }

        // Validate JSON config
        $configDecoded = json_decode($data['config'], true);
        if ($configDecoded === null && $data['config'] !== '[]') {
            return [
                'section' => array_merge(['id' => $id], $data),
                'contentTypes' => $this->getContentTypes(),
                'stylePresets' => $this->getStylePresets(),
                'error' => 'Некорректный JSON в конфигурации'
            ];
        }

        // Валидация пустого контента
        if ($data['content_type'] === 'text') {
            $textContent = '';
            if (is_array($configDecoded) && !empty($configDecoded[0]) && isset($configDecoded[0]['text'])) {
                $textContent = trim((string)$configDecoded[0]['text']);
            }
            if ($textContent === '') {
                return [
                    'section' => array_merge(['id' => $id], $data),
                    'contentTypes' => $this->getContentTypes(),
                    'stylePresets' => $this->getStylePresets(),
                    'error' => 'Введите текст для секции (например, номер телефона, адрес, описание)'
                ];
            }
        } elseif ($data['content_type'] === 'links') {
            $links = [];
            if (is_array($configDecoded)) {
                $links = array_filter($configDecoded, function($item) {
                    return !empty($item['title']) || !empty($item['url']);
                });
            }
            if (empty($links)) {
                return [
                    'section' => array_merge(['id' => $id], $data),
                    'contentTypes' => $this->getContentTypes(),
                    'stylePresets' => $this->getStylePresets(),
                    'error' => 'Добавьте хотя бы одну ссылку'
                ];
            }
        } elseif ($data['content_type'] === 'custom') {
            $htmlContent = '';
            if (is_array($configDecoded) && !empty($configDecoded[0]) && isset($configDecoded[0]['html'])) {
                $htmlContent = trim((string)$configDecoded[0]['html']);
            }
            if ($htmlContent === '') {
                return [
                    'section' => array_merge(['id' => $id], $data),
                    'contentTypes' => $this->getContentTypes(),
                    'stylePresets' => $this->getStylePresets(),
                    'error' => 'Введите HTML код для секции'
                ];
            }
        }

        // Validate unique key (excluding current)
        $existing = $this->db->selectOne('footer_sections', 'key', $data['key']);
        if ($existing && (!$id || (int)$existing['id'] !== $id)) {
            return [
                'section' => array_merge(['id' => $id], $data),
                'contentTypes' => $this->getContentTypes(),
                'stylePresets' => $this->getStylePresets(),
                'error' => 'Ключ секции должен быть уникальным'
            ];
        }

        if ($id) {
            $this->db->update('footer_sections', $data, 'id', $id);
        } else {
            $this->db->insert('footer_sections', $data);
        }

        $this->clearTemplateCache();

        // Успешное сохранение - редирект обратно на список
        header('Location: ?page=footer&saved=1');
        exit;
    }

    /** Current site config (fresh from disk when possible, so a save never drops other keys). */
    private function loadSiteConfig(): array
    {
        try {
            if (class_exists('\\Enix\\Core\\ConfigVault')) {
                $loaded = \Enix\Core\ConfigVault::load($this->rootDir . '/data');
                if (is_array($loaded) && !empty($loaded)) {
                    return $loaded;
                }
            }
        } catch (Throwable $e) {
            // Fall back to the config passed by the admin dispatcher.
        }
        return $this->fullConfig;
    }

    /**
     * Saves the brand block, social links, copyright and visibility switches
     * into config['footer_brand'] (existing keys of the site config are kept).
     *
     * @param array<string,mixed> $post
     * @return array{success:bool,error?:string}
     */
    private function saveBrandSettings(array $post): array
    {
        $socials = [];
        $networks = (array)($post['social_network'] ?? []);
        $urls = (array)($post['social_url'] ?? []);
        $labels = (array)($post['social_label'] ?? []);
        foreach ($urls as $index => $url) {
            $socials[] = [
                'network' => (string)($networks[$index] ?? 'link'),
                'url' => (string)$url,
                'label' => (string)($labels[$index] ?? ''),
            ];
        }
        $raw = [
            'show_logo' => !empty($post['show_logo']),
            'logo_path' => (string)($post['logo_path'] ?? ''),
            'show_title' => !empty($post['show_title']),
            'title_primary' => (string)($post['title_primary'] ?? ''),
            'title_secondary' => (string)($post['title_secondary'] ?? ''),
            'show_socials' => !empty($post['show_socials']),
            'socials' => $socials,
            'show_copyright' => !empty($post['show_copyright']),
            'copyright_owner' => (string)($post['copyright_owner'] ?? ''),
            'show_powered' => !empty($post['show_powered']),
            'powered_label' => (string)($post['powered_label'] ?? ''),
            'powered_url' => (string)($post['powered_url'] ?? ''),
            'show_metrics' => !empty($post['show_metrics']),
        ];
        $settings = \Enix\Modules\FooterBrandSettings::normalize($raw);
        if ($settings['logo_path'] === \Enix\Modules\FooterBrandSettings::DEFAULT_LOGO) {
            $settings['logo_path'] = '';
        }
        try {
            $config = $this->loadSiteConfig();
            $config['footer_brand'] = $settings;
            \Enix\Core\ConfigVault::save($config, $this->rootDir . '/data');
            $this->fullConfig = $config;
            $this->clearTemplateCache();
            return ['success' => true];
        } catch (Throwable $e) {
            return ['success' => false, 'error' => 'Ошибка сохранения: ' . $e->getMessage()];
        }
    }

    /** Creates the four navigation columns of the approved mock-up in the section library. */
    private function seedMockupColumns(): int
    {
        $created = 0;
        $position = $this->getNextPosition();
        foreach (\Enix\Modules\FooterBrandSettings::mockupColumns() as $column) {
            if ($this->db->selectOne('footer_sections', 'key', $column['key'])) {
                continue;
            }
            $this->db->insert('footer_sections', [
                'title' => $column['title'],
                'key' => $column['key'],
                'position' => $position++,
                'content_type' => 'links',
                'config' => json_encode($column['items'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'is_active' => 1,
                'font_size' => '14px',
                'padding_vertical' => '8px',
                'padding_horizontal' => '0px',
                'line_height' => '1.6',
                'text_color' => '#333333',
                'link_color' => '#0066cc',
            ]);
            $created++;
        }
        if ($created > 0) {
            $this->clearTemplateCache();
        }
        return $created;
    }

    private function getContentTypes(): array
    {
        return [
            'links' => 'Ссылки',
            'text' => 'Текст',
            'custom' => 'Пользовательский HTML'
        ];
    }

    private function getNextPosition(): int
    {
        try {
            $sections = [];
            if (method_exists($this->db, 'findAll')) {
                $sections = $this->db->findAll('footer_sections', [], ['order' => 'position DESC, id DESC', 'limit' => 1]);
            } elseif (method_exists($this->db, 'select')) {
                $sections = $this->db->select('footer_sections', [], 'position DESC, id DESC');
            }

            if (!empty($sections)) {
                $first = (array)$sections[0];
                return ((int)($first['position'] ?? 0)) + 1;
            }
        } catch (Throwable $e) {
            // Keep the form usable even before the table is created.
        }

        return 0;
    }

    private function createTableIfNotExists(): void
    {
        try {
            if (method_exists($this->db, 'query')) {
                $this->db->query("CREATE TABLE IF NOT EXISTS {footer_sections} (
                    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                    `title` VARCHAR(255) NOT NULL,
                    `key` VARCHAR(100) NOT NULL UNIQUE,
                    `position` INT DEFAULT 0,
                    `content_type` ENUM('links','text','custom') NOT NULL DEFAULT 'links',
                    `config` LONGTEXT COMMENT 'JSON configuration for links or custom content',
                    `is_active` TINYINT(1) DEFAULT 1,
                    `font_size` VARCHAR(10) DEFAULT '14px',
                    `padding_vertical` VARCHAR(10) DEFAULT '8px',
                    `padding_horizontal` VARCHAR(10) DEFAULT '0px',
                    `line_height` VARCHAR(5) DEFAULT '1.6',
                    `text_color` VARCHAR(20) DEFAULT '#333333',
                    `link_color` VARCHAR(20) DEFAULT '#0066cc',
                    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                    INDEX `idx_position` (`position`),
                    INDEX `idx_active` (`is_active`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
                return;
            }
        } catch (Throwable $e) {
            // Fall back to the legacy direct-PDO creator below.
        }

        try {
            $this->db->selectOne('footer_sections', 'id', 1);
        } catch (Throwable $e) {
            $this->createTableViaPDO();
        }
    }

    private function createTableViaPDO(): void
    {
        try {
            $host = $this->config['host'] ?? $this->config['db_host'] ?? 'localhost';
            $dbname = $this->config['database'] ?? $this->config['db_name'] ?? 'enix';
            $user = $this->config['username'] ?? $this->config['db_user'] ?? 'root';
            $pass = $this->config['password'] ?? $this->config['db_pass'] ?? '';
            $prefix = $this->config['prefix'] ?? $this->config['db_prefix'] ?? 'enix_';

            $pdo = new PDO(
                "mysql:host=$host;dbname=$dbname;charset=utf8mb4",
                $user,
                $pass,
                [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
            );

            // Check if table already exists before creating
            $stmt = $pdo->prepare("SHOW TABLES LIKE ?");
            $stmt->execute(["{$prefix}footer_sections"]);
            
            if ($stmt->rowCount() === 0) {
                // Table doesn't exist, create it
                $sql = "CREATE TABLE `{$prefix}footer_sections` (
                    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                    `title` VARCHAR(255) NOT NULL,
                    `key` VARCHAR(100) NOT NULL UNIQUE,
                    `position` INT DEFAULT 0,
                    `content_type` ENUM('links','text','custom') NOT NULL DEFAULT 'links',
                    `config` LONGTEXT COMMENT 'JSON configuration for links or custom content',
                    `is_active` TINYINT(1) DEFAULT 1,
                    `font_size` VARCHAR(10) DEFAULT '14px',
                    `padding_vertical` VARCHAR(10) DEFAULT '8px',
                    `padding_horizontal` VARCHAR(10) DEFAULT '0px',
                    `line_height` VARCHAR(5) DEFAULT '1.6',
                    `text_color` VARCHAR(20) DEFAULT '#333333',
                    `link_color` VARCHAR(20) DEFAULT '#0066cc',
                    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                    INDEX `idx_position` (`position`),
                    INDEX `idx_active` (`is_active`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
                
                $pdo->exec($sql);
            } else {
                // Table exists, add missing style columns
                $stmt = $pdo->prepare("SHOW COLUMNS FROM `{$prefix}footer_sections` LIKE ?");
                
                $columnsToAdd = [
                    'font_size' => "VARCHAR(10) DEFAULT '14px'",
                    'padding_vertical' => "VARCHAR(10) DEFAULT '8px'",
                    'padding_horizontal' => "VARCHAR(10) DEFAULT '0px'",
                    'line_height' => "VARCHAR(5) DEFAULT '1.6'",
                    'text_color' => "VARCHAR(20) DEFAULT '#333333'",
                    'link_color' => "VARCHAR(20) DEFAULT '#0066cc'",
                ];
                
                foreach ($columnsToAdd as $columnName => $columnDef) {
                    $stmt->execute([$columnName]);
                    if ($stmt->rowCount() === 0) {
                        // Column doesn't exist, add it
                        $pdo->exec("ALTER TABLE `{$prefix}footer_sections` ADD COLUMN `{$columnName}` {$columnDef}");
                    }
                }
            }
            
            $pdo = null;
        } catch (Exception $e) {
            // Silently fail - table might already exist or PDO not available
            // The AdminDb will throw a proper error if table is needed
        }
    }

    private function ensureDefaultSections(): void
    {
        // Таблица инициализируется пустой (без стартовых секций).
        // При чистой установке админ должен создать первую секцию через Footer Builder.
        // Это обеспечивает чистый пустой footer при запуске системы.
        try {
            // Just ensure table exists, don't populate with defaults
            // This is called in constructor after createTableIfNotExists()
        } catch (Exception $e) {
            // Table might not exist yet, skip
        }
    }

    private function getDefaultSections(): array
    {
        // Возвращает пустой массив - таблица инициализируется без данных.
        // Админ добавляет секции вручную через Footer Builder интерфейс.
        return [];
    }

    /**
     * Ensure all style columns exist in footer_sections table
     */
    private function ensureStyleColumns(): void
    {
        $columns = [
            'font_size' => "VARCHAR(10) DEFAULT '14px'",
            'padding_vertical' => "VARCHAR(10) DEFAULT '8px'",
            'padding_horizontal' => "VARCHAR(10) DEFAULT '0px'",
            'line_height' => "VARCHAR(5) DEFAULT '1.6'",
            'text_color' => "VARCHAR(20) DEFAULT '#333333'",
            'link_color' => "VARCHAR(20) DEFAULT '#0066cc'",
        ];

        try {
            if (method_exists($this->db, 'query')) {
                foreach ($columns as $columnName => $columnDef) {
                    $exists = $this->columnExists('footer_sections', $columnName);
                    if ($exists === true || $exists === null) {
                        // Unknown metadata is not a reason to emit a repeated DDL
                        // statement into the operational SQLite replay queue.
                        continue;
                    }
                    $this->db->query("ALTER TABLE {footer_sections} ADD COLUMN `{$columnName}` {$columnDef}");
                }
                return;
            }

            $this->addColumnsViaPDO($columns);
        } catch (Throwable $e) {
            // Existing installations already include these columns. A schema
            // migration problem must not make Footer Generator unavailable.
        }
    }

    /**
     * @return bool|null true/false when metadata is available, null otherwise
     */
    private function columnExists(string $table, string $column): ?bool
    {
        if (!method_exists($this->db, 'query')) {
            return null;
        }
        try {
            $result = $this->db->query("SHOW COLUMNS FROM {" . $table . "} LIKE ?", [$column]);
            if (is_object($result) && method_exists($result, 'fetch')) {
                $row = $result->fetch();
                return is_array($row) && !empty($row);
            }
            if (is_object($result) && isset($result->num_rows)) {
                return (int)$result->num_rows > 0;
            }
            if (is_array($result)) {
                return !empty($result);
            }
        } catch (Throwable $e) {
            return null;
        }
        return null;
    }

    /**
     * Add missing columns via PDO
     */
    private function addColumnsViaPDO(array $columns): void
    {
        try {
            $host = $this->config['host'] ?? $this->config['db_host'] ?? 'localhost';
            $dbname = $this->config['database'] ?? $this->config['db_name'] ?? 'enix';
            $user = $this->config['username'] ?? $this->config['db_user'] ?? 'root';
            $pass = $this->config['password'] ?? $this->config['db_pass'] ?? '';
            $prefix = $this->config['prefix'] ?? $this->config['db_prefix'] ?? 'enix_';

            $pdo = new PDO(
                "mysql:host=$host;dbname=$dbname;charset=utf8mb4",
                $user,
                $pass,
                [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
            );

            $check = $pdo->prepare("SHOW COLUMNS FROM `{$prefix}footer_sections` LIKE ?");
            foreach ($columns as $columnName => $columnDef) {
                try {
                    $check->execute([$columnName]);
                    if ($check->fetch(PDO::FETCH_ASSOC)) {
                        continue;
                    }
                    $pdo->exec("ALTER TABLE `{$prefix}footer_sections` ADD COLUMN `{$columnName}` {$columnDef}");
                } catch (Exception $e) {
                    // Keep the generator usable on restricted shared hosting.
                }
            }

            $pdo = null;
        } catch (Exception $e) {
            // Silently fail
        }
    }

    private function clearTemplateCache(): void
    {
        $cacheDir = dirname(__DIR__, 2) . '/cache/templates';
        if (!is_dir($cacheDir)) {
            return;
        }

        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($cacheDir, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );

        foreach ($iterator as $item) {
            if ($item->isFile()) {
                $ext = strtolower(pathinfo($item->getFilename(), PATHINFO_EXTENSION));
                if (in_array($ext, ['html', 'php', 'cache'], true)) {
                    @unlink($item->getPathname());
                }
            }
        }
    }

    private function slugify(string $text): string
    {
        $text = mb_strtolower($text);
        $text = preg_replace('/[^\w\s-]/', '', $text);
        $text = preg_replace('/[\s_]+/', '-', $text);
        return trim($text, '-');
    }

    /**
     * Пресеты стилей для быстрой настройки
     */
    private function getStylePresets(): array
    {
        return [
            'compact' => [
                'name' => 'Компактный вид',
                'font_size' => '12px',
                'padding_vertical' => '4px',
                'padding_horizontal' => '0px',
                'line_height' => '1.4',
            ],
            'normal' => [
                'name' => 'Стандартный вид',
                'font_size' => '14px',
                'padding_vertical' => '8px',
                'padding_horizontal' => '0px',
                'line_height' => '1.6',
            ],
            'comfortable' => [
                'name' => 'Удобный вид',
                'font_size' => '16px',
                'padding_vertical' => '12px',
                'padding_horizontal' => '0px',
                'line_height' => '1.8',
            ],
            'spacious' => [
                'name' => 'Свободный вид',
                'font_size' => '18px',
                'padding_vertical' => '16px',
                'padding_horizontal' => '0px',
                'line_height' => '2.0',
            ]
        ];
    }

    /**
     * Валидация и санитизация CSS значений размеров
     */
    private function sanitizeCSSValue(string $value, string $type = 'size'): string
    {
        $value = trim($value);
        
        if ($type === 'font-size') {
            // Допустимые значения: 10px-32px, также поддерживаются relative values
            if (preg_match('/^(1[0-2]|2[0-9]|3[0-2]|0?\d)px$/', $value)) {
                return $value;
            }
            return '14px'; // значение по умолчанию
        }
        
        if ($type === 'size') {
            // Для padding/margin: 0-32px
            if (preg_match('/^([0-2]?\d|3[0-2])px$/', $value)) {
                return $value;
            }
            return '0px'; // значение по умолчанию
        }
        
        if ($type === 'line-height') {
            // Для line-height: 1.0-2.5
            if (preg_match('/^([12](\.\d)?|2\.[0-4])$/', $value)) {
                return $value;
            }
            return '1.6'; // значение по умолчанию
        }
        
        return $value;
    }

    /**
     * Валидация цветовых значений (hex, rgb, названия)
     */
    private function sanitizeColor(string $color): string
    {
        $color = trim($color);
        
        // HEX цвет
        if (preg_match('/^#([0-9a-fA-F]{3}){1,2}$/', $color)) {
            return $color;
        }
        
        // RGB/RGBA цвет
        if (preg_match('/^rgba?\s*\(\s*\d{1,3}\s*,\s*\d{1,3}\s*,\s*\d{1,3}(\s*,\s*[\d\.]+)?\s*\)$/', $color)) {
            return $color;
        }
        
        // CSS цвет по имени - базовый список
        $namedColors = [
            'black', 'white', 'red', 'green', 'blue', 'yellow', 'cyan', 'magenta',
            'silver', 'gray', 'grey', 'maroon', 'olive', 'lime', 'aqua', 'teal',
            'navy', 'purple', 'orange', 'brown'
        ];
        
        if (in_array(strtolower($color), $namedColors, true)) {
            return strtolower($color);
        }
        
        // Значение по умолчанию
        return '#333333';
    }
}

/**
 * Simple database wrapper for FooterController
 * Provides basic methods when using PDO directly
 */
class FooterDbWrapper
{
    private $pdo;
    private string $prefix;

    public function __construct(array $config)
    {
        $this->prefix = $config['prefix'] ?? $config['db_prefix'] ?? 'enix_';
        
        try {
            $this->pdo = new PDO(
                sprintf(
                    'mysql:host=%s;dbname=%s;charset=utf8mb4',
                    $config['host'] ?? $config['db_host'] ?? 'localhost',
                    $config['database'] ?? $config['db_name'] ?? 'dvdgf'
                ),
                $config['username'] ?? $config['db_user'] ?? 'root',
                $config['password'] ?? $config['db_pass'] ?? '',
                [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
            );
        } catch (Exception $e) {
            throw new Exception("Database connection failed: " . $e->getMessage());
        }
    }

    public function findAll($table, $conditions = [], $options = [])
    {
        $table = $this->prefix . $table;
        $where = '';
        $params = [];

        if (!empty($conditions)) {
            $wheres = [];
            foreach ($conditions as $key => $value) {
                $wheres[] = "`$key` = ?";
                $params[] = $value;
            }
            $where = ' WHERE ' . implode(' AND ', $wheres);
        }

        $order = '';
        if (!empty($options['order'])) {
            $order = ' ORDER BY ' . $options['order'];
        }

        $limit = '';
        if (!empty($options['limit'])) {
            $limit = ' LIMIT ' . (int)$options['limit'];
        }

        $sql = "SELECT * FROM `$table`$where$order$limit";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function findOne($table, $key, $value)
    {
        $table = $this->prefix . $table;
        $sql = "SELECT * FROM `$table` WHERE `id` = ? LIMIT 1";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([$value]);

        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    public function insert($table, array $data)
    {
        $table = $this->prefix . $table;
        $fields = array_keys($data);
        $placeholders = array_fill(0, count($data), '?');

        $sql = "INSERT INTO `$table` (`" . implode('`, `', $fields) . "`) VALUES (" . implode(', ', $placeholders) . ")";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(array_values($data));

        return $this->pdo->lastInsertId();
    }

    public function update($table, array $data, $column = 'id', $value = null)
    {
        $table = $this->prefix . $table;
        $sets = [];
        foreach ($data as $key => $val) {
            $sets[] = "`$key` = ?";
        }

        $whereColumn = is_array($column) ? (string)array_key_first($column) : (string)$column;
        $whereValue = is_array($column) ? $column[$whereColumn] : $value;

        $sql = "UPDATE `$table` SET " . implode(', ', $sets) . " WHERE `$whereColumn` = ?";
        $values = array_values($data);
        $values[] = $whereValue;

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($values);

        return $stmt->rowCount();
    }

    public function delete($table, $id)
    {
        $table = $this->prefix . $table;
        $sql = "DELETE FROM `$table` WHERE `id` = ? LIMIT 1";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([$id]);

        return $stmt->rowCount();
    }

    public function resetTable($table)
    {
        $table = $this->prefix . $table;
        $this->pdo->exec("DELETE FROM `$table`");
        $this->pdo->exec("ALTER TABLE `$table` AUTO_INCREMENT = 1");
    }

    public function select($table, $conditions = [], $order = '')
    {
        return $this->findAll($table, $conditions, $order ? ['order' => $order] : []);
    }

    public function selectOne($table, $key, $value)
    {
        $table = $this->prefix . $table;
        $sql = "SELECT * FROM `$table` WHERE `$key` = ? LIMIT 1";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([$value]);

        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    public function query($sql)
    {
        return $this->pdo->query($sql);
    }

    public function exec($sql)
    {
        return $this->pdo->exec($sql);
    }
}
