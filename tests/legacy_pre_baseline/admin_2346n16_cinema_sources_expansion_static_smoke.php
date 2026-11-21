<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$files = [
    'core/Services/CinemaCatalogContentService.php',
    'core/Services/CinemaCatalogPlayerResolver.php',
    'admin/services/CinemaCatalogSourceCheckService.php',
    'admin/services/CinemaCatalogAdminWorkspaceService.php',
    'admin/services/CinemaCatalogImportService.php',
    'admin/views/cinema_catalog/index.php',
    'templates/cinema_catalog/layout.php',
    'data/migrations/108_cinema_catalog_sources_expansion.sql',
];
foreach ($files as $file) {
    if (!is_file($root . '/' . $file)) {
        fwrite(STDERR, "Missing {$file}\n");
        exit(1);
    }
}
$service = (string)file_get_contents($root . '/core/Services/CinemaCatalogContentService.php');
$workspace = (string)file_get_contents($root . '/admin/services/CinemaCatalogAdminWorkspaceService.php');
$checker = (string)file_get_contents($root . '/admin/services/CinemaCatalogSourceCheckService.php');
$view = (string)file_get_contents($root . '/admin/views/cinema_catalog/index.php');
$layout = (string)file_get_contents($root . '/templates/cinema_catalog/layout.php');
$migration = (string)file_get_contents($root . '/data/migrations/108_cinema_catalog_sources_expansion.sql');
$needles = [
    $service => ['normalizeSourceType', 'source_role', 'storage_type', 'providerEmbedUrl', 'subtitles_json'],
    $workspace => ['Видеопровайдер', 'source_roles', 'storage_types'],
    $checker => ['checkHls', 'checkDash', 'checkVideoFile', 'checkEmbed', 'last_check_status'],
    $view => ['source_type', 'storage_type', 'Embed URL / iframe-код', 'DRM JSON'],
    $layout => ['hls.js', 'dashjs', 'data-source-type', 'playSource'],
    $migration => ['ADD COLUMN `source_type`', 'ADD COLUMN `storage_type`', 'ADD COLUMN `source_role`', 'idx_cinema_source_type_role'],
];
foreach ($needles as $body => $items) {
    foreach ($items as $needle) {
        if (strpos($body, $needle) === false) {
            fwrite(STDERR, "Missing marker: {$needle}\n");
            exit(1);
        }
    }
}
echo "admin 2.3.46n16 cinema sources expansion static smoke ok\n";
