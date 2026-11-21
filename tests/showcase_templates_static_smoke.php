<?php
$root = dirname(__DIR__);
$themes = [
    'photo_motion',
    'video_stream',
    'aurea_architecture',
    'eco_artisan',
    'ai_nova',
    'creative_festival',
];

$controller = (string)file_get_contents($root . '/admin/controllers/TemplatesController.php');
$catalog = (string)file_get_contents($root . '/admin/views/templates/index.php');
$photoCss = (string)file_get_contents($root . '/assets/showcase/photo_motion.css');
$photoJs = (string)file_get_contents($root . '/assets/showcase/photo_motion.js');
$videoCss = (string)file_get_contents($root . '/assets/showcase/video_stream.css');
$videoJs = (string)file_get_contents($root . '/assets/showcase/video_stream.js');
$photoHome = (string)file_get_contents($root . '/templates/photo_motion/home/index.php');
$videoHome = (string)file_get_contents($root . '/templates/video_stream/home/index.php');
$support = (string)file_get_contents($root . '/templates/_showcase/support_widget.php');

foreach ($themes as $theme) {
    $layout = $root . '/templates/' . $theme . '/layout.php';
    $home = $root . '/templates/' . $theme . '/home/index.php';
    $preview = $root . '/templates/' . $theme . '/preview.jpg';

    if (!is_file($layout) || !is_file($home) || !is_file($preview)) {
        fwrite(STDERR, "FAIL: missing files for {$theme}\n");
        exit(1);
    }

    if (!str_contains($controller, "'{$theme}' => [")) {
        fwrite(STDERR, "FAIL: controller catalog misses {$theme}\n");
        exit(1);
    }

    if (!str_contains($catalog, "'{$theme}' => [")) {
        fwrite(STDERR, "FAIL: admin view catalog misses {$theme}\n");
        exit(1);
    }
}

$checks = [
    'showcase group separator exists' =>
        str_contains($catalog, 'Новая фактура') &&
        str_contains($catalog, 'template-family-separator'),
    'admin catalog renders previews' =>
        str_contains($catalog, 'template-preview'),
    'photo portfolio uses strict 3-column gallery' =>
        str_contains($photoCss, 'grid-template-columns:repeat(3,minmax(0,1fr))'),
    'photo portfolio has only useful category filtering' =>
        str_contains($photoHome, 'data-photo-filter') &&
        str_contains($photoJs, 'dataset.photoFilter') &&
        !str_contains($photoHome, 'data-photo-randomizer') &&
        !str_contains($photoJs, 'setInterval'),
    'video portal uses four cards per row' =>
        str_contains($videoCss, 'grid-template-columns:repeat(4,minmax(0,1fr))'),
    'video portal progressively reveals real cards without fake clones' =>
        str_contains($videoHome, 'data-video-feed') &&
        str_contains($videoJs, 'Показать ещё видео') &&
        str_contains($videoJs, 'visibleLimit+=batch') &&
        !str_contains($videoJs, 'cloneNode'),
    'new themes preserve support center widget' =>
        str_contains($support, 'data-enix-support-widget') &&
        str_contains($support, 'data-support-lightbox'),
];

foreach ($checks as $label => $ok) {
    if (!$ok) {
        fwrite(STDERR, "FAIL: {$label}\n");
        exit(1);
    }
}

echo "SHOWCASE TEMPLATES CURRENT STATIC SMOKE: PASS\n";
