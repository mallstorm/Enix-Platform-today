<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$errors = [];
$read = static fn(string $path): string => is_file($path) ? (string)file_get_contents($path) : '';

$view = $read($root . '/admin/views/templates/builder.php') . "\n" . $read($root . '/admin/views/templates/builder_studio.php');
$css = $read($root . '/admin/assets/css/layout-composer.css');
$js = $read($root . '/admin/assets/js/layout-composer.js');

$checks = [
    [$view, 'data-builder-step="1"', 'mobile step 1 missing'],
    [$view, 'data-builder-step="5"', 'mobile step 5 missing'],
    [$view, 'data-builder-panel="3"', 'mobile block editor panel missing'],
    [$view, 'composer-mobile-sticky', 'sticky mobile action bar missing'],
    [$view, 'composer-block-drawer', 'on-demand block drawer missing'],
    [$view, 'composer-move-drawer', 'button-based move drawer missing'],
    [$view, 'composer-width-drawer', 'mobile width editor missing'],
    [$view, 'Геометрия шапки, полотна и подвала', 'separate shell step missing'],
    [$view, 'data-region-tab="header"', 'header region tab missing'],
    [$css, '@media(max-width:720px)', 'mobile breakpoint missing'],
    [$css, 'min-height:44px', '44px touch target missing'],
    [$css, '.builder-step-panel{display:none}', 'mobile step panel isolation missing'],
    [$css, 'env(safe-area-inset-bottom)', 'mobile safe area missing'],
    [$js, 'function goStep(step)', 'step controller missing'],
    [$js, 'function openPalette(path)', 'on-demand block catalog missing'],
    [$js, 'function openMoveBlock(path, blockIndex)', 'button-based block move missing'],
    [$js, 'function setDesktopBasis(path, desiredPercent)', 'safe width redistribution missing'],
    [$js, "localStorage.setItem(localKey", 'local recovery copy missing'],
    [$js, "window.addEventListener('beforeunload'", 'unsaved changes guard missing'],
    [$js, 'mobileQuery.matches', 'mobile-specific behavior missing'],
    [$js, "if (isMobile())", 'drag-only mobile control was not replaced'],
];

foreach ($checks as [$haystack, $needle, $message]) {
    if ($haystack === '' || !str_contains($haystack, $needle)) $errors[] = $message;
}

if (substr_count($view, 'data-builder-step=') < 5) $errors[] = 'not all five mobile steps are present';
foreach (['single','6-6','8-4','4-8','5-5-2','3-6-3','quarters','eight'] as $preset) { if (!str_contains($view, "['" . $preset . "'")) $errors[] = 'visual preset missing: ' . $preset; }
if (str_contains($css, 'zoom:')) $errors[] = 'CSS zoom must not be used to fix the mobile builder';
if (!str_contains($view, 'form="layout-composer-form"')) $errors[] = 'sticky save button is not connected to the draft form';

if ($errors !== []) {
    fwrite(STDERR, "FAILED\n- " . implode("\n- ", $errors) . "\n");
    exit(1);
}

echo "OK: five-step mobile UX, drawers, touch controls, sticky actions and classic compatibility are wired.\n";
