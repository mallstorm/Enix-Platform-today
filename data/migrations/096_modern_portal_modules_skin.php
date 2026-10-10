<?php
/**
 * EnixCMS 2.3.35 — Modern Portal modules skin.
 *
 * Миграция не меняет структуру БД и пользовательские данные.
 * Она добавляет контексты конструктора для форумных и marketplace-экранов,
 * чтобы новый шаблон корректно работал с модулями, и очищает кэш шаблонов.
 */

$root = dirname(__DIR__, 2);
$builderFile = $root . '/data/template_builder.php';
$backupDir = $root . '/data/backups/modern_portal_modules_skin_2335_' . date('Ymd_His');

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

    $wideContent = [
        [
            'id' => 'main',
            'title' => 'Модульный экран',
            'width' => '1fr',
            'blocks' => ['{content}'],
        ],
    ];
    $twoColumnContent = [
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
            'blocks' => ['{popular}', '{calendar}', '{categories}'],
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

    foreach ([
        'forum',
        'forum_section',
        'forum_topic',
        'forum_search',
        'forum_profile',
        'forum_compose',
        'marketplace',
        'marketplace_product',
        'marketplace_account',
        'marketplace_cart',
        'marketplace_checkout',
        'marketplace_seller',
        'marketplace_storefront',
    ] as $context) {
        if (empty($existing['contexts'][$context]) || !is_array($existing['contexts'][$context])) {
            $existing['contexts'][$context] = [
                'columns' => in_array($context, ['marketplace', 'marketplace_product'], true) ? $twoColumnContent : $wideContent,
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
    error_log('[migration 096 modern_portal_modules_skin] ' . $e->getMessage());
    return false;
}
