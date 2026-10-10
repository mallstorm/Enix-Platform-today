<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/core/Modules/TemplateDisplayCatalog.php';

use Enix\Modules\TemplateDisplayCatalog;

$root = dirname(__DIR__);
$templatesDir = $root . '/templates';
$errors = [];
$technicalPattern = '/^[a-z0-9]+(?:_[a-z0-9]+)+$/';

$dirs = scandir($templatesDir) ?: [];
foreach ($dirs as $slug) {
    if ($slug === '.' || $slug === '..' || $slug === 'errors' || str_starts_with($slug, '_')) {
        continue;
    }
    if (!is_dir($templatesDir . '/' . $slug) || !is_file($templatesDir . '/' . $slug . '/layout.php')) {
        continue;
    }
    $title = TemplateDisplayCatalog::title($slug, $templatesDir);
    if ($title === '' || preg_match($technicalPattern, $title)) {
        $errors[] = $slug . ' => ' . $title;
    }
}

$expectedPages = [
    'trading_portfolio' => 'Алго-портфель',
    'cinema_catalog' => 'КиноКаталог',
    'm3u_portal' => 'M3U-портал',
    'medical_clinic' => 'Медицинская клиника',
    'portfolio' => 'Фото-портфолио',
    'video_portal' => 'Видеопортал',
    'properties' => 'Каталог недвижимости',
    'saas_landing' => 'Лендинг ИИ-сервиса',
    'festival' => 'Творческий фестиваль',
];
foreach ($expectedPages as $page => $expected) {
    $actual = TemplateDisplayCatalog::adminPageTitle($page);
    if ($actual !== $expected) {
        $errors[] = 'page ' . $page . ': expected ' . $expected . ', got ' . var_export($actual, true);
    }
}

$settings = (string)file_get_contents($root . '/admin/controllers/SettingsController.php');
$settingsView = (string)file_get_contents($root . '/admin/views/settings/index.php');
$adminIndex = (string)file_get_contents($root . '/admin/index.php');
if (!str_contains($settings, 'TemplateDisplayCatalog::titlesFor')) {
    $errors[] = 'SettingsController does not use central display catalog.';
}
if (!str_contains($settingsView, 'Активный шаблон или вертикаль')) {
    $errors[] = 'Settings selector label was not updated.';
}
if (!str_contains($adminIndex, "'trading_portfolio' => 'Алго-портфель'")) {
    $errors[] = 'trading_portfolio page title is not translated.';
}

if ($errors !== []) {
    fwrite(STDERR, "FAILED\n- " . implode("\n- ", $errors) . "\n");
    exit(1);
}

echo 'OK: Russian template/vertical display names cover all installed templates and vertical admin pages.' . PHP_EOL;
