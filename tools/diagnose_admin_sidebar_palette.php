<?php
$root = dirname(__DIR__);
$index = $root . '/admin/index.php';
$css = $root . '/admin/assets/css/admin-sidebar-live-palette.css';
$result = [
    'ok' => true,
    'version' => '2.3.29-admin-sidebar-palette-force-hook',
    'checks' => [],
];
$check = static function (string $name, bool $ok, string $message = '') use (&$result): void {
    $result['checks'][] = ['name' => $name, 'ok' => $ok, 'message' => $message];
    if (!$ok) { $result['ok'] = false; }
};
$check('admin/index.php exists', is_file($index), $index);
$check('live palette css exists', is_file($css), $css);
if (is_file($index)) {
    $c = (string)file_get_contents($index);
    $check('helper functions injected', strpos($c, 'admin_sidebar_active_template_2329') !== false);
    $check('sidebar css included', strpos($c, 'admin-sidebar-live-palette.css') !== false);
    $check('sidebar direct fallback patched', strpos($c, 'data-enix-sidebar-palette="2329"') !== false);
    $check('js fallback injected', strpos($c, 'ENIX_ADMIN_SIDEBAR_PALETTE_2329_SCRIPT_START') !== false);
}
header('Content-Type: application/json; charset=utf-8');
echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), PHP_EOL;
