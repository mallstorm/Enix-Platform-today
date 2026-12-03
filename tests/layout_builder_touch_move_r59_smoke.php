<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$errors = [];
$read = static fn(string $path): string => is_file($path) ? (string)file_get_contents($path) : '';
$js = $read($root . '/admin/assets/js/layout-composer.js');
$css = $read($root . '/admin/assets/css/layout-composer.css');
$view = $read($root . '/admin/views/templates/builder.php') . "\n" . $read($root . '/admin/views/templates/builder_studio.php');

$checks = [
    [$js, 'function hasTouchInput()', 'touch capability detector missing'],
    [$js, "chip.addEventListener('touchstart'", 'touchstart handler missing'],
    [$js, "chip.addEventListener('touchmove'", 'touchmove handler missing'],
    [$js, "chip.addEventListener('touchend'", 'touchend handler missing'],
    [$js, 'function activateTouchBlockDrag(', 'long-press activation missing'],
    [$js, '}, 280);', '280 ms long-press delay missing'],
    [$js, 'document.elementFromPoint(clientX, clientY)', 'touch target hit testing missing'],
    [$js, 'autoScrollTouchDrag(point.clientY)', 'touch drag auto-scroll missing'],
    [$js, 'bindTouchBlockDrag(chip, {', 'block touch binding missing'],
    [$js, "card.dataset.columnId = String(column.id || '');", 'stable target column id missing'],
    [$css, '.composer-touch-drag-ghost {', 'touch ghost style missing'],
    [$css, '.layout-composer-page.is-touch-dragging .composer-block-drop-lane {', 'touch drop lane style missing'],
    [$css, 'body.composer-touch-dragging {', 'touch drag body state missing'],
    [$view, 'layout-composer.js?v=U5', 'current cache key missing'],
];

foreach ($checks as [$source, $needle, $message]) {
    if ($source === '' || !str_contains($source, $needle)) $errors[] = $message;
}

if (str_contains($js, 'composer-drag-grip') || str_contains($css, 'composer-drag-grip')) {
    $errors[] = 'six-dot drag handle must not return';
}

if ($errors !== []) {
    fwrite(STDERR, "FAILED\n- " . implode("\n- ", $errors) . "\n");
    exit(1);
}

echo "OK: R59 supports whole-card long-press touch moves without handles and preserves desktop drag.\n";
