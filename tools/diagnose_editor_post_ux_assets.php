<?php
$root = dirname(__DIR__);
$files = [
    'admin/assets/js/enix-editor-post-ux.js',
    'admin/assets/css/enix-editor-post-ux.css',
    'data/migrations/061_editor_post_ux_hard_apply.php',
];
$result = [];
foreach ($files as $relative) {
    $file = $root . '/' . $relative;
    $content = is_file($file) ? (string) @file_get_contents($file) : '';
    $result[$relative] = [
        'exists' => is_file($file),
        'size' => is_file($file) ? filesize($file) : 0,
        'has_214_asset_hotfix' => strpos($content, '2.1.4-editor-post-ux-surgical-no-migration') !== false,
        'has_061_hardfix_marker' => strpos($content, '2.1.3-editor-post-ux-hardfix-061') !== false,
    ];
}
echo json_encode([
    'ok' => !empty($result['admin/assets/js/enix-editor-post-ux.js']['has_214_asset_hotfix'])
        && !empty($result['admin/assets/css/enix-editor-post-ux.css']['exists']),
    'expected_browser_global' => 'window.EnixEditorPostUx.version === "2.1.4-editor-post-ux-surgical-no-migration"',
    'checks' => $result,
], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL;
