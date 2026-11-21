<?php
$view = file_get_contents(__DIR__ . '/../admin/views/support/view.php');
$checks = [
    'width:clamp(320px,33vw,680px)' => 'admin message bubbles must keep roughly one-third viewport width',
    'max-width:78%' => 'admin message bubbles must remain capped on wide screens',
    '@media (max-width:900px){.support-thread-msg{width:min(82%,520px);max-width:82%}}' => 'tablet width fallback must exist',
    '@media (max-width:560px){.support-thread-msg{width:92%;max-width:92%}}' => 'mobile width fallback must exist',
    '.support-thread-msg.is-visitor{align-self:flex-start' => 'visitor messages must remain on the left',
    '.support-thread-msg.is-support{align-self:flex-end' => 'operator replies must remain on the right',
];
foreach ($checks as $needle => $message) {
    if (strpos($view, $needle) === false) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
}
echo "SUPPORT CENTER ADMIN WIDE BUBBLES STATIC SMOKE: PASS\n";
