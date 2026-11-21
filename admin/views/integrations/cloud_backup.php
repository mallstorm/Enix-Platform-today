<?php
/** ENIX PLATFORM — Облачное резервирование */
$cloudBackupEnabled = !empty($cloudBackupEnabled);
$cloudBackupSettings = $cloudBackupSettings ?? [];
$cloudBackupReport = $cloudBackupReport ?? [];
$cloudBackupVerifyReport = $cloudBackupVerifyReport ?? [];
$cloudBackupRestoreReport = $cloudBackupRestoreReport ?? [];
$cloudBackupHistory = $cloudBackupHistory ?? [];
$cloudBackupArchives = $cloudBackupArchives ?? [];
$cloudBackupScheduleState = $cloudBackupScheduleState ?? [];
$cloudBackupOperationKey = (string)($cloudBackupOperationKey ?? '');
$message = $message ?? '';
$error = $error ?? '';
$has = static fn(string $key): bool => trim((string)($cloudBackupSettings[$key] ?? '')) !== '';
$h = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

$cloudFormatBytes = static function ($bytes): string {
    $bytes = (int)$bytes;
    $units = ['B', 'KB', 'MB', 'GB', 'TB'];
    $value = max(0, $bytes);
    $unit = 0;
    while ($value >= 1024 && $unit < count($units) - 1) {
        $value /= 1024;
        $unit++;
    }
    return ($unit === 0 ? (string)(int)$value : number_format((float)$value, 2, ',', ' ')) . ' ' . $units[$unit];
};

$cloudFormatDate = static function ($value): string {
    $value = trim((string)$value);
    if ($value === '') {
        return '—';
    }
    $timestamp = strtotime($value);
    return $timestamp ? date('d.m.Y H:i', $timestamp) : $value;
};

$cloudShortPath = static function ($path): string {
    $path = trim(str_replace('\\', '/', (string)$path));
    if ($path === '') {
        return '—';
    }
    $marker = 'data/backups/cloud_sync/';
    $pos = strpos($path, $marker);
    if ($pos !== false) {
        return substr($path, $pos);
    }
    $basename = basename($path);
    if (preg_match('~^cms_full_\d{8}_\d{6}(?:_\d{6}_[a-f0-9]{12})?\.zip(?:\.enc)?$~', $basename)) {
        return $marker . $basename;
    }
    if (str_starts_with($path, 'data/')) {
        return $path;
    }
    return $basename !== '' ? $basename : $path;
};

$cloudProviderLabel = static function ($provider): string {
    return match ((string)$provider) {
        'none', '' => 'Локальный архив',
        'yandex' => 'Яндекс.Диск',
        'google' => 'Google Drive',
        default => (string)$provider,
    };
};

$cloudReasonLabel = static function ($reason): string {
    return match ((string)$reason) {
        'manual', '' => 'Ручной запуск',
        'scheduled' => 'По расписанию',
        'pre_update' => 'Перед обновлением',
        default => (string)$reason,
    };
};

$cloudStatusLabel = static function ($status): string {
    return match ((string)$status) {
        'success' => 'Успешно',
        'error' => 'Ошибка',
        'skipped' => 'Пропущено',
        default => (string)($status ?: 'Неизвестно'),
    };
};

$cloudBoolLabel = static fn($value): string => !empty($value) ? 'Да' : 'Нет';
$cloudEncryptionLabel = static fn($value): string => !empty($value) ? 'С шифрованием' : 'Без шифрования';
$cloudZipLabel = static fn($value): string => !empty($value) ? 'Проверка пройдена' : 'Не проверялся';
$cloudArchiveCorrectLabel = static fn($value): string => !empty($value) ? 'Архив корректен' : 'Есть замечания';

$cloudCronKey = trim((string)($cloudBackupSettings['cron_key'] ?? ''));
$cloudScheduleHour = max(0, min(23, (int)($cloudBackupSettings['schedule_hour'] ?? 3)));
$cloudRootDir = defined('ROOT_DIR') ? (string)ROOT_DIR : dirname(__DIR__, 3);
$cloudRootDir = rtrim(str_replace('\\', '/', $cloudRootDir), '/');
$cloudCronBase = 'cd ' . $cloudRootDir . ' && /usr/bin/php cloud-backup-cron.php ' . $cloudCronKey . ' >/dev/null 2>&1';
$cloudCronHourly = '5 * * * * ' . $cloudCronBase;
$cloudCronAtHour = '5 ' . $cloudScheduleHour . ' * * * ' . $cloudCronBase;
$cloudCronUrl = '';
if ($cloudCronKey !== '' && !empty($_SERVER['HTTP_HOST'])) {
    $scheme = class_exists('\Enix\Security\TrustedProxyResolver')
        && \Enix\Security\TrustedProxyResolver::isHttps((array)($config ?? [])) ? 'https' : 'http';
    $scriptName = str_replace('\\', '/', (string)($_SERVER['SCRIPT_NAME'] ?? '/admin/index.php'));
    $adminDir = rtrim(dirname($scriptName), '/');
    if ($adminDir === '' || $adminDir === '.') { $adminDir = '/admin'; }
    $siteBase = rtrim(dirname($adminDir), '/');
    $cloudCronUrl = $scheme . '://' . (string)$_SERVER['HTTP_HOST'] . $siteBase . '/cloud-backup-cron.php?key=' . rawurlencode($cloudCronKey);
}
?>

<?php if ($error): ?><div class="alert alert-error"><?= $h($error) ?></div><?php endif; ?>
<?php if ($message): ?><div class="alert alert-success"><?= $h($message) ?></div><?php endif; ?>

<div class="card cloud-hero">
    <div class="card-header"><h3>Облачное резервирование</h3></div>
    <div class="card-body">
        <p>Полная резервная копия CMS: файлы сайта, дамп базы, управляемый режим SQLite/failover, манифест, SHA256, проверка ZIP, локальное хранение, облачная выгрузка и безопасная подготовка восстановления. Старые резервные копии, распакованные атомарные релизы <code>data/releases/</code> и служебные host-acceptance снимки не попадают внутрь нового архива. Ротация хранит последние 4 полные копии, failover-карантин <code>*.corrupt*</code> в архив не включается.</p>
        <form method="post" class="cloud-inline-form">
            <input type="hidden" name="csrf_token" value="<?= $h($csrf_token ?? '') ?>">
            <input type="hidden" name="modules_action" value="toggle_module">
            <input type="hidden" name="module_key" value="cloud_backup">
            <input type="hidden" name="enabled" value="<?= $cloudBackupEnabled ? '0' : '1' ?>">
            <button type="submit" class="btn <?= $cloudBackupEnabled ? 'btn-danger' : 'btn-success' ?>"><?= $cloudBackupEnabled ? 'Выключить модуль' : 'Включить модуль' ?></button>
            <span class="badge <?= $cloudBackupEnabled ? 'badge-success' : 'badge-secondary' ?>"><?= $cloudBackupEnabled ? 'Активен' : 'Отключен' ?></span>
        </form>
    </div>
</div>

<div class="cloud-grid">
    <section class="card">
        <div class="card-header"><h3>Настройки</h3></div>
        <div class="card-body">
            <form method="post">
                <input type="hidden" name="csrf_token" value="<?= $h($csrf_token ?? '') ?>">
                <div class="form-group"><label>Режим резервирования</label><select name="provider" class="form-control"><option value="none" <?= (($cloudBackupSettings['provider'] ?? 'none') === 'none') ? 'selected' : '' ?>>Только локальный архив</option><option value="yandex" <?= (($cloudBackupSettings['provider'] ?? '') === 'yandex') ? 'selected' : '' ?>>Яндекс.Диск</option><option value="google" <?= (($cloudBackupSettings['provider'] ?? '') === 'google') ? 'selected' : '' ?>>Google Drive</option></select></div>
                <div class="form-group"><label>OAuth-токен Яндекс.Диска <?= $has('yandex_token') ? '<span class="badge badge-success">сохранён</span>' : '' ?></label><input type="password" name="yandex_token" class="form-control" value="" placeholder="Оставьте пустым, чтобы не менять сохранённый токен"><label class="cloud-check"><input type="checkbox" name="clear_yandex_token" value="1"> очистить токен</label></div>
                <div class="form-group"><label>Папка на Яндекс.Диске</label><input type="text" name="yandex_folder" class="form-control" value="<?= $h($cloudBackupSettings['yandex_folder'] ?? '/EnixPlatformBackups') ?>"><label class="cloud-check"><input type="checkbox" name="yandex_auto_create_folder" value="1" <?= !empty($cloudBackupSettings['yandex_auto_create_folder']) ? 'checked' : '' ?>> создавать папку автоматически</label></div>
                <div class="form-group"><label>Токен доступа Google Drive <?= $has('google_token') ? '<span class="badge badge-success">сохранён</span>' : '' ?></label><input type="password" name="google_token" class="form-control" value="" placeholder="Оставьте пустым, чтобы не менять"><label class="cloud-check"><input type="checkbox" name="clear_google_token" value="1"> очистить токен доступа</label></div>
                <div class="form-group"><label>ID папки Google Drive</label><input type="text" name="google_folder_id" class="form-control" value="<?= $h($cloudBackupSettings['google_folder_id'] ?? '') ?>"></div>
                <details class="cloud-details"><summary>Обновление OAuth для Google Drive</summary><div class="form-group"><label>Client ID <?= $has('google_client_id') ? '<span class="badge badge-success">сохранён</span>' : '' ?></label><input type="password" name="google_client_id" class="form-control" value=""><label class="cloud-check"><input type="checkbox" name="clear_google_client_id" value="1"> очистить</label></div><div class="form-group"><label>Client Secret <?= $has('google_client_secret') ? '<span class="badge badge-success">сохранён</span>' : '' ?></label><input type="password" name="google_client_secret" class="form-control" value=""><label class="cloud-check"><input type="checkbox" name="clear_google_client_secret" value="1"> очистить</label></div><div class="form-group"><label>Refresh Token <?= $has('google_refresh_token') ? '<span class="badge badge-success">сохранён</span>' : '' ?></label><input type="password" name="google_refresh_token" class="form-control" value=""><label class="cloud-check"><input type="checkbox" name="clear_google_refresh_token" value="1"> очистить</label></div></details>
                <div class="form-group"><label>Ротация локальных архивов</label><input type="hidden" name="keep_local_copies" value="4"><div class="cloud-fixed-note">Хранить последние <strong>4</strong> полные копии. Более старые архивы удаляются только после успешного создания новой копии.</div></div>
                <div class="cloud-flags"><label><input type="checkbox" name="verify_zip" value="1" <?= !empty($cloudBackupSettings['verify_zip']) ? 'checked' : '' ?>> проверять ZIP после создания</label><label><input type="checkbox" name="include_secrets" value="1" <?= !empty($cloudBackupSettings['include_secrets']) ? 'checked' : '' ?>> включать config/секреты, data/keys и текущее encrypted failover для полного восстановления</label></div><div class="cloud-fixed-note"><strong>Галка включена:</strong> архив сохраняет keyring и текущее failover-состояние. <strong>Галка снята:</strong> архив получает режим <code>fresh</code>, не содержит старые SQLite/WAL/SHM, outbox, state, history, conflicts и bootstrap; после восстановления ядро автоматически создаёт новый keyring и ставит полный MySQL → failover sync; до завершения зеркала аварийное переключение заблокировано. Рабочий failover текущего хоста не изменяется.</div>
                <details class="cloud-details"><summary>Шифрование архива</summary><label class="cloud-check"><input type="checkbox" name="encryption_enabled" value="1" <?= !empty($cloudBackupSettings['encryption_enabled']) ? 'checked' : '' ?>> включить AES-шифрование</label><div class="form-group"><label>Пароль шифрования <?= $has('encryption_password') ? '<span class="badge badge-success">сохранён</span>' : '' ?></label><input type="password" name="encryption_password" class="form-control" value="" placeholder="Оставьте пустым, чтобы не менять"><label class="cloud-check"><input type="checkbox" name="clear_encryption_password" value="1"> очистить пароль</label><small>В этой сборке шифруются архивы до 256 MB.</small></div></details>
                <details class="cloud-details"><summary>Расписание</summary>
                    <label class="cloud-check"><input type="checkbox" name="schedule_enabled" value="1" <?= !empty($cloudBackupSettings['schedule_enabled']) ? 'checked' : '' ?>> включить плановое резервирование</label>
                    <div class="cloud-two">
                        <div class="form-group"><label>Частота</label><select name="schedule_frequency" class="form-control"><option value="daily" <?= (($cloudBackupSettings['schedule_frequency'] ?? 'daily') === 'daily') ? 'selected' : '' ?>>ежедневно</option><option value="weekly" <?= (($cloudBackupSettings['schedule_frequency'] ?? '') === 'weekly') ? 'selected' : '' ?>>еженедельно</option><option value="monthly" <?= (($cloudBackupSettings['schedule_frequency'] ?? '') === 'monthly') ? 'selected' : '' ?>>ежемесячно</option></select></div>
                        <div class="form-group"><label>Час запуска</label><input type="number" min="0" max="23" name="schedule_hour" class="form-control" value="<?= (int)($cloudBackupSettings['schedule_hour'] ?? 3) ?>"></div>
                    </div>
                    <div class="cloud-cron-box">
                        <div class="cloud-cron-title">Готовая команда для cron</div>
                        <div class="cloud-cron-note">Лучше запускать раз в час: CMS сама проверит расписание и создаст копию в заданный час.</div>
                        <label>Рекомендуемая команда</label>
                        <input type="text" class="form-control cloud-code-field" readonly value="<?= $h($cloudCronHourly) ?>" onclick="this.select();">
                        <label>Команда строго на выбранный час</label>
                        <input type="text" class="form-control cloud-code-field" readonly value="<?= $h($cloudCronAtHour) ?>" onclick="this.select();">
                        <?php if ($cloudCronUrl !== ''): ?>
                            <label>URL для планировщика хостинга, если нет PHP-команды</label>
                            <input type="text" class="form-control cloud-code-field" readonly value="<?= $h($cloudCronUrl) ?>" onclick="this.select();">
                        <?php endif; ?>
                        <small>Ключ cron создаётся автоматически и хранится в config. Команда активна только при включённом модуле и включённом расписании.</small>
                    </div>
                </details>
                <div class="cloud-actions"><button type="submit" name="modules_action" value="save_cloud_backup_settings" class="btn btn-primary">Сохранить настройки</button><button type="submit" name="modules_action" value="test_cloud_sync_connection" class="btn btn-secondary">Проверить подключение</button></div>
            </form>
        </div>
    </section>

    <section class="card">
        <div class="card-header"><h3>Запуск</h3></div>
        <div class="card-body">
            <p>Ручной запуск создаёт новый полный архив CMS и сохраняет его локально. В новый архив не включаются предыдущие backup-копии, staging/packages/snapshots Центра обновлений, failover-карантин <code>*.corrupt*</code> и архивные файлы <code>*.zip</code>, <code>*.rar</code>, <code>*.7z</code>, <code>*.tar</code>, <code>*.gz</code>. При выбранном провайдере копия дополнительно выгружается в облако.</p>
            <div class="cloud-actions">
                <form method="post" onsubmit="if(!confirm('Запустить облачное резервирование сейчас?')){return false;}var b=this.querySelector('button[type=submit]');if(b){b.disabled=true;b.textContent='Создание архива…';}return true;"><input type="hidden" name="csrf_token" value="<?= $h($csrf_token ?? '') ?>"><input type="hidden" name="modules_action" value="run_cloud_sync"><input type="hidden" name="cloud_backup_operation_key" value="<?= $h($cloudBackupOperationKey) ?>"><button type="submit" class="btn btn-success" <?= $cloudBackupEnabled ? '' : 'disabled' ?>>Создать резервную копию</button></form>
            </div>

            <?php if (!empty($cloudBackupReport)): ?>
                <?php
                $reportPath = (string)($cloudBackupReport['archive_path'] ?? '');
                $reportTime = (string)($cloudBackupReport['created_at'] ?? '');
                if ($reportTime === '' && $reportPath !== '' && is_file($reportPath)) {
                    $reportTime = date('Y-m-d H:i:s', (int)filemtime($reportPath));
                }
                $warnings = array_filter((array)($cloudBackupReport['warnings'] ?? []), static fn($warning): bool => trim((string)$warning) !== '');
                $excludedPaths = array_values(array_filter(array_map('strval', (array)($cloudBackupReport['excluded_paths'] ?? ['data/backups/']))));
                $excludedLabel = implode(', ', array_unique($excludedPaths));
                if (!empty($cloudBackupReport['root_archives_excluded'])) {
                    $excludedLabel .= ($excludedLabel !== '' ? ', ' : '') . '*.zip и прочие архивы во всей CMS';
                }
                if (!empty($cloudBackupReport['failover_quarantine_excluded'])) {
                    $excludedLabel .= ($excludedLabel !== '' ? ', ' : '') . 'data/failover/*.corrupt*';
                }
                $reportZip = (array)($cloudBackupReport['zip'] ?? []);
                $reportWarnings = [];
                foreach ((array)($cloudBackupReport['prohibited_entries'] ?? []) as $badEntry) {
                    $reportWarnings[] = 'Внутри архива найден запрещённый путь: ' . (string)$badEntry;
                }
                foreach ((array)($cloudBackupReport['root_archive_entries'] ?? []) as $badEntry) {
                    $reportWarnings[] = 'Внутри архива найден архив из корня сайта: ' . (string)$badEntry;
                }
                foreach ((array)($cloudBackupReport['archive_file_entries'] ?? []) as $badEntry) {
                    $reportWarnings[] = 'Внутри backup обнаружен архивный файл, который должен исключаться: ' . (string)$badEntry;
                }
                foreach ((array)($cloudBackupReport['failover_quarantine_entries'] ?? []) as $badEntry) {
                    $reportWarnings[] = 'Внутри backup обнаружен failover-карантин *.corrupt, который должен исключаться: ' . (string)$badEntry;
                }
                foreach ((array)($cloudBackupReport['fresh_failover_entries'] ?? []) as $badEntry) {
                    $reportWarnings[] = 'В fresh-архив попал старый failover runtime-файл: ' . (string)$badEntry;
                }
                if (($cloudBackupReport['failover_restore_mode'] ?? '') === 'fresh' && empty($cloudBackupReport['fresh_restore_directive_ok'])) {
                    $reportWarnings[] = 'Fresh-режим выбран, но meta/failover-fresh-restore.json не подтверждён.';
                }
                if (!empty($cloudBackupReport['manifest_error'])) {
                    $reportWarnings[] = (string)$cloudBackupReport['manifest_error'];
                }
                $reportOk = !empty($cloudBackupReport['verified']);
                ?>
                <div class="alert alert-info cloud-report">
                    <div class="cloud-report-title"><?= $reportOk ? 'Архив создан и верифицирован' : 'Архив создан, есть замечания проверки' ?>: локальная копия от <?= $h($cloudFormatDate($reportTime)) ?> · <?= $h($cloudEncryptionLabel($cloudBackupReport['encrypted'] ?? false)) ?></div>
                    <div class="cloud-report-grid">
                        <div><span>Архив</span><strong class="cloud-path"><?= $h($cloudShortPath($reportPath)) ?></strong></div>
                        <div><span>Корректность архива</span><strong><?= $h($cloudArchiveCorrectLabel($reportOk)) ?></strong></div>
                        <div><span>Ротация копий</span><strong>последние <?= (int)($cloudBackupReport['rotation_keep_limit'] ?? 4) ?> полные копии</strong></div>
                        <div><span>Исключено из архива</span><strong class="cloud-path"><?= $h($excludedLabel ?: '—') ?></strong></div>
                        <div><span>Старые копии внутри архива</span><strong><?= !empty($cloudBackupReport['previous_backups_excluded']) ? 'Не включались' : 'Найдены / не проверено' ?></strong></div>
                        <div><span>Архивные файлы внутри сайта</span><strong><?= !empty($cloudBackupReport['archive_files_ok']) || !empty($cloudBackupReport['nested_archives_excluded']) ? 'Не включались' : 'Найдены / не проверено' ?></strong></div>
                        <div><span>Failover *.corrupt</span><strong><?= !empty($cloudBackupReport['failover_quarantine_ok']) || !empty($cloudBackupReport['failover_quarantine_excluded']) ? 'Не включался' : 'Найден / не проверено' ?></strong></div>
                        <div><span>Размер архива</span><strong><?= $h($cloudBackupReport['archive_size_human'] ?? $cloudFormatBytes((int)($cloudBackupReport['archive_size'] ?? 0))) ?></strong></div>
                        <div><span>SHA256</span><strong class="cloud-sha"><?= $h($cloudBackupReport['archive_sha256'] ?? '—') ?></strong></div>
                        <div><span>Файлов добавлено</span><strong><?= (int)($cloudBackupReport['files_added'] ?? 0) ?></strong></div>
                        <div><span>Способ создания</span><strong><?= $h($cloudReasonLabel($cloudBackupReport['reason'] ?? 'manual')) ?></strong></div>
                        <div><span>Место хранения</span><strong><?= $h($cloudProviderLabel($cloudBackupReport['provider'] ?? 'none')) ?></strong></div>
                        <div><span>Проверка ZIP</span><strong><?= !empty($reportZip) ? (!empty($reportZip['ok']) ? 'Проверка пройдена' : $h($reportZip['message'] ?? 'Ошибка')) : $h($cloudZipLabel($cloudBackupReport['verified'] ?? false)) ?></strong></div>
                        <div><span>Манифест</span><strong><?= !empty($cloudBackupReport['manifest_found']) ? (!empty($cloudBackupReport['manifest_readable']) ? 'Есть, читается' : 'Есть, но не читается') : 'Не найден / не проверено' ?></strong></div>
                        <div><span>Секреты/config</span><strong><?= !empty($cloudBackupReport['include_secrets']) ? 'Включены' : 'Исключены' ?></strong></div>
                        <div><span>Ключи data/keys</span><strong><?php if (!empty($cloudBackupReport['data_keys_included'])): ?>Включены<?= isset($cloudBackupReport['data_keys_source_files']) ? ' · файлов: ' . (int)$cloudBackupReport['data_keys_source_files'] : '' ?><?php else: ?>Исключены по настройке<?php endif; ?></strong></div>
                        <div><span>Режим восстановления failover</span><strong><?= (($cloudBackupReport['failover_restore_mode'] ?? '') === 'preserve') ? 'Сохранить текущее состояние' : 'Fresh · новый keyring и полная синхронизация' ?></strong></div>
                        <div><span>Рабочий failover хоста</span><strong><?= !empty($cloudBackupReport['live_failover_modified']) ? 'Изменялся' : 'Не изменялся' ?></strong></div>
                        <?php if (!empty($cloudBackupReport['db_mode'])): ?><div><span>Тип дампа БД</span><strong><?= $h(strtoupper((string)$cloudBackupReport['db_mode'])) ?></strong></div><?php endif; ?>
                        <?php if (!empty($cloudBackupReport['remote_id'])): ?><div><span>ID в облаке</span><strong><?= $h($cloudBackupReport['remote_id']) ?></strong></div><?php endif; ?>
                        <?php if (!empty($cloudBackupReport['remote_url'])): ?><div><span>Облачная ссылка</span><strong><a href="<?= $h($cloudBackupReport['remote_url']) ?>" target="_blank" rel="noopener">Открыть</a></strong></div><?php endif; ?>
                    </div>
                    <?php if (!empty($cloudBackupReport['integrity_status'])): ?><div class="cloud-report-warnings"><span>Итог проверки:</span><ul><li><?= $h($cloudBackupReport['integrity_status']) ?></li></ul></div><?php endif; ?>
                    <?php $allWarnings = array_values(array_unique(array_merge($warnings, $reportWarnings))); ?>
                    <?php if (!empty($allWarnings)): ?><div class="cloud-report-warnings"><span>Предупреждения:</span><ul><?php foreach ($allWarnings as $warning): ?><li><?= $h($warning) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
                </div>
            <?php endif; ?>

            <?php if (!empty($cloudBackupVerifyReport)): ?>
                <?php
                $zipReport = (array)($cloudBackupVerifyReport['zip'] ?? []);
                $verifyPath = (string)($cloudBackupVerifyReport['archive_path'] ?? '');
                $verifyTime = (string)($cloudBackupVerifyReport['created_at'] ?? '');
                if ($verifyTime === '' && $verifyPath !== '' && is_file($verifyPath)) {
                    $verifyTime = date('Y-m-d H:i:s', (int)filemtime($verifyPath));
                }
                $verifyExcludedPaths = array_values(array_filter(array_map('strval', (array)($cloudBackupVerifyReport['excluded_paths'] ?? ['data/backups/']))));
                $verifyExcludedLabel = implode(', ', array_unique($verifyExcludedPaths));
                if (!empty($cloudBackupVerifyReport['root_archives_excluded'])) {
                    $verifyExcludedLabel .= ($verifyExcludedLabel !== '' ? ', ' : '') . '*.zip и прочие архивы во всей CMS';
                }
                if (!empty($cloudBackupVerifyReport['failover_quarantine_excluded'])) {
                    $verifyExcludedLabel .= ($verifyExcludedLabel !== '' ? ', ' : '') . 'data/failover/*.corrupt*';
                }
                $verifyWarnings = [];
                foreach ((array)($cloudBackupVerifyReport['prohibited_entries'] ?? []) as $badEntry) {
                    $verifyWarnings[] = 'Внутри архива найден запрещённый путь: ' . (string)$badEntry;
                }
                foreach ((array)($cloudBackupVerifyReport['root_archive_entries'] ?? []) as $badEntry) {
                    $verifyWarnings[] = 'Внутри архива найден архив из корня сайта: ' . (string)$badEntry;
                }
                foreach ((array)($cloudBackupVerifyReport['archive_file_entries'] ?? []) as $badEntry) {
                    $verifyWarnings[] = 'Внутри backup обнаружен архивный файл, который должен исключаться: ' . (string)$badEntry;
                }
                foreach ((array)($cloudBackupVerifyReport['failover_quarantine_entries'] ?? []) as $badEntry) {
                    $verifyWarnings[] = 'Внутри backup обнаружен failover-карантин *.corrupt, который должен исключаться: ' . (string)$badEntry;
                }
                foreach ((array)($cloudBackupVerifyReport['fresh_failover_entries'] ?? []) as $badEntry) {
                    $verifyWarnings[] = 'В fresh-архив попал старый failover runtime-файл: ' . (string)$badEntry;
                }
                if (($cloudBackupVerifyReport['failover_restore_mode'] ?? '') === 'fresh' && empty($cloudBackupVerifyReport['fresh_restore_directive_ok'])) {
                    $verifyWarnings[] = 'Fresh-режим выбран, но meta/failover-fresh-restore.json отсутствует.';
                }
                if (!empty($cloudBackupVerifyReport['manifest_error'])) {
                    $verifyWarnings[] = (string)$cloudBackupVerifyReport['manifest_error'];
                }
                if (!empty($cloudBackupVerifyReport['data_keys_included']) && empty($cloudBackupVerifyReport['keyring_ok'])) {
                    $verifyWarnings[] = 'В манифесте включён полный режим, но ожидаемые файлы data/keys не подтверждены внутри архива.';
                }
                $verifyOk = !empty($cloudBackupVerifyReport['verified']);
                ?>
                <div class="alert alert-info cloud-report cloud-report-secondary">
                    <div class="cloud-report-title">Проверка архива: локальная копия от <?= $h($cloudFormatDate($verifyTime)) ?> · <?= $h($cloudEncryptionLabel($cloudBackupVerifyReport['encrypted'] ?? false)) ?></div>
                    <div class="cloud-report-grid">
                        <div><span>Архив</span><strong class="cloud-path"><?= $h($cloudShortPath($verifyPath ?: ($cloudBackupVerifyReport['archive_name'] ?? ''))) ?></strong></div>
                        <div><span>Корректность архива</span><strong><?= $verifyOk ? 'Архив корректен' : 'Есть замечания' ?></strong></div>
                        <div><span>Ротация копий</span><strong>последние <?= (int)($cloudBackupVerifyReport['rotation_keep_limit'] ?? 4) ?> полные копии</strong></div>
                        <div><span>Исключено из архива</span><strong class="cloud-path"><?= $h($verifyExcludedLabel ?: '—') ?></strong></div>
                        <div><span>Старые копии внутри архива</span><strong><?= !empty($cloudBackupVerifyReport['previous_backups_excluded']) ? 'Не включались' : 'Найдены / не проверено' ?></strong></div>
                        <div><span>Архивные файлы внутри сайта</span><strong><?= !empty($cloudBackupVerifyReport['archive_files_ok']) || !empty($cloudBackupVerifyReport['nested_archives_excluded']) ? 'Не включались' : 'Найдены / не проверено' ?></strong></div>
                        <div><span>Failover *.corrupt</span><strong><?= !empty($cloudBackupVerifyReport['failover_quarantine_ok']) || !empty($cloudBackupVerifyReport['failover_quarantine_excluded']) ? 'Не включался' : 'Найден / не проверено' ?></strong></div>
                        <div><span>Размер архива</span><strong><?= $h($cloudBackupVerifyReport['archive_size_human'] ?? $cloudFormatBytes((int)($cloudBackupVerifyReport['archive_size'] ?? $cloudBackupVerifyReport['size'] ?? 0))) ?></strong></div>
                        <div><span>SHA256</span><strong class="cloud-sha"><?= $h($cloudBackupVerifyReport['archive_sha256'] ?? $cloudBackupVerifyReport['sha256'] ?? '—') ?></strong></div>
                        <div><span>Файлов внутри</span><strong><?= (int)($cloudBackupVerifyReport['files_added'] ?? $zipReport['files'] ?? 0) ?></strong></div>
                        <div><span>Способ создания</span><strong><?= $h($cloudReasonLabel($cloudBackupVerifyReport['reason'] ?? 'manual')) ?></strong></div>
                        <div><span>Место хранения</span><strong><?= $h($cloudProviderLabel($cloudBackupVerifyReport['provider'] ?? 'none')) ?></strong></div>
                        <div><span>Проверка ZIP</span><strong><?= !empty($zipReport) ? (!empty($zipReport['ok']) ? 'Проверка пройдена' : $h($zipReport['message'] ?? 'Ошибка')) : $h((string)($cloudBackupVerifyReport['integrity_status'] ?? '—')) ?></strong></div>
                        <div><span>Манифест</span><strong><?= !empty($cloudBackupVerifyReport['manifest_found']) ? (!empty($cloudBackupVerifyReport['manifest_readable']) ? 'Есть, читается' : 'Есть, но не читается') : 'Не найден' ?></strong></div>
                        <div><span>Секреты/config</span><strong><?= !empty($cloudBackupVerifyReport['include_secrets']) ? 'Включены' : 'Исключены / не указано' ?></strong></div>
                        <div><span>Ключи data/keys</span><strong><?php if (!empty($cloudBackupVerifyReport['data_keys_included'])): ?><?= !empty($cloudBackupVerifyReport['keyring_ok']) ? 'Включены и проверены' : 'Ожидались, но не подтверждены' ?><?php else: ?>Исключены по сохранённой настройке<?php endif; ?></strong></div>
                        <div><span>Режим восстановления failover</span><strong><?= (($cloudBackupVerifyReport['failover_restore_mode'] ?? '') === 'preserve') ? 'Сохранить текущее состояние' : 'Fresh · новый keyring и полная синхронизация' ?></strong></div>
                        <div><span>Fresh runtime</span><strong><?= (($cloudBackupVerifyReport['failover_restore_mode'] ?? '') !== 'fresh' || !empty($cloudBackupVerifyReport['fresh_failover_ok'])) ? 'Старое состояние не включено' : 'Найдены лишние файлы' ?></strong></div>
                        <div><span>Fresh directive</span><strong><?= (($cloudBackupVerifyReport['failover_restore_mode'] ?? '') !== 'fresh' || !empty($cloudBackupVerifyReport['fresh_restore_directive_ok'])) ? 'Готов' : 'Не найден' ?></strong></div>
                        <?php if (!empty($cloudBackupVerifyReport['db_mode'])): ?><div><span>Тип дампа БД</span><strong><?= $h(strtoupper((string)$cloudBackupVerifyReport['db_mode'])) ?></strong></div><?php endif; ?>
                    </div>
                    <?php if (!empty($cloudBackupVerifyReport['integrity_status'])): ?><div class="cloud-report-warnings"><span>Итог проверки:</span><ul><li><?= $h($cloudBackupVerifyReport['integrity_status']) ?></li></ul></div><?php endif; ?>
                    <?php if (!empty($verifyWarnings)): ?><div class="cloud-report-warnings"><span>Предупреждения:</span><ul><?php foreach ($verifyWarnings as $warning): ?><li><?= $h($warning) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
                </div>
            <?php endif; ?>

            <?php if (!empty($cloudBackupRestoreReport)): ?>
                <div class="alert alert-info cloud-report cloud-report-secondary">
                    <div class="cloud-report-title">Подготовка восстановления</div>
                    <div class="cloud-report-grid">
                        <div><span>Путь восстановления</span><strong class="cloud-path"><?= $h($cloudBackupRestoreReport['restore_path'] ?? '—') ?></strong></div>
                        <div><span>Файлов подготовлено</span><strong><?= (int)($cloudBackupRestoreReport['files'] ?? 0) ?></strong></div>
                        <div><span>Режим failover</span><strong><?= (($cloudBackupRestoreReport['failover_restore_mode'] ?? '') === 'preserve') ? 'Сохранить текущее состояние' : 'Fresh · новый keyring' ?></strong></div>
                        <div><span>Автоматический bootstrap MySQL → failover</span><strong><?= !empty($cloudBackupRestoreReport['fresh_failover_bootstrap_created']) ? 'Создан' : ((($cloudBackupRestoreReport['failover_restore_mode'] ?? '') === 'preserve') ? 'Не требуется' : 'Не создан') ?></strong></div>
                        <div><span>Рабочий failover хоста</span><strong><?= !empty($cloudBackupRestoreReport['live_failover_modified']) ? 'Изменялся' : 'Не изменялся' ?></strong></div>
                        <?php if (!empty($cloudBackupRestoreReport['message'])): ?><div><span>Сообщение</span><strong><?= $h($cloudBackupRestoreReport['message']) ?></strong></div><?php endif; ?>
                    </div>
                </div>
            <?php endif; ?>

            <div class="cloud-schedule-state"><strong>Последний плановый запуск:</strong> <?= $h($cloudFormatDate($cloudBackupScheduleState['last_run_at'] ?? '')) ?></div>
        </div>
    </section>
</div>

<section class="card cloud-table-card" style="margin-top:16px;">
    <div class="card-header"><h3>Локальные архивы</h3></div>
    <div class="card-body">
        <?php if (empty($cloudBackupArchives)): ?>
            <div class="empty-state"><p>Локальных архивов пока нет.</p></div>
        <?php else: ?>
            <div class="table-wrapper cloud-table-wrap">
                <table class="data-table cloud-data-table cloud-archives-table">
                    <thead>
                        <tr>
                            <th>Название</th>
                            <th>Шифрование</th>
                            <th>Размер</th>
                            <th>Дата</th>
                            <th>SHA256</th>
                            <th>Действия</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($cloudBackupArchives as $archive): ?>
                            <?php $archivePathLabel = $cloudShortPath($archive['path'] ?? ($archive['name'] ?? '')); ?>
                            <tr>
                                <td><span class="cloud-path" title="<?= $h($archivePathLabel) ?>"><?= $h($archivePathLabel) ?></span></td>
                                <td><span class="badge <?= !empty($archive['encrypted']) ? 'badge-info' : 'badge-secondary' ?>"><?= $h($cloudEncryptionLabel(!empty($archive['encrypted']))) ?></span></td>
                                <td><?= $h($archive['size_human'] ?? $cloudFormatBytes((int)($archive['size'] ?? 0))) ?></td>
                                <td><?= $h($cloudFormatDate($archive['mtime'] ?? '')) ?></td>
                                <td><span class="cloud-sha" title="<?= $h($archive['sha256'] ?? '') ?>"><?= $h(substr((string)($archive['sha256'] ?? ''), 0, 18)) ?>…</span></td>
                                <td class="cloud-actions-cell">
                                    <form method="post" class="cloud-archive-actions">
                                        <input type="hidden" name="csrf_token" value="<?= $h($csrf_token ?? '') ?>">
                                        <input type="hidden" name="archive_token" value="<?= $h($archive['token'] ?? '') ?>">
                                        <button class="btn btn-sm btn-secondary" name="modules_action" value="verify_local_archive" title="Проверить ZIP/SHA">Проверить</button>
                                        <button class="btn btn-sm btn-secondary" name="modules_action" value="download_local_archive" title="Скачать архив">Скачать</button>
                                        <button class="btn btn-sm btn-warning" name="modules_action" value="prepare_restore_archive" title="Подготовить восстановление" onclick="return confirm('Подготовить восстановление без перезаписи сайта?');">Подготовить</button>
                                        <button class="btn btn-sm btn-danger" name="modules_action" value="delete_local_archive" title="Удалить локальный архив" onclick="return confirm('Удалить локальный архив? Это действие нельзя отменить.');">Удалить</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</section>

<section class="card cloud-table-card" style="margin-top:16px;">
    <div class="card-header"><h3>История запусков</h3></div>
    <div class="card-body">
        <div class="cloud-actions cloud-history-actions">
            <form method="post" onsubmit="return confirm('Сжать историю запусков и оставить только последние 5 записей?');"><input type="hidden" name="csrf_token" value="<?= $h($csrf_token ?? '') ?>"><button type="submit" name="modules_action" value="trim_cloud_sync_history" class="btn btn-secondary">Оставить последние 5</button></form>
            <form method="post" onsubmit="return confirm('Полностью очистить историю запусков Cloud Sync? Архивы на диске не удаляются.');"><input type="hidden" name="csrf_token" value="<?= $h($csrf_token ?? '') ?>"><button type="submit" name="modules_action" value="clear_cloud_sync_history" class="btn btn-danger">Очистить историю</button></form>
        </div>
        <?php if (empty($cloudBackupHistory)): ?>
            <div class="empty-state"><p>Пока нет запусков резервирования.</p></div>
        <?php else: ?>
            <div class="table-wrapper cloud-table-wrap"><table class="data-table cloud-data-table cloud-history-table"><thead><tr><th>Дата</th><th>Статус</th><th>Тип</th><th>Провайдер</th><th>Размер</th><th>Архив</th><th>SHA256</th><th>Сообщение</th></tr></thead><tbody><?php foreach ($cloudBackupHistory as $item): ?><?php $status = (string)($item['status'] ?? 'unknown'); ?><tr><td><?= $h($cloudFormatDate($item['created_at'] ?? '')) ?></td><td><span class="badge <?= ($status === 'success') ? 'badge-success' : 'badge-danger' ?>"><?= $h($cloudStatusLabel($status)) ?></span></td><td><?= $h($cloudReasonLabel($item['reason'] ?? 'manual')) ?></td><td><?= $h($cloudProviderLabel($item['provider'] ?? 'none')) ?></td><td><?= !empty($item['archive_size']) ? $h($cloudFormatBytes((int)$item['archive_size'])) : '—' ?></td><td><span class="cloud-path"><?= $h($cloudShortPath($item['archive'] ?? '')) ?></span><?= !empty($item['encrypted']) ? ' <span class="badge badge-info">С шифрованием</span>' : '' ?></td><td><span class="cloud-sha"><?= $h(substr((string)($item['archive_sha256'] ?? ''), 0, 18)) ?>…</span></td><td><?= $h($item['message'] ?? '') ?><?php if (!empty($item['remote_url'])): ?><br><a href="<?= $h($item['remote_url']) ?>" target="_blank" rel="noopener">Открыть в облаке</a><?php endif; ?></td></tr><?php endforeach; ?></tbody></table></div>
        <?php endif; ?>
    </div>
</section>

<style>
.cloud-grid{display:grid;grid-template-columns:minmax(0,1.05fr) minmax(320px,.95fr);gap:14px}.cloud-inline-form,.cloud-actions{display:flex;gap:10px;align-items:center;flex-wrap:wrap}.cloud-hero p{margin:0 0 12px;color:#4f5d73;line-height:1.55}.cloud-check{display:flex;align-items:center;gap:7px;margin-top:6px;color:#667085;font-size:.88rem}.cloud-details{border:1px solid #e5e7eb;border-radius:10px;padding:10px 12px;margin:12px 0;background:#f8fafc}.cloud-details summary{cursor:pointer;font-weight:700;color:#334155}.cloud-flags{display:grid;gap:8px;margin:12px 0}.cloud-fixed-note{background:#f8fafc;border:1px solid #e5e7eb;border-radius:10px;padding:10px 12px;color:#475569;font-size:.9rem;line-height:1.45}.cloud-flags label{display:flex;gap:8px;align-items:center}.cloud-two{display:grid;grid-template-columns:1fr 1fr;gap:10px}.cloud-cron-box{margin-top:10px;padding:10px 12px;border:1px solid #dbeafe;background:#eff6ff;border-radius:10px}.cloud-cron-title{font-weight:800;color:#1e3a8a;margin-bottom:4px}.cloud-cron-note{font-size:.84rem;color:#475569;margin-bottom:8px}.cloud-cron-box label{display:block;margin:8px 0 4px;font-size:.82rem;font-weight:700;color:#334155}.cloud-code-field{font-family:ui-monospace,SFMono-Regular,Menlo,Monaco,Consolas,monospace;font-size:.8rem}.cloud-report{margin-top:12px;font-size:.86rem;line-height:1.45;border-radius:12px}.cloud-report-title{font-weight:800;color:#0f3b68;margin-bottom:10px}.cloud-report-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:8px 14px}.cloud-report-grid div{min-width:0}.cloud-report-grid span,.cloud-report-warnings span{display:block;color:#4b647c;font-weight:700;margin-bottom:2px}.cloud-report-grid strong{display:block;color:#15324f;font-weight:700;min-width:0}.cloud-report .cloud-sha,.cloud-report .cloud-path{white-space:normal;overflow:visible;text-overflow:clip;overflow-wrap:anywhere}.cloud-report-secondary{background:#eef6ff}.cloud-report-warnings{margin-top:10px}.cloud-report-warnings ul{margin:5px 0 0 18px;padding:0}.cloud-schedule-state{margin-top:14px;color:#667085}.cloud-history-actions{margin-bottom:12px}.cloud-table-wrap{overflow-x:visible}.cloud-data-table{width:100%;table-layout:fixed}.cloud-data-table th,.cloud-data-table td{font-size:.84rem;line-height:1.25;vertical-align:middle;padding-left:8px;padding-right:8px}.cloud-data-table code,.cloud-path,.cloud-sha{font-family:inherit}.cloud-path{display:block;max-width:100%;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;color:#1d4f8f}.cloud-sha{display:block;max-width:100%;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;color:#334155}.cloud-archives-table td{white-space:nowrap}.cloud-actions-cell{white-space:nowrap}.cloud-actions-cell form{display:flex;gap:4px;flex-wrap:nowrap;align-items:center;justify-content:flex-start}.cloud-actions-cell .btn{padding:4px 6px;font-size:.76rem;line-height:1.15}.cloud-archives-table th:nth-child(1){width:27%}.cloud-archives-table th:nth-child(2){width:12%}.cloud-archives-table th:nth-child(3){width:8%}.cloud-archives-table th:nth-child(4){width:12%}.cloud-archives-table th:nth-child(5){width:12%}.cloud-archives-table th:nth-child(6){width:29%}.cloud-history-table th:nth-child(1){width:12%}.cloud-history-table th:nth-child(2){width:9%}.cloud-history-table th:nth-child(3){width:11%}.cloud-history-table th:nth-child(4){width:11%}.cloud-history-table th:nth-child(5){width:9%}.cloud-history-table th:nth-child(6){width:22%}.cloud-history-table th:nth-child(7){width:12%}.cloud-history-table th:nth-child(8){width:14%}@media (max-width:1000px){.cloud-grid,.cloud-two,.cloud-report-grid{grid-template-columns:1fr}.cloud-table-wrap{overflow-x:auto}.cloud-data-table{min-width:980px}}
</style>
