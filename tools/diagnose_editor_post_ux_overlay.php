<?php
/**
 * Диагностика подключения Enix Platform Editor Post UX.
 *
 * Запускать из корня CMS:
 * php tools/diagnose_editor_post_ux_overlay.php
 */
$root = dirname(__DIR__);
$checks = [];
$files = [
    'admin/assets/js/enix-editor-post-ux.js',
    'admin/assets/css/enix-editor-post-ux.css',
    'data/migrations/061_editor_post_ux_hard_apply.php',
    'admin/views/posts/create.php',
    'admin/views/posts/edit.php',
    'admin/views/pages/create.php',
    'admin/views/pages/edit.php',
];
foreach ($files as $relative) {
    $file = $root . '/' . $relative;
    $content = is_file($file) ? (string) @file_get_contents($file) : '';
    $checks[$relative] = [
        'exists' => is_file($file),
        'size' => is_file($file) ? filesize($file) : 0,
        'has_marker' => $content !== '' && strpos($content, 'ENIX_EDITOR_POST_UX_START') !== false,
        'has_hardfix_version' => $content !== '' && strpos($content, '2.1.3-editor-post-ux-hardfix-061') !== false,
    ];
}
$hasAnyMarker = false;
foreach ($checks as $row) {
    if (!empty($row['has_marker'])) {
        $hasAnyMarker = true;
        break;
    }
}
$result = [
    'ok' => is_file($root . '/admin/assets/js/enix-editor-post-ux.js')
        && is_file($root . '/admin/assets/css/enix-editor-post-ux.css')
        && $hasAnyMarker,
    'expected_browser_global' => 'window.EnixEditorPostUx.version === "2.1.3-editor-post-ux-hardfix-061"',
    'checks' => $checks,
];
echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL;
exit($result['ok'] ? 0 : 2);
