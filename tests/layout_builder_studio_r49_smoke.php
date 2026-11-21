<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$errors = [];
$read = static fn(string $path): string => is_file($path) ? (string)file_get_contents($path) : '';

$wrapper = $read($root . '/admin/views/templates/builder.php');
$studio = $read($root . '/admin/views/templates/builder_studio.php');
$view = $wrapper . "\n" . $studio;
$css = $read($root . '/admin/assets/css/layout-composer.css');
$js = $read($root . '/admin/assets/js/layout-composer.js');

$checks = [
    [$view, 'Layout Builder · Расширенный режим R56', 'R51 advanced studio marker missing'],
    [$view, 'class="composer-studio"', 'studio shell missing'],
    [$view, 'builder-library-region', 'library region missing'],
    [$view, 'builder-canvas-region', 'canvas region missing'],
    [$view, 'builder-inspector-region', 'inspector region missing'],
    [$view, 'id="composer-inspector-body"', 'dynamic inspector target missing'],
    [$view, 'data-preview-device="desktop"', 'desktop preview button missing'],
    [$view, 'data-preview-device="tablet"', 'tablet preview button missing'],
    [$view, 'data-preview-device="mobile"', 'mobile preview button missing'],
    [$view, 'Сохранить черновик', 'unified draft action missing'],
    [$wrapper, "include __DIR__ . '/builder_classic.php'", 'classic editor is not the default editor'],
    [$wrapper, 'advanced-builder-bridge', 'advanced studio bridge missing'],
    [$wrapper, "include __DIR__ . '/builder_studio.php'", 'studio is not mounted inside advanced mode'],
    [$css, 'grid-template-columns: minmax(520px, 1fr) minmax(285px, 330px)', 'desktop canvas and inspector grid missing'],
    [$css, 'grid-template-areas:', 'studio grid areas missing'],
    [$css, '.builder-step-panel{display:none}', 'mobile region isolation missing'],
    [$css, '.composer-stage-viewport[data-device="tablet"]', 'tablet preview CSS missing'],
    [$css, '.composer-stage-viewport[data-device="mobile"]', 'mobile preview CSS missing'],
    [$js, 'function renderInspector()', 'selection inspector renderer missing'],
    [$js, 'function setPreviewDevice(device)', 'preview device controller missing'],
    [$js, "inspectorSelection = {type: 'section'", 'section selection missing'],
    [$js, "inspectorSelection = {type: 'row'", 'row selection missing'],
    [$js, "inspectorSelection = {type: 'column'", 'column selection missing'],
    [$js, "tokenSearch.addEventListener('input'", 'canvas block drawer search missing'],
    [$js, "localStorage.setItem(localKey", 'local draft safety copy missing'],
];

foreach ($checks as [$haystack, $needle, $message]) {
    if ($haystack === '' || !str_contains($haystack, $needle)) {
        $errors[] = $message;
    }
}

if (str_contains($css, 'zoom:')) {
    $errors[] = 'CSS zoom must not be used by Layout Builder';
}
if (substr_count($view, 'id="layout-composer-form"') !== 1) {
    $errors[] = 'draft form must have exactly one id';
}
if (!str_contains($view, 'form="layout-composer-form"')) {
    $errors[] = 'command bar is not connected to draft form';
}

if ($errors !== []) {
    fwrite(STDERR, "FAILED\n- " . implode("\n- ", $errors) . "\n");
    exit(1);
}

echo "OK: R54 keeps the classic editor primary and mounts structures-only Studio inside advanced mode.\n";
