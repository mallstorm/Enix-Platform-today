<?php
$root = dirname(__DIR__);
$file = $root . '/core/Controllers/BaseController.php';
$helper = $root . '/core/helpers/functions.php';
$src = file_get_contents($file) ?: '';
$h = file_get_contents($helper) ?: '';
$ok = true;
$messages = [];
if (strpos($src, '$_POST[\'_token\']') === false || strpos($src, '$_POST[\'csrf_token\']') === false || strpos($src, 'HTTP_X_CSRF_TOKEN') === false) {
    $ok = false;
    $messages[] = 'BaseController::verifyCsrf must accept _token, csrf_token and HTTP_X_CSRF_TOKEN.';
}
if (strpos($h, 'name="_token"') === false || strpos($h, 'name="csrf_token"') === false) {
    $ok = false;
    $messages[] = 'csrf_field() must emit both token field names for frontend/backend compatibility.';
}
if (!$ok) {
    fwrite(STDERR, implode("\n", $messages) . "\n");
    exit(1);
}
echo "LOGIN CSRF COMPAT STATIC: PASS\n";
