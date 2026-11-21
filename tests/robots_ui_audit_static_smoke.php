<?php
$root = dirname(__DIR__);
$files = [
    $root . '/admin/services/RobotsAdminService.php',
    $root . '/admin/views/seo/robots.php',
];
foreach ($files as $file) {
    if (!is_file($file)) {
        fwrite(STDERR, "Missing: {$file}
");
        exit(1);
    }
    if (trim((string)file_get_contents($file)) === '') {
        fwrite(STDERR, "Empty file: {$file}
");
        exit(1);
    }
}
$view = (string)file_get_contents($root . '/admin/views/seo/robots.php');
foreach (['robots-editor-panel', 'robots-side', 'robots-audit-summary', 'overflow-x:hidden', 'wrap="soft"'] as $needle) {
    if (strpos($view, $needle) === false) {
        fwrite(STDERR, "Missing UI marker: {$needle}
");
        exit(1);
    }
}

$service = (string)file_get_contents($root . '/admin/services/RobotsAdminService.php');
if (strpos($service, 'assetsUploadsClosedWhole') === false) {
    fwrite(STDERR, "Missing assets/uploads exact-audit marker
");
    exit(1);
}
if (strpos($service, '/assets/private/') === false || strpos($service, '/uploads/private/') === false) {
    fwrite(STDERR, "Missing private assets/uploads disallow defaults
");
    exit(1);
}
if (strpos($service, 'Disallow:\\s*\\/(?:assets|uploads)\\/(?:') === false) {
    fwrite(STDERR, "Assets/uploads audit regex is not exact enough
");
    exit(1);
}
echo "robots editor assets/uploads audit static smoke ok
";
