<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$service = $root . '/admin/services/AdminUpdateCenterService.php';
if (!is_file($service)) {
    throw new RuntimeException('Missing AdminUpdateCenterService.php');
}

$source = (string)file_get_contents($service);
if (!str_contains($source, "is_dir(\$sourceRoot . '/templates')")) {
    throw new RuntimeException('Update Center does not recognize templates-only CMS packages');
}
if (!str_contains($source, 'нет admin/, core/, templates/ или index.php')) {
    throw new RuntimeException('Update Center policy message was not updated');
}

echo "UPDATE_CENTER_TEMPLATE_SHAPE_SMOKE_OK\n";
