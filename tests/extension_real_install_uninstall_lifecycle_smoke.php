<?php
/**
 * R44F1: штатные EX-пакеты должны быть реальными установленными расширениями,
 * а не runtime-fallback пунктами меню.
 */
declare(strict_types=1);

$root = dirname(__DIR__);
$failures = [];
$assert = static function (bool $condition, string $message) use (&$failures): void {
    if (!$condition) { $failures[] = $message; }
};

$runtimeCode = (string)@file_get_contents($root . '/core/Extensions/ExtensionRuntime.php');
$managerCode = (string)@file_get_contents($root . '/core/Services/ExtensionManagerService.php');
$menuCode = (string)@file_get_contents($root . '/core/Modules/TemplateContentRegistry.php');
$vpnManifest = json_decode((string)@file_get_contents($root . '/extensions/vendor/enix_vpn_watch/enix-extension.json'), true);

$assert(str_contains($runtimeCode, "'enix_vpn_watch'"), 'VPN Watch отсутствует в allowlist штатных EX.');
$assert(str_contains($runtimeCode, "'enix_cron_center'"), 'Cron Center отсутствует в allowlist штатных EX.');
$assert(str_contains($runtimeCode, "'removed'"), 'Runtime не учитывает tombstone удалённых расширений.');
$assert(!str_contains($runtimeCode, 'mergeBundledAdminTools'), 'Старый непостоянный runtime fallback не удалён.');
$assert(str_contains($managerCode, 'archiveManagedRootFiles'), 'Менеджер не архивирует публичные endpoint-файлы.');
$assert(str_contains($managerCode, 'Пользовательские данные сохранены отдельно'), 'Безопасное сохранение данных при удалении не заявлено.');
$assert(!str_contains($menuCode, 'Жёсткий fallback для штатных EX-инструментов'), 'Меню всё ещё имеет независимый fallback без обработчика.');
$assert(is_array($vpnManifest) && !empty($vpnManifest['bundled']), 'VPN Watch не помечен штатным EX-пакетом.');
$assert(is_array($vpnManifest) && !empty($vpnManifest['uninstall']), 'VPN Watch нельзя удалить через manifest.');
$assert(is_array($vpnManifest) && !empty($vpnManifest['preserve_data_on_uninstall']), 'Manifest не сохраняет данные VPN Watch при удалении.');
$managed = is_array($vpnManifest) ? (array)($vpnManifest['managed_root_files'] ?? []) : [];
$managedPaths = array_map(static fn($row): string => is_array($row) ? (string)($row['path'] ?? '') : (string)$row, $managed);
$assert(in_array('vpn-watch-cron.php', $managedPaths, true), 'Web-cron VPN Watch не объявлен управляемым endpoint.');
$assert(in_array('vpn-watch-subscription.php', $managedPaths, true), 'Подписка VPN Watch не объявлена управляемым endpoint.');

foreach ([
    'vpn-watch-cron.php',
    'vpn-watch-subscription.php',
    'extensions/vendor/enix_vpn_watch/cron/check.php',
    'extensions/vendor/enix_vpn_watch/subscription.php',
] as $rel) {
    $code = (string)@file_get_contents($root . '/' . $rel);
    $assert(str_contains($code, "installed']['enix_vpn_watch']['enabled"), $rel . ' не проверяет состояние расширения.');
}

if ($failures) {
    fwrite(STDERR, "R44 lifecycle smoke FAILED:\n- " . implode("\n- ", $failures) . "\n");
    exit(1);
}

echo "R44 lifecycle smoke OK\n";
