<?php
/**
 * Enix Platform - Utilities Controller
 * Performance diagnostics + security scan tools.
 */

class UtilitiesController
{
    private array $config;
    private string $prefix;
    private string $dbType;
    private ?\Enix\Database\LegacyMysqliCompat $mysql = null;
    private string $baselineFile;
    private ?string $runtimeDbType = null;

    public function __construct($config)
    {
        $this->config = is_array($config) ? $config : [];
        $db = (array)($this->config['database'] ?? []);
        $this->prefix = (string)($db['prefix'] ?? '');
        $this->dbType = $this->resolveRuntimeDbType($db);
        $this->baselineFile = ROOT_DIR . '/data/security/antivirus_baseline.json';
    }

    public function index($id = null): array
    {
        return [
            'tools' => [
                [
                    'title' => 'ENIX Uptime Gate Monitor',
                    'description' => 'Расширенная диагностика доступности, отклика страниц, ассетов, файлов, базы и функциональных блоков CMS.',
                    'url' => '?page=uptime_gate',
                    'icon' => '📈'
                ],
                [
                    'title' => 'Антивирус и аномалии',
                    'description' => 'Локальный эвристический сканер файлов и данных на инъекции, обфускацию и аномальные сигнатуры.',
                    'url' => '?page=utilities&action=antivirus',
                    'icon' => '🛡️'
                ],
                [
                    'title' => 'Пересборка превью',
                    'description' => 'Пересоздание small и medium превью для уже загруженных изображений публикаций.',
                    'url' => '?page=utilities&action=image_thumbs',
                    'icon' => '🖼️'
                ],
                [
                    'title' => 'Финальный Аудит',
                    'description' => 'Финальная проверка 12 блоков CMS и активных профильных вертикалей: шаблоны, публичный фронт, RSS-центр, Media Center, миграции и рабочие компоненты.',
                    'url' => '?page=final_audit',
                    'icon' => '✅'
                ],
                [
                    'title' => 'Фабричный сброс',
                    'description' => 'Вернуть CMS к дефолтовому состоянию с сохранением администратора или полностью открыть чистый install.',
                    'url' => '?page=factory_reset',
                    'icon' => '♻️'
                ],
                [
                    'title' => 'Кэш и очистка',
                    'description' => 'Переход к настройкам кэширования и ручной сброс template/data cache.',
                    'url' => '?page=settings#optimization',
                    'icon' => '🧹'
                ]
            ]
        ];
    }
    public function final_audit($id = null): array
    {
        // ENIX 2.3.46n16 FINAL_AUDIT_DIRECT:
        // старый адрес admin/index.php?page=utilities&action=final_audit больше не
        // показывает страницу «Утилиты». Он совместимо ведёт в самостоятельный раздел.
        $query = $_GET;
        unset($query['page'], $query['action']);
        $url = '?page=final_audit';
        if ($query) {
            $url .= '&' . http_build_query($query);
        }
        header('Location: ' . $url);
        exit;
    }

    public function performance($id = null): array
    {
        // ENIX 2.3.46n16: old performance utility was moved to ENIX Uptime Gate Monitor.
        // Keep the address compatible and redirect users to the extension dashboard.
        $query = $_GET;
        unset($query['page'], $query['action']);
        $url = '?page=uptime_gate';
        if ($query) {
            $url .= '&' . http_build_query($query);
        }
        header('Location: ' . $url);
        exit;
    }


    public function image_thumbs($id = null): array
    {
        $error = '';
        $success = '';
        $options = [
            'include_existing' => !empty($_POST['include_existing']),
            'limit' => max(0, min(10000, (int)($_POST['limit'] ?? 0))),
        ];
        $report = $this->collectThumbnailRebuildStats();

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            try {
                $report = $this->rebuildExistingImageThumbs($options);
                $success = 'Пересборка превью завершена.';
            } catch (Throwable $e) {
                $error = 'Ошибка пересборки превью: ' . $e->getMessage();
            }
        }

        return [
            'error' => $error,
            'success' => $success,
            'thumbRebuildOptions' => $options,
            'thumbRebuildReport' => $report,
        ];
    }

    public function antivirus($id = null): array
    {
        $error = '';
        $report = null;
        $success = '';
        $options = [
            'include_database' => true,
            'max_files' => 1500,
            'max_findings' => 250
        ];
        $baselineInfo = $this->getBaselineInfo();

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            $action = trim((string)($_POST['antivirus_action'] ?? 'scan'));
            if ($action === '') {
                $action = 'scan';
            }

            $options['include_database'] = isset($_POST['include_database']);
            $options['max_files'] = max(100, min(5000, (int)($_POST['max_files'] ?? 1500)));
            $options['max_findings'] = max(50, min(1000, (int)($_POST['max_findings'] ?? 250)));

            try {
                if ($action === 'create_baseline') {
                    $result = $this->createBaseline($options['max_files']);
                    $success = (string)($result['success'] ?? 'Базовый слепок создан.');
                } elseif ($action === 'remove_baseline') {
                    if (is_file($this->baselineFile)) {
                        @unlink($this->baselineFile);
                    }
                    $success = 'Базовый слепок удален.';
                } else {
                    $report = $this->runSecurityScan($options);
                }
            } catch (Throwable $e) {
                $error = 'Ошибка запуска антивируса: ' . $e->getMessage();
            }

            $baselineInfo = $this->getBaselineInfo();
        }

        return [
            'error' => $error,
            'success' => $success,
            'scanOptions' => $options,
            'antivirusReport' => $report,
            'baselineInfo' => $baselineInfo
        ];
    }

    private function buildPerformanceReport(): array
    {
        $startedAt = microtime(true);

        $cpuMs = $this->benchmarkCpu();
        $ioMs = $this->benchmarkIo();
        $jsonMs = $this->benchmarkJson();
        $db = $this->benchmarkDatabase();
        $fs = $this->collectFilesystemStats();

        $chart = [
            ['label' => 'CPU hash', 'ms' => $cpuMs],
            ['label' => 'File I/O', 'ms' => $ioMs],
            ['label' => 'JSON', 'ms' => $jsonMs],
            ['label' => 'DB', 'ms' => (float)($db['latency_ms'] ?? 0.0)]
        ];

        $score = $this->calculatePerformanceScore($chart, $db);
        $durationMs = round((microtime(true) - $startedAt) * 1000, 2);

        $recommendations = [];
        if ($cpuMs > 220) {
            $recommendations[] = 'Высокая нагрузка CPU: проверьте фоновые задачи/cron и тяжелые циклы в плагинах.';
        }
        if ($ioMs > 260) {
            $recommendations[] = 'Медленная файловая подсистема: проверьте диск, антивирус в реальном времени и I/O лимиты.';
        }
        if (($db['available'] ?? false) && (float)($db['latency_ms'] ?? 0.0) > 120) {
            $recommendations[] = 'Высокая задержка БД: оптимизируйте индексы и проверьте загрузку MySQL.';
        }
        if (empty($recommendations)) {
            $recommendations[] = 'Критичных узких мест не обнаружено в экспресс-профиле.';
        }

        return [
            'started_at' => date('Y-m-d H:i:s'),
            'duration_ms' => $durationMs,
            'score' => $score,
            'environment' => [
                'php_version' => PHP_VERSION,
                'memory_limit' => (string)ini_get('memory_limit'),
                'max_execution_time' => (int)ini_get('max_execution_time'),
                'opcache_enabled' => (bool)(extension_loaded('Zend OPcache') && (int)ini_get('opcache.enable') === 1),
                'db_type' => $this->dbType
            ],
            'filesystem' => $fs,
            'database' => $db,
            'timings' => [
                'cpu_ms' => $cpuMs,
                'io_ms' => $ioMs,
                'json_ms' => $jsonMs
            ],
            'chart' => $chart,
            'recommendations' => $recommendations
        ];
    }

    private function benchmarkCpu(): float
    {
        $start = microtime(true);
        $seed = 'enix-platform-perf-seed';
        for ($i = 0; $i < 25000; $i++) {
            $seed = hash('sha256', $seed . $i, false);
        }
        return round((microtime(true) - $start) * 1000, 2);
    }

    private function benchmarkIo(): float
    {
        $probeFile = ROOT_DIR . '/data/config.php';
        if (!is_file($probeFile)) {
            $probeFile = ROOT_DIR . '/index.php';
        }

        $start = microtime(true);
        for ($i = 0; $i < 120; $i++) {
            $data = @file_get_contents($probeFile);
            if (!is_string($data)) {
                break;
            }
        }

        return round((microtime(true) - $start) * 1000, 2);
    }

    private function benchmarkJson(): float
    {
        $payload = [];
        for ($i = 0; $i < 1200; $i++) {
            $payload[] = [
                'id' => $i + 1,
                'title' => 'Item ' . ($i + 1),
                'score' => ($i % 100) / 10
            ];
        }

        $start = microtime(true);
        for ($i = 0; $i < 40; $i++) {
            $json = json_encode($payload, JSON_UNESCAPED_UNICODE);
            if (!is_string($json)) {
                continue;
            }
            json_decode($json, true);
        }
        return round((microtime(true) - $start) * 1000, 2);
    }

    private function benchmarkDatabase(): array
    {
        if ($this->dbType === 'mysql') {
            $conn = $this->connectMysql();
            if (!$conn) {
                return [
                    'available' => false,
                    'type' => 'mysql',
                    'latency_ms' => 0.0,
                    'note' => 'MySQL недоступен'
                ];
            }

            $start = microtime(true);
            $ok = @$conn->query('SELECT 1 AS ping');
            $latency = round((microtime(true) - $start) * 1000, 2);

            $postsCount = null;
            $safePrefix = preg_replace('/[^a-zA-Z0-9_]/', '', $this->prefix);
            $postsTable = $safePrefix . 'posts';
            $result = @$conn->query("SELECT COUNT(*) AS cnt FROM `{$postsTable}`");
            if (is_object($result) && method_exists($result, 'fetch_assoc')) {
                $row = $result->fetch_assoc();
                $postsCount = isset($row['cnt']) ? (int)$row['cnt'] : null;
            }

            return [
                'available' => (bool)$ok,
                'type' => 'mysql',
                'latency_ms' => $latency,
                'posts_count' => $postsCount,
                'note' => $ok ? 'OK' : 'Ошибка SQL-запроса'
            ];
        }

        $dataDir = $this->detectDataDir();
        $postsFile = rtrim($dataDir, '/\\') . '/' . $this->prefix . 'posts.json';
        if (!is_file($postsFile)) {
            return [
                'available' => false,
                'type' => 'file',
                'latency_ms' => 0.0,
                'note' => 'Файл posts.json не найден'
            ];
        }

        $start = microtime(true);
        $raw = @file_get_contents($postsFile);
        $rows = is_string($raw) ? (json_decode($raw, true) ?: []) : [];
        $latency = round((microtime(true) - $start) * 1000, 2);

        return [
            'available' => true,
            'type' => 'file',
            'latency_ms' => $latency,
            'posts_count' => count($rows),
            'note' => 'FileDatabase'
        ];
    }

    private function collectFilesystemStats(): array
    {
        $roots = [
            ROOT_DIR . '/admin',
            ROOT_DIR . '/core',
            ROOT_DIR . '/templates'
        ];

        $files = 0;
        $bytes = 0;
        foreach ($roots as $root) {
            if (!is_dir($root)) {
                continue;
            }
            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)
            );
            foreach ($iterator as $fileInfo) {
                /** @var SplFileInfo $fileInfo */
                if (!$fileInfo->isFile()) {
                    continue;
                }
                $ext = strtolower((string)$fileInfo->getExtension());
                if (!in_array($ext, ['php', 'js', 'css', 'html'], true)) {
                    continue;
                }
                $files++;
                $bytes += (int)$fileInfo->getSize();
            }
        }

        return [
            'files' => $files,
            'bytes' => $bytes,
            'size_mb' => round($bytes / 1024 / 1024, 2)
        ];
    }

    private function calculatePerformanceScore(array $chart, array $db): array
    {
        $score = 100;
        foreach ($chart as $item) {
            $ms = (float)($item['ms'] ?? 0.0);
            if ($ms <= 0) {
                continue;
            }
            if ($ms > 300) {
                $score -= 20;
            } elseif ($ms > 180) {
                $score -= 12;
            } elseif ($ms > 100) {
                $score -= 6;
            }
        }

        if (!($db['available'] ?? false)) {
            $score -= 15;
        }

        $score = max(1, min(100, $score));
        $grade = 'A';
        if ($score < 90) {
            $grade = 'B';
        }
        if ($score < 75) {
            $grade = 'C';
        }
        if ($score < 60) {
            $grade = 'D';
        }

        return [
            'value' => $score,
            'grade' => $grade
        ];
    }

    private function runSecurityScan(array $options): array
    {
        $startedAt = microtime(true);
        $maxFiles = (int)($options['max_files'] ?? 1500);
        $maxFindings = (int)($options['max_findings'] ?? 250);
        $baseline = $this->loadBaseline();

        $fileScan = $this->scanProjectFiles($maxFiles, $maxFindings, $baseline);
        $findings = $fileScan['findings'];

        $dbScan = [
            'scanned_rows' => 0,
            'findings' => []
        ];
        if (!empty($options['include_database'])) {
            $dbScan = $this->scanDatabaseContent(max(0, $maxFindings - count($findings)));
            $findings = array_merge($findings, $dbScan['findings']);
        }

        $severity = ['high' => 0, 'medium' => 0, 'low' => 0];
        foreach ($findings as $finding) {
            $level = (string)($finding['severity'] ?? 'low');
            if (!isset($severity[$level])) {
                $severity[$level] = 0;
            }
            $severity[$level]++;
        }

        $status = 'clean';
        if ($severity['high'] > 0) {
            $status = 'critical';
        } elseif ($severity['medium'] > 0 || $severity['low'] > 0) {
            $status = 'warning';
        }

        return [
            'started_at' => date('Y-m-d H:i:s'),
            'duration_ms' => round((microtime(true) - $startedAt) * 1000, 2),
            'status' => $status,
            'severity' => $severity,
            'scanned_files' => (int)$fileScan['scanned_files'],
            'baseline_skipped' => (int)($fileScan['baseline_skipped'] ?? 0),
            'scanned_db_rows' => (int)$dbScan['scanned_rows'],
            'findings' => $findings,
            'baseline_enabled' => !empty($baseline['files'])
        ];
    }

    private function scanProjectFiles(int $maxFiles, int $maxFindings, array $baseline = []): array
    {
        $patterns = $this->getFilePatterns();
        $roots = [
            ROOT_DIR . '/admin',
            ROOT_DIR . '/core',
            ROOT_DIR . '/templates',
            ROOT_DIR . '/assets',
            ROOT_DIR . '/data',
            ROOT_DIR . '/install',
            ROOT_DIR . '/agents',
            ROOT_DIR . '/workers',
            ROOT_DIR . '/cron'
        ];
        $skipFragments = ['/cache/', '/uploads/', '/data/backups/'];
        $allowedExt = ['php', 'phtml', 'inc', 'js', 'css', 'html', 'htm', 'sql', 'json', 'svg', 'mq4', 'mq5', 'py', 'txt', 'bat', 'service'];

        $findings = [];
        $scanned = 0;
        $baselineSkipped = 0;

        foreach ($roots as $root) {
            if (!is_dir($root)) {
                continue;
            }

            $it = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)
            );

            foreach ($it as $fileInfo) {
                /** @var SplFileInfo $fileInfo */
                if (!$fileInfo->isFile()) {
                    continue;
                }
                if ($scanned >= $maxFiles || count($findings) >= $maxFindings) {
                    break 2;
                }

                $fullPath = str_replace('\\', '/', $fileInfo->getPathname());
                $relativePath = $this->toRelativePath($fullPath);
                if ($relativePath === 'data/security/antivirus_baseline.json') {
                    continue;
                }

                $skip = false;
                foreach ($skipFragments as $fragment) {
                    if (str_contains('/' . $relativePath, $fragment)) {
                        $skip = true;
                        break;
                    }
                }
                if ($skip) {
                    continue;
                }

                $ext = strtolower((string)$fileInfo->getExtension());
                if (!in_array($ext, $allowedExt, true)) {
                    continue;
                }

                $content = @file_get_contents($fullPath);
                if (!is_string($content) || $content === '') {
                    continue;
                }

                $fileHash = hash('sha256', $content);
                $baselineHash = (string)($baseline['files'][$relativePath]['sha256'] ?? '');
                if ($baselineHash !== '' && hash_equals($baselineHash, $fileHash)) {
                    $baselineSkipped++;
                    continue;
                }

                $scanned++;
                foreach ($patterns as $pattern) {
                    if (!preg_match($pattern['regex'], $content, $match, PREG_OFFSET_CAPTURE)) {
                        continue;
                    }

                    $offset = (int)($match[0][1] ?? 0);
                    if ($this->isScannerRuleDefinition($relativePath, $content, $offset)) {
                        continue;
                    }
                    $line = $this->lineByOffset($content, $offset);
                    $findings[] = [
                        'severity' => $pattern['severity'],
                        'source' => $relativePath,
                        'line' => $line,
                        'signature' => $pattern['signature'],
                        'excerpt' => $this->excerptByOffset($content, $offset)
                    ];

                    if (count($findings) >= $maxFindings) {
                        break 2;
                    }
                }
            }
        }

        return [
            'scanned_files' => $scanned,
            'baseline_skipped' => $baselineSkipped,
            'findings' => $findings
        ];
    }

    private function scanDatabaseContent(int $remainingFindings): array
    {
        if ($remainingFindings <= 0) {
            return ['scanned_rows' => 0, 'findings' => []];
        }

        $patterns = $this->getDatabasePatterns();
        $findings = [];
        $scannedRows = 0;

        if ($this->dbType === 'mysql') {
            $conn = $this->connectMysql();
            if (!$conn) {
                return ['scanned_rows' => 0, 'findings' => []];
            }

            $safePrefix = preg_replace('/[^a-zA-Z0-9_]/', '', $this->prefix);
            $tablesRes = @$conn->query("SHOW TABLES LIKE '" . $conn->real_escape_string($safePrefix) . "%'");
            if (!(is_object($tablesRes) && method_exists($tablesRes, 'fetch_assoc'))) {
                return ['scanned_rows' => 0, 'findings' => []];
            }

            $tables = [];
            while ($row = $tablesRes->fetch_array(MYSQLI_NUM)) {
                $tables[] = (string)($row[0] ?? '');
            }

            foreach ($tables as $table) {
                if ($table === '' || count($findings) >= $remainingFindings) {
                    break;
                }

                $colsRes = @$conn->query("SHOW COLUMNS FROM `{$table}`");
                if (!(is_object($colsRes) && method_exists($colsRes, 'fetch_assoc'))) {
                    continue;
                }

                $textColumns = [];
                while ($col = $colsRes->fetch_assoc()) {
                    $name = (string)($col['Field'] ?? '');
                    $type = strtolower((string)($col['Type'] ?? ''));
                    if ($name === '') {
                        continue;
                    }
                    if (str_contains($type, 'char') || str_contains($type, 'text')) {
                        $textColumns[] = $name;
                    }
                }
                if (empty($textColumns)) {
                    continue;
                }

                $slice = array_slice($textColumns, 0, 6);
                $select = implode(', ', array_map(fn($c) => "`{$c}`", $slice));
                $rowsRes = @$conn->query("SELECT {$select} FROM `{$table}` LIMIT 120");
                if (!(is_object($rowsRes) && method_exists($rowsRes, 'fetch_assoc'))) {
                    continue;
                }

                $rowIndex = 0;
                while ($row = $rowsRes->fetch_assoc()) {
                    $rowIndex++;
                    $scannedRows++;
                    foreach ($slice as $column) {
                        $value = (string)($row[$column] ?? '');
                        if ($value === '') {
                            continue;
                        }

                        foreach ($patterns as $pattern) {
                            if (!preg_match($pattern['regex'], $value, $m, PREG_OFFSET_CAPTURE)) {
                                continue;
                            }
                            $offset = (int)($m[0][1] ?? 0);
                            $findings[] = [
                                'severity' => $pattern['severity'],
                                'source' => 'db:' . $table . '.' . $column . '#' . $rowIndex,
                                'line' => null,
                                'signature' => $pattern['signature'],
                                'excerpt' => $this->excerptByOffset($value, $offset)
                            ];

                            if (count($findings) >= $remainingFindings) {
                                break 4;
                            }
                        }
                    }
                }
            }
        } else {
            $dataDir = $this->detectDataDir();
            $files = glob(rtrim($dataDir, '/\\') . '/' . $this->prefix . '*.json') ?: [];
            foreach ($files as $file) {
                if (count($findings) >= $remainingFindings) {
                    break;
                }
                $raw = @file_get_contents($file);
                if (!is_string($raw) || $raw === '') {
                    continue;
                }
                $scannedRows++;
                foreach ($patterns as $pattern) {
                    if (!preg_match($pattern['regex'], $raw, $m, PREG_OFFSET_CAPTURE)) {
                        continue;
                    }
                    $offset = (int)($m[0][1] ?? 0);
                    $findings[] = [
                        'severity' => $pattern['severity'],
                        'source' => 'db-file:' . basename($file),
                        'line' => $this->lineByOffset($raw, $offset),
                        'signature' => $pattern['signature'],
                        'excerpt' => $this->excerptByOffset($raw, $offset)
                    ];
                    if (count($findings) >= $remainingFindings) {
                        break 2;
                    }
                }
            }
        }

        return [
            'scanned_rows' => $scannedRows,
            'findings' => $findings
        ];
    }

    private function getFilePatterns(): array
    {
        return [
            [
                'regex' => '/eval\s*\(\s*base64_decode\s*\(/i',
                'severity' => 'high',
                'signature' => 'eval(base64_decode(...))'
            ],
            [
                'regex' => '/(gzinflate|gzuncompress)\s*\(\s*base64_decode\s*\(/i',
                'severity' => 'high',
                'signature' => 'compressed+base64 obfuscation'
            ],
            [
                'regex' => '/assert\s*\(\s*\$_(POST|GET|REQUEST|COOKIE)/i',
                'severity' => 'high',
                'signature' => 'assert on user input'
            ],
            [
                'regex' => '/preg_replace\s*\(\s*[\'"][^\'"]*\/e/i',
                'severity' => 'high',
                'signature' => 'preg_replace /e'
            ],
            [
                'regex' => '/\b(shell_exec|passthru|proc_open|popen|system)\s*\(/i',
                'severity' => 'medium',
                'signature' => 'command execution function'
            ],
            [
                'regex' => '/[A-Za-z0-9+\/]{300,}={0,2}/',
                'severity' => 'low',
                'signature' => 'long base64-like string'
            ]
        ];
    }

    private function getDatabasePatterns(): array
    {
        return [
            [
                'regex' => '/<\?php|eval\s*\(|base64_decode\s*\(/i',
                'severity' => 'high',
                'signature' => 'php payload in data'
            ],
            [
                'regex' => '/union\s+select|sleep\s*\(|benchmark\s*\(/i',
                'severity' => 'medium',
                'signature' => 'SQL injection markers'
            ],
            [
                'regex' => '/<script\b|onerror\s*=|onload\s*=|javascript:/i',
                'severity' => 'low',
                'signature' => 'XSS markers'
            ]
        ];
    }

    private function getBaselineInfo(): array
    {
        $data = $this->loadBaseline();
        $files = (array)($data['files'] ?? []);
        return [
            'exists' => is_file($this->baselineFile),
            'file' => $this->toRelativePath(str_replace('\\', '/', $this->baselineFile)),
            'generated_at' => (string)($data['generated_at'] ?? ''),
            'files_count' => count($files)
        ];
    }

    private function loadBaseline(): array
    {
        if (!is_file($this->baselineFile)) {
            return [];
        }

        $raw = @file_get_contents($this->baselineFile);
        if (!is_string($raw) || trim($raw) === '') {
            return [];
        }
        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            return [];
        }
        if (!isset($decoded['files']) || !is_array($decoded['files'])) {
            return [];
        }
        return $decoded;
    }

    private function createBaseline(int $maxFiles): array
    {
        $maxFiles = max(200, min(20000, $maxFiles));
        $roots = [
            ROOT_DIR . '/admin',
            ROOT_DIR . '/core',
            ROOT_DIR . '/templates',
            ROOT_DIR . '/assets',
            ROOT_DIR . '/data',
            ROOT_DIR . '/install',
            ROOT_DIR . '/agents',
            ROOT_DIR . '/workers',
            ROOT_DIR . '/cron'
        ];
        $skipFragments = ['/cache/', '/uploads/', '/data/backups/'];
        $allowedExt = ['php', 'phtml', 'inc', 'js', 'css', 'html', 'htm', 'sql', 'json', 'svg', 'mq4', 'mq5', 'py', 'txt', 'bat', 'service'];

        $files = [];
        $scanned = 0;

        foreach ($roots as $root) {
            if (!is_dir($root)) {
                continue;
            }

            $it = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)
            );

            foreach ($it as $fileInfo) {
                /** @var SplFileInfo $fileInfo */
                if (!$fileInfo->isFile()) {
                    continue;
                }
                if ($scanned >= $maxFiles) {
                    break 2;
                }

                $fullPath = str_replace('\\', '/', $fileInfo->getPathname());
                $relativePath = $this->toRelativePath($fullPath);
                if ($relativePath === 'data/security/antivirus_baseline.json') {
                    continue;
                }

                $skip = false;
                foreach ($skipFragments as $fragment) {
                    if (str_contains('/' . $relativePath, $fragment)) {
                        $skip = true;
                        break;
                    }
                }
                if ($skip) {
                    continue;
                }

                $ext = strtolower((string)$fileInfo->getExtension());
                if (!in_array($ext, $allowedExt, true)) {
                    continue;
                }

                $content = @file_get_contents($fullPath);
                if (!is_string($content) || $content === '') {
                    continue;
                }

                $files[$relativePath] = [
                    'sha256' => hash('sha256', $content),
                    'size' => (int)$fileInfo->getSize(),
                    'mtime' => (int)$fileInfo->getMTime()
                ];
                $scanned++;
            }
        }

        $payload = [
            'generated_at' => date('Y-m-d H:i:s'),
            'root' => '.',
            'release_version' => \Enix\Core\ReleaseManifest::version(ROOT_DIR),
            'files' => $files
        ];

        $dir = dirname($this->baselineFile);
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        @file_put_contents(
            $this->baselineFile,
            json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
        );

        return [
            'success' => 'Базовый слепок создан: ' . count($files) . ' файлов.'
        ];
    }

    private function isScannerRuleDefinition(string $relativePath, string $content, int $offset): bool
    {
        if ($relativePath !== 'admin/controllers/UtilitiesController.php') {
            return false;
        }

        $start = max(0, $offset - 160);
        $chunk = substr($content, $start, 320);
        if (!is_string($chunk) || $chunk === '') {
            return false;
        }

        return str_contains($chunk, "'regex' =>") || str_contains($chunk, '"regex" =>');
    }

    private function lineByOffset(string $content, int $offset): int
    {
        if ($offset <= 0) {
            return 1;
        }
        return substr_count(substr($content, 0, $offset), "\n") + 1;
    }

    private function excerptByOffset(string $content, int $offset): string
    {
        $start = max(0, $offset - 70);
        $slice = substr($content, $start, 180);
        if (!is_string($slice)) {
            return '';
        }
        $slice = preg_replace('/\s+/', ' ', trim($slice));
        return mb_substr((string)$slice, 0, 180);
    }

    private function toRelativePath(string $path): string
    {
        $root = str_replace('\\', '/', ROOT_DIR);
        $path = str_replace('\\', '/', $path);
        if (str_starts_with($path, $root . '/')) {
            return substr($path, strlen($root) + 1);
        }
        return $path;
    }

    private function connectMysql(): ?\Enix\Database\LegacyMysqliCompat
    {
        if ($this->dbType !== 'mysql') {
            return null;
        }
        if ($this->mysql instanceof \Enix\Database\LegacyMysqliCompat) {
            return $this->mysql;
        }
        try {
            $active = \Enix\Database\ActiveDatabaseRegistry::has()
                ? \Enix\Database\ActiveDatabaseRegistry::get()
                : \Enix\Database\DatabaseFactory::create((array)($this->config['database'] ?? []));
            $this->mysql = new \Enix\Database\LegacyMysqliCompat($active);
            return $this->mysql;
        } catch (Throwable $e) {
            return null;
        }
    }

    private function detectDataDir(): string
    {
        $db = (array)($this->config['database'] ?? []);
        $dir = (string)($db['data_dir'] ?? (ROOT_DIR . '/data/database'));
        return $dir !== '' ? $dir : (ROOT_DIR . '/data/database');
    }

    private function resolveRuntimeDbType(array $db): string
    {
        if ($this->runtimeDbType !== null) {
            return $this->runtimeDbType;
        }

        $configured = strtolower((string)($db['type'] ?? ($db['driver'] ?? 'mysql')));
        if (!in_array($configured, ['mysql', 'mysqli'], true)) {
            $this->runtimeDbType = $configured;
            return $this->runtimeDbType;
        }

        try {
            $runtimeDb = \Enix\Database\ActiveDatabaseRegistry::has()
                ? \Enix\Database\ActiveDatabaseRegistry::get()
                : \Enix\Database\DatabaseFactory::create($db);
            $mode = method_exists($runtimeDb, 'getRuntimeMode')
                ? (string)$runtimeDb->getRuntimeMode()
                : (string)$runtimeDb->getType();
            $runtimeDb->close();
            $this->runtimeDbType = ($mode === 'file') ? 'file' : 'mysql';
        } catch (Throwable $e) {
            $this->runtimeDbType = 'file';
        }

        return $this->runtimeDbType;
    }


    private function collectThumbnailRebuildStats(): array
    {
        $files = $this->findPostOriginalImages();

        return [
            'directory' => 'uploads/posts',
            'found' => count($files),
            'processed' => 0,
            'generated' => 0,
            'generated_small' => 0,
            'generated_medium' => 0,
            'skipped' => 0,
            'errors_count' => 0,
            'errors' => [],
            'samples' => array_slice(array_map(fn(string $path): string => $this->toRelativePath($path), $files), 0, 10),
            'duration_ms' => 0,
            'include_existing' => false,
        ];
    }

    private function rebuildExistingImageThumbs(array $options): array
    {
        if (!function_exists('imagecreatetruecolor') || !function_exists('imagecopyresampled')) {
            throw new RuntimeException('GD-библиотека недоступна.');
        }

        $start = microtime(true);
        $limit = max(0, (int)($options['limit'] ?? 0));
        $includeExisting = !empty($options['include_existing']);
        $files = $this->findPostOriginalImages($limit);

        $processed = 0;
        $generated = 0;
        $generatedSmall = 0;
        $generatedMedium = 0;
        $skipped = 0;
        $errors = [];
        $samples = [];

        foreach ($files as $path) {
            $size = @getimagesize($path);
            if (!is_array($size)) {
                $errors[] = $this->toRelativePath($path) . ': Ошибка пересборки превью.';
                continue;
            }

            $srcWidth = (int)($size[0] ?? 0);
            $srcHeight = (int)($size[1] ?? 0);
            $mime = (string)($size['mime'] ?? '');
            if ($srcWidth <= 0 || $srcHeight <= 0 || !in_array($mime, ['image/jpeg', 'image/png', 'image/gif', 'image/webp'], true)) {
                $errors[] = $this->toRelativePath($path) . ': Некорректный формат файла.';
                continue;
            }

            $source = $this->loadThumbSourceImage($path, $mime);
            if (!$source) {
                $errors[] = $this->toRelativePath($path) . ': Не удалось открыть файл.';
                continue;
            }

            $fileChanged = false;
            foreach (['small', 'medium'] as $variant) {
                $variantPath = $this->buildThumbnailVariantPath($path, $variant);
                if (!$includeExisting && is_file($variantPath)) {
                    $skipped++;
                    continue;
                }

                $bounds = $this->resolveThumbnailBoundsForUtilities($variant);
                if ($bounds['width'] <= 0 && $bounds['height'] <= 0) {
                    $skipped++;
                    continue;
                }

                $target = $this->calculateThumbTargetSize(
                    $srcWidth,
                    $srcHeight,
                    $bounds['width'],
                    $bounds['height'],
                    (string)($this->config['image_thumb_resize_mode'] ?? 'max_side')
                );
                if ($target['width'] <= 0 || $target['height'] <= 0) {
                    $skipped++;
                    continue;
                }

                $thumb = imagecreatetruecolor($target['width'], $target['height']);
                if (!$thumb) {
                    $errors[] = $this->toRelativePath($path) . ': Не удалось создать превью файла.';
                    continue;
                }

                if (in_array($mime, ['image/png', 'image/webp', 'image/gif'], true)) {
                    imagealphablending($thumb, false);
                    imagesavealpha($thumb, true);
                    $transparent = imagecolorallocatealpha($thumb, 0, 0, 0, 127);
                    imagefilledrectangle($thumb, 0, 0, $target['width'], $target['height'], $transparent);
                }

                imagecopyresampled(
                    $thumb,
                    $source,
                    0,
                    0,
                    0,
                    0,
                    $target['width'],
                    $target['height'],
                    $srcWidth,
                    $srcHeight
                );

                $saved = $this->saveThumbImage($thumb, $variantPath, $mime, max(0, min(100, (int)($this->config['image_jpeg_quality'] ?? 90))));
                imagedestroy($thumb);
                if (!$saved) {
                    $errors[] = $this->toRelativePath($variantPath) . ': Не удалось сохранить превью.';
                    continue;
                }

                $generated++;
                if ($variant == 'small') {
                    $generatedSmall++;
                } else {
                    $generatedMedium++;
                }
                $fileChanged = true;
            }

            imagedestroy($source);

            if ($fileChanged) {
                $processed++;
                if (count($samples) < 10) {
                    $samples[] = $this->toRelativePath($path);
                }
            }
        }

        return [
            'directory' => 'uploads/posts',
            'found' => count($files),
            'processed' => $processed,
            'generated' => $generated,
            'generated_small' => $generatedSmall,
            'generated_medium' => $generatedMedium,
            'skipped' => $skipped,
            'errors_count' => count($errors),
            'errors' => array_slice($errors, 0, 25),
            'samples' => $samples,
            'duration_ms' => round((microtime(true) - $start) * 1000, 2),
            'include_existing' => $includeExisting,
        ];
    }

    private function findPostOriginalImages(int $limit = 0): array
    {
        $dir = ROOT_DIR . '/uploads/posts';
        if (!is_dir($dir)) {
            return [];
        }

        $allowed = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
        $files = [];
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $fileInfo) {
            if (!$fileInfo->isFile()) {
                continue;
            }

            $path = str_replace('\\', '/', $fileInfo->getPathname());
            $ext = strtolower((string)$fileInfo->getExtension());
            if (!in_array($ext, $allowed, true)) {
                continue;
            }
            if (preg_match('/__(small|medium)\.[a-z0-9]+$/i', $path)) {
                continue;
            }

            $files[] = $path;
            if ($limit > 0 && count($files) >= $limit) {
                break;
            }
        }

        sort($files);
        return $files;
    }

    private function resolveThumbnailBoundsForUtilities(string $variant): array
    {
        $modeKey = 'image_thumb_' . $variant . '_mode';
        $mode = (string)($this->config[$modeKey] ?? 'side');
        if ($mode === 'dimensions') {
            return [
                'width' => max(0, (int)($this->config['image_thumb_' . $variant . '_width'] ?? 0)),
                'height' => max(0, (int)($this->config['image_thumb_' . $variant . '_height'] ?? 0)),
            ];
        }

        $side = max(0, (int)($this->config['image_thumb_' . $variant . '_side'] ?? 0));
        return ['width' => $side, 'height' => $side];
    }

    private function calculateThumbTargetSize(int $srcWidth, int $srcHeight, int $maxWidth, int $maxHeight, string $mode = 'fit'): array
    {
        $mode = in_array($mode, ['max_side', 'width', 'height', 'fit'], true) ? $mode : 'fit';
        if ($mode === 'width' && $maxWidth > 0) {
            $ratio = min($maxWidth / $srcWidth, 1);
        } elseif ($mode === 'height' && $maxHeight > 0) {
            $ratio = min($maxHeight / $srcHeight, 1);
        } elseif ($mode === 'max_side') {
            $largestSide = max($srcWidth, $srcHeight);
            $limit = max($maxWidth, $maxHeight);
            $ratio = ($largestSide > 0 && $limit > 0) ? min($limit / $largestSide, 1) : 1;
        } else {
            $ratioW = $maxWidth > 0 ? ($maxWidth / $srcWidth) : 1;
            $ratioH = $maxHeight > 0 ? ($maxHeight / $srcHeight) : 1;
            $ratio = min($ratioW, $ratioH, 1);
        }

        return [
            'width' => max(1, (int)floor($srcWidth * $ratio)),
            'height' => max(1, (int)floor($srcHeight * $ratio)),
        ];
    }

    private function buildThumbnailVariantPath(string $path, string $variant): string
    {
        $dotPos = strrpos($path, '.');
        if ($dotPos === false) {
            return $path;
        }

        return substr($path, 0, $dotPos) . '__' . $variant . substr($path, $dotPos);
    }

    private function loadThumbSourceImage(string $path, string $mime)
    {
        return match ($mime) {
            'image/jpeg' => function_exists('imagecreatefromjpeg') ? @imagecreatefromjpeg($path) : false,
            'image/png' => function_exists('imagecreatefrompng') ? @imagecreatefrompng($path) : false,
            'image/gif' => function_exists('imagecreatefromgif') ? @imagecreatefromgif($path) : false,
            'image/webp' => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($path) : false,
            default => false,
        };
    }

    private function saveThumbImage($image, string $path, string $mime, int $jpegQuality): bool
    {
        return match ($mime) {
            'image/jpeg' => function_exists('imagejpeg') ? (bool)@imagejpeg($image, $path, $jpegQuality) : false,
            'image/png' => function_exists('imagepng') ? (bool)@imagepng($image, $path, max(0, min(9, (int)round((100 - $jpegQuality) * 9 / 100)))) : false,
            'image/gif' => function_exists('imagegif') ? (bool)@imagegif($image, $path) : false,
            'image/webp' => function_exists('imagewebp') ? (bool)@imagewebp($image, $path, $jpegQuality) : false,
            default => false,
        };
    }

    public function __destruct()
    {
        if ($this->mysql instanceof \Enix\Database\LegacyMysqliCompat) {
            $this->mysql->close();
        }
    }
}

