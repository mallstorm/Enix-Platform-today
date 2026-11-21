<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$templates = [
    'atelier_frame', 'blog_story', 'bytrade', 'default', 'ember_news',
    'magazine_grid', 'market_hub', 'minimal_line', 'modern_portal',
    'news_pulse', 'ocean_depth', 'rukopis', 'silver_core', 'warm_stories',
];

$required = [
    'profile-card profile-card--facts',
    '$formatDateOnly',
    'font-size:calc(1em - 1px)',
    'gap:5px',
    'text-overflow:ellipsis',
];

foreach ($templates as $template) {
    $path = $root . '/templates/' . $template . '/user.php';
    if (!is_file($path)) {
        throw new RuntimeException('Missing profile template: ' . $path);
    }

    $source = (string)file_get_contents($path);
    foreach ($required as $needle) {
        if (!str_contains($source, $needle)) {
            throw new RuntimeException($template . ': required marker is missing: ' . $needle);
        }
    }

    if (str_contains($source, '<h2>Статистика</h2>')) {
        throw new RuntimeException($template . ': duplicate sidebar statistics card still exists');
    }
    if (str_contains($source, 'profile-stat-grid--side')) {
        throw new RuntimeException($template . ': obsolete sidebar statistics CSS still exists');
    }
}

echo "PROFILE_SIDEBAR_COMPACT_SMOKE_OK\n";
