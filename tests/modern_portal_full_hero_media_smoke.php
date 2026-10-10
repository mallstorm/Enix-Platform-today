<?php
$root = dirname(__DIR__);
$file = $root . '/templates/modern_portal/post.php';
if (!is_file($file)) {
    fwrite(STDERR, "Missing modern_portal/post.php
");
    exit(1);
}
$view = file_get_contents($file);
foreach (['firstImageUrl($__enixMediaScan)', '$__enixMediaHeroFromToken', '$__enixMediaTokenInlinePattern'] as $needle) {
    if (strpos($view, $needle) === false) {
        fwrite(STDERR, "Missing full hero media marker: $needle
");
        exit(1);
    }
}
if (strpos($view, '<?php else: ?>
                <div class="story-main-image story-main-image--placeholder"') !== false) {
    fwrite(STDERR, "Placeholder else block is still rendered
");
    exit(1);
}
echo "Modern Portal full hero media smoke OK
";
