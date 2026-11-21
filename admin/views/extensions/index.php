<?php
/** Enix Platform — Центр расширений. */
$section = $section ?? 'overview';
$tabs = $tabs ?? [];
$overview = $overview ?? [];
$extensions = $extensions ?? [];
$package = $package ?? null;
$trashEntries = $trashEntries ?? [];
$logs = $logs ?? [];
$checks = $checks ?? [];
$types = $types ?? [];
$manifestExample = $manifestExample ?? '{}';
$adminPages = $adminPages ?? [];
$bootErrors = $bootErrors ?? [];
$adminPageHtml = $adminPageHtml ?? '';
$message = $message ?? '';
$error = $error ?? '';
$csrf = (string)($csrf_token ?? '');
$h = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$statusClass = static fn($ok): string => !empty($ok) ? 'ec-ok' : 'ec-bad';

$currentBranchLabel = (string)(\Enix\Core\PlatformRelease::metadata()['branch'] ?: '2.3');

$extCategorySvg = static function ($type): string {
    return match ((string)$type) {
        'widget' => '<svg class="ec-svg-icon" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg"><rect x="4" y="4" width="6" height="6" rx="1.5" stroke="currentColor" stroke-width="1.8"/><rect x="14" y="4" width="6" height="6" rx="1.5" stroke="currentColor" stroke-width="1.8"/><rect x="4" y="14" width="6" height="6" rx="1.5" stroke="currentColor" stroke-width="1.8"/><rect x="14" y="14" width="6" height="6" rx="1.5" stroke="currentColor" stroke-width="1.8"/></svg>',
        'payment_provider' => '<svg class="ec-svg-icon" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg"><rect x="3" y="6" width="18" height="12" rx="3" stroke="currentColor" stroke-width="1.8"/><path d="M3 10.5H21" stroke="currentColor" stroke-width="1.8"/><path d="M7 15.5H11" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>',
        'email_provider' => '<svg class="ec-svg-icon" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg"><rect x="3" y="5" width="18" height="14" rx="2.5" stroke="currentColor" stroke-width="1.8"/><path d="M5 8L12 13L19 8" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>',
        'sms_provider' => '<svg class="ec-svg-icon" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg"><path d="M7 18.5H5.5C4.67 18.5 4 17.83 4 17V7C4 6.17 4.67 5.5 5.5 5.5H18.5C19.33 5.5 20 6.17 20 7V17C20 17.83 19.33 18.5 18.5 18.5H10.5L7 21V18.5Z" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/><path d="M8 10H16M8 13.5H13.5" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>',
        'oauth_provider' => '<svg class="ec-svg-icon" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg"><circle cx="12" cy="8" r="3" stroke="currentColor" stroke-width="1.8"/><path d="M6 19C6.84 16.64 9.09 15 12 15C14.91 15 17.16 16.64 18 19" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/><path d="M18 6.5H21M19.5 5V8" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>',
        'import_adapter' => '<svg class="ec-svg-icon" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg"><path d="M12 4V14" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/><path d="M8.5 10.5L12 14L15.5 10.5" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/><path d="M5 17.5H19" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/><rect x="4" y="16" width="16" height="4" rx="1.5" stroke="currentColor" stroke-width="1.8"/></svg>',
        'integration_provider' => '<svg class="ec-svg-icon" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg"><path d="M10 7.5L8 5.5C6.62 4.12 4.38 4.12 3 5.5C1.62 6.88 1.62 9.12 3 10.5L5 12.5" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/><path d="M14 16.5L16 18.5C17.38 19.88 19.62 19.88 21 18.5C22.38 17.12 22.38 14.88 21 13.5L19 11.5" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/><path d="M8 16L16 8" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>',
        'admin_tool' => '<svg class="ec-svg-icon" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg"><path d="M14.5 5.5L18.5 9.5" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/><path d="M4 20L10 14" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/><path d="M11 6L18 13L15.5 15.5L8.5 8.5L11 6Z" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/><path d="M6 4L10 8" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/><path d="M4.5 6.5L7.5 3.5L10.5 6.5L7.5 9.5L4.5 6.5Z" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/></svg>',
        'security' => '<svg class="ec-svg-icon" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg"><path d="M12 3L18.5 5.5V11.5C18.5 15.45 15.93 19 12 20.5C8.07 19 5.5 15.45 5.5 11.5V5.5L12 3Z" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/><path d="M9.5 11.5L11.2 13.2L14.8 9.6" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>',
        'analytics' => '<svg class="ec-svg-icon" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg"><path d="M5 19.5H19" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/><rect x="6" y="11" width="2.8" height="6.5" rx="1" fill="currentColor"/><rect x="10.6" y="8" width="2.8" height="9.5" rx="1" fill="currentColor"/><rect x="15.2" y="5" width="2.8" height="12.5" rx="1" fill="currentColor"/></svg>',
        'template_pack' => '<svg class="ec-svg-icon" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg"><rect x="4" y="5" width="13" height="11" rx="2" stroke="currentColor" stroke-width="1.8"/><path d="M8 19H19C20.1 19 21 18.1 21 17V9" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>',
        'vertical_pack' => '<svg class="ec-svg-icon" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg"><rect x="4" y="4" width="5" height="16" rx="1.5" stroke="currentColor" stroke-width="1.8"/><rect x="10.5" y="4" width="3" height="16" rx="1.5" stroke="currentColor" stroke-width="1.8"/><rect x="15" y="4" width="5" height="16" rx="1.5" stroke="currentColor" stroke-width="1.8"/></svg>',
        default => '<svg class="ec-svg-icon" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg"><path d="M12 4L13.9 9.1L19 11L13.9 12.9L12 18L10.1 12.9L5 11L10.1 9.1L12 4Z" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/></svg>',
    };
};

$extTypeLabel = static function ($type): string {
    return match ((string)$type) {
        'widget' => 'Виджет',
        'payment_provider' => 'Платёжная система',
        'delivery_provider' => 'Доставка',
        'email_provider' => 'Email-провайдер',
        'sms_provider' => 'SMS-провайдер',
        'oauth_provider' => 'OAuth',
        'import_adapter' => 'Импорт',
        'template_pack' => 'Пакет шаблонов',
        'vertical_pack' => 'Вертикаль',
        'admin_tool' => 'Инструмент',
        'content_ai' => 'AI-контент',
        'integration_provider' => 'Интеграция',
        'security' => 'Безопасность',
        'analytics' => 'Аналитика',
        default => (string)($type ?: 'Расширение'),
    };
};

$extCategoryIcon = static function ($type): string {
    return match ((string)$type) {
        'widget' => '▦',
        'payment_provider' => '▭',
        'email_provider' => '✉',
        'import_adapter' => '⇩',
        'integration_provider' => '∞',
        'admin_tool' => '⚒',
        'security' => '◇',
        'analytics' => '↗',
        'sms_provider' => '✆',
        'oauth_provider' => '◎',
        'template_pack' => '▣',
        'vertical_pack' => '◆',
        default => '✦',
    };
};

$extCategoryTone = static function ($type): string {
    return match ((string)$type) {
        'widget' => 'blue',
        'payment_provider' => 'green',
        'email_provider' => 'violet',
        'import_adapter' => 'orange',
        'integration_provider' => 'cyan',
        'admin_tool' => 'pink',
        'security' => 'emerald',
        'analytics' => 'amber',
        default => 'slate',
    };
};

$extInitials = static function (array $extension) use ($extCategoryIcon): string {
    $icon = $extCategoryIcon((string)($extension['type'] ?? ''));
    if ($icon !== '✦') { return $icon; }
    $title = trim((string)($extension['title'] ?? $extension['id'] ?? 'EX'));
    if ($title === '') { return 'EX'; }
    $parts = preg_split('/[\s_\-]+/u', $title) ?: [];
    $letters = '';
    foreach ($parts as $part) {
        $part = trim($part);
        if ($part !== '') { $letters .= mb_strtoupper(mb_substr($part, 0, 1)); }
        if (mb_strlen($letters) >= 2) { break; }
    }
    return $letters !== '' ? $letters : 'EX';
};

$categoryCounts = [];
foreach ((array)$extensions as $extension) {
    $key = (string)($extension['type'] ?? 'other');
    $categoryCounts[$key] = ($categoryCounts[$key] ?? 0) + 1;
}
$preferredTypes = ['widget', 'payment_provider', 'email_provider', 'import_adapter', 'integration_provider', 'admin_tool'];
$typesByKey = [];
foreach ((array)$types as $type) {
    $key = (string)($type['key'] ?? '');
    if ($key !== '') { $typesByKey[$key] = $type; }
}
$categoryCards = [];
foreach ($preferredTypes as $key) {
    $row = (array)($typesByKey[$key] ?? ['key' => $key, 'title' => $extTypeLabel($key), 'description' => '']);
    $row['count'] = (int)($categoryCounts[$key] ?? 0);
    $categoryCards[] = $row;
}

$activeTotal = (int)($overview['enabled_total'] ?? 0);
$installedTotal = (int)($overview['installed_total'] ?? count($extensions));
$disabledTotal = (int)($overview['disabled_total'] ?? max(0, $installedTotal - $activeTotal));
$errorTotal = (int)($overview['error_total'] ?? 0);
$reviewTotal = (int)($overview['needs_review_total'] ?? 0);
$updateTotal = (int)($overview['updates_total'] ?? ($overview['available_updates_total'] ?? 0));

$systemStrip = [
    ['label' => 'Поддерживаемая ветка:', 'value' => $currentBranchLabel, 'tone' => 'badge'],
    ['label' => 'Путь установки:', 'value' => (string)($overview['extensions_dir'] ?? 'extensions/vendor/')],
    ['label' => 'Путь дополнения:', 'value' => (string)($overview['data_dir'] ?? 'data/extensions/')],
    ['label' => 'Состояние системы:', 'value' => !empty($overview['zip_available']) ? 'OK' : 'ZipArchive недоступен', 'ok' => !empty($overview['zip_available'])],
];
$permissionRows = [
    'Доступ к /extensions',
    'Чтение конфигурации',
    'Запись логов',
    'Доступ к Runtime data',
    'Выполнение фоновых задач',
    'Runtime only after enable',
];
$recentLogs = array_slice((array)$logs, 0, 5);
$tabIcons = [
    'overview' => '▦', 'catalog' => '▭',
    'logs' => '▤', 'check' => '◎', 'sdk' => '&lt;/&gt;',
];

$renderTabs = static function () use ($tabs, $section, $h, $tabIcons): void {
?>
<nav class="ec-tabs" aria-label="Разделы Центра расширений">
    <?php foreach ($tabs as $key => $tab): ?>
        <?php if (in_array((string)$key, ['installed','upload'], true)) { continue; } ?>
        <a class="ec-tab <?= $section === $key ? 'is-active' : '' ?>" href="?page=extensions&section=<?= urlencode((string)$key) ?>">
            <i><?= $tabIcons[$key] ?? '•' ?></i><span><?= $h($tab[0] ?? $key) ?></span>
        </a>
    <?php endforeach; ?>
</nav>
<?php
};

$renderExtensionTable = static function (array $rows, string $csrfToken = '', bool $compact = false, string $returnSection = 'overview') use ($h, $extTypeLabel, $extInitials, $extCategoryTone): void {
?>
    <?php if (empty($rows)): ?>
        <div class="ec-empty-state">
            <div class="ec-empty-icon">✦</div>
            <strong>Внешние расширения пока не установлены</strong>
            <span>Это нормальное состояние clean-релиза. Встроенные возможности CMS остаются частью ядра и не вынесены в расширения. Для начала работы загрузите ZIP-архив внешнего расширения.</span>
            <a class="ec-text-link" href="?page=extensions&section=overview#overview-upload">Загрузить первый ZIP-архив →</a>
        </div>
    <?php else: ?>
        <div class="ec-table-wrap">
            <table class="ec-table <?= $compact ? 'is-compact' : '' ?>">
                <thead>
                    <tr>
                        <th>Расширение</th>
                        <th>Тип</th>
                        <th>Версия</th>
                        <th>Статус</th>
                        <th class="ec-actions-col">Действия</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($rows as $extension): ?>
                    <?php
                    $id = (string)($extension['id'] ?? '');
                    $enabled = !empty($extension['enabled']);
                    $hasErrors = !empty($extension['errors']);
                    $tone = $extCategoryTone((string)($extension['type'] ?? ''));
                    ?>
                    <tr id="ext-<?= $h($id) ?>" class="ec-extension-row" data-extension-id="<?= $h($id) ?>">
                        <td>
                            <div class="ec-ext-cell">
                                <div class="ec-ext-icon tone-<?= $h($tone) ?> <?= $enabled ? 'is-on' : 'is-off' ?>"><?= $h($extInitials($extension)) ?></div>
                                <div><strong><?= $h($extension['title'] ?? $id) ?></strong><span><?= $h($id) ?></span><?php if (!$compact && !empty($extension['description'])): ?><small><?= $h($extension['description']) ?></small><?php endif; ?><?php if (!$compact && !empty($extension['preserve_data_on_uninstall'])): ?><small>При удалении код и публичные endpoint-файлы уйдут в корзину, данные <?= $h($extension['data_path'] ?? ('data/extensions/' . $id)) ?> сохранятся.</small><?php endif; ?></div>
                            </div>
                            <?php if ($hasErrors): ?><div class="ec-inline-alert is-error"><?= $h(implode('; ', (array)$extension['errors'])) ?></div><?php endif; ?>
                            <?php if (!$compact && !empty($extension['warnings'])): ?><div class="ec-inline-alert is-warning"><?= $h(implode('; ', (array)$extension['warnings'])) ?></div><?php endif; ?>
                        </td>
                        <td><?= $h($extTypeLabel($extension['type'] ?? '')) ?></td>
                        <td><?= $h($extension['version'] ?? '—') ?></td>
                        <td><span class="ec-status <?= $hasErrors ? 'is-error' : ($enabled ? 'is-active' : 'is-disabled') ?>"><?= $h($hasErrors ? 'Ошибка' : ($enabled ? 'Активно' : 'Отключено')) ?></span></td>
                        <td>
                            <div class="ec-row-actions">
                                <a class="ec-icon-button" title="Настройки" href="?page=extensions&section=overview#ext-<?= urlencode($id) ?>">⚙</a>
                                <form method="post" class="ec-inline-form ec-toggle-form" data-ec-form="toggle" data-next-state="<?= $enabled ? 'disabled' : 'enabled' ?>">
                                    <input type="hidden" name="csrf_token" value="<?= $h($csrfToken) ?>">
                                    <input type="hidden" name="return_section" value="<?= $h($returnSection) ?>">
                                    <input type="hidden" name="extension_action" value="<?= $enabled ? 'disable' : 'enable' ?>">
                                    <input type="hidden" name="extension_id" value="<?= $h($id) ?>">
                                    <button type="submit" class="ec-toggle <?= $enabled ? 'is-on' : '' ?>" title="<?= $enabled ? 'Отключить' : 'Включить' ?>"><span></span></button>
                                </form>
                                <?php if (!empty($extension['uninstallable'])): ?>
                                <form method="post" class="ec-inline-form ec-uninstall-form" data-ec-form="uninstall" onsubmit="return confirm('Безопасно удалить расширение? Код и принадлежащие ему публичные endpoint-файлы будут перенесены в корзину. Пользовательские данные сохранятся отдельно.');">
                                    <input type="hidden" name="csrf_token" value="<?= $h($csrfToken) ?>">
                                    <input type="hidden" name="return_section" value="<?= $h($returnSection) ?>">
                                    <input type="hidden" name="extension_action" value="uninstall">
                                    <input type="hidden" name="extension_id" value="<?= $h($id) ?>">
                                    <button class="ec-icon-button is-danger" type="submit" title="Безопасно удалить">🗑</button>
                                </form>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
<?php
};

$renderTrashTable = static function (array $rows, string $csrfToken = '') use ($h): void {
?>
    <?php if (empty($rows)): ?>
        <div class="ec-empty-state is-compact">
            <div class="ec-empty-icon">✓</div>
            <strong>Корзина расширений пуста</strong>
            <span>Безопасно удалённые расширения будут появляться здесь до окончательной очистки.</span>
        </div>
    <?php else: ?>
        <div class="ec-trash-toolbar">
            <div><strong>Корзина расширений</strong><span><?= count($rows) ?> записей</span></div>
            <form method="post" onsubmit="return confirm('Очистить корзину расширений? Все записи будут удалены навсегда.');">
                <input type="hidden" name="csrf_token" value="<?= $h($csrfToken) ?>">
                <input type="hidden" name="extension_action" value="purge_trash">
                <button class="btn btn-danger" type="submit">Очистить корзину</button>
            </form>
        </div>
        <div class="ec-table-wrap">
            <table class="ec-table is-compact">
                <thead><tr><th>Расширение</th><th>Размер</th><th>Дата</th><th>Путь</th><th class="ec-actions-col">Действия</th></tr></thead>
                <tbody>
                <?php foreach ($rows as $row): ?>
                    <tr>
                        <td><strong><?= $h($row['title'] ?? $row['extension_id'] ?? $row['name'] ?? '') ?></strong><span><?= $h($row['name'] ?? '') ?></span></td>
                        <td><?= $h($row['size'] ?? '0 B') ?></td>
                        <td><?= $h($row['modified_at'] ?? '') ?></td>
                        <td><code><?= $h($row['path'] ?? '') ?></code></td>
                        <td>
                            <div class="ec-row-actions">
                                <form method="post" class="ec-inline-form" onsubmit="return confirm('Восстановить расширение из корзины? Оно будет восстановлено отключённым.');">
                                    <input type="hidden" name="csrf_token" value="<?= $h($csrfToken) ?>">
                                    <input type="hidden" name="extension_action" value="restore_trash">
                                    <input type="hidden" name="trash_entry" value="<?= $h($row['name'] ?? '') ?>">
                                    <button class="btn btn-sm btn-secondary" type="submit">Восстановить</button>
                                </form>
                                <form method="post" class="ec-inline-form" onsubmit="return confirm('Удалить эту запись навсегда? Восстановление после этого будет невозможно.');">
                                    <input type="hidden" name="csrf_token" value="<?= $h($csrfToken) ?>">
                                    <input type="hidden" name="extension_action" value="delete_trash_entry">
                                    <input type="hidden" name="trash_entry" value="<?= $h($row['name'] ?? '') ?>">
                                    <button class="btn btn-sm btn-danger" type="submit">Удалить навсегда</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
<?php
};

$renderPackageSummary = static function (array $package, string $csrfToken = '', string $returnSection = 'overview') use ($h): void {
?>
    <section class="ec-card ec-package <?= !empty($package['ok']) ? 'is-ok' : 'is-bad' ?>">
        <div class="ec-card-head"><h3>Сводка проверки архива</h3><span class="ec-risk">Риск: <?= $h($package['risk'] ?? '—') ?></span></div>
        <div class="ec-summary-grid">
            <div><span>ID</span><strong><?= $h($package['manifest']['id'] ?? '—') ?></strong></div>
            <div><span>Название</span><strong><?= $h($package['manifest']['title'] ?? '—') ?></strong></div>
            <div><span>Версия</span><strong><?= $h($package['manifest']['version'] ?? '—') ?></strong></div>
            <div><span>Тип</span><strong><?= $h($package['manifest']['category'] ?? '—') ?></strong></div>
            <div><span>Файлов</span><strong><?= (int)($package['file_count'] ?? 0) ?></strong></div>
            <div><span>Token</span><strong><?= $h($package['token'] ?? '—') ?></strong></div>
        </div>
        <?php if (!empty($package['errors'])): ?><div class="ec-inline-alert is-error"><strong>Ошибки:</strong> <?= $h(implode('; ', (array)$package['errors'])) ?></div><?php endif; ?>
        <?php if (!empty($package['warnings'])): ?><div class="ec-inline-alert is-warning"><strong>Предупреждения:</strong> <?= $h(implode('; ', (array)$package['warnings'])) ?></div><?php endif; ?>
        <?php if (!empty($package['permissions'])): ?><div class="ec-chips"><b>Права:</b><?php foreach ($package['permissions'] as $permission): ?><span><?= $h($permission) ?></span><?php endforeach; ?></div><?php endif; ?>
        <?php if (!empty($package['hooks'])): ?><div class="ec-chips"><b>Hooks:</b><?php foreach ($package['hooks'] as $hook): ?><span><?= $h($hook) ?></span><?php endforeach; ?></div><?php endif; ?>
        <details class="ec-details"><summary>Первые файлы пакета</summary><pre><?php foreach (array_slice((array)($package['files'] ?? []), 0, 80) as $file) { echo $h($file) . "\n"; } ?></pre></details>
        <?php if (!empty($package['ok'])): ?>
            <form method="post" class="ec-form-actions">
                <input type="hidden" name="csrf_token" value="<?= $h($csrfToken) ?>">
                <input type="hidden" name="return_section" value="<?= $h($returnSection) ?>">
                <input type="hidden" name="extension_action" value="install_staged">
                <input type="hidden" name="token" value="<?= $h($package['token'] ?? '') ?>">
                <button class="btn btn-primary">Установить расширение</button>
                <a class="btn btn-secondary" href="?page=extensions&section=<?= urlencode($returnSection) ?>">Отмена</a>
            </form>
        <?php endif; ?>
    </section>
<?php
};
?>

<?php if ($section === 'runtime_page'): ?>
    <?php if ($error): ?><div class="alert alert-error"><?= $h($error) ?></div><?php endif; ?>
    <?php if ($message): ?><div class="alert alert-success"><?= $h($message) ?></div><?php endif; ?>
    <?php if (!empty($bootErrors)): ?><div class="alert alert-warning">Runtime расширений загрузился с предупреждениями. Проверьте Центр расширений → Проверка.</div><?php endif; ?>
    <div class="extension-runtime-face" data-extension-runtime-face="1">
        <?= (string)$adminPageHtml ?>
    </div>
    <style>
        .extension-runtime-face{display:block;min-width:0;}
        .extension-runtime-face > *:first-child{margin-top:0!important;}
    </style>
    <?php return; ?>
<?php endif; ?>

<div class="ec-shell ec-compact-layout">
    <?php if ($error): ?><div class="alert alert-error"><?= $h($error) ?></div><?php endif; ?>
    <?php if ($message): ?><div class="alert alert-success"><?= $h($message) ?></div><?php endif; ?>
    <?php if (!empty($bootErrors)): ?><div class="alert alert-warning">Runtime расширений загрузился с предупреждениями. Откройте вкладку «Проверка» для деталей.</div><?php endif; ?>

    <div class="ec-page-lead">
        <span>Установка, управление и мониторинг дополнительных пакетов ENIX PLATFORM.</span>
    </div>

    <?php $renderTabs(); ?>

    <?php if ($section === 'overview'): ?>
        <?php if (is_array($package)): ?><?php $renderPackageSummary($package, $csrf, 'overview'); ?><?php endif; ?>
        <section class="ec-kpi-row" aria-label="Ключевые показатели Центра расширений">
            <a class="ec-kpi tone-blue" href="?page=extensions&section=overview#installed-list"><i>✚</i><span>Установлено</span><strong><?= $installedTotal ?></strong></a>
            <a class="ec-kpi tone-green" href="?page=extensions&section=overview#installed-list"><i>✓</i><span>Активно</span><strong><?= $activeTotal ?></strong></a>
            <a class="ec-kpi tone-orange" href="?page=extensions&section=overview#installed-list"><i>Ⅱ</i><span>Отключено</span><strong><?= $disabledTotal ?></strong></a>
            <a class="ec-kpi tone-red" href="?page=extensions&section=check"><i>!</i><span>Ошибки</span><strong><?= $errorTotal ?></strong></a>
            <a class="ec-kpi tone-violet" href="?page=extensions&section=check"><i>⌛</i><span>На проверке</span><strong><?= $reviewTotal ?></strong></a>
        </section>

        <div class="ec-main-grid">
            <main class="ec-main-column">
                <section class="ec-card ec-system-strip-card">
                    <h3>Система расширений</h3>
                    <div class="ec-system-strip">
                        <?php foreach ($systemStrip as $row): ?>
                        <div><span><?= $h($row['label']) ?></span><strong class="<?= !empty($row['tone']) ? 'ec-version-badge' : (array_key_exists('ok', $row) ? (!empty($row['ok']) ? 'is-ok' : 'is-bad') : '') ?>"><?= $h($row['value']) ?></strong><?php if (array_key_exists('ok', $row) && !empty($row['ok'])): ?><b>✓</b><?php endif; ?></div>
                        <?php endforeach; ?>
                    </div>
                </section>

                <section class="ec-card ec-installed-card" id="installed-list">
                    <div class="ec-card-head">
                        <h3>Установленные расширения</h3>
                        <form method="post" enctype="multipart/form-data" class="ec-head-upload-form" id="overview-upload">
                            <input type="hidden" name="csrf_token" value="<?= $h($csrf) ?>">
                            <input type="hidden" name="extension_action" value="upload_package">
                            <input type="hidden" name="return_section" value="overview">
                            <label class="btn btn-primary ec-head-upload-btn"><span>⇧</span> Загрузить архив<input type="file" name="extension_zip" accept=".zip" required onchange="this.form.submit()"></label>
                        </form>
                    </div>
                    <?php $renderExtensionTable((array)$extensions, $csrf, true, 'overview'); ?>
                </section>
                <?php if (!empty($trashEntries)): ?>
                <section class="ec-card ec-extension-trash-card">
                    <div class="ec-card-head"><h3>Корзина расширений</h3><span class="ec-muted">Восстановление или удаление навсегда</span></div>
                    <?php $renderTrashTable((array)$trashEntries, $csrf); ?>
                </section>
                <?php endif; ?>
            </main>

        </div>

        <section class="ec-card ec-categories-card">
            <h3>Категории расширений</h3>
            <div class="ec-category-row">
                <?php foreach ($categoryCards as $card): ?>
                <?php $tone = $extCategoryTone((string)($card['key'] ?? '')); ?>
                <a class="ec-category-card tone-<?= $h($tone) ?>" href="?page=extensions&section=catalog">
                    <span class="ec-category-icon tone-<?= $h($tone) ?>"><?= $extCategorySvg((string)($card['key'] ?? '')) ?></span>
                    <span><?= $h($card['title'] ?? $extTypeLabel($card['key'] ?? '')) ?></span>
                    <strong><?= (int)($card['count'] ?? 0) ?></strong>
                    <small>Перейти →</small>
                </a>
                <?php endforeach; ?>
            </div>
        </section>

        <?php if (!empty($recentLogs)): ?>
        <section class="ec-card ec-log-preview-card">
            <div class="ec-card-head"><h3>Последние действия</h3><a class="ec-text-link" href="?page=extensions&section=logs">Все логи →</a></div>
            <div class="ec-activity-list">
                <?php foreach ($recentLogs as $log): ?><div><i>✓</i><span><strong><?= $h($log['action'] ?? 'Событие') ?></strong><small><?= $h($log['message'] ?? '') ?></small></span><time><?= $h($log['created_at'] ?? '') ?></time></div><?php endforeach; ?>
            </div>
        </section>
        <?php endif; ?>
    <?php endif; ?>


    <?php if ($section === 'catalog'): ?>
        <section class="ec-card">
            <h3>Каталог типов расширений</h3>
            <p>Это справочник поддерживаемых типов ZIP-расширений. Онлайн-магазин не используется: пакет загружается локально, проверяется и устанавливается только после подтверждения администратора.</p>
            <div class="ec-type-grid">
                <?php foreach ($types as $type): ?>
                <div class="ec-type-card"><span class="ec-type-icon tone-<?= $h($extCategoryTone((string)($type['key'] ?? ''))) ?>"><?= $extCategorySvg((string)($type['key'] ?? '')) ?></span><strong><?= $h($type['title'] ?? '') ?></strong><code><?= $h($type['key'] ?? '') ?></code><p><?= $h($type['description'] ?? '') ?></p></div>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endif; ?>

    <?php if ($section === 'logs'): ?>
        <section class="ec-card">
            <div class="ec-card-head"><h3>Логи Центра расширений</h3><form method="post" class="ec-inline-form" onsubmit="return confirm('Очистить логи Центра расширений?');"><input type="hidden" name="csrf_token" value="<?= $h($csrf) ?>"><input type="hidden" name="extension_action" value="clear_logs"><button class="btn btn-sm btn-secondary" type="submit">Очистить</button></form></div>
            <?php if (empty($logs)): ?><div class="ec-empty-state"><strong>Событий пока нет</strong><span>Загрузка, установка, включение, отключение и удаление будут записываться здесь.</span></div><?php endif; ?>
            <?php foreach ($logs as $log): ?>
                <div class="ec-log"><span><?= $h($log['created_at'] ?? '') ?></span><strong><?= $h($log['action'] ?? '') ?></strong><p><?= $h($log['message'] ?? '') ?></p></div>
            <?php endforeach; ?>
        </section>
    <?php endif; ?>

    <?php if ($section === 'check'): ?>
        <section class="ec-card">
            <h3>Проверка Центра расширений</h3>
            <div class="ec-checks">
                <?php foreach ($checks as $check): ?>
                    <div class="ec-check <?= $statusClass($check['ok'] ?? false) ?>"><strong><?= $h($check['label'] ?? '') ?></strong><span><?= $h($check['hint'] ?? '') ?></span></div>
                <?php endforeach; ?>
                <?php foreach ($bootErrors as $err): ?>
                    <div class="ec-check ec-bad"><strong>Runtime: <?= $h($err['extension'] ?? '') ?></strong><span><?= $h($err['message'] ?? '') ?></span></div>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endif; ?>

    <?php if ($section === 'sdk'): ?>
        <div class="ec-sub-layout">
            <main class="ec-sub-main">
                <section class="ec-card">
                    <h3>Структура архива</h3>
                    <pre class="ec-code">hello_widget.zip
└── hello_widget/
    ├── enix-extension.json
    ├── src/HelloWidgetExtension.php
    ├── assets/
    └── README_RU.md</pre>
                    <h3>Manifest</h3>
                    <pre class="ec-code"><?= $h($manifestExample) ?></pre>
                </section>
            </main>
            <aside class="ec-sub-side"><section class="ec-card"><h3>PHP entry</h3><pre class="ec-code">&lt;?php
namespace EnixExtension\HelloWidget;

use Enix\Extensions\EnixExtensionInterface;
use Enix\Extensions\ExtensionRegistry;

final class HelloWidgetExtension implements EnixExtensionInterface
{
    public function id(): string { return 'hello_widget'; }
    public function title(): string { return 'Hello Widget'; }
    public function register(ExtensionRegistry $registry): void
    {
        $registry-&gt;addHook('admin.dashboard.widgets', static function ($payload) {
            $payload[] = ['title' =&gt; 'Hello', 'body' =&gt; 'Расширение работает'];
            return $payload;
        });
    }
}</pre></section></aside>
        </div>
    <?php endif; ?>

    <?php if ($section === 'runtime_page'): ?>
        <section class="ec-card"><div class="ec-card-head"><h3>Страница расширения</h3><a class="btn btn-secondary" href="?page=extensions">Назад</a></div><?= (string)$adminPageHtml ?></section>
    <?php endif; ?>
</div>

<style>
.ec-shell{display:grid;gap:16px}.ec-compact-layout{--ec-blue:#0b65ff;--ec-border:#e4ecf7;--ec-text:#172033;--ec-muted:#607089;--ec-shadow:0 8px 22px rgba(15,23,42,.045)}.ec-page-title h2{margin:0;color:#0f315f;font-size:1.65rem;font-weight:950}.ec-page-title p{margin:7px 0 0;color:#66758b}.ec-tabs{display:flex;align-items:center;gap:22px;border-bottom:1px solid #dde7f4;overflow:auto}.ec-tab{position:relative;text-decoration:none;color:#35445a;font-weight:850;padding:13px 0 14px;display:inline-flex;align-items:center;gap:8px;white-space:nowrap}.ec-tab i{font-style:normal;color:#596a82;font-weight:900}.ec-tab.is-active{color:#0b65ff}.ec-tab.is-active i{color:#0b65ff}.ec-tab.is-active:after{content:"";position:absolute;left:0;right:0;bottom:-1px;height:3px;border-radius:3px;background:#0b65ff}.ec-card{background:#fff;border:1px solid var(--ec-border);border-radius:14px;box-shadow:var(--ec-shadow);padding:16px}.ec-card h3{margin:0 0 14px;color:#142238;font-size:1.05rem;font-weight:950}.ec-card-head{display:flex;justify-content:space-between;gap:12px;align-items:center;margin-bottom:13px}.ec-card-head h3{margin:0}.ec-text-link{color:#0863e5;text-decoration:none;font-weight:900}.ec-kpi-row{display:grid;grid-template-columns:repeat(5,minmax(0,1fr));gap:16px}.ec-kpi{display:grid;grid-template-columns:58px 1fr;align-items:center;gap:12px;border:1px solid #e2ebf6;border-radius:13px;padding:18px;text-decoration:none;color:#172033;min-height:92px}.ec-kpi i{grid-row:span 2;width:58px;height:58px;border-radius:50%;display:grid;place-items:center;color:#fff;font-size:1.45rem;font-style:normal;font-weight:950}.ec-kpi span{color:#3d4e64;font-weight:800}.ec-kpi strong{font-size:1.85rem;line-height:1}.tone-blue{background:#f2f8ff}.tone-blue i{background:linear-gradient(135deg,#0ea5e9,#2563eb)}.tone-green{background:#f2fff7}.tone-green i{background:linear-gradient(135deg,#22c55e,#16a34a)}.tone-orange{background:#fff8ee}.tone-orange i{background:linear-gradient(135deg,#f59e0b,#f97316)}.tone-red{background:#fff4f5}.tone-red i{background:linear-gradient(135deg,#fb7185,#ef4444)}.tone-violet{background:#f8f4ff}.tone-violet i{background:linear-gradient(135deg,#8b5cf6,#7c3aed)}.tone-cyan{background:#f0fbff}.tone-cyan i{background:linear-gradient(135deg,#0ea5e9,#06b6d4)}.tone-pink{background:#fff4fb}.tone-pink i{background:linear-gradient(135deg,#ec4899,#d946ef)}.tone-emerald{background:#f0fdf4}.tone-emerald i{background:linear-gradient(135deg,#10b981,#22c55e)}.tone-amber{background:#fff7ed}.tone-amber i{background:linear-gradient(135deg,#f59e0b,#f97316)}.tone-slate{background:#f8fafc}.tone-slate i{background:linear-gradient(135deg,#94a3b8,#64748b)}.ec-main-grid{display:grid;grid-template-columns:1fr;gap:16px;align-items:start}.ec-main-column,.ec-side-column{display:grid;gap:16px}.ec-system-strip{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));border:1px solid #e5edf7;border-radius:12px;overflow:hidden;background:#fbfdff}.ec-system-strip div{padding:14px 16px;border-right:1px solid #e5edf7;display:grid;gap:8px;position:relative}.ec-system-strip div:last-child{border-right:0}.ec-system-strip span{color:#66758b;font-weight:700}.ec-system-strip strong{color:#1c2b40;overflow-wrap:anywhere}.ec-system-strip b,.ec-permission-list b{color:#16a34a;border:1px solid #bbf7d0;border-radius:50%;width:22px;height:22px;display:grid;place-items:center;position:absolute;right:14px;bottom:13px}.ec-version-badge{display:inline-flex;width:max-content;background:#e8f1ff;color:#0b65ff!important;border-radius:7px;padding:5px 8px}.is-ok{color:#16a34a!important}.is-bad{color:#dc2626!important}.ec-table-wrap{overflow:auto}.ec-table{width:100%;border-collapse:separate;border-spacing:0;font-size:.92rem}.ec-table th{background:#f8fafc;color:#53637a;text-align:left;padding:12px 12px;border-top:1px solid #edf2f7;border-bottom:1px solid #edf2f7}.ec-table th:first-child{border-left:1px solid #edf2f7;border-radius:10px 0 0 0}.ec-table th:last-child{border-right:1px solid #edf2f7;border-radius:0 10px 0 0}.ec-table td{padding:13px 12px;border-bottom:1px solid #edf2f7;vertical-align:middle}.ec-actions-col{text-align:center}.ec-ext-cell{display:flex;align-items:center;gap:12px}.ec-ext-cell strong,.ec-ext-cell span,.ec-ext-cell small{display:block}.ec-ext-cell span{color:#64748b;font-size:.82rem;margin-top:2px}.ec-ext-cell small{color:#75859b;margin-top:4px;max-width:420px}.ec-ext-icon{width:38px;height:38px;border-radius:9px;display:grid;place-items:center;color:#fff;font-weight:950;font-size:1rem;box-shadow:0 8px 18px rgba(15,23,42,.08)}.ec-ext-icon.tone-blue{background:linear-gradient(135deg,#0ea5e9,#2563eb)}.ec-ext-icon.tone-green{background:linear-gradient(135deg,#22c55e,#16a34a)}.ec-ext-icon.tone-violet{background:linear-gradient(135deg,#8b5cf6,#7c3aed)}.ec-ext-icon.tone-orange{background:linear-gradient(135deg,#f59e0b,#f97316)}.ec-ext-icon.tone-cyan{background:linear-gradient(135deg,#0ea5e9,#06b6d4)}.ec-ext-icon.tone-pink{background:linear-gradient(135deg,#ec4899,#d946ef)}.ec-ext-icon.tone-emerald{background:linear-gradient(135deg,#10b981,#22c55e)}.ec-ext-icon.tone-amber{background:linear-gradient(135deg,#f59e0b,#f97316)}.ec-ext-icon.tone-slate{background:linear-gradient(135deg,#94a3b8,#64748b)}.ec-ext-icon.is-off{filter:saturate(.72);opacity:.76}.ec-status{display:inline-flex;align-items:center;border-radius:8px;padding:5px 10px;font-weight:850;font-size:.78rem}.ec-status.is-active{background:#dff8e6;color:#16833a}.ec-status.is-disabled{background:#fff2df;color:#f97316}.ec-status.is-error{background:#fee2e2;color:#991b1b}.ec-row-actions{display:flex;justify-content:center;align-items:center;gap:9px}.ec-inline-form{margin:0}.ec-icon-button{width:34px;height:34px;border:1px solid #dfe7f1;border-radius:9px;display:grid;place-items:center;text-decoration:none;background:#fff;color:#18324d;cursor:pointer}.ec-icon-button.is-danger{border-color:#ffd9d9;color:#ef4444;background:#fff}.ec-toggle{width:38px;height:22px;border:0;border-radius:999px;background:#cbd5e1;position:relative;cursor:pointer;vertical-align:middle}.ec-toggle span{position:absolute;left:3px;top:3px;width:16px;height:16px;border-radius:50%;background:#fff;box-shadow:0 2px 6px rgba(0,0,0,.18);transition:.16s}.ec-toggle.is-on{background:#0b65ff}.ec-toggle.is-on span{transform:translateX(16px)}.ec-danger-menu{position:relative}.ec-danger-menu summary{list-style:none;width:34px;height:34px;display:grid;place-items:center;border:1px solid #ffd9d9;color:#ef4444;background:#fff;border-radius:9px;cursor:pointer}.ec-danger-menu summary::-webkit-details-marker{display:none}.ec-danger-menu div{position:absolute;right:0;top:40px;z-index:10;background:#fff;border:1px solid #e5ebf4;border-radius:12px;padding:10px;box-shadow:0 16px 34px rgba(15,23,42,.16);min-width:230px}.ec-confirm{width:100%;border:1px solid #d9e2f1;border-radius:8px;padding:7px;margin-bottom:8px}.ec-inline-alert{margin-top:8px;border-radius:10px;padding:8px 10px}.ec-inline-alert.is-error{background:#fff1f2;color:#9f1239;border:1px solid #fecdd3}.ec-inline-alert.is-warning{background:#fff7ed;color:#9a3412;border:1px solid #fed7aa}.ec-empty-state{border:1px dashed #cbd5e1;border-radius:12px;padding:34px 24px;text-align:center;color:#64748b;background:#f8fafc}.ec-empty-state strong{display:block;color:#263348;margin-bottom:7px}.ec-empty-icon{width:52px;height:52px;margin:0 auto 12px;border-radius:16px;background:#eef6ff;color:#0b65ff;display:grid;place-items:center;font-size:1.6rem}.ec-table-more{text-align:center;padding:16px 0 2px}.ec-table-more a{font-weight:850;color:#0863e5;text-decoration:none}.ec-quick-card{display:grid;gap:12px}.ec-quick-upload-form{margin:0}.ec-file-quick{cursor:pointer}.ec-file-quick input{display:none!important}.ec-quick-card h3{margin-bottom:4px}.ec-quick{display:flex;align-items:center;gap:12px;justify-content:center;min-height:48px;text-decoration:none;border-radius:10px;border:1px solid #dbe5f1;color:#304059;background:#fff;font-weight:850}.ec-quick i{font-style:normal;color:#0b65ff}.ec-quick.is-primary{background:#0b65ff;border-color:#0b65ff;color:#fff;box-shadow:0 10px 22px rgba(11,101,255,.18)}.ec-quick.is-primary i{color:#fff}.ec-permission-list,.ec-side-info{display:grid}.ec-permission-list div,.ec-side-info div{display:flex;justify-content:space-between;gap:12px;align-items:center;padding:10px 0;border-bottom:1px solid #edf2f8}.ec-permission-list div:last-child,.ec-side-info div:last-child{border-bottom:0}.ec-permission-list span,.ec-side-info span{color:#3e4f68}.ec-permission-list b{position:static;flex:0 0 auto}.ec-side-info strong{overflow-wrap:anywhere;text-align:right}.ec-categories-card{padding:16px}.ec-category-row{display:grid;grid-template-columns:repeat(6,minmax(0,1fr));gap:14px}.ec-category-card{border:1px solid #e5edf7;border-radius:13px;text-decoration:none;color:#172033;display:grid;place-items:center;text-align:center;padding:18px 10px;min-height:115px}.ec-category-icon,.ec-type-icon{display:grid;place-items:center;width:46px;height:46px;border-radius:14px;background:#eaf2ff;color:#0b65ff;box-shadow:inset 0 0 0 1px rgba(37,99,235,.08)}.ec-category-icon svg,.ec-type-icon svg{width:22px;height:22px;display:block}.ec-category-card span{font-weight:850;font-size:.9rem;margin-top:8px}.ec-category-card strong{font-size:1.45rem;margin-top:5px}.ec-category-card small{color:#0b65ff;font-weight:850}.ec-category-card.tone-green .ec-category-icon,.ec-type-icon.tone-green{color:#16a34a;background:#eaf8ef}.ec-category-card.tone-violet .ec-category-icon,.ec-type-icon.tone-violet{color:#7c3aed;background:#f3ecff}.ec-category-card.tone-orange .ec-category-icon,.ec-type-icon.tone-orange{color:#f97316;background:#fff1e6}.ec-category-card.tone-cyan .ec-category-icon,.ec-type-icon.tone-cyan{color:#0ea5e9;background:#e8f9ff}.ec-category-card.tone-pink .ec-category-icon,.ec-type-icon.tone-pink{color:#d946ef;background:#fff0fb}.ec-category-card.tone-emerald .ec-category-icon,.ec-type-icon.tone-emerald{color:#16a34a;background:#eefcf3}.ec-category-card.tone-amber .ec-category-icon,.ec-type-icon.tone-amber{color:#d97706;background:#fff7e8}.ec-category-card.tone-slate .ec-category-icon,.ec-type-icon.tone-slate{color:#475569;background:#f1f5f9}.ec-activity-list{display:grid;gap:10px}.ec-activity-list div{display:grid;grid-template-columns:36px 1fr auto;gap:10px;align-items:center;border-bottom:1px solid #edf2f8;padding-bottom:9px}.ec-activity-list div:last-child{border-bottom:0;padding-bottom:0}.ec-activity-list i{width:36px;height:36px;border-radius:10px;background:#eaf7ff;color:#0b65ff;display:grid;place-items:center;font-style:normal;font-weight:900}.ec-activity-list strong,.ec-activity-list small{display:block}.ec-activity-list small{color:#64748b;line-height:1.35}.ec-activity-list time{font-size:.72rem;color:#94a3b8;text-align:right}.ec-sub-layout{display:grid;grid-template-columns:minmax(0,1fr) 360px;gap:16px;align-items:start}.ec-sub-main,.ec-sub-side{display:grid;gap:16px}.ec-upload-form{display:grid;gap:12px}.ec-drop{display:grid;place-items:center;text-align:center;border:2px dashed #b7c8ff;background:#f6f9ff;border-radius:14px;padding:28px;cursor:pointer}.ec-drop input{margin-bottom:10px}.ec-drop span{font-weight:900;color:#1f3c88}.ec-drop small{color:#64748b}.ec-summary-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:10px;margin:12px 0}.ec-summary-grid div{background:#f8fafc;border:1px solid #edf2f7;border-radius:10px;padding:10px}.ec-summary-grid span{display:block;color:#64748b;font-size:.84rem}.ec-summary-grid strong{display:block;overflow-wrap:anywhere;color:#172033}.ec-risk{background:#eef2ff;color:#3730a3;border-radius:999px;padding:6px 10px;font-weight:800}.ec-package.is-ok{border-color:#b7e4c7}.ec-package.is-bad{border-color:#fecdd3}.ec-details pre,.ec-code{background:#0f172a;color:#e5e7eb;border-radius:12px;padding:14px;overflow:auto;white-space:pre-wrap}.ec-chips{display:flex;gap:7px;flex-wrap:wrap;align-items:center;margin-top:10px}.ec-chips span{background:#eef2ff;border:1px solid #dbe4ff;color:#334155;border-radius:999px;padding:5px 9px}.ec-type-grid,.ec-mini-grid,.ec-checks{display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:12px}.ec-type-card,.ec-mini{border:1px solid #e5edf7;background:#fff;border-radius:12px;padding:14px;text-decoration:none;color:#263348}.ec-type-card strong{display:block;margin-top:10px}.ec-type-card code{display:inline-block;margin:7px 0;color:#2563eb}.ec-type-card p{margin:0}.ec-plain-list{margin:0;padding-left:18px;color:#46566d;display:grid;gap:8px}.ec-perm-row,.ec-log{display:grid;gap:10px;border-top:1px solid #edf2f7;padding:12px 0}.ec-perm-row{grid-template-columns:220px 180px 1fr}.ec-log{grid-template-columns:150px 180px 1fr}.ec-log span{color:#64748b}.ec-check{border-radius:12px;padding:12px;border:1px solid #e5ebf4}.ec-check strong{display:block}.ec-check span{display:block;color:#64748b;margin-top:4px}.ec-check.ec-ok{background:#f0fdf4;border-color:#bbf7d0}.ec-check.ec-bad{background:#fff1f2;border-color:#fecdd3}.ec-form-actions{display:flex;gap:10px;flex-wrap:wrap;margin-top:12px}.ec-head-upload-form{margin:0;flex:0 0 auto}.ec-head-upload-btn{display:inline-flex;align-items:center;gap:8px;cursor:pointer;white-space:nowrap}.ec-head-upload-btn input{display:none!important}
@media(max-width:1280px){.ec-main-grid{grid-template-columns:1fr}.ec-category-row{grid-template-columns:repeat(3,minmax(0,1fr))}.ec-kpi-row{grid-template-columns:repeat(3,minmax(0,1fr))}}@media(max-width:1020px){.ec-main-grid,.ec-sub-layout{grid-template-columns:1fr}.ec-kpi-row{grid-template-columns:repeat(2,minmax(0,1fr))}}@media(max-width:760px){.ec-tabs{gap:16px}.ec-kpi-row,.ec-category-row{grid-template-columns:1fr}.ec-system-strip{grid-template-columns:1fr}.ec-system-strip div{border-right:0;border-bottom:1px solid #e5edf7}.ec-system-strip div:last-child{border-bottom:0}.ec-perm-row,.ec-log{grid-template-columns:1fr}.ec-card-head{align-items:flex-start;flex-direction:column}.ec-row-actions{justify-content:flex-start}.ec-danger-menu div{right:auto;left:0}}@media(max-width:520px){.ec-kpi{grid-template-columns:46px 1fr}.ec-kpi i{width:46px;height:46px}.ec-kpi strong{font-size:1.45rem}.ec-table th,.ec-table td{padding:10px 8px}}
/* ENIX 2.3.46n16 — Центр расширений: красивая строка навигации без дублирования заголовка. */
.ec-page-lead{margin-top:-2px;color:#64748b;font-weight:650;line-height:1.45}
.ec-page-title{display:none!important}
.ec-tabs{display:flex!important;align-items:center;gap:8px;padding:8px;border:1px solid #dfe9f7!important;border-bottom:1px solid #dfe9f7!important;border-radius:16px;background:linear-gradient(180deg,#fff,#f8fbff);box-shadow:0 8px 24px rgba(15,23,42,.055);overflow-x:auto;overflow-y:hidden;scroll-snap-type:x proximity;-webkit-overflow-scrolling:touch}
.ec-tabs::-webkit-scrollbar{height:4px}.ec-tabs::-webkit-scrollbar-thumb{background:#cbdaf0;border-radius:999px}.ec-tabs::-webkit-scrollbar-track{background:transparent}
.ec-tab{flex:0 0 auto;min-height:42px;padding:8px 13px!important;border-radius:12px;border:1px solid transparent;text-decoration:none;color:#35445a!important;font-weight:900;display:inline-flex!important;align-items:center;gap:8px;white-space:nowrap;scroll-snap-align:start;transition:background .16s ease,border-color .16s ease,box-shadow .16s ease,color .16s ease,transform .16s ease}
.ec-tab:hover{background:#f1f6ff;border-color:#dbe8ff;color:#0b65ff!important}.ec-tab:active{transform:translateY(1px)}
.ec-tab i{width:26px;height:26px;border-radius:9px;display:grid;place-items:center;background:#edf4ff;color:#0b65ff!important;font-style:normal;font-weight:950;font-size:.82rem;line-height:1;box-shadow:inset 0 0 0 1px rgba(11,101,255,.08)}
.ec-tab span{line-height:1}.ec-tab.is-active{background:linear-gradient(135deg,#0b65ff,#2563eb);border-color:#0b65ff;color:#fff!important;box-shadow:0 10px 22px rgba(11,101,255,.20)}
.ec-tab.is-active i{background:rgba(255,255,255,.18);color:#fff!important;box-shadow:inset 0 0 0 1px rgba(255,255,255,.22)}
.ec-tab.is-active:after{display:none!important}
@media(max-width:760px){.ec-page-lead{font-size:.92rem;margin-top:-4px}.ec-tabs{gap:6px;padding:7px;border-radius:14px;margin-left:-1px;margin-right:-1px}.ec-tab{min-height:40px;padding:8px 10px!important;font-size:.88rem}.ec-tab i{width:24px;height:24px;border-radius:8px;font-size:.76rem}}
@media(max-width:430px){.ec-tab{font-size:.84rem}.ec-tab span{max-width:132px;overflow:hidden;text-overflow:ellipsis}.ec-tabs{padding-bottom:7px}}


/* ENIX Extension Center 1.4.6 — переключатель снова работает как обычный submit с серверным redirect-refresh.
   Без промежуточных статусов «Включается…/Отключается…»: после щелчка страница сама обновляется и показывает фактическое состояние. */
</style>


