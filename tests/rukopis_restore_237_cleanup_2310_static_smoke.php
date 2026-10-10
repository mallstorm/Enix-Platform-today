<?php
$root = dirname(__DIR__);
$css = $root . '/templates/rukopis/assets/theme.css';
$layout = $root . '/templates/rukopis/layout.php';
$meta = $root . '/templates/rukopis/template.json';
$required = [$css, $layout, $meta, $root . '/data/migrations/070_rukopis_restore_237_cleanup.php'];
foreach ($required as $file) {
    if (!is_file($file)) {
        fwrite(STDERR, "Missing: {$file}\n");
        exit(1);
    }
}
$layoutBody = (string)file_get_contents($layout);
if (strpos($layoutBody, "templates/_core/layout.php") === false || strpos($layoutBody, "\$enix_standard_template = 'rukopis'") === false) {
    fwrite(STDERR, "Rukopis layout is not restored to core bridge.\n");
    exit(1);
}
$cssBody = (string)file_get_contents($css);
$needles = [
    'Rukopis v2.3.10',
    'header::after',
    'forum-index-category__head',
    'footer-brand-kicker::after',
    'technical_grid_hidden',
];
foreach ($needles as $needle) {
    if (strpos($cssBody . (string)file_get_contents($meta), $needle) === false) {
        fwrite(STDERR, "Missing marker: {$needle}\n");
        exit(1);
    }
}
echo "RUKOPIS RESTORE 237 CLEANUP 2310 STATIC SMOKE: PASS\n";
