<?php
/**
 * Enix Platform - Import Controller
 */

class ImportController {
    private $config;
    private $db;
    private $prefix;
    private ?string $runtimeDbType = null;
    private $coreDb;
    
    public function __construct($config) {
        $this->config = $config;
        $this->prefix = $config['database']['prefix'];
        $this->coreDb = \Enix\Database\ActiveDatabaseRegistry::has() ? \Enix\Database\ActiveDatabaseRegistry::get() : \Enix\Database\DatabaseFactory::create($config['database'] ?? []);
        $this->initDatabase();
    }
    
    private function initDatabase() {
        if ($this->getDbType((array)$this->config['database']) === 'mysql') {
            $this->db = new \Enix\Database\LegacyMysqliCompat($this->coreDb);
            $this->db->set_charset('utf8mb4');
        }
    }
    
    public function allowedActions(): array {
        return ['index', 'source', 'history', 'rollback', 'dle', 'wordpress', 'sql', 'csv', 'rss'];
    }

    public function index($id = null) {
        return [
            'importGroups' => \Enix\Import\ImportCatalog::grouped(),
            'historyUrl' => '?page=import&action=history',
        ];
    }

    public function source($id = null) {
        $sourceKey = trim((string)($id ?? ($_GET['id'] ?? '')));
        $adapter = \Enix\Import\ImportCatalog::get($sourceKey);
        if (!$adapter) {
            return ['error' => 'Неизвестный источник импорта.', 'adapter' => null, 'preview' => [], 'result' => []];
        }
        $error = '';
        $success = '';
        $preview = [];
        $result = [];
        $form = [
            'source_mode' => in_array((string)($_POST['source_mode'] ?? 'dump'), ['dump','database'], true) ? (string)($_POST['source_mode'] ?? 'dump') : 'dump',
            'db_host' => (string)($_POST['db_host'] ?? 'localhost'),
            'db_port' => (int)($_POST['db_port'] ?? 3306),
            'db_name' => (string)($_POST['db_name'] ?? ''),
            'db_user' => (string)($_POST['db_user'] ?? ''),
            'db_prefix' => (string)($_POST['db_prefix'] ?? $adapter->defaultPrefix()),
            'limit' => max(1, min(50000, (int)($_POST['limit'] ?? 5000))),
        ];
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            try {
                $options = [
                    'limit' => $form['limit'],
                    'categories' => isset($_POST['import_categories']),
                    'users' => isset($_POST['import_users']),
                    'tags' => isset($_POST['import_tags']),
                    'posts' => isset($_POST['import_posts']),
                    'pages' => isset($_POST['import_pages']),
                    'comments' => isset($_POST['import_comments']),
                    'products' => isset($_POST['import_products']),
                    'forum_sections' => isset($_POST['import_forum_sections']),
                    'forum_topics' => isset($_POST['import_forum_topics']),
                    'forum_posts' => isset($_POST['import_forum_posts']),
                    'redirects' => isset($_POST['import_redirects']),
                    'media_manifest' => isset($_POST['import_media_manifest']),
                ];
                if ($adapter->sourceKind() === 'sql_dump' && $form['source_mode'] === 'database') {
                    $source = [
                        'mode' => 'database', 'host' => $form['db_host'], 'port' => $form['db_port'], 'name' => $form['db_name'],
                        'user' => $form['db_user'], 'pass' => (string)($_POST['db_pass'] ?? ''), 'prefix' => $form['db_prefix'],
                    ];
                } else {
                    if (empty($_FILES['import_file']['tmp_name'])) {
                        throw new \RuntimeException($adapter->sourceKind() === 'sql_dump' ? 'Загрузите резервную копию базы данных: .sql, .sql.gz или .zip.' : 'Выберите файл источника.');
                    }
                    $tmp = (string)$_FILES['import_file']['tmp_name'];
                    $original = (string)($_FILES['import_file']['name'] ?? '');
                    $ext = strtolower((string)pathinfo($original, PATHINFO_EXTENSION));
                    if ($ext === '' || !in_array($ext, $adapter->acceptedExtensions(), true)) {
                        throw new \RuntimeException('Недопустимый формат файла. Разрешено: ' . implode(', ', $adapter->acceptedExtensions()));
                    }
                    $maxBytes = $adapter->sourceKind() === 'sql_dump' || in_array($ext, ['sql','gz','zip'], true) ? 256 * 1024 * 1024 : 100 * 1024 * 1024;
                    if ((int)($_FILES['import_file']['size'] ?? 0) > $maxBytes) {
                        throw new \RuntimeException('Загруженный файл слишком большой. Максимум: ' . (int)($maxBytes / 1024 / 1024) . ' МБ.');
                    }
                    $source = ['mode' => 'dump', 'file' => $tmp, 'original_name' => $original, 'prefix' => $form['db_prefix']];
                }
                $package = $adapter->extract($source, $options);
                foreach (['categories','users','tags','pages','posts','comments','products','forum_sections','forum_topics','forum_posts','redirects','media_manifest'] as $entityKey) {
                    if (empty($options[$entityKey])) {
                        $package[$entityKey] = [];
                    }
                }
                $writer = new \Enix\Import\ImportWriter($this->coreDb, ROOT_DIR);
                $preview = $writer->preview($package);
                if (isset($_POST['import_submit'])) {
                    $result = $writer->import($adapter->key(), $adapter->label(), $package, $options);
                    $success = 'Импорт завершён. Создан журнал запуска #' . (int)($result['run_id'] ?? 0) . '.';
                } else {
                    $success = 'Предпросмотр сформирован без записи в базу данных.';
                }
            } catch (\Throwable $e) {
                $error = 'Ошибка импорта: ' . $e->getMessage();
            }
        }
        return compact('adapter', 'error', 'success', 'preview', 'result', 'form');
    }

    public function history($id = null) {
        $state = new \Enix\Import\ImportStateService($this->coreDb);
        $rollbackResult = $_SESSION['import_rollback_result'] ?? null;
        unset($_SESSION['import_rollback_result']);
        return ['runs' => $state->listRuns(200), 'rollbackResult' => $rollbackResult];
    }

    public function rollback($id = null) {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            throw new \RuntimeException('Откат импорта разрешён только POST-запросом.');
        }
        $runId = max(0, (int)($id ?? ($_POST['run_id'] ?? 0)));
        if ($runId <= 0) {
            throw new \RuntimeException('Не указан запуск для отката.');
        }
        $state = new \Enix\Import\ImportStateService($this->coreDb);
        $_SESSION['import_rollback_result'] = $state->rollbackRun($runId);
        header('Location: ?page=import&action=history');
        exit;
    }

    private function redirectToAdapter(string $key): array {
        header('Location: ?page=import&action=source&id=' . rawurlencode($key));
        exit;
    }

    /**
     */
    public function dle($id = null) {
        return $this->redirectToAdapter('dle');
    }

    /**
     */
    public function sql($id = null) {
        return $this->redirectToAdapter('sql_backup_auto');
    }

    /**
     */
    public function csv($id = null) {
        $error = '';
        $success = '';
        $stats = [];
        $previewItems = [];

        $categories = $this->getCategoriesList();
        $defaultCategoryId = !empty($categories) ? (int)$categories[0]['id'] : 1;

        $form = [
            'category_id' => $defaultCategoryId,
            'status' => 'draft',
            'delimiter' => ';',
            'limit' => 100
        ];

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $form['category_id'] = (int)($_POST['category_id'] ?? $defaultCategoryId);
            $form['status'] = in_array(($_POST['status'] ?? 'draft'), ['draft', 'pending', 'published', 'archived'], true)
                ? (string)$_POST['status']
                : 'draft';
            $form['delimiter'] = in_array(($_POST['delimiter'] ?? ';'), [';', ',', "\t"], true) ? (string)$_POST['delimiter'] : ';';
            $form['limit'] = max(1, min(5000, (int)($_POST['limit'] ?? 100)));

            if (empty($_FILES['csv_file']['tmp_name'])) {
                $error = 'Выберите CSV-файл для импорта.';
            } else {
                try {
                    $previewItems = $this->parseCsvItems((string)$_FILES['csv_file']['tmp_name'], $form['delimiter'], $form['limit']);
                    if (empty($previewItems)) {
                        $error = 'В CSV не найдено подходящих записей для импорта.';
                    } elseif (isset($_POST['import_submit'])) {
                        $stats = $this->importRssItems($previewItems, $form['category_id'], $form['status']);
                        $success = 'CSV импорт завершен.';
                    }
                } catch (Exception $e) {
                    $error = 'Ошибка CSV импорта: ' . $e->getMessage();
                }
            }
        }

        return [
            'error' => $error,
            'success' => $success,
            'stats' => $stats,
            'previewItems' => $previewItems,
            'categories' => $categories,
            'form' => $form
        ];
    }

    /**
     */
    public function wordpress($id = null) {
        return $this->redirectToAdapter('wordpress');
    }

    /**
     */
    public function rss($id = null) {
        $error = '';
        $success = '';
        $stats = [];
        $previewItems = [];
        $feedStats = [];

        $categories = $this->getCategoriesList();
        $defaultCategoryId = !empty($categories) ? (int)$categories[0]['id'] : 1;

        $form = [
            'feed_urls' => '',
            'category_id' => $defaultCategoryId,
            'status' => 'draft',
            'limit_per_feed' => 20,
            'duplicate_mode' => 'skip'
        ];

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $form['feed_urls'] = trim((string)($_POST['feed_urls'] ?? ''));
            $form['category_id'] = (int)($_POST['category_id'] ?? $defaultCategoryId);
            $form['status'] = in_array(($_POST['status'] ?? 'draft'), ['draft', 'pending', 'published', 'archived'], true)
                ? (string)$_POST['status']
                : 'draft';
            $form['limit_per_feed'] = max(1, min(100, (int)($_POST['limit_per_feed'] ?? 20)));
            $form['duplicate_mode'] = (($_POST['duplicate_mode'] ?? 'skip') === 'update') ? 'update' : 'skip';

            $urls = array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', $form['feed_urls']))));
            if (empty($urls)) {
                $error = 'Укажите хотя бы один URL RSS/Atom ленты.';
            } else {
                try {
                    $analysis = $this->analyzeRssFeeds($urls, $form['limit_per_feed']);
                    $previewItems = (array)($analysis['items'] ?? []);
                    $feedStats = (array)($analysis['feeds'] ?? []);
                    if (empty($previewItems)) {
                        $error = 'Не удалось получить записи из указанных лент.';
                    } elseif (isset($_POST['import_submit'])) {
                        $stats = $this->importRssItems($previewItems, $form['category_id'], $form['status'], $form['duplicate_mode']);
                        $success = 'Импорт RSS завершен.';
                    }
                } catch (Exception $e) {
                    $error = 'Ошибка RSS импорта: ' . $e->getMessage();
                }
            }
        }

        return [
            'error' => $error,
            'success' => $success,
            'stats' => $stats,
            'previewItems' => $previewItems,
            'feedStats' => $feedStats,
            'categories' => $categories,
            'form' => $form
        ];
    }
    private function getCategoriesList(): array {
        $dbConfig = $this->config['database'];
        if ($this->getDbType($dbConfig) === 'mysql') {
            $result = $this->db->query("SELECT id, name FROM {$this->prefix}categories ORDER BY name");
            $rows = [];
            while ($row = $result->fetch_assoc()) {
                $rows[] = $row;
            }
            return $rows;
        }

        return $this->loadJson($dbConfig['data_dir'] . '/' . $this->prefix . 'categories.json');
    }

    private function fetchRssItems(array $urls, int $limitPerFeed): array {
        $allItems = [];
        foreach ($urls as $url) {
            foreach ($this->parseRssDocument($url, $limitPerFeed) as $item) {
                $allItems[] = $item;
            }
        }

        usort($allItems, function($a, $b) {
            return strtotime($b['published_at']) <=> strtotime($a['published_at']);
        });

        return $allItems;
    }

    private function analyzeRssFeeds(array $urls, int $limitPerFeed): array {
        $feedStats = [];
        $allItems = [];
        $dedupe = [];

        foreach ($urls as $url) {
            $url = trim((string)$url);
            if ($url === '') {
                continue;
            }

            $stat = [
                'url' => $url,
                'status' => 'ok',
                'items' => 0,
                'message' => ''
            ];

            if (!filter_var($url, FILTER_VALIDATE_URL)) {
                $stat['status'] = 'error';
                $stat['message'] = 'Некорректный URL';
                $feedStats[] = $stat;
                continue;
            }

            $items = $this->parseRssDocument($url, $limitPerFeed);
            if (empty($items)) {
                $stat['status'] = 'error';
                $stat['message'] = 'Лента недоступна или не содержит записей';
                $feedStats[] = $stat;
                continue;
            }

            foreach ($items as $item) {
                $hashBase = trim((string)($item['link'] ?? '')) . '|' . trim((string)($item['title'] ?? ''));
                $hash = md5($hashBase);
                if (isset($dedupe[$hash])) {
                    continue;
                }
                $dedupe[$hash] = true;
                $allItems[] = $item;
                $stat['items']++;
            }

            if ($stat['items'] === 0) {
                $stat['status'] = 'warning';
                $stat['message'] = 'Найдены только дубликаты';
            }

            $feedStats[] = $stat;
        }

        usort($allItems, function($a, $b) {
            return strtotime((string)($b['published_at'] ?? '')) <=> strtotime((string)($a['published_at'] ?? ''));
        });

        return [
            'items' => $allItems,
            'feeds' => $feedStats
        ];
    }

    private function parseRssDocument(string $url, int $limitPerFeed): array {
        $context = stream_context_create([
            'http' => [
                'timeout' => 12,
                'user_agent' => 'Enix Platform RSS Importer/2.1.0'
            ]
        ]);

        $xmlContent = @file_get_contents($url, false, $context);
        if ($xmlContent === false || trim($xmlContent) === '') {
            return [];
        }

        $xml = @simplexml_load_string($xmlContent, 'SimpleXMLElement', LIBXML_NOCDATA);
        if ($xml === false) {
            return [];
        }

        $items = [];
        if (isset($xml->channel->item)) {
            $feedTitle = trim((string)$xml->channel->title);
            foreach ($xml->channel->item as $node) {
                $items[] = [
                    'feed_title' => $feedTitle,
                    'title' => trim((string)$node->title),
                    'link' => trim((string)$node->link),
                    'short_content' => trim((string)($node->description ?? '')),
                    'full_content' => trim((string)($node->{'content:encoded'} ?? $node->description ?? '')),
                    'published_at' => date('Y-m-d H:i:s', strtotime((string)($node->pubDate ?? 'now')))
                ];
                if (count($items) >= $limitPerFeed) {
                    break;
                }
            }
        } elseif (isset($xml->entry)) {
            $feedTitle = trim((string)$xml->title);
            foreach ($xml->entry as $node) {
                $link = '';
                if (!empty($node->link)) {
                    foreach ($node->link as $lnk) {
                        $attrs = $lnk->attributes();
                        if (isset($attrs['href'])) {
                            $link = (string)$attrs['href'];
                            break;
                        }
                    }
                }
                $items[] = [
                    'feed_title' => $feedTitle,
                    'title' => trim((string)$node->title),
                    'link' => trim($link),
                    'short_content' => trim((string)($node->summary ?? '')),
                    'full_content' => trim((string)($node->content ?? $node->summary ?? '')),
                    'published_at' => date('Y-m-d H:i:s', strtotime((string)($node->updated ?? $node->published ?? 'now')))
                ];
                if (count($items) >= $limitPerFeed) {
                    break;
                }
            }
        }

        foreach ($items as &$item) {
            if ($item['full_content'] === '') {
                $item['full_content'] = $item['short_content'];
            }
            $item['short_content'] = mb_substr(\Enix\Content\EditorPlaceholderSanitizer::sanitizePlainField((string)$item['short_content']), 0, 500, 'UTF-8');
            $sourceUrl = $item['link'] !== '' ? '<p><a href="' . htmlspecialchars($item['link'], ENT_QUOTES, 'UTF-8') . '" target="_blank" rel="noopener">Источник</a></p>' : '';
            $item['full_content'] = trim($item['full_content']) . "\n\n" . $sourceUrl;
        }
        unset($item);

        return $items;
    }

    private function parseCsvItems(string $tmpFile, string $delimiter, int $limit): array {
        $fh = @fopen($tmpFile, 'rb');
        if (!$fh) {
            throw new RuntimeException('Не удалось открыть CSV-файл.');
        }

        $items = [];
        $header = null;
        while (($row = fgetcsv($fh, 0, $delimiter, '"', '\\')) !== false) {
            if ($row === [null] || $row === false) {
                continue;
            }

            if ($header === null) {
                $header = array_map(static function ($col) {
                    $col = mb_strtolower(trim((string)$col));
                    return str_replace(' ', '_', $col);
                }, $row);
                continue;
            }

            $data = [];
            foreach ($header as $idx => $key) {
                if ($key === '') {
                    continue;
                }
                $data[$key] = trim((string)($row[$idx] ?? ''));
            }

            $title = (string)($data['title'] ?? ($data['name'] ?? ''));
            if ($title === '') {
                continue;
            }

            $short = (string)($data['short_content'] ?? ($data['description'] ?? ''));
            $full = (string)($data['full_content'] ?? ($data['content'] ?? $short));
            $link = (string)($data['link'] ?? ($data['url'] ?? ''));
            $publishedRaw = (string)($data['published_at'] ?? ($data['date'] ?? 'now'));

            $items[] = [
                'feed_title' => 'CSV Import',
                'title' => $title,
                'link' => $link,
                'short_content' => mb_substr(\Enix\Content\EditorPlaceholderSanitizer::sanitizePlainField($short), 0, 500, 'UTF-8'),
                'full_content' => $full !== '' ? $full : $short,
                'published_at' => date('Y-m-d H:i:s', strtotime($publishedRaw))
            ];

            if (count($items) >= $limit) {
                break;
            }
        }

        fclose($fh);
        return $items;
    }

    private function importRssItems(array $items, int $categoryId, string $status, string $duplicateMode = 'skip'): array {
        $imported = 0;
        $updated = 0;
        $skipped = 0;

        foreach ($items as $item) {
            $result = $this->saveRssPost($item, $categoryId, $status, $duplicateMode);
            if ($result === 'imported') {
                $imported++;
            } elseif ($result === 'updated') {
                $updated++;
            } else {
                $skipped++;
            }
        }

        return [
            'total' => count($items),
            'imported' => $imported,
            'updated' => $updated,
            'skipped' => $skipped
        ];
    }
    private function saveRssPost(array $item, int $categoryId, string $status, string $duplicateMode = 'skip'): string {
        $title = trim((string)($item['title'] ?? ''));
        if ($title === '') {
            return 'skipped';
        }

        $slug = $this->slugify($title);
        if ($slug === '') {
            $slug = 'rss-' . time();
        }
        $slug .= '-' . substr(md5(($item['link'] ?? '') . $title), 0, 8);

        $dbConfig = $this->config['database'];
        $short = \Enix\Content\EditorPlaceholderSanitizer::sanitizePlainField((string)($item['short_content'] ?? ''));
        $full = trim((string)($item['full_content'] ?? $short));
        $publishedAt = !empty($item['published_at']) ? $item['published_at'] : date('Y-m-d H:i:s');
        $userId = (int)($_SESSION['admin_user']['id'] ?? 1);
        $metaTitle = mb_substr($title, 0, 255);
        $metaDescription = mb_substr(\Enix\Content\EditorPlaceholderSanitizer::sanitizePlainField($short), 0, 255, 'UTF-8');
        $metaKeywords = 'rss, импорт';

        if ($this->getDbType($dbConfig) === 'mysql') {
            $existingId = 0;
            $check = $this->db->prepare("SELECT id FROM {$this->prefix}posts WHERE slug = ? LIMIT 1");
            $check->bind_param('s', $slug);
            $check->execute();
            $exists = $check->get_result()->fetch_assoc();
            $check->close();
            if (!empty($exists['id'])) {
                $existingId = (int)$exists['id'];
            }

            if ($existingId !== 0) {
                if ($duplicateMode !== 'update') {
                    return 'skipped';
                }

                $stmt = $this->db->prepare("UPDATE {$this->prefix}posts SET category_id = ?, user_id = ?, title = ?, short_content = ?, full_content = ?, status = ?, meta_title = ?, meta_description = ?, meta_keywords = ?, published_at = ?, updated_at = NOW() WHERE id = ?");
                $stmt->bind_param('iissssssssi', $categoryId, $userId, $title, $short, $full, $status, $metaTitle, $metaDescription, $metaKeywords, $publishedAt, $existingId);
                $ok = $stmt->execute();
                $stmt->close();
                return $ok ? 'updated' : 'skipped';
            }

            $stmt = $this->db->prepare("INSERT INTO {$this->prefix}posts (category_id, user_id, title, slug, short_content, full_content, status, content_type, show_on_home, allow_comments, is_fixed, is_featured, meta_title, meta_description, meta_keywords, published_at, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, 'post', 1, 1, 0, 0, ?, ?, ?, ?, NOW())");
            $stmt->bind_param('iisssssssss', $categoryId, $userId, $title, $slug, $short, $full, $status, $metaTitle, $metaDescription, $metaKeywords, $publishedAt);
            $ok = $stmt->execute();
            $stmt->close();
            return $ok ? 'imported' : 'skipped';
        }

        $file = $dbConfig['data_dir'] . '/' . $this->prefix . 'posts.json';
        $posts = $this->loadJson($file);
        $existingIndex = -1;
        foreach ($posts as $i => $post) {
            if (($post['slug'] ?? '') === $slug) {
                $existingIndex = (int)$i;
                break;
            }
        }

        if ($existingIndex >= 0) {
            if ($duplicateMode !== 'update') {
                return 'skipped';
            }
            $posts[$existingIndex] = array_merge($posts[$existingIndex], [
                'category_id' => $categoryId,
                'user_id' => $userId,
                'title' => $title,
                'short_content' => $short,
                'full_content' => $full,
                'meta_title' => $metaTitle,
                'meta_description' => $metaDescription,
                'meta_keywords' => $metaKeywords,
                'status' => $status,
                'published_at' => $publishedAt,
                'updated_at' => date('Y-m-d H:i:s')
            ]);
            file_put_contents($file, json_encode($posts, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
            return 'updated';
        }

        $id = count($posts) ? (max(array_column($posts, 'id')) + 1) : 1;
        $posts[] = [
            'id' => $id,
            'category_id' => $categoryId,
            'user_id' => $userId,
            'title' => $title,
            'slug' => $slug,
            'short_content' => $short,
            'full_content' => $full,
            'image' => null,
            'views' => 0,
            'rating' => 0,
            'votes_count' => 0,
            'comments_count' => 0,
            'meta_title' => $metaTitle,
            'meta_description' => $metaDescription,
            'meta_keywords' => $metaKeywords,
            'status' => $status,
            'content_type' => 'post',
            'show_on_home' => 1,
            'allow_comments' => 1,
            'is_fixed' => 0,
            'is_featured' => 0,
            'published_at' => $publishedAt,
            'created_at' => date('Y-m-d H:i:s'),
            'updated_at' => date('Y-m-d H:i:s')
        ];
        file_put_contents($file, json_encode($posts, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        return 'imported';
    }
    private function getDbType(array $dbConfig): string {
        if ($this->runtimeDbType !== null) return $this->runtimeDbType;
        try {
            $mode = method_exists($this->coreDb, 'getRuntimeMode') ? (string)$this->coreDb->getRuntimeMode(false) : (string)$this->coreDb->getType();
            $this->runtimeDbType = $mode === 'file' ? 'file' : 'mysql';
        } catch (Throwable $e) {
            $this->runtimeDbType = 'file';
        }
        return $this->runtimeDbType;
    }

    private function slugify($text) {
        $rus = ['а','б','в','г','д','е','ё','ж','з','и','й','к','л','м','н','о','п','р','с','т','у','ф','х','ц','ч','ш','щ','ь','ы','ъ','э','ю','я',' '];
        $lat = ['a','b','v','g','d','e','e','zh','z','i','y','k','l','m','n','o','p','r','s','t','u','f','h','c','ch','sh','sch','','y','','e','yu','ya','-'];
        
        $text = mb_strtolower((string)$text, 'UTF-8');
        $text = str_replace($rus, $lat, $text);
        $text = preg_replace('/[^a-z0-9\-]/', '', $text);
        $text = preg_replace('/-+/', '-', $text);
        return trim($text, '-');
    }
    
    private function loadJson($file) {
        if (!file_exists($file)) return [];
        return json_decode(file_get_contents($file), true) ?: [];
    }
    
    public function __destruct() {
        if ($this->db instanceof \Enix\Database\LegacyMysqliCompat) {
            $this->db->close();
        }
    }
}
