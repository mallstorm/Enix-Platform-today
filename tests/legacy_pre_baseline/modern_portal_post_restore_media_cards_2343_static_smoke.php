<?php
$root = dirname(__DIR__);
$post = $root . '/templates/modern_portal/post.php';
$migration = $root . '/data/migrations/104_modern_portal_post_restore_media_cards.php';
foreach ([$post, $migration] as $file) {
    if (!is_file($file)) {
        fwrite(STDERR, "Missing file: {$file}\n");
        exit(1);
    }
    $out = [];
    $code = 0;
    exec('php -l ' . escapeshellarg($file), $out, $code);
    if ($code !== 0) {
        fwrite(STDERR, implode("\n", $out) . "\n");
        exit(1);
    }
}
$c = file_get_contents($post);
$required = [
    'story-quick-edit-token',
    'data-copy-token',
    'data-insert-token',
    'data-delete-token',
    'Медиа публикации',
    'Нажмите, чтобы скопировать токен',
];
foreach ($required as $needle) {
    if (strpos($c, $needle) === false) {
        fwrite(STDERR, "Missing marker: {$needle}\n");
        exit(1);
    }
}
if (strpos($c, '>Копировать<') !== false) {
    fwrite(STDERR, "Old copy button still present\n");
    exit(1);
}
if (strpos($c, 'full_post_layout') !== false || strpos($c, 'full_post_related_limit') !== false) {
    fwrite(STDERR, "Experimental full post settings still referenced in post template\n");
    exit(1);
}
echo "MODERN PORTAL POST RESTORE MEDIA CARDS 2343 STATIC SMOKE: PASS\n";
