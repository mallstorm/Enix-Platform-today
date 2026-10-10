<?php
$root = dirname(__DIR__);

$adminController = (string)file_get_contents($root . '/admin/controllers/SpecializedTemplateController.php');
$adminIndex = (string)file_get_contents($root . '/admin/index.php');
$catalog = (string)file_get_contents($root . '/admin/views/templates/index.php');
$registry = (string)file_get_contents($root . '/core/Modules/TemplateContentRegistry.php');
$form = (string)file_get_contents($root . '/admin/views/template_modules/form.php');
$router = (string)file_get_contents($root . '/core/Core/Router.php');
$publicController = (string)file_get_contents($root . '/core/Controllers/ShowcaseController.php');
$publicView = (string)file_get_contents($root . '/templates/default/showcase/view.php');
$helpers = (string)file_get_contents($root . '/templates/_showcase/helpers.php');
$aureaHome = (string)file_get_contents($root . '/templates/aurea_architecture/home/index.php');
$ecoHome = (string)file_get_contents($root . '/templates/eco_artisan/home/index.php');
$aiHome = (string)file_get_contents($root . '/templates/ai_nova/home/index.php');
$festivalHome = (string)file_get_contents($root . '/templates/creative_festival/home/index.php');
$migration = (string)file_get_contents($root . '/data/migrations/008_showcase_items.sql');

$standardThemes = [
    'default','blog_story','news_pulse','magazine_grid','market_hub',
    'minimal_line','atelier_frame','silver_core','ocean_depth','ember_news',
];

$checks = [
    'public showcase route registered' =>
        str_contains($router, "preg_match('#^showcase/(\\d+)$#'") &&
        str_contains($router, "ShowcaseController::class, 'viewAction'"),
    'portable route supported by router' =>
        str_contains($router, "\$_GET['route']"),
    'public detail controller exists' =>
        str_contains($publicController, 'class ShowcaseController extends BaseController') &&
        str_contains($publicController, 'resolveEmbedUrl') &&
        str_contains($publicController, 'isLocalVideo'),
    'public detail view has video player and iframe embed' =>
        str_contains($publicView, '<video controls') &&
        str_contains($publicView, '<iframe src='),
    'public detail view has full-screen photo lightbox' =>
        str_contains($publicView, 'data-showcase-lightbox') &&
        str_contains($publicView, 'data-showcase-lightbox-open'),
    'admin upload supports safe images' =>
        str_contains($adminController, "'image/jpeg' => 'jpg'") &&
        str_contains($adminController, "'image/png' => 'png'") &&
        str_contains($adminController, "'image/webp' => 'webp'"),
    'admin upload supports local video' =>
        str_contains($adminController, "'video/mp4' => 'mp4'") &&
        str_contains($adminController, "'video/webm' => 'webm'") &&
        str_contains($adminController, '150 * 1024 * 1024'),
    'admin upload form uses multipart' =>
        str_contains($form, 'enctype="multipart/form-data"') &&
        str_contains($form, 'name="image_upload"') &&
        str_contains($form, 'name="video_upload"'),
    'migration 008 creates showcase table' =>
        str_contains($migration, 'CREATE TABLE IF NOT EXISTS `{prefix}showcase_items`'),
    'front helpers link real showcase rows to detail route' =>
        str_contains($helpers, "url('showcase/' . \$id)") &&
        str_contains($helpers, '$showcaseDetailUrl') &&
        str_contains($helpers, 'showcaseItemImage'),
    'dynamic content registry links to specialized CRUD modules' =>
        str_contains($registry, '?page=portfolio') &&
        str_contains($registry, '?page=video_portal') &&
        str_contains($registry, '?page=components&action=marketplace') &&
        str_contains($registry, 'Добавить фотографию') &&
        str_contains($registry, 'Добавить видео'),
    'architecture cards link to showcase details' =>
        str_contains($aureaHome, '$showcaseDetailUrl($post'),
    'eco shop links to marketplace product details' =>
        str_contains($ecoHome, "post['detail_url']"),
    'AI and festival cards link to detail pages where appropriate' =>
        str_contains($aiHome, '$showcaseDetailUrl($row') &&
        str_contains($festivalHome, '$showcaseDetailUrl($row'),
    'specialized pages registered dynamically while generic showcase menu is hidden' =>
        str_contains($registry, '?page=portfolio') &&
        str_contains($registry, '?page=video_portal') &&
        str_contains($registry, '?page=properties') &&
        str_contains($registry, '?page=saas_landing') &&
        str_contains($registry, '?page=festival') &&
        !str_contains($adminIndex, "['title' => 'Showcase-контент'"),
];

foreach ($standardThemes as $theme) {
    $checks["standard preview exists: {$theme}"] =
        is_file($root . '/templates/' . $theme . '/preview.jpg') &&
        str_contains($catalog, "../templates/{$theme}/preview.jpg");
}

foreach ($checks as $label => $ok) {
    if (!$ok) {
        fwrite(STDERR, "FAIL: {$label}\n");
        exit(1);
    }
}

echo "SHOWCASE FULL INTEGRATION CURRENT STATIC SMOKE: PASS\n";
