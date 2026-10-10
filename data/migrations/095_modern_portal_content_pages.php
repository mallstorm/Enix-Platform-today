<?php
/**
 * EnixCMS 2.3.34 — Modern Portal content pages.
 *
 * Миграция не меняет структуру БД и пользовательские данные.
 * Она дополняет контексты конструктора modern_portal для внутренних страниц
 * и очищает кэш шаблонов, чтобы новые стили/файлы сразу применились.
 */

$root = dirname(__DIR__, 2);
$builderFile = $root . '/data/template_builder.php';
$backupDir = $root . '/data/backups/modern_portal_content_pages_2334_' . date('Ymd_His');

$savePhpArray = static function (string $file, array $data): bool {
    $body = "<?php\n/**\n * EnixCMS - Конструктор шаблонов\n * Изменено: " . date('Y-m-d H:i:s') . "\n */\n\nreturn " . var_export($data, true) . ";\n";
    return (bool)file_put_contents($file, $body, LOCK_EX);
};

try {
    $builder = ['templates' => []];
    if (is_file($builderFile)) {
        if (!is_dir($backupDir)) {
            @mkdir($backupDir, 0755, true);
        }
        @copy($builderFile, $backupDir . '/template_builder.php.bak');
        $loaded = require $builderFile;
        if (is_array($loaded)) {
            $builder = $loaded;
        }
    }

    if (!isset($builder['templates']) || !is_array($builder['templates'])) {
        $builder['templates'] = [];
    }

    $contentOnly = [
        [
            'id' => 'main',
            'title' => 'Основной контент',
            'width' => '2fr',
            'blocks' => ['{content}'],
        ],
        [
            'id' => 'sidebar',
            'title' => 'Дополнительно',
            'width' => '1fr',
            'blocks' => ['{popular}', '{tags}', '{calendar}', '{categories}'],
        ],
    ];
    $wideContent = [
        [
            'id' => 'main',
            'title' => 'Контент без боковой колонки',
            'width' => '1fr',
            'blocks' => ['{content}'],
        ],
    ];
    $menuRow = ['enabled' => true, 'slots' => 8, 'mode' => 'auto', 'items' => []];

    $existing = $builder['templates']['modern_portal'] ?? [];
    if (!is_array($existing)) {
        $existing = [];
    }
    if (!isset($existing['contexts']) || !is_array($existing['contexts'])) {
        $existing['contexts'] = [];
    }

    foreach (['post', 'page', 'category', 'search', 'tag'] as $context) {
        if (empty($existing['contexts'][$context]) || !is_array($existing['contexts'][$context])) {
            $existing['contexts'][$context] = [
                'columns' => $contentOnly,
                'menu_row' => $menuRow,
                'updated_at' => date('Y-m-d H:i:s'),
            ];
        }
    }
    foreach (['login', 'register', 'user', 'pages', '404'] as $context) {
        if (empty($existing['contexts'][$context]) || !is_array($existing['contexts'][$context])) {
            $existing['contexts'][$context] = [
                'columns' => $wideContent,
                'menu_row' => $menuRow,
                'updated_at' => date('Y-m-d H:i:s'),
            ];
        }
    }

    $existing['updated_at'] = date('Y-m-d H:i:s');
    $builder['templates']['modern_portal'] = $existing;

    if (!is_dir(dirname($builderFile))) {
        @mkdir(dirname($builderFile), 0755, true);
    }
    if (!$savePhpArray($builderFile, $builder)) {
        throw new RuntimeException('Не удалось сохранить data/template_builder.php');
    }

    foreach ([$root . '/cache/templates', $root . '/cache/data', $root . '/data/cache/templates', $root . '/data/cache/views'] as $cacheDir) {
        if (!is_dir($cacheDir)) {
            continue;
        }
        $it = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($cacheDir, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($it as $item) {
            $item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
        }
    }

    return true;
} catch (Throwable $e) {
    error_log('[migration 095 modern_portal_content_pages] ' . $e->getMessage());
    return false;
}
