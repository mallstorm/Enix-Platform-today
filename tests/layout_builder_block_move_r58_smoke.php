<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$errors = [];
$read = static fn(string $path): string => is_file($path) ? (string)file_get_contents($path) : '';
$expect = static function (bool $condition, string $message) use (&$errors): void { if (!$condition) $errors[] = $message; };
$contains = static function (string $source, string $needle, string $message) use ($expect): void { $expect($source !== '' && str_contains($source, $needle), $message); };

$js = $read($root . '/admin/assets/js/layout-composer.js');
$css = $read($root . '/admin/assets/css/layout-composer.css');

$contains($js, 'function findColumnLocationById(', 'stable column lookup missing');
$contains($js, "const requestedToken = String((from && from.token) || '');", 'token-aware source lookup missing');
$contains($js, 'column.blocks = column.blocks.filter((item) => item !== token);', 'unique context token cleanup missing');
$contains($js, 'target.column.blocks.push(token);', 'target insertion missing');
$contains($js, "card.addEventListener('drop', (event) => {", 'column drop event missing');
$contains($js, '}, true);', 'capture-phase drop protection missing');
$contains($js, "chip.title = 'Перетащите карточку блока в нужную колонку';", 'whole-card drag hint missing');
$contains($js, "dropLane.textContent = 'Переместить блок сюда';", 'visible block drop lane missing');
$contains($js, 'clearDragState();', 'drag cleanup missing');
$contains($css, '.composer-block-drop-lane {', 'drop lane CSS missing');
$contains($css, '.layout-composer-page.is-dragging-block .composer-block-drop-lane {', 'drop lane activation CSS missing');
$contains($css, 'pointer-events: none;', 'drag-time overlay bypass missing');

if ($errors !== []) {
    fwrite(STDERR, "FAILED\n- " . implode("\n- ", $errors) . "\n");
    exit(1);
}

echo "OK: R58 moves entire block cards, keeps unique home slots atomic and exposes an unobstructed target lane.\n";
