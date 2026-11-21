<?php
$root = dirname(__DIR__);
$required = [
    'templates/modern_portal/layout.php',
    'templates/modern_portal/home.php',
    'templates/modern_portal/assets/theme.css',
    'templates/modern_portal/template.json',
    'templates/modern_portal/preview.jpg',
    'admin/controllers/TemplatesController.php',
    'admin/views/templates/index.php',
    'data/migrations/094_modern_portal_template_base.php',
];
foreach ($required as $file) {
    if (!is_file($root . '/' . $file)) {
        fwrite(STDERR, "Missing: {$file}\n");
        exit(1);
    }
}
$home = file_get_contents($root . '/templates/modern_portal/home.php');
$css = file_get_contents($root . '/templates/modern_portal/assets/theme.css');
$controller = file_get_contents($root . '/admin/controllers/TemplatesController.php');
$view = file_get_contents($root . '/admin/views/templates/index.php');
foreach ([
    'modern-home' => $home,
    'modern-hero' => $home,
    'theme-modern_portal' => $css,
    'modern_portal' => $controller,
    'Новая линейка шаблонов' => $view,
] as $needle => $haystack) {
    if (strpos($haystack, $needle) === false) {
        fwrite(STDERR, "Needle not found: {$needle}\n");
        exit(1);
    }
}
$json = json_decode(file_get_contents($root . '/templates/modern_portal/template.json'), true);
if (!is_array($json) || ($json['family'] ?? '') !== 'new_line') {
    fwrite(STDERR, "Invalid template.json family\n");
    exit(1);
}
echo "MODERN PORTAL TEMPLATE 2333 STATIC SMOKE: PASS\n";
