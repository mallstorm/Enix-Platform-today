<?php
$root = dirname(__DIR__);
define('ROOT_DIR', $root);
define('CORE_DIR', $root . '/core');
require CORE_DIR . '/Autoloader.php';
\Enix\Core\Autoloader::register();

use Enix\Security\FileSecurityService;

$check = static function (bool $ok, string $label): void {
    if (!$ok) {
        fwrite(STDERR, "FAIL: {$label}\n");
        exit(1);
    }
};
$tmp = sys_get_temp_dir() . '/enix_upload_policy_regression_' . bin2hex(random_bytes(4));
@mkdir($tmp, 0750, true);
$check(FileSecurityService::protectUploadDirectory($tmp) === true, 'inline upload directory is protected');
$inline = (string)file_get_contents($tmp . '/.htaccess');
$check(str_contains($inline, 'X-Content-Type-Options'), 'inline policy sends nosniff');
$check(!str_contains($inline, 'Content-Disposition "attachment"'), 'inline images and video are not forced to download');
$check(FileSecurityService::protectUploadDirectory($tmp, true) === true, 'download directory policy is protected');
$download = (string)file_get_contents($tmp . '/.htaccess');
$check(str_contains($download, 'Content-Disposition "attachment"'), 'download policy forces attachment');
$check(str_contains($download, 'mp4|webm'), 'public media formats remain allowed');
@unlink($tmp . '/.htaccess');
@rmdir($tmp);
echo "UPLOAD DIRECTORY POLICY 2.1.0 SMOKE: PASS\n";
