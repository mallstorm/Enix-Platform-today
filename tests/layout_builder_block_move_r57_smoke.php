<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$errors = [];
$read = static fn(string $path): string => is_file($path) ? (string)file_get_contents($path) : '';
$expect = static function (bool $condition, string $message) use (&$errors): void { if (!$condition) $errors[] = $message; };
$contains = static function (string $source, string $needle, string $message) use ($expect): void { $expect($source !== '' && str_contains($source, $needle), $message); };

$js = $read($root . '/admin/assets/js/layout-composer.js');
$css = $read($root . '/admin/assets/css/layout-composer.css');
$studio = $read($root . '/admin/views/templates/builder_studio.php');
$wrapper = $read($root . '/admin/views/templates/builder.php');

$expect(str_contains($js, 'Layout Builder Studio R58F1: whole-card drag restored') || str_contains($js, 'Layout Builder Studio R59F1: whole-card desktop drag'), 'R58/R59 whole-card release marker missing');
$expect(!str_contains($js, 'function dragHandle('), 'R57 dedicated drag-handle helper remains');
$expect(!str_contains($js, "chip.prepend(dragHandle("), 'R57 block grip remains');
$expect(!str_contains($js, "tools.appendChild(dragHandle("), 'R57 column grip remains');
$contains($js, 'chip.draggable = !isMobile();', 'whole block card is not draggable');
$contains($js, 'function bindColumnDropTarget(', 'whole-column drop target missing');
$contains($js, 'sourceColumnId: column.id', 'stable source-column identity missing');
$contains($js, "openDrawer(moveDrawer);\n        const source = locate(path);", 'move drawer still clears payload after it is prepared');
$expect(!str_contains($css, '.composer-drag-handle {'), 'six-dot grip CSS remains');
$contains($css, '.layout-composer-page.is-dragging-block .composer-resize-handle', 'resize handles are not disabled during block drag');
$expect(str_contains($studio, 'layout-composer.js?v=R58F1') || str_contains($studio, 'layout-composer.js?v=R59F1') || str_contains($studio, 'layout-composer.js?v=U5'), 'R58/R59 JavaScript cache key missing');
$expect(str_contains($wrapper, 'layout-composer.css?v=R58F1') || str_contains($wrapper, 'layout-composer.css?v=R59F1') || str_contains($wrapper, 'layout-composer.css?v=U5'), 'R58/R59 CSS cache key missing');

if ($errors !== []) {
    fwrite(STDERR, "FAILED\n- " . implode("\n- ", $errors) . "\n");
    exit(1);
}

echo "OK: R57 grip experiment is reverted; R58/R59 keep whole-card dragging and stable moves.\n";
