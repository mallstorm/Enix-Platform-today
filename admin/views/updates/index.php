<?php
/**
 * Enix Platform - Update Center View
 */
$error = $error ?? '';
$success = $success ?? '';
$state = is_array($updateState ?? null) ? $updateState : [];
$env = is_array($updateEnvironment ?? null) ? $updateEnvironment : [];
$result = is_array($updateResult ?? null) ? $updateResult : [];
$analysis = is_array($state['analysis'] ?? null) ? $state['analysis'] : [];
$manifest = is_array($analysis['manifest'] ?? null) ? $analysis['manifest'] : [];
$policy = is_array($analysis['policy'] ?? null) ? $analysis['policy'] : [];
$backupPolicy = is_array($analysis['backup_policy'] ?? null) ? $analysis['backup_policy'] : [];
$counts = is_array($analysis['counts'] ?? null) ? $analysis['counts'] : [];
$items = is_array($analysis['items'] ?? null) ? $analysis['items'] : [];
$warnings = is_array($analysis['warnings'] ?? null) ? $analysis['warnings'] : [];
$applied = is_array($state['applied'] ?? null) ? $state['applied'] : [];
$appliedBackupPolicy = is_array($applied['backup_policy'] ?? null) ? $applied['backup_policy'] : [];
$history = is_array($updateHistory ?? null) ? $updateHistory : [];
$rollbackVersions = is_array($rollbackVersions ?? null) ? $rollbackVersions : [];
$historyArchive = array_values(array_filter($history, static function (array $entry): bool {
    $status = (string)($entry['status'] ?? 'applied');
    return $status !== 'applied' || !empty($entry['rollback']) || !empty($entry['rolled_back_at']) || (array_key_exists('is_active_rollback', $entry) && empty($entry['is_active_rollback']));
}));
$statusTitle = static function (string $status): string {
    return match ($status) {
        'applied' => 'доступна для отката',
        'rolled_back' => 'откачена',
        'rollback_partial' => 'частичный откат',
        default => $status !== '' ? $status : 'неизвестно',
    };
};
$statusBadgeClass = static function (string $status): string {
    return match ($status) {
        'applied' => 'is-new',
        'rolled_back' => 'is-unchanged',
        'rollback_partial' => 'is-modified',
        default => 'is-unchanged',
    };
};

$formatBytes = static function (int $bytes): string {
    $units = ['B', 'KB', 'MB', 'GB'];
    $size = (float)$bytes;
    foreach ($units as $unit) {
        if ($size < 1024 || $unit === 'GB') {
            return rtrim(rtrim(number_format($size, 2, '.', ' '), '0'), '.') . ' ' . $unit;
        }
        $size /= 1024;
    }
    return $bytes . ' B';
};

$compactText = static function (string $value, int $max = 54): string {
    $value = trim($value);
    if ($value === '') {
        return '';
    }
    if (function_exists('mb_strlen') && function_exists('mb_substr')) {
        if (mb_strlen($value, 'UTF-8') <= $max) {
            return $value;
        }
        $left = max(10, (int)floor(($max - 1) * 0.58));
        $right = max(8, $max - $left - 1);
        return mb_substr($value, 0, $left, 'UTF-8') . '…' . mb_substr($value, -$right, null, 'UTF-8');
    }
    if (strlen($value) <= $max) {
        return $value;
    }
    $left = max(10, (int)floor(($max - 1) * 0.58));
    $right = max(8, $max - $left - 1);
    return substr($value, 0, $left) . '…' . substr($value, -$right);
};

$statusLabels = [
    'new' => 'Новый',
    'modified' => 'Изменён',
    'unchanged' => 'Без изменений',
    'protected' => 'Защищён',
    'unsafe' => 'Опасный путь',
];
$statusClass = static function (string $status): string {
    return match ($status) {
        'new' => 'is-new',
        'modified' => 'is-modified',
        'protected' => 'is-protected',
        'unsafe' => 'is-unsafe',
        default => 'is-unchanged',
    };
};

$packageName = (string)($state['package_name'] ?? '');
$releaseTitle = (string)($manifest['title'] ?? $manifest['name'] ?? 'Архив релиза Enix Platform');
$releaseVersion = (string)($manifest['version'] ?? $manifest['release_version'] ?? 'не указана');
$releaseSummary = (string)($manifest['summary'] ?? $manifest['description'] ?? 'После загрузки CMS анализирует архив и показывает изменения перед применением.');
$changes = $manifest['changes'] ?? $manifest['release_notes'] ?? [];
if (is_string($changes)) {
    $changes = preg_split('/\R+/', $changes) ?: [];
}
$changes = is_array($changes) ? $changes : [];
?>

<?php if ($error): ?>
<div class="alert alert-error"><?= htmlspecialchars($error) ?></div>
<?php endif; ?>

<?php if ($success): ?>
<div class="alert alert-success"><?= htmlspecialchars($success) ?></div>
<?php endif; ?>

<div class="update-center">
    <div class="update-hero card">
        <div>
            <span class="update-eyebrow">Enix Platform Update Center</span>
            <h2>Центр обновлений Enix Platform</h2>
            <p>Загрузите архив релиза, проверьте список изменений и примените обновление без ручной замены файлов через файловый менеджер.</p>
        </div>
        <div class="update-env-grid">
            <div><strong><?= !empty($env['zip']) ? 'OK' : 'Нет' ?></strong><span>ZIP</span></div>
            <div><strong><?= !empty($env['phar']) ? 'OK' : 'Нет' ?></strong><span>TAR/GZ</span></div>
            <div><strong><?= !empty($env['writable']) ? 'OK' : 'Нет' ?></strong><span>data/updates</span></div>
            <div><strong><?= htmlspecialchars((string)($env['max_upload'] ?? '')) ?></strong><span>upload_max</span></div>
        </div>
    </div>

    <div class="update-steps">
        <section class="card update-card">
            <div class="card-header">
                <h3>1. Загрузите релиз</h3>
            </div>
            <div class="card-body">
                <p class="muted">Поддерживаются архивы <code>.zip</code>, <code>.tar</code>, <code>.tar.gz</code>, <code>.tgz</code>. Runtime-файлы <code>data/config*</code>, ключи, failover и backups не перезаписываются.</p>
                <form method="post" enctype="multipart/form-data" id="update-upload-form" class="update-upload-form">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token ?? '') ?>">
                    <input type="hidden" name="update_action" value="upload">
                    <div class="form-group">
                        <label>Архив релиза Enix Platform</label>
                        <input type="file" name="release_archive" class="form-control" accept=".zip,.tar,.gz,.tgz,.tar.gz" required>
                    </div>
                    <div class="update-progress" hidden>
                        <div class="update-progress-bar"><span style="width:0%"></span></div>
                        <div class="update-progress-text">0%</div>
                    </div>
                    <button type="submit" class="btn btn-primary">Загрузить и проанализировать</button>
                </form>
            </div>
        </section>

        <section class="card update-card">
            <div class="card-header">
                <h3>2. Проверка архива</h3>
            </div>
            <div class="card-body">
                <?php if (empty($analysis)): ?>
                    <div class="empty-state update-empty"><p>Архив ещё не загружен. После загрузки здесь появится сводка релиза.</p></div>
                <?php else: ?>
                    <div class="update-release-box">
                        <div>
                            <span class="update-eyebrow">Версия: <?= htmlspecialchars($releaseVersion) ?></span>
                            <h3><?= htmlspecialchars($releaseTitle) ?></h3>
                            <p><?= htmlspecialchars($releaseSummary) ?></p>
                        </div>
                        <div class="update-package-meta update-package-meta--release">
                            <span class="update-package-file" title="<?= htmlspecialchars($packageName) ?>"><b>Файл:</b> <code class="update-package-name"><?= htmlspecialchars($compactText($packageName, 46)) ?></code></span>
                            <span><b>Размер:</b> <?= $formatBytes((int)($state['package_size'] ?? 0)) ?></span>
                            <span><b>SHA-256:</b> <code><?= htmlspecialchars(substr((string)($state['package_sha256'] ?? ''), 0, 16)) ?>…</code></span>
                        </div>
                    </div>

                    <?php if (!empty($policy)): ?>
                    <div class="update-policy-box <?= !empty($policy['block_apply']) ? 'is-blocked' : 'is-allowed' ?>">
                        <div>
                            <strong><?= !empty($policy['block_apply']) ? 'Пакет заблокирован политикой Update Center' : 'Пакет разрешён к применению' ?></strong>
                            <span>Тип: <?= htmlspecialchars((string)($policy['package_type'] ?? 'unknown')) ?> · Manifest: <?= htmlspecialchars((string)($policy['manifest_source'] ?? '')) ?> · Текущая ветка: <?= htmlspecialchars((string)($policy['current_branch'] ?? '')) ?></span>
                        </div>
                        <?php if (!empty($policy['errors'])): ?>
                            <ul><?php foreach ((array)$policy['errors'] as $policyError): ?><li><?= htmlspecialchars((string)$policyError) ?></li><?php endforeach; ?></ul>
                        <?php elseif (!empty($policy['warnings'])): ?>
                            <ul><?php foreach ((array)$policy['warnings'] as $policyWarning): ?><li><?= htmlspecialchars((string)$policyWarning) ?></li><?php endforeach; ?></ul>
                        <?php endif; ?>
                    </div>
                    <?php endif; ?>

                    <?php if (!empty($changes)): ?>
                    <div class="update-notes">
                        <h4>Что добавлено в релизе</h4>
                        <ul>
                            <?php foreach (array_slice($changes, 0, 12) as $change): ?>
                            <li><?= htmlspecialchars(is_scalar($change) ? (string)$change : json_encode($change, JSON_UNESCAPED_UNICODE)) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                    <?php endif; ?>

                    <div class="update-counts">
                        <div class="is-modified"><strong><?= (int)($counts['modified'] ?? 0) ?></strong><span>Изменятся</span></div>
                        <div class="is-new"><strong><?= (int)($counts['new'] ?? 0) ?></strong><span>Новые</span></div>
                        <div class="is-protected"><strong><?= (int)($counts['protected'] ?? 0) ?></strong><span>Защищены</span></div>
                        <div><strong><?= (int)($counts['unchanged'] ?? 0) ?></strong><span>Без изменений</span></div>
                    </div>

                    <?php if (!empty($warnings)): ?>
                    <div class="alert alert-warning">
                        <?php foreach ($warnings as $warning): ?>
                        <div><?= htmlspecialchars((string)$warning) ?></div>
                        <?php endforeach; ?>
                    </div>
                    <?php endif; ?>

                    <form method="post" style="display:flex;gap:10px;flex-wrap:wrap;margin-top:14px;">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token ?? '') ?>">
                        <button type="submit" name="update_action" value="reanalyze" class="btn btn-secondary">Перепроверить архив</button>
                        <button type="submit" name="update_action" value="discard" class="btn btn-danger" onclick="return confirm('Очистить загруженный архив обновления?');">Сбросить архив</button>
                    </form>
                <?php endif; ?>
            </div>
        </section>
    </div>

    <?php if (!empty($analysis)): ?>
    <section class="card update-card" style="margin-top:20px;">
        <div class="card-header">
            <h3>3. Список файлов и применение</h3>
        </div>
        <div class="card-body">
            <div class="table-wrapper update-files-table-wrap">
                <table class="data-table update-files-table update-files-main-table">
                    <thead>
                        <tr>
                            <th>Статус</th>
                            <th>Файл</th>
                            <th>Размер</th>
                            <th>Комментарий</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach (array_slice($items, 0, 180) as $item): ?>
                        <?php $st = (string)($item['status'] ?? 'unchanged'); ?>
                        <tr>
                            <td><span class="update-status <?= $statusClass($st) ?>"><?= htmlspecialchars($statusLabels[$st] ?? $st) ?></span></td>
                            <td><code><?= htmlspecialchars((string)($item['path'] ?? '')) ?></code></td>
                            <td><?= $formatBytes((int)($item['size'] ?? 0)) ?></td>
                            <td><?= htmlspecialchars((string)($item['reason'] ?? '')) ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php if (count($items) > 180): ?>
                <p class="muted">Показаны первые 180 файлов из <?= count($items) ?>. Остальные также будут учтены при применении.</p>
            <?php endif; ?>

            <?php
                $backupMode = (string)($backupPolicy['mode'] ?? 'file_snapshot');
                $backupLabel = (string)($backupPolicy['label'] ?? 'FILE SNAPSHOT');
                $backupReason = (string)($backupPolicy['reason'] ?? 'Будет создан достаточный rollback point перед первой мутацией.');
                $backupMessage = (string)($backupPolicy['message'] ?? 'Перед применением будет создан и проверен rollback point.');
            ?>
            <div class="update-backup-policy <?= $backupMode === 'full_checkpoint' ? 'is-full' : ($backupMode === 'file_and_db_snapshot' ? 'is-db' : 'is-file') ?>">
                <div><span class="update-mini-badge"><?= htmlspecialchars($backupLabel) ?></span><strong><?= htmlspecialchars($backupReason) ?></strong></div>
                <p><?= htmlspecialchars($backupMessage) ?></p>
                <?php $checkpointSchedule = is_array($backupPolicy['checkpoint_schedule'] ?? null) ? (array)$backupPolicy['checkpoint_schedule'] : []; ?>
                <?php if (!empty($checkpointSchedule)): ?>
                    <small>Цикл checkpoint: <?= (int)($checkpointSchedule['updates_since_checkpoint'] ?? 0) ?>/<?= (int)($checkpointSchedule['every_updates'] ?? 10) ?> обновлений; максимум <?= (int)($checkpointSchedule['max_age_days'] ?? 7) ?> дней.</small>
                <?php endif; ?>
            </div>

            <form method="post" class="update-apply-box">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token ?? '') ?>">
                <input type="hidden" name="update_action" value="apply">
                <label class="custom-checkbox">
                    <input type="checkbox" name="confirm_apply" value="1" required>
                    <span>Я понимаю выбранную политику страховки: <strong><?= htmlspecialchars($backupLabel) ?></strong>. Enix Platform сначала создаст и проверит достаточный rollback point, не тронет <code>data/config*</code>, ключи, failover, backups и runtime-данные, и только затем начнёт изменять файлы релиза.</span>
                </label>
                <?php if (!empty($policy['requires_local_owner_confirmation'])): ?>
                <label class="custom-checkbox update-local-owner-confirmation">
                    <input type="checkbox" name="confirm_local_owner" value="1" required>
                    <span>Я являюсь владельцем сайта и отдельно доверяю этому локальному <strong>files-only</strong> пакету. Понимаю, что <code>local-owner</code> не является цифровой подписью издателя.</span>
                </label>
                <?php endif; ?>
                <button type="submit" class="btn btn-primary" <?= !empty($policy['block_apply']) ? 'disabled title="Пакет заблокирован политикой Update Center"' : '' ?> onclick="return confirm('Применить обновление Enix Platform сейчас? Перед первой мутацией будет создан и проверен rollback point согласно выбранной политике страховки.');">Применить обновление</button>
                <a href="?page=migrations" class="btn btn-secondary">Проверить миграции</a>
            </form>
        </div>
    </section>
    <?php endif; ?>

    <?php if (!empty($applied)): ?>
    <section class="card update-card" style="margin-top:20px;">
        <div class="card-header"><h3>Последнее применение</h3></div>
        <div class="card-body">
            <div class="update-counts">
                <div class="is-new"><strong><?= (int)($applied['applied_count'] ?? 0) ?></strong><span>Применено</span></div>
                <div><strong><?= (int)($applied['skipped_count'] ?? 0) ?></strong><span>Пропущено</span></div>
                <div class="is-unsafe"><strong><?= (int)($applied['errors_count'] ?? 0) ?></strong><span>Ошибок</span></div>
                <div><strong><?= htmlspecialchars((string)($applied['duration_sec'] ?? '0')) ?></strong><span>Секунд</span></div>
            </div>
            <div class="alert alert-info"><strong>Политика страховки:</strong> <?= htmlspecialchars((string)($appliedBackupPolicy['label'] ?? $appliedBackupPolicy['mode'] ?? 'FILE SNAPSHOT')) ?> — <?= htmlspecialchars((string)($appliedBackupPolicy['reason'] ?? 'rollback point создан до изменения файлов')) ?>.</div>
            <p>Snapshot файлов: <code><?= htmlspecialchars((string)($applied['snapshot'] ?? '')) ?></code><?php $snapVerify = is_array($applied['snapshot_verification'] ?? null) ? (array)$applied['snapshot_verification'] : []; ?><?= !empty($snapVerify['verified']) ? ' — <strong>проверен</strong>' : '' ?></p>
            <?php $fullCheckpoint = is_array($applied['pre_update_backup'] ?? null) ? (array)$applied['pre_update_backup'] : []; ?>
            <?php if (!empty($fullCheckpoint['created'])): ?>
                <p>Full checkpoint: <code><?= htmlspecialchars((string)($fullCheckpoint['path'] ?? $fullCheckpoint['archive'] ?? '')) ?></code> — <?= !empty($fullCheckpoint['verified']) ? '<strong>проверен</strong>' : 'не прошёл проверку' ?></p>
            <?php endif; ?>
            <?php $dbSnap = is_array($applied['database_snapshot'] ?? null) ? (array)$applied['database_snapshot'] : []; ?>
            <?php if (!empty($dbSnap)): ?>
                <p>Snapshot базы: <code><?= htmlspecialchars((string)($dbSnap['path'] ?? '')) ?></code> — <?= !empty($dbSnap['ok']) ? 'создан' : htmlspecialchars((string)($dbSnap['message'] ?? 'не создан')) ?></p>
            <?php endif; ?>
            <?php if (!empty($applied['rollback_id'])): ?>
                <p>Версия отката: <code><?= htmlspecialchars((string)$applied['rollback_id']) ?></code><?php if (!empty($applied['rolled_back'])): ?> — <strong>уже откачена</strong><?php endif; ?></p>
            <?php endif; ?>
            <?php if (!empty($applied['errors'])): ?>
            <div class="alert alert-error">
                <?php foreach ((array)$applied['errors'] as $err): ?>
                <div><code><?= htmlspecialchars((string)($err['path'] ?? '')) ?></code>: <?= htmlspecialchars((string)($err['error'] ?? '')) ?></div>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
        </div>
    </section>
    <?php endif; ?>

    <section class="card update-card" style="margin-top:20px;">
        <div class="card-header card-header--compact">
            <h3>4. Активные точки отката</h3>
            <span class="update-mini-badge">до <?= (int)($env['rollback_versions'] ?? 10) ?> активных версий</span>
        </div>
        <div class="card-body">
            <p class="muted">Здесь показываются активные rollback points. Когда лимит исчерпан, тяжёлые snapshot-артефакты старой точки удаляются, но запись обновления остаётся в журнале с отметкой об истечении rollback point.</p>

            <?php if (empty($rollbackVersions)): ?>
                <div class="empty-state update-empty"><p>Нет активных версий для отката. После применения нового обновления здесь появится новая точка отката.</p></div>
            <?php else: ?>
                <div class="update-rollback-grid">
                    <?php foreach ($rollbackVersions as $index => $version): ?>
                    <?php
                        $rollbackId = (string)($version['rollback_id'] ?? '');
                        $status = (string)($version['status'] ?? 'applied');
                        $modifiedCount = count((array)($version['modified_files'] ?? []));
                        $newCount = count((array)($version['new_files'] ?? []));
                    ?>
                    <article class="update-rollback-card">
                        <div class="update-rollback-card__top">
                            <span class="update-status is-protected">Версия файлов #<?= (int)$index + 1 ?></span>
                            <span class="update-status <?= $statusBadgeClass($status) ?>"><?= htmlspecialchars($statusTitle($status)) ?></span>
                        </div>
                        <h4><?= htmlspecialchars((string)($version['release_title'] ?? 'Релиз Enix Platform')) ?></h4>
                        <div class="update-package-meta">
                            <span>Версия релиза: <strong><?= htmlspecialchars((string)($version['release_version'] ?? 'unknown')) ?></strong></span>
                            <span>Дата применения: <?= htmlspecialchars((string)($version['applied_at'] ?? '')) ?></span>
                            <?php $versionPolicy = is_array($version['backup_policy'] ?? null) ? (array)$version['backup_policy'] : []; ?>
                            <span>Страховка: <strong><?= htmlspecialchars((string)($versionPolicy['label'] ?? $versionPolicy['mode'] ?? 'snapshot')) ?></strong></span>
                            <?php if (!empty($version['checkpoint_id'])): ?><span>Checkpoint: <code><?= htmlspecialchars((string)$version['checkpoint_id']) ?></code></span><?php endif; ?>
                            <span>Цепочка: #<?= (int)($version['sequence'] ?? 0) ?><?php if (!empty($version['parent_rollback_id'])): ?> ← <code><?= htmlspecialchars((string)$version['parent_rollback_id']) ?></code><?php endif; ?></span>
                            <span>Изменённых файлов: <?= (int)$modifiedCount ?>, новых файлов: <?= (int)$newCount ?></span>
                            <span>Snapshot файлов: <code><?= htmlspecialchars((string)($version['snapshot'] ?? '')) ?></code></span>
                            <?php $versionDbSnap = is_array($version['database_snapshot'] ?? null) ? (array)$version['database_snapshot'] : []; ?>
                            <span>Snapshot базы: <?= !empty($versionDbSnap['ok']) ? '<code>' . htmlspecialchars((string)($versionDbSnap['path'] ?? '')) . '</code>' : 'нет' ?></span>
                        </div>
                        <form method="post" class="update-rollback-form">
                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token ?? '') ?>">
                            <input type="hidden" name="update_action" value="rollback">
                            <input type="hidden" name="rollback_id" value="<?= htmlspecialchars($rollbackId) ?>">
                            <input type="hidden" name="confirm_rollback" value="1">
                            <label class="custom-checkbox" style="align-items:flex-start;margin:6px 0 10px;">
                                <input type="checkbox" name="restore_database" value="1" <?= !empty($versionDbSnap['ok']) ? 'checked' : 'disabled' ?>>
                                <span>Восстановить базу данных из snapshot этого релиза. Рекомендуется, если релиз добавлял таблицы или миграции.</span>
                            </label>
                            <button type="submit" class="btn btn-danger" <?= ($rollbackId === '' || $status !== 'applied') ? 'disabled' : '' ?> onclick="return confirm('Откатить Enix Platform к выбранной версии? Если включён checkbox базы, сначала будет восстановлена БД, затем файлы.');">Откатить эту версию</button>
                        </form>
                    </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <?php if (!empty($historyArchive)): ?>
            <details class="update-history-details" style="margin-top:18px;">
                <summary>Журнал уже выполненных откатов и неактивных записей</summary>
                <div class="table-wrapper update-files-table-wrap" style="margin-top:12px;max-height:320px;">
                    <table class="data-table update-files-table">
                        <thead><tr><th>Статус</th><th>Релиз</th><th>Дата применения</th><th>Дата отката</th><th>Файлы</th><th>База</th></tr></thead>
                        <tbody>
                            <?php foreach (array_slice($historyArchive, 0, 20) as $entry): ?>
                            <?php
                                $entryStatus = (string)($entry['status'] ?? 'applied');
                                $rollbackInfo = is_array($entry['rollback'] ?? null) ? (array)$entry['rollback'] : [];
                                $entryRolledAt = (string)($entry['rolled_back_at'] ?? ($rollbackInfo['rolled_back_at'] ?? ''));
                                $entryExpiredAt = (string)($entry['rollback_expired_at'] ?? '');
                            ?>
                            <tr>
                                <td><span class="update-status <?= $statusBadgeClass($entryStatus) ?>"><?= htmlspecialchars($statusTitle($entryStatus)) ?></span></td>
                                <td><?= htmlspecialchars((string)($entry['release_title'] ?? 'Релиз')) ?><br><code><?= htmlspecialchars((string)($entry['rollback_id'] ?? '')) ?></code></td>
                                <td><?= htmlspecialchars((string)($entry['applied_at'] ?? '')) ?></td>
                                <td><?= htmlspecialchars($entryRolledAt !== '' ? $entryRolledAt : ($entryExpiredAt !== '' ? 'rollback expired: ' . $entryExpiredAt : '—')) ?></td>
                                <td><?= (int)($entry['applied_count'] ?? 0) ?> применено</td>
                                <?php $entryDbSnap = is_array($entry['database_snapshot'] ?? null) ? (array)$entry['database_snapshot'] : []; ?>
                                <td><?= !empty($entryDbSnap['ok']) ? 'snapshot был создан' : 'нет' ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </details>
            <?php endif; ?>
        </div>
    </section>
</div>

<style>
.update-center{display:grid;gap:20px}.update-hero{display:grid;grid-template-columns:minmax(0,1.4fr) minmax(260px,.8fr);gap:18px;padding:22px;border:1px solid #e2e8f0;background:linear-gradient(135deg,#f8fbff,#fff)}.update-eyebrow{display:inline-flex;margin-bottom:6px;color:#4f46e5;font-size:.78rem;font-weight:800;letter-spacing:.06em;text-transform:uppercase}.update-hero h2,.update-release-box h3{margin:0 0 8px;color:#111827}.update-hero p,.muted{color:#667085}.update-env-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px}.update-env-grid div,.update-counts div{padding:12px;border:1px solid #e5e7eb;border-radius:14px;background:#fff}.update-env-grid strong,.update-counts strong{display:block;color:#111827;font-size:1.25rem}.update-mini-badge{display:inline-flex;align-items:center;min-height:24px;padding:0 10px;border-radius:999px;background:#eef2ff;color:#4338ca;font-size:.76rem;font-weight:800;white-space:nowrap}.update-env-grid span,.update-counts span{color:#667085;font-size:.82rem}.update-steps{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:20px}.update-card{border:1px solid #e2e4ea}.update-empty{padding:22px}.update-upload-form{display:grid;gap:12px}.update-progress{display:grid;grid-template-columns:minmax(0,1fr) 52px;gap:10px;align-items:center}.update-progress-bar{height:10px;border-radius:999px;background:#e5e7eb;overflow:hidden}.update-progress-bar span{display:block;height:100%;border-radius:999px;background:linear-gradient(90deg,#667eea,#22c55e);transition:width .15s ease}.update-progress-text{font-size:.82rem;color:#475467}.update-release-box{display:grid;grid-template-columns:minmax(0,1fr) minmax(220px,.5fr);gap:16px;padding:14px;border:1px solid #e5e7eb;border-radius:16px;background:#f8fafc}.update-package-meta{display:grid;gap:5px;color:#667085;font-size:.84rem}.update-notes{margin-top:14px;padding:14px;border:1px solid #dbeafe;border-radius:16px;background:#eff6ff}.update-notes h4{margin:0 0 8px;color:#1e3a8a}.update-notes ul{margin:0;padding-left:18px}.update-counts{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:10px;margin:14px 0}.update-counts .is-modified{border-color:#fed7aa;background:#fff7ed}.update-counts .is-new{border-color:#bbf7d0;background:#f0fdf4}.update-counts .is-protected{border-color:#c7d2fe;background:#eef2ff}.update-counts .is-unsafe{border-color:#fecaca;background:#fef2f2}.update-status{display:inline-flex;align-items:center;min-height:24px;padding:0 9px;border-radius:999px;font-size:.76rem;font-weight:800;white-space:nowrap}.update-status.is-modified{background:#ffedd5;color:#c2410c}.update-status.is-new{background:#dcfce7;color:#15803d}.update-status.is-protected{background:#e0e7ff;color:#4338ca}.update-status.is-unsafe{background:#fee2e2;color:#b91c1c}.update-status.is-unchanged{background:#f2f4f7;color:#475467}.update-center,.update-center *{box-sizing:border-box}.update-center{max-width:100%;min-width:0;overflow-x:hidden}.update-center .card,.update-center .card-body,.update-card,.update-steps,.update-release-box,.update-release-box>div,.update-package-meta,.update-package-meta span{min-width:0;max-width:100%}.update-release-box{grid-template-columns:minmax(0,1fr) minmax(0,220px)}.update-package-meta--release{align-content:start}.update-package-meta b{color:#475467;font-weight:700}.update-package-file{display:block;line-height:1.35}.update-package-name{display:inline;max-width:100%;white-space:normal;word-break:break-word;overflow-wrap:anywhere}.update-files-table-wrap{max-height:460px;overflow-y:auto;overflow-x:hidden;border:1px solid #edf0f5;border-radius:12px;max-width:100%}.update-files-table{width:100%;min-width:0;table-layout:fixed}.update-files-table th,.update-files-table td{min-width:0;max-width:100%;overflow-wrap:anywhere;word-break:break-word;vertical-align:top}.update-files-main-table th:nth-child(1),.update-files-main-table td:nth-child(1){width:118px}.update-files-main-table th:nth-child(3),.update-files-main-table td:nth-child(3){width:112px}.update-files-main-table th:nth-child(4),.update-files-main-table td:nth-child(4){width:220px}.update-files-table code{white-space:normal;overflow-wrap:anywhere;word-break:break-word}.update-apply-box{display:grid;gap:12px;margin-top:16px;padding:15px;border:1px solid #dbeafe;border-radius:16px;background:#f8fbff}.update-apply-box .custom-checkbox{align-items:flex-start}.update-apply-box .custom-checkbox span{line-height:1.45;color:#344054}.update-rollback-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px}.update-rollback-card{display:grid;gap:10px;padding:14px;border:1px solid #e5e7eb;border-radius:16px;background:#fff;box-shadow:0 12px 30px rgba(15,23,42,.05)}.update-rollback-card__top{display:flex;align-items:center;justify-content:space-between;gap:8px;flex-wrap:wrap}.update-rollback-card h4{margin:0;color:#111827}.update-rollback-form{margin-top:4px}.update-history-details{border:1px dashed #cbd5e1;border-radius:14px;padding:12px;background:#f8fafc}.update-history-details summary{cursor:pointer;font-weight:800;color:#344054}@media(max-width:1260px){.update-release-box{grid-template-columns:1fr}.update-package-meta--release{grid-template-columns:1fr}}@media(max-width:1100px){.update-hero,.update-steps,.update-rollback-grid{grid-template-columns:1fr}.update-counts{grid-template-columns:repeat(2,minmax(0,1fr))}}@media(max-width:620px){.update-env-grid,.update-counts{grid-template-columns:1fr}}
.update-backup-policy{display:grid;gap:7px;margin:14px 0 0;padding:14px 16px;border:1px solid #dbeafe;border-radius:16px;background:#f8fbff}.update-backup-policy>div{display:flex;align-items:center;gap:10px;flex-wrap:wrap}.update-backup-policy p{margin:0;color:#475467}.update-backup-policy small{color:#64748b}.update-backup-policy.is-file{border-color:#bbf7d0;background:#f0fdf4}.update-backup-policy.is-db{border-color:#fde68a;background:#fffbeb}.update-backup-policy.is-full{border-color:#c7d2fe;background:#eef2ff}.update-policy-box{margin:14px 0 0;padding:14px 16px;border-radius:16px;border:1px solid #dbe5f5;background:#f8fbff;display:grid;gap:8px}.update-policy-box strong{display:block}.update-policy-box span{display:block;color:#64748b;margin-top:3px}.update-policy-box ul{margin:0;padding-left:20px}.update-policy-box.is-allowed{border-color:#bbf7d0;background:#f0fdf4}.update-policy-box.is-blocked{border-color:#fecaca;background:#fff1f2}.update-apply-box button[disabled]{opacity:.55;cursor:not-allowed}
</style>

<script>
(function(){
    const form = document.getElementById('update-upload-form');
    if (!form || !window.XMLHttpRequest) return;
    form.addEventListener('submit', function(e){
        const file = form.querySelector('input[type="file"]');
        if (!file || !file.files || !file.files.length) return;
        e.preventDefault();
        const progress = form.querySelector('.update-progress');
        const bar = form.querySelector('.update-progress-bar span');
        const text = form.querySelector('.update-progress-text');
        const button = form.querySelector('button[type="submit"]');
        const xhr = new XMLHttpRequest();
        progress.hidden = false;
        button.disabled = true;
        button.textContent = 'Загрузка…';
        xhr.upload.addEventListener('progress', function(ev){
            if (!ev.lengthComputable) return;
            const pct = Math.max(1, Math.min(99, Math.round((ev.loaded / ev.total) * 100)));
            bar.style.width = pct + '%';
            text.textContent = pct + '%';
        });
        xhr.addEventListener('load', function(){
            bar.style.width = '100%';
            text.textContent = '100%';
            window.location.reload();
        });
        xhr.addEventListener('error', function(){
            alert('Не удалось загрузить архив. Проверьте лимит upload_max_filesize и соединение.');
            button.disabled = false;
            button.textContent = 'Загрузить и проанализировать';
        });
        xhr.open('POST', window.location.href);
        xhr.send(new FormData(form));
    });
})();
</script>
