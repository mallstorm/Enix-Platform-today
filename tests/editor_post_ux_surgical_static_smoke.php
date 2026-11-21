<?php
$root = dirname(__DIR__);
$required = [
    'admin/assets/js/enix-editor-post-ux.js',
    'admin/assets/css/enix-editor-post-ux.css',
];
foreach ($required as $relative) {
    if (!is_file($root . '/' . $relative)) {
        fwrite(STDERR, "Missing file: {$relative}\n");
        exit(1);
    }
}
$js = file_get_contents($root . '/admin/assets/js/enix-editor-post-ux.js');
foreach ([
    '2.1.4-editor-post-ux-surgical-no-migration',
    'seoAutoWrapDisabled',
    'repairBadSeoDetails',
    'isStaticPageSelected',
    'setTaxonomyHidden',
    'hideDuplicatePreviewButtons',
    'duplicate-preview-action',
    'Статическая страница',
    'Токен скопирован',
    'Alt/Title'
] as $needle) {
    if (strpos($js, $needle) === false) {
        fwrite(STDERR, "JS check failed: {$needle}\n");
        exit(1);
    }
}
if (strpos($js, 'createSeoDetails') !== false) {
    fwrite(STDERR, "Forbidden unsafe SEO wrapper creator found.\n");
    exit(1);
}
$css = file_get_contents($root . '/admin/assets/css/enix-editor-post-ux.css');
foreach (['enix-editor-page-taxonomy-hidden', 'enix-editor-preview-duplicate-hidden', 'details:not([open])'] as $needle) {
    if (strpos($css, $needle) === false) {
        fwrite(STDERR, "CSS check failed: {$needle}\n");
        exit(1);
    }
}
echo "EDITOR POST UX SURGICAL STATIC SMOKE: PASS\n";
