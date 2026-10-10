<?php
require_once __DIR__ . '/../core/Services/GalleryService.php';

$root = sys_get_temp_dir() . '/enix_gallery_download_path_' . bin2hex(random_bytes(4));
$dir = $root . '/uploads/gallery';
if (!mkdir($dir, 0777, true) && !is_dir($dir)) {
    fwrite(STDERR, "cannot create temp gallery dir\n");
    exit(1);
}

$file = $dir . '/my_photo_20260614_120000_aabbccddeeff.jpg';
file_put_contents($file, 'image-bytes');
$service = new \Enix\Services\GalleryService(new stdClass(), $root);

$resolved = $service->resolveOriginalPath(['image_path' => 'uploads/gallery/my_photo_20260614_120000_aabbccddeeff.jpg']);
if ($resolved !== realpath($file)) {
    fwrite(STDERR, "generated gallery filename did not resolve\n");
    exit(1);
}

$legacy = $dir . '/imgscr_legacy_20260614.jpg';
file_put_contents($legacy, 'legacy-image-bytes');
$resolvedLegacy = $service->resolveOriginalPath(['image_path' => 'uploads/gallery/imgscr_legacy_20260614.jpg']);
if ($resolvedLegacy !== realpath($legacy)) {
    fwrite(STDERR, "legacy gallery filename did not resolve\n");
    exit(1);
}

$invalid = $service->resolveOriginalPath(['image_path' => 'uploads/gallery/../../data/config.php']);
if ($invalid !== null) {
    fwrite(STDERR, "unsafe gallery path resolved unexpectedly\n");
    exit(1);
}

@unlink($file);
@unlink($legacy);
@rmdir($dir);
@rmdir($root . '/uploads');
@rmdir($root);

echo "gallery download path smoke ok\n";
