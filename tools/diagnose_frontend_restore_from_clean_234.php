<?php
$root = dirname(__DIR__);
$checks = [
    'templates_core_layout_exists' => is_file($root . '/templates/_core/layout.php'),
    'templates_core_standard_css_exists' => is_file($root . '/templates/_core/standard/standard.css'),
    'default_theme_css_exists' => is_file($root . '/templates/default/assets/theme.css'),
    'bytrade_theme_css_exists' => is_file($root . '/templates/bytrade/assets/theme.css'),
    'hotfix_css_removed' => !is_file($root . '/assets/css/enix-frontend-nav-search-hotfix.css'),
    'hotfix_js_removed' => !is_file($root . '/assets/js/enix-frontend-nav-search-hotfix.js'),
];
$layout = is_file($root . '/templates/_core/layout.php') ? (string)file_get_contents($root . '/templates/_core/layout.php') : '';
$checks['layout_has_no_nav_hotfix_marker'] = strpos($layout, 'ENIX_FRONTEND_NAV_SEARCH_HOTFIX') === false;
$checks['layout_links_standard_css'] = strpos($layout, 'templates/_core/standard/standard.css') !== false;
$ok = !in_array(false, $checks, true);
header('Content-Type: application/json; charset=utf-8');
echo json_encode(['ok' => $ok, 'checks' => $checks], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), PHP_EOL;
