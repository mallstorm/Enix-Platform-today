<?php
/** Enix Platform 2.3.46n16 — robots.txt, SEO-политика, Yandex Clean-param, аудит и история версий. */
require_once __DIR__ . '/AdminToolBaseService.php';

class RobotsAdminService extends AdminToolBaseService
{
    private string $robotsFile;
    private string $robotsHistoryDir;

    public function __construct($config)
    {
        parent::__construct($config);
        $this->robotsFile = $this->rootDir . '/robots.txt';
        $this->robotsHistoryDir = $this->rootDir . '/data/robots_history';
    }

    public function robots($id = null): array {
        $message = '';
        $error = '';
        $content = '';
        $lastAction = '';

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            $action = (string)($_POST['modules_action'] ?? '');
            $lastAction = $action;
            $editorContent = $this->normalizeRobotsContent((string)($_POST['robots_content'] ?? ''));

            if ($action === 'save_robots_settings') {
                $saveSettings = $this->saveRobotsModuleSettings(!empty($_POST['use_seo_policy']));
                if (!empty($saveSettings['success'])) {
                    $message = 'Настройки генерации robots.txt сохранены.';
                    $content = $editorContent !== "\n" ? $editorContent : '';
                } else {
                    $error = (string)($saveSettings['error'] ?? 'Не удалось сохранить настройки robots.txt.');
                    $content = $editorContent !== "\n" ? $editorContent : '';
                }
            } elseif ($action === 'load_robots_to_editor') {
                $content = $this->readRobotsFile();
                $message = 'Текущий robots.txt выгружен в окно редактора.';
            } elseif ($action === 'generate_robots_template') {
                $content = $this->generateRobotsTemplate();
                $message = 'Сгенерирован шаблон robots.txt с учётом структуры CMS' . ($this->useSeoPolicyForGeneration() ? ' и SEO-политики.' : '. SEO-политика при генерации отключена.');
            } elseif ($action === 'compare_robots_file') {
                $content = $editorContent;
                $message = 'Сравнение подготовлено. Ниже показаны отличия окна редактора от текущего файла на хосте.';
            } else {
                $content = $editorContent;
            }

            if ($action === 'save_robots_file') {
                $newContent = $editorContent;
                if (mb_strlen($newContent, '8bit') > 200000) {
                    $error = 'Файл robots.txt слишком большой. Максимум 200 KB.';
                    $content = $newContent;
                } else {
                    $save = $this->saveRobotsFile($newContent, 'manual_save');
                    if (!empty($save['success'])) {
                        $message = 'robots.txt загружен на хост и сохранён. Перед сохранением создана резервная версия.';
                        $content = '';
                    } else {
                        $error = (string)($save['error'] ?? 'Не удалось сохранить robots.txt.');
                        $content = $newContent;
                    }
                }
            } elseif ($action === 'restore_robots_file') {
                $version = trim((string)($_POST['robots_version'] ?? ''));
                $restore = $this->restoreRobotsVersion($version);
                if (!empty($restore['success'])) {
                    $message = 'robots.txt восстановлен из резервной версии. Нажмите «Выгрузить в окно», чтобы загрузить его в редактор.';
                    $content = '';
                } else {
                    $error = (string)($restore['error'] ?? 'Не удалось восстановить robots.txt.');
                }
            } elseif ($action === 'delete_robots_version') {
                $version = trim((string)($_POST['robots_version'] ?? ''));
                $delete = $this->deleteRobotsVersion($version);
                if (!empty($delete['success'])) {
                    $message = 'Выбранная сохранённая версия robots.txt удалена.';
                    $content = '';
                } else {
                    $error = (string)($delete['error'] ?? 'Не удалось удалить выбранную версию robots.txt.');
                }
            }
        }

        $currentContent = $this->readRobotsFile();
        $auditSource = $content !== '' ? $content : $currentContent;
        $diffSource = $content !== '' ? $content : '';

        return [
            'modules' => $this->getModulesForView(),
            'robotsContent' => $content,
            'robotsCurrentContent' => $currentContent,
            'robotsHistory' => $this->getRobotsHistory(20),
            'robotsStatus' => $this->getRobotsStatus(),
            'robotsAudit' => $this->auditRobotsContent($auditSource),
            'robotsDiff' => $diffSource !== '' ? $this->diffRobotsContent($currentContent, $diffSource) : [],
            'robotsSettings' => $this->getRobotsModuleSettings(),
            'robotsSeoPolicy' => $this->currentSeoRobotsSettings(),
            'robotsLastAction' => $lastAction,
            'message' => $message,
            'error' => $error
        ];
    }

    private function generateRobotsTemplate(): string {
        $useSeoPolicy = $this->useSeoPolicyForGeneration();
        $settings = $useSeoPolicy ? $this->currentSeoRobotsSettings() : [
            'preset' => 'manual_robots_only',
            'robots_yandex_clean_param' => false,
            'clean_params' => [],
        ];

        $systemDirs = [
            'admin',
            'core',
            'data',
            'database',
            'cache',
            'install',
            'vendor',
            'backup',
            'backups',
            'extensions',
            'meta',
            'cron',
            'workers',
            'agents',
            'tools',
            'tests',
            'docs',
            'examples',
            '.git',
        ];

        $systemPaths = [
            '/api/',
            '/ajax/',
            '/webhook/',
            '/callback/',
            '/download/',
            '/attachment/',
            '/gallery/download/',
            '/forum/attachment/',
            '/marketplace/download/',
            '/trading/api/',
            '/trading/webhook/',
            '/iptv/*.m3u',
            '/assets/private/',
            '/uploads/private/',
            '/data/updates/',
            '/data/backups/',
            '/data/failover/',
            '/data/security/',
            '/data/keys/',
        ];

        $queryRules = [
            '/*?route=',
            '/*?print=',
            '/*?preview=',
            '/*?debug=',
            '/*?token=',
            '/*?session=',
            '/*?PHPSESSID=',
            '/*?download=',
            '/*?payment=',
            '/*?reply=',
        ];

        $preset = (string)($settings['preset'] ?? 'seo_balanced');
        if ($useSeoPolicy && in_array($preset, ['demo_dev', 'strict_antispam'], true)) {
            $queryRules = array_merge($queryRules, ['/*?q=', '/*?search=', '/*?sort=', '/*?filter=', '/*?view=', '/*?limit=']);
        }

        $commonDisallow = [];
        foreach ($systemDirs as $dir) {
            $commonDisallow[] = '/' . trim($dir, '/') . '/';
        }
        foreach ($systemPaths as $path) {
            $commonDisallow[] = $path;
        }
        foreach ($queryRules as $rule) {
            $commonDisallow[] = $rule;
        }
        $commonDisallow = $this->uniqueRobotsLines($commonDisallow);

        $siteUrl = trim((string)($this->config['site_url'] ?? ''));
        $sitemapLine = '';
        if ($siteUrl !== '') {
            $siteUrl = rtrim($siteUrl, '/');
            $sitemapLine = 'Sitemap: ' . $siteUrl . '/sitemap.xml';
        }

        $lines = [
            '# ENIX PLATFORM 2.3.46n16 — robots.txt',
            '# Сгенерировано Robots-модулем. Файл управляет обходом, а не безопасностью приватных данных.',
            '# Для удаления HTML-страниц из индекса используйте meta noindex / X-Robots-Tag в SEO-политике.',
            '',
            'User-agent: *',
        ];

        foreach ($commonDisallow as $path) {
            $lines[] = 'Disallow: ' . $path;
        }
        if ($sitemapLine !== '') {
            $lines[] = $sitemapLine;
        }

        $cleanParams = [];
        if ($useSeoPolicy && !empty($settings['robots_yandex_clean_param'])) {
            $cleanParams = $this->robotsCleanParams((array)($settings['clean_params'] ?? []));
        }

        if (!empty($cleanParams)) {
            $lines[] = '';
            $lines[] = '# Яндекс: тот же набор системных запретов + Clean-param для дублей с GET-параметрами.';
            $lines[] = 'User-agent: Yandex';
            foreach ($commonDisallow as $path) {
                $lines[] = 'Disallow: ' . $path;
            }
            $lines[] = 'Clean-param: ' . implode('&', $cleanParams);
            if ($sitemapLine !== '') {
                $lines[] = $sitemapLine;
            }
        }

        return implode("\n", $lines) . "\n";
    }

    private function getRobotsModuleSettings(): array {
        $module = (array)(($this->config['modules'] ?? [])['robots_manager'] ?? []);
        $settings = (array)($module['settings'] ?? []);
        return [
            'use_seo_policy' => array_key_exists('use_seo_policy', $settings) ? !empty($settings['use_seo_policy']) : true,
        ];
    }

    private function useSeoPolicyForGeneration(): bool {
        $settings = $this->getRobotsModuleSettings();
        if (empty($settings['use_seo_policy'])) {
            return false;
        }
        $nofollowModule = (array)(($this->config['modules'] ?? [])['nofollow_manager'] ?? []);
        if (array_key_exists('enabled', $nofollowModule) && empty($nofollowModule['enabled'])) {
            return false;
        }
        return true;
    }

    private function saveRobotsModuleSettings(bool $useSeoPolicy): array {
        $newConfig = $this->config;
        if (!isset($newConfig['modules']) || !is_array($newConfig['modules'])) {
            $newConfig['modules'] = [];
        }
        if (!isset($newConfig['modules']['robots_manager']) || !is_array($newConfig['modules']['robots_manager'])) {
            $newConfig['modules']['robots_manager'] = [];
        }
        if (!isset($newConfig['modules']['robots_manager']['settings']) || !is_array($newConfig['modules']['robots_manager']['settings'])) {
            $newConfig['modules']['robots_manager']['settings'] = [];
        }

        $newConfig['modules']['robots_manager']['settings']['use_seo_policy'] = $useSeoPolicy;
        $newConfig['modules']['robots_manager']['updated_at'] = date('Y-m-d H:i:s');

        try {
            \Enix\Core\ConfigVault::save($newConfig, $this->dataDir);
            $this->config = $newConfig;
            $GLOBALS['config'] = $newConfig;
            return ['success' => true];
        } catch (\Throwable $e) {
            return ['success' => false, 'error' => 'Не удалось сохранить настройки Robots-модуля: ' . $e->getMessage()];
        }
    }

    private function currentSeoRobotsSettings(): array {
        $defaults = [
            'preset' => 'seo_balanced',
            'robots_yandex_clean_param' => true,
            'clean_params' => ['utm_source','utm_medium','utm_campaign','utm_term','utm_content','utm_id','yclid','gclid','fbclid','_openstat','from','ref','reply','preview','debug','token','session','PHPSESSID','sort','view','limit','filter','download','payment'],
        ];
        $module = (array)(($this->config['modules'] ?? [])['nofollow_manager'] ?? []);
        if (array_key_exists('enabled', $module) && empty($module['enabled'])) {
            return [
                'preset' => 'seo_policy_off',
                'robots_yandex_clean_param' => false,
                'clean_params' => [],
            ];
        }

        $settings = (array)($module['settings'] ?? ($this->config['nofollow_module'] ?? []));
        $settings = array_replace_recursive($defaults, $settings);
        $settings['robots_yandex_clean_param'] = !empty($settings['robots_yandex_clean_param']);
        $settings['clean_params'] = $this->robotsCleanParams((array)($settings['clean_params'] ?? []));
        return $settings;
    }

    private function robotsCleanParams(array $params): array {
        $result = [];
        foreach ($params as $param) {
            $param = trim((string)$param);
            if ($param === '' || !preg_match('/^[A-Za-z0-9_.\-*]+$/', $param)) {
                continue;
            }
            if (str_ends_with($param, '*')) {
                if ($param === 'utm_*') {
                    foreach (['utm_source','utm_medium','utm_campaign','utm_term','utm_content','utm_id'] as $utm) {
                        $result[$utm] = $utm;
                    }
                }
                continue;
            }
            $result[$param] = $param;
            if (count($result) >= 80) {
                break;
            }
        }

        return array_values($result);
    }

    private function readRobotsFile(): string {
        if (!is_file($this->robotsFile)) {
            return "User-agent: *\nDisallow:\n";
        }

        $content = (string)@file_get_contents($this->robotsFile);
        return $this->normalizeRobotsContent($content);
    }

    private function normalizeRobotsContent(string $content): string {
        $content = str_replace("\xEF\xBB\xBF", '', $content);
        $content = str_replace(["\r\n", "\r"], "\n", $content);
        return rtrim($content, "\n") . "\n";
    }

    private function saveRobotsFile(string $content, string $reason): array {
        if (!is_dir($this->robotsHistoryDir) && !@mkdir($this->robotsHistoryDir, 0755, true) && !is_dir($this->robotsHistoryDir)) {
            return ['success' => false, 'error' => 'Не удалось создать директорию истории robots.txt.'];
        }

        $current = is_file($this->robotsFile) ? (string)@file_get_contents($this->robotsFile) : '';
        $current = $this->normalizeRobotsContent($current);
        $content = $this->normalizeRobotsContent($content);

        if ($current !== '' && $current !== $content) {
            $this->createRobotsSnapshot($current, 'before_' . $reason);
        }

        $written = @file_put_contents($this->robotsFile, $content, LOCK_EX);
        if ($written === false) {
            return ['success' => false, 'error' => 'Не удалось записать robots.txt на диск.'];
        }

        $this->createRobotsSnapshot($content, 'after_' . $reason);
        $this->pruneRobotsHistory(25);

        return ['success' => true];
    }

    private function restoreRobotsVersion(string $versionFile): array {
        if (!preg_match('/^[a-zA-Z0-9._-]+\.txt$/', $versionFile)) {
            return ['success' => false, 'error' => 'Некорректный идентификатор версии robots.txt.'];
        }

        $historyReal = realpath($this->robotsHistoryDir);
        if ($historyReal === false) {
            return ['success' => false, 'error' => 'История robots.txt не найдена.'];
        }

        $candidate = $historyReal . DIRECTORY_SEPARATOR . $versionFile;
        $candidateReal = realpath($candidate);
        if ($candidateReal === false || !str_starts_with($candidateReal, $historyReal . DIRECTORY_SEPARATOR)) {
            return ['success' => false, 'error' => 'Версия robots.txt не найдена.'];
        }

        $content = @file_get_contents($candidateReal);
        if (!is_string($content)) {
            return ['success' => false, 'error' => 'Не удалось прочитать выбранную версию robots.txt.'];
        }

        return $this->saveRobotsFile($content, 'restore');
    }

    private function deleteRobotsVersion(string $versionFile): array {
        if (!preg_match('/^[a-zA-Z0-9._-]+\.txt$/', $versionFile)) {
            return ['success' => false, 'error' => 'Некорректный идентификатор версии robots.txt.'];
        }

        $historyReal = realpath($this->robotsHistoryDir);
        if ($historyReal === false) {
            return ['success' => false, 'error' => 'История robots.txt не найдена.'];
        }

        $candidate = $historyReal . DIRECTORY_SEPARATOR . $versionFile;
        $candidateReal = realpath($candidate);
        if ($candidateReal === false || !str_starts_with($candidateReal, $historyReal . DIRECTORY_SEPARATOR)) {
            return ['success' => false, 'error' => 'Версия robots.txt не найдена.'];
        }

        if (!is_file($candidateReal)) {
            return ['success' => false, 'error' => 'Файл версии robots.txt отсутствует.'];
        }

        if (!@unlink($candidateReal)) {
            return ['success' => false, 'error' => 'Не удалось удалить файл версии robots.txt.'];
        }

        return ['success' => true];
    }

    private function createRobotsSnapshot(string $content, string $reason): void {
        if (!is_dir($this->robotsHistoryDir)) {
            return;
        }

        $slugReason = preg_replace('/[^a-z0-9_-]+/i', '_', strtolower($reason));
        if (!is_string($slugReason) || $slugReason === '') {
            $slugReason = 'snapshot';
        }

        try {
            $suffix = strtoupper(bin2hex(random_bytes(3)));
        } catch (\Throwable $e) {
            $suffix = strtoupper(substr(sha1((string)microtime(true)), 0, 6));
        }

        $fileName = date('Ymd_His') . '_' . $slugReason . '_' . $suffix . '.txt';
        @file_put_contents($this->robotsHistoryDir . '/' . $fileName, $content, LOCK_EX);
    }

    private function getRobotsHistory(int $limit = 20): array {
        if (!is_dir($this->robotsHistoryDir)) {
            return [];
        }

        $items = [];
        foreach ((array)glob($this->robotsHistoryDir . '/*.txt') as $path) {
            $mtime = @filemtime($path);
            if ($mtime === false) {
                $mtime = time();
            }
            $name = basename($path);
            $items[] = [
                'file' => $name,
                'created_at' => date('Y-m-d H:i:s', (int)$mtime),
                'size' => (int)@filesize($path),
                'size_human' => $this->formatBytes((int)@filesize($path)),
            ];
        }

        usort($items, static fn(array $a, array $b): int => strcmp((string)$b['created_at'], (string)$a['created_at']));
        return array_slice($items, 0, max(1, $limit));
    }

    private function pruneRobotsHistory(int $maxFiles): void {
        $maxFiles = max(3, $maxFiles);
        $files = (array)glob($this->robotsHistoryDir . '/*.txt');
        if (count($files) <= $maxFiles) {
            return;
        }

        usort($files, static function (string $a, string $b): int {
            $aM = (int)@filemtime($a);
            $bM = (int)@filemtime($b);
            return $bM <=> $aM;
        });

        $toDelete = array_slice($files, $maxFiles);
        foreach ($toDelete as $path) {
            @unlink($path);
        }
    }

    private function getRobotsStatus(): array {
        $exists = is_file($this->robotsFile);
        $content = $this->readRobotsFile();
        $seoSettings = $this->currentSeoRobotsSettings();
        $robotsSettings = $this->getRobotsModuleSettings();
        $siteUrl = trim((string)($this->config['site_url'] ?? ''));
        $sitemapUrl = $siteUrl !== '' ? rtrim($siteUrl, '/') . '/sitemap.xml' : '';
        $fileWritable = $exists ? is_writable($this->robotsFile) : is_writable($this->rootDir);
        $history = $this->getRobotsHistory(100);

        return [
            'exists' => $exists,
            'writable' => $fileWritable,
            'size_human' => $exists ? $this->formatBytes((int)@filesize($this->robotsFile)) : '0 B',
            'updated_at' => $exists ? date('Y-m-d H:i:s', (int)@filemtime($this->robotsFile)) : 'не создан',
            'history_count' => count($history),
            'seo_policy_active' => $this->useSeoPolicyForGeneration(),
            'use_seo_policy' => !empty($robotsSettings['use_seo_policy']),
            'seo_preset' => $this->seoPresetLabel((string)($seoSettings['preset'] ?? 'seo_balanced')),
            'clean_param_count' => count((array)($seoSettings['clean_params'] ?? [])),
            'sitemap_url' => $sitemapUrl,
            'has_sitemap' => $sitemapUrl !== '' && stripos($content, 'Sitemap:') !== false,
            'path' => 'robots.txt',
        ];
    }

    private function auditRobotsContent(string $content): array {
        $content = $this->normalizeRobotsContent($content);
        $items = [];
        $add = static function (array &$items, string $level, string $title, string $text): void {
            $items[] = ['level' => $level, 'title' => $title, 'text' => $text];
        };

        if (preg_match('/^\s*Disallow:\s*\/\s*$/mi', $content)) {
            $add($items, 'danger', 'Полное закрытие сайта', 'В robots.txt найдено Disallow: /. На боевом сайте это может закрыть весь сайт от обхода.');
        }
        if (!preg_match('/^\s*Sitemap:\s*\S+/mi', $content)) {
            $add($items, 'warning', 'Не указан Sitemap', 'Рекомендуется добавить Sitemap: https://site.ru/sitemap.xml, чтобы роботы быстрее находили карту сайта.');
        }
        foreach (['/data/','/database/','/core/','/vendor/','/install/','/admin/'] as $path) {
            if (!$this->hasDisallow($content, $path)) {
                $add($items, in_array($path, ['/data/','/database/'], true) ? 'danger' : 'warning', 'Не закрыт системный путь ' . $path, 'Путь лучше закрыть в robots.txt. Для приватных данных robots.txt не заменяет серверную защиту, но снижает риск обхода добросовестными роботами.');
            }
        }
        foreach (['/cron/','/workers/','/agents/','/tools/','/tests/','/docs/','/examples/','/meta/'] as $path) {
            if (!$this->hasDisallow($content, $path)) {
                $add($items, 'info', 'Можно закрыть служебный путь ' . $path, 'Если папка есть или появится позже, её лучше не отдавать поисковым роботам как публичный контент.');
            }
        }
        $assetsUploadsClosedWhole = preg_match('/^\s*Disallow:\s*\/(?:assets|uploads)\/(?:\s*(?:#.*)?$|\*\s*(?:#.*)?$)/mi', $content);
        if ($assetsUploadsClosedWhole) {
            $add($items, 'warning', 'Публичные assets/uploads закрыты целиком', 'Не закрывайте /assets/ и /uploads/ целиком, если оттуда грузятся CSS, JS, изображения и публичные медиа. Безопасно закрывать только приватные подпапки: /assets/private/ и /uploads/private/.');
        }
        if (preg_match('/^\s*Disallow:\s*(\/page\/|\/paged\/|\/page-|\/paged-|\/\*\?page=|\/\*\?paged=|\/\*\?offset=)/mi', $content)) {
            $add($items, 'warning', 'Пагинация закрывается через robots.txt', 'Для /page/2, /page/3 и ?page=2 лучше noindex, follow через SEO-политику, чтобы робот видел ссылки дальше, но не индексировал страницы пагинации.');
        }
        if (preg_match('/^\s*Noindex\s*:/mi', $content) || preg_match('/^\s*Disallow:\s*.*noindex/mi', $content)) {
            $add($items, 'warning', 'noindex внутри robots.txt', 'noindex в robots.txt не является надёжной современной практикой. Для HTML используйте meta robots, для файлов — X-Robots-Tag.');
        }

        $yandexBlock = $this->extractUserAgentBlock($content, 'Yandex');
        if ($yandexBlock !== '' && stripos($yandexBlock, 'Clean-param:') !== false && stripos($yandexBlock, 'Disallow:') === false) {
            $add($items, 'danger', 'Yandex-группа без Disallow', 'Если отдельный блок User-agent: Yandex содержит только Clean-param, Яндекс может не получить системные запреты из общего блока. Нужно дублировать Disallow в Yandex-группе.');
        }
        if ($this->useSeoPolicyForGeneration() && stripos($content, 'Clean-param:') === false) {
            $add($items, 'info', 'Clean-param Яндекса не найден', 'SEO-политика активна, но в robots.txt нет Clean-param. При генерации через Robots-модуль он будет добавлен автоматически.');
        }

        $userAgents = [];
        if (preg_match_all('/^\s*User-agent:\s*([^\n#]+)/mi', $content, $m)) {
            foreach ($m[1] as $ua) {
                $ua = mb_strtolower(trim((string)$ua));
                $userAgents[$ua] = ($userAgents[$ua] ?? 0) + 1;
            }
        }
        foreach ($userAgents as $ua => $count) {
            if ($count > 1) {
                $add($items, 'warning', 'Дублируется User-agent: ' . $ua, 'Одинаковые группы лучше объединить, чтобы правила были понятнее и не конфликтовали.');
            }
        }

        if (empty($items)) {
            $add($items, 'ok', 'Критичных конфликтов не найдено', 'Файл выглядит аккуратно: есть системные запреты, нет грубого закрытия пагинации через robots.txt, структура подходит для работы с SEO-политикой.');
        }

        return $items;
    }

    private function diffRobotsContent(string $current, string $draft): array {
        $currentLines = explode("\n", rtrim($this->normalizeRobotsContent($current), "\n"));
        $draftLines = explode("\n", rtrim($this->normalizeRobotsContent($draft), "\n"));
        $currentSet = array_fill_keys($currentLines, true);
        $draftSet = array_fill_keys($draftLines, true);
        $added = [];
        $removed = [];

        foreach ($draftLines as $line) {
            if (!isset($currentSet[$line])) {
                $added[] = $line;
            }
            if (count($added) >= 60) {
                break;
            }
        }
        foreach ($currentLines as $line) {
            if (!isset($draftSet[$line])) {
                $removed[] = $line;
            }
            if (count($removed) >= 60) {
                break;
            }
        }

        return [
            'added' => $added,
            'removed' => $removed,
            'same' => empty($added) && empty($removed),
        ];
    }

    private function hasDisallow(string $content, string $path): bool {
        $quoted = preg_quote($path, '/');
        return (bool)preg_match('/^\s*Disallow:\s*' . $quoted . '\s*$/mi', $content);
    }

    private function extractUserAgentBlock(string $content, string $agent): string {
        $lines = preg_split('/\n/', $this->normalizeRobotsContent($content));
        $capture = false;
        $block = [];
        foreach ($lines as $line) {
            if (preg_match('/^\s*User-agent:\s*(.+)$/i', $line, $m)) {
                $ua = trim((string)$m[1]);
                if ($capture && strcasecmp($ua, $agent) !== 0) {
                    break;
                }
                $capture = strcasecmp($ua, $agent) === 0;
            }
            if ($capture) {
                $block[] = $line;
            }
        }
        return implode("\n", $block);
    }

    private function seoPresetLabel(string $preset): string {
        $labels = [
            'seo_balanced' => 'Сбалансированный SEO',
            'public_content' => 'Публичный контент',
            'catalog_marketplace' => 'Каталог / маркетплейс',
            'forum_community' => 'Форум / сообщество',
            'vertical_leads' => 'Вертикали и заявки',
            'trading_algo_portfolio' => 'Трейдинг / Algo Portfolio',
            'private_portal' => 'Закрытый портал',
            'demo_dev' => 'Демо / разработка',
            'strict_antispam' => 'Строгий антиспам',
            'custom' => 'Пользовательский режим',
            'seo_policy_off' => 'SEO-политика выключена',
            'manual_robots_only' => 'Только Robots-модуль',
        ];
        return $labels[$preset] ?? $preset;
    }

    private function uniqueRobotsLines(array $lines): array {
        $result = [];
        foreach ($lines as $line) {
            $line = trim((string)$line);
            if ($line === '') {
                continue;
            }
            $result[$line] = $line;
        }
        return array_values($result);
    }
}
