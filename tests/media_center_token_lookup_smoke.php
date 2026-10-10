<?php
$root = dirname(__DIR__);
if (!defined('ROOT_DIR')) { define('ROOT_DIR', $root); }
if (!defined('DATA_DIR')) { define('DATA_DIR', $root . '/data'); }
require_once $root . '/core/Content/EditorPlaceholderSanitizer.php';
require_once $root . '/core/Content/MediaCenterTokenRenderer.php';

$uploads = $root . '/uploads/media/test';
@mkdir($uploads, 0775, true);
$file = $uploads . '/token_lookup_smoke.jpg';
file_put_contents($file, 'not-a-real-image-but-extension-is-enough');
$relative = 'media/test/token_lookup_smoke.jpg';
$digits = preg_replace('/\D+/', '', sprintf('%u', crc32($relative))) ?: '0';
$id = 'id_' . substr(str_pad($digits, 5, '0', STR_PAD_LEFT), -5);
$out = \Enix\Content\MediaCenterTokenRenderer::render('[media:' . $id . ']');
if (strpos($out, '<img') === false || strpos($out, 'data-media-id="' . $id . '"') === false) {
    fwrite(STDERR, "Token did not render as image: $out\n");
    exit(1);
}
$plain = \Enix\Content\EditorPlaceholderSanitizer::plainText('[media:' . $id . '] Text');
if ($plain !== 'Text') {
    fwrite(STDERR, "Token sanitizer failed: $plain\n");
    exit(1);
}
@unlink($file);
@rmdir($uploads);
@rmdir(dirname($uploads));
echo "Media Center token lookup smoke OK\n";
