<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$errors = [];
$read = static fn(string $path): string => is_file($path) ? (string)file_get_contents($path) : '';
$expect = static function (bool $condition, string $message) use (&$errors): void { if (!$condition) $errors[] = $message; };
$contains = static function (string $source, string $needle, string $message) use ($expect): void { $expect($source !== '' && str_contains($source, $needle), $message); };

$wrapper = $read($root . '/admin/views/templates/builder.php');
$studio = $read($root . '/admin/views/templates/builder_studio.php');
$js = $read($root . '/admin/assets/js/layout-composer.js');
$css = $read($root . '/admin/assets/css/layout-composer.css');

$expect(str_contains($wrapper, 'layout-composer.css?v=R58F1') || str_contains($wrapper, 'layout-composer.css?v=R59F1') || str_contains($wrapper, 'layout-composer.css?v=U5'), 'R54+ CSS cache marker missing');
$contains($studio, 'Единый конструктор · схема 5', 'unified constructor heading missing');
$contains($studio, '<h3>Структуры макета</h3>', 'structures-only library title missing');
$contains($studio, 'Содержимое колонок добавляется кнопкой «+» непосредственно на холсте.', 'canvas insertion hint missing');
$contains($studio, 'id="composer-block-drawer"', 'on-canvas block drawer missing');
$contains($studio, 'id="composer-token-drawer-list"', 'drawer token list missing');
$contains($js, "actionButton('+', 'Добавить блок', () => openPalette(path)", 'column add-block action missing');
$contains($js, "empty.textContent = '+ Добавить первый блок'", 'empty column add-block action missing');
$contains($js, 'function openPalette(path)', 'block drawer controller missing');
$contains($js, 'if (!root || !canvas || !form || !output) return;', 'Studio boot guard must not depend on optional drawer nodes');
$contains($css, '.studio-library-tools > details:only-child', 'single remaining library tool does not span full width');

foreach (['Блоки страницы', 'composer-token-palette', 'composer-desktop-token-search', 'composer-add-section-desktop', 'composer-desktop-palette'] as $removed) {
    $expect(!str_contains($studio, $removed), 'removed desktop block catalog marker remains: ' . $removed);
}
foreach (['composer-token-palette', 'composer-desktop-token-search', 'composer-add-section-desktop', 'desktopPalette', 'desktopTokenSearch'] as $removed) {
    $expect(!str_contains($js, $removed), 'removed desktop palette JavaScript remains: ' . $removed);
}

if ($errors !== []) {
    fwrite(STDERR, "FAILED\n- " . implode("\n- ", $errors) . "\n");
    exit(1);
}

echo "OK: R54 library contains structures only and blocks are inserted from the selected canvas column.\n";
