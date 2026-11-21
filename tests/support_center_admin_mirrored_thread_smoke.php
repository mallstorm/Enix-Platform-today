<?php
$view = file_get_contents(__DIR__ . '/../admin/views/support/view.php');
$checks = [
    '.support-thread-msg.is-visitor{align-self:flex-start' => 'visitor messages must be on the left in admin',
    '.support-thread-msg.is-support{align-self:flex-end' => 'operator replies must be on the right in admin',
    'data-support-admin-image' => 'attachment preview must remain available',
    'data-support-admin-lightbox' => 'admin fullscreen image viewer must remain available',
];
foreach ($checks as $needle => $message) {
    if (strpos($view, $needle) === false) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
}
echo "SUPPORT CENTER ADMIN MIRRORED THREAD STATIC SMOKE: PASS\n";
