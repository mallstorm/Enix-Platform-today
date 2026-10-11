<?php
$root = dirname(__DIR__);

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
};

$app = (string)file_get_contents($root . '/core/Core/Application.php');
$provider = (string)file_get_contents($root . '/core/Core/ApplicationServiceProvider.php');
$notifier = (string)file_get_contents($root . '/core/Services/DatabaseRuntimeNotificationService.php');

$assert(str_contains($app, 'ApplicationServiceProvider'), 'Application must delegate core service composition to provider');
foreach (['MailService', 'AntiSpamService', 'RssWidgetService', 'TagService', 'TelegramNotificationService'] as $concrete) {
    $assert(!str_contains($app, $concrete), 'Application must not directly depend on ' . $concrete);
}
$assert(!str_contains($app, 'telegram_last_notified_mode.txt'), 'Application must not own DB runtime notification marker');

foreach (['cache', 'mail', 'anti_spam', 'rss_widgets', 'tag', 'telegram_notifications'] as $serviceKey) {
    $assert(str_contains($provider, "'{$serviceKey}'"), 'provider must register service key ' . $serviceKey);
}
$assert(str_contains($provider, 'DatabaseRuntimeNotificationService'), 'provider must delegate DB runtime notifications');
$assert(str_contains($notifier, 'database.runtime_mode.changed'), 'DB runtime notifier must own mode change event');
$assert(str_contains($notifier, 'telegram_last_notified_mode.txt'), 'DB runtime notifier must own marker state');
$assert(str_contains($notifier, 'LOCK_EX'), 'DB runtime notifier marker writes must be locked');

if (!defined('CORE_DIR')) {
    define('CORE_DIR', $root . '/core');
}
require_once CORE_DIR . '/Autoloader.php';
\Enix\Core\Autoloader::register();
$assert(class_exists(\Enix\Core\ApplicationServiceProvider::class), 'ApplicationServiceProvider must autoload');
$assert(class_exists(\Enix\Services\DatabaseRuntimeNotificationService::class), 'DatabaseRuntimeNotificationService must autoload');

fwrite(STDOUT, "OK application service provider boundaries\n");
