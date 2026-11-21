<?php
$root = dirname(__DIR__);
$checks = [
    'admin/services/NofollowAdminService.php' => [
        'Сбалансированный SEO',
        'Пагинация защищена правильно',
        'pagination_pages',
        'page/2',
        'noindex, но ссылки остаются follow',
    ],
    'admin/views/seo/nofollow.php' => [
        'После применения:',
        'Пагинация списков: /page/2, /page/3, ?page=2',
    ],
    'core/Controllers/BaseController.php' => [
        'pagination_pages',
        'isRuntimePaginationUrl',
        'pagenum',
        'X-Robots-Tag',
        'isIndexableRuntimeUrl',
    ],
    'admin/services/RobotsAdminService.php' => [
        'User-agent: Yandex',
        'Clean-param',
        'robots_yandex_clean_param',
    ],
    'core/Controllers/SitemapController.php' => [
        'isIndexableRuntimeUrl',
    ],
];

foreach ($checks as $file => $needles) {
    $path = $root . '/' . $file;
    if (!is_file($path)) {
        fwrite(STDERR, "Missing file: {$file}
");
        exit(1);
    }
    $content = (string)file_get_contents($path);
    foreach ($needles as $needle) {
        if (strpos($content, $needle) === false) {
            fwrite(STDERR, "Missing marker '{$needle}' in {$file}
");
            exit(1);
        }
    }
}

$view = (string)file_get_contents($root . '/admin/views/seo/nofollow.php');
$forbidden = [
    'Справка по текущему пресету',
    'Открывается для индексации',
    'Ограничивается / закрывается',
    'nf-guide-card',
    'nf-guide-grid',
    'nf-pagination-note',
];
foreach ($forbidden as $needle) {
    if (strpos($view, $needle) !== false) {
        fwrite(STDERR, "Forbidden large help marker remains: {$needle}
");
        exit(1);
    }
}

echo "SEO presets compact pagination static smoke OK
";
