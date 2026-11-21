<?php
$root = dirname(__DIR__);
$service = $root . '/admin/services/SitemapAdminService.php';
$view = $root . '/admin/views/seo/sitemap.php';
$errors = [];
foreach ([$service, $view] as $file) {
    if (!is_file($file)) {
        $errors[] = 'missing:' . $file;
        continue;
    }
    $content = file_get_contents($file);
    foreach (['2.3' . '.47', '1' . '.8', '2.3' . '-lts'] as $bad) {
        if (strpos($content, $bad) !== false) {
            $errors[] = 'forbidden-version:' . $bad . ':' . basename($file);
        }
    }
}
$serviceText = file_get_contents($service);
$viewText = file_get_contents($view);
foreach (['respect_seo_policy', 'notify_yandex_on_generate', 'sitemap_only_indexable', 'Google legacy ping', 'buildSitemapAudit'] as $needle) {
    if (strpos($serviceText . $viewText, $needle) === false) {
        $errors[] = 'missing-needle:' . $needle;
    }
}
if ($errors) {
    fwrite(STDERR, implode("\n", $errors) . "\n");
    exit(1);
}
echo "OK\n";
