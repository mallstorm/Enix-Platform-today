<?php
$root = dirname(__DIR__);
$controller = file_get_contents($root . '/admin/controllers/SupportController.php');
$view = file_get_contents($root . '/admin/views/support/view.php');
$index = file_get_contents($root . '/admin/views/support/index.php');
$checks = [
    [$controller, 'public function poll($id = null): array', 'admin controller must expose live polling endpoint'],
    [$controller, "'Cache-Control: no-store, no-cache, must-revalidate, max-age=0'", 'poll endpoint must disable response caching'],
    [$controller, "\$this->service->messages((int)\$conversation['id'], \$afterId)", 'poll endpoint must request only messages after last shown ID'],
    [$view, 'data-support-thread', 'admin thread must expose live update container'],
    [$view, 'data-support-message-id', 'rendered messages must expose their IDs'],
    [$view, "?page=support&action=poll&id=", 'admin page must poll live endpoint'],
    [$view, "window.setInterval(poll,pollInterval)", 'admin page must schedule automatic polling'],
    [$view, "message.attachments", 'live renderer must support screenshot attachments'],
    [$view, 'Переписка обновляется автоматически', 'operator must see live update indicator'],
    [$controller, 'public function queuePoll($id = null): array', 'admin controller must expose queue polling endpoint'],
    [$index, '?page=support&action=queuePoll&scope=', 'support queue must poll live endpoint'],
    [$index, 'Очередь обновляется автоматически', 'queue page must show live update indicator'],
    [$index, 'window.location.reload()', 'queue page must refresh when conversations change'],
];
foreach ($checks as [$haystack, $needle, $message]) {
    if (strpos($haystack, $needle) === false) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
}
echo "SUPPORT CENTER ADMIN LIVE POLLING STATIC SMOKE: PASS\n";
