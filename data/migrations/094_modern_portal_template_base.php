<?php
/**
 * EnixCMS 2.3.33 — первая тема новой линейки: Современный портал.
 *
 * Миграция не меняет БД. Она добавляет безопасную стартовую раскладку
 * конструктора для modern_portal, чтобы главная сразу получила правый
 * сайдбар с календарём/популярным, как в макете.
 */

$root = dirname(__DIR__, 2);
$builderFile = $root . '/data/template_builder.php';
$backupDir = $root . '/data/backups/modern_portal_template_2333_' . date('Ymd_His');

$savePhpArray = static function (string $file, array $data): bool {
    $body = "<?php\n/**\n * EnixCMS - Конструктор шаблонов\n * Изменено: " . date('Y-m-d H:i:s') . "\n */\n\nreturn " . var_export($data, true) . ";\n";
    return (bool)file_put_contents($file, $body);
};

try {
    if (!is_dir($root . '/data')) {
        mkdir($root . '/data', 0755, true);
    }

    $builder = ['templates' => []];
    if (is_file($builderFile)) {
        if (!is_dir($backupDir)) {
            mkdir($backupDir, 0755, true);
        }
        copy($builderFile, $backupDir . '/template_builder.php.bak');
        $loaded = require $builderFile;
        if (is_array($loaded)) {
            $builder = $loaded;
        }
    }
    if (!isset($builder['templates']) || !is_array($builder['templates'])) {
        $builder['templates'] = [];
    }

    $modernColumns = [
        [
            'id' => 'main',
            'title' => 'Портальная главная',
            'width' => '2fr',
            'blocks' => ['{content}'],
        ],
        [
            'id' => 'sidebar',
            'title' => 'Правая колонка портала',
            'width' => '1fr',
            'blocks' => ['{calendar}', '{popular}', '{gallery}', '{categories}'],
        ],
    ];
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
            'blocks' => ['{popular}', '{tags}', '{calendar}', '{profile}'],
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
    $existing['contexts']['home'] = $existing['contexts']['home'] ?? [
        'columns' => $modernColumns,
        'menu_row' => $menuRow,
        'updated_at' => date('Y-m-d H:i:s'),
    ];
    foreach (['post', 'page', 'category', 'search'] as $context) {
        if (empty($existing['contexts'][$context]) || !is_array($existing['contexts'][$context])) {
            $existing['contexts'][$context] = [
                'columns' => $contentOnly,
                'menu_row' => $menuRow,
                'updated_at' => date('Y-m-d H:i:s'),
            ];
        }
    }
    $existing['columns'] = $existing['columns'] ?? $modernColumns;
    $existing['menu_row'] = $existing['menu_row'] ?? $menuRow;
    $existing['updated_at'] = date('Y-m-d H:i:s');
    $builder['templates']['modern_portal'] = $existing;

    if (!$savePhpArray($builderFile, $builder)) {
        throw new RuntimeException('Не удалось сохранить data/template_builder.php');
    }

    foreach ([$root . '/data/cache/templates', $root . '/data/cache/views'] as $cacheDir) {
        if (!is_dir($cacheDir)) {
            continue;
        }
        $it = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($cacheDir, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($it as $file) {
            $file->isDir() ? @rmdir($file->getPathname()) : @unlink($file->getPathname());
        }
    }

    return true;
} catch (Throwable $e) {
    error_log('[migration 094 modern_portal_template_base] ' . $e->getMessage());
    return false;
}
