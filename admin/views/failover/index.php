<?php
$diagnostics = is_array($diagnostics ?? null) ? $diagnostics : [];
$history = is_array($history ?? null) ? $history : [];
$conflicts = is_array($conflicts ?? null) ? $conflicts : [];
$flash = is_array($flash ?? null) ? $flash : null;
$corruptQuarantine = is_array($corruptQuarantine ?? null) ? $corruptQuarantine : ['count' => 0, 'size_human' => '0 Б', 'files' => []];
$pulseSettings = is_array($pulseSettings ?? null) ? $pulseSettings : ['interval' => 60, 'batch_size' => 20, 'budget_ms' => 750, 'auto_tune' => true];
$pulseAutoTune = array_key_exists('auto_tune', $pulseSettings) ? (bool)$pulseSettings['auto_tune'] : true;
$mode = (string)($diagnostics['mode'] ?? 'unknown');
$label = (string)($diagnostics['label'] ?? $mode);
$fmtTime = static function ($value): string {
    if (empty($value)) { return '—'; }
    $timestamp = is_numeric($value) ? (int)$value : (strtotime((string)$value) ?: 0);
    return $timestamp > 0 ? date('d.m.Y H:i:s', $timestamp) : htmlspecialchars((string)$value);
};
$fmtBytes = static function (int $bytes): string {
    if ($bytes <= 0) { return '0 Б'; }
    $units = ['Б', 'КБ', 'МБ', 'ГБ'];
    $index = 0;
    $size = (float)$bytes;
    while ($size >= 1024 && $index < count($units) - 1) { $size /= 1024; $index++; }
    return number_format($size, $index === 0 ? 0 : 2, ',', ' ') . ' ' . $units[$index];
};
$statusClass = match ($mode) {
    'mysql' => 'success',
    'sqlite_standalone' => 'info',
    'recovery' => 'warning',
    default => 'danger',
};
$mirrorQueuePending = max(0, (int)($diagnostics['mirror_queue_pending'] ?? 0));
$mirrorQueueUnresolved = max($mirrorQueuePending, (int)($diagnostics['mirror_queue_unresolved'] ?? $mirrorQueuePending));
$workerLastAt = (string)($diagnostics['mirror_worker_last_at'] ?? '');
$workerLastTimestamp = (int)($diagnostics['mirror_worker_last_timestamp'] ?? ($workerLastAt !== '' ? (strtotime($workerLastAt) ?: 0) : 0));
$workerFresh = !empty($diagnostics['mirror_worker_fresh']);
$workerLastProcessed = max(0, (int)($diagnostics['mirror_worker_last_processed'] ?? 0));
$workerLastApplied = max(0, (int)($diagnostics['mirror_worker_last_applied'] ?? 0));
$workerLastErrors = max(0, (int)($diagnostics['mirror_worker_last_errors'] ?? 0));
$workerLastDuration = max(0, (int)($diagnostics['mirror_worker_last_duration_ms'] ?? 0));
$workerAverageDuration = max(0, (int)($diagnostics['mirror_worker_avg_duration_ms'] ?? $workerLastDuration));
$workerBudgetExhausted = !empty($diagnostics['mirror_worker_last_budget_exhausted']);
$workerEffectiveBatch = max(1, (int)($diagnostics['mirror_worker_effective_batch_size'] ?? $pulseSettings['batch_size'] ?? 20));
$workerEffectiveBudget = max(50, (int)($diagnostics['mirror_worker_effective_budget_ms'] ?? $pulseSettings['budget_ms'] ?? 750));
$workerAdaptiveTier = (string)($diagnostics['mirror_worker_adaptive_tier'] ?? ($pulseAutoTune ? 'ожидание первого прохода' : 'manual'));
$workerStateLabel = $workerFresh ? 'Pulse: работает' : ($workerLastTimestamp > 0 ? 'Pulse: просрочен' : 'Pulse: не запускался');
$workerStateClass = $workerFresh ? 'green' : 'orange';
$recoveryPhase = (string)($diagnostics['recovery_phase'] ?? '');
if ($mode === 'sqlite' && $recoveryPhase === '') { $recoveryPhase = 'waiting_mysql'; }
$recoveryReason = (string)($diagnostics['recovery_pending_reason'] ?? '');
$recoveryReplayPending = max(0, (int)($diagnostics['pending_events'] ?? 0));
$recoveryReplayApplied = max(0, (int)($diagnostics['recovery_replay_applied_total'] ?? 0));
$recoveryRebuildPending = max(0, (int)($diagnostics['mirror_queue_unresolved'] ?? $diagnostics['mirror_queue_pending'] ?? 0));
$recoveryRebuildDone = max(0, (int)($diagnostics['recovery_rebuild_processed_total'] ?? 0));
$recoveryRebuildTotal = max(0, (int)($diagnostics['recovery_rebuild_total_tables'] ?? 0));
$recoveryRetired = is_array($diagnostics['recovery_retired_mirror_generation'] ?? null) ? $diagnostics['recovery_retired_mirror_generation'] : [];
$recoveryRetiredEvents = max(0, (int)($recoveryRetired['events'] ?? 0));
$recoveryRetiredUnresolved = max(0, (int)($recoveryRetired['unresolved'] ?? 0));
$recoveryPhaseOrder = ['waiting_mysql' => 0, 'replay' => 1, 'rebuild' => 2, 'cutover' => 3, 'completed' => 4];
$recoveryPhaseIndex = (int)($recoveryPhaseOrder[$recoveryPhase] ?? -1);

$historyContext = static function ($raw): array {
    if (is_array($raw)) { return $raw; }
    if (is_string($raw) && trim($raw) !== '') {
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : ['raw' => $raw];
    }
    return [];
};
$historyEventTitle = static function (string $event): string {
    $map = [
        'mirror_worker_pass' => 'Проход синхронизации зеркала',
        'mirror_sync' => 'Обновление аварийного зеркала',
        'mirror_bootstrap' => 'Первичное заполнение зеркала',
        'mysql_mutation' => 'Изменение данных MySQL',
        'failover_enter' => 'Переход в аварийный режим',
        'failover_exit' => 'Возврат к основной MySQL',
        'recovery_started' => 'Начато восстановление MySQL',
        'replay_started' => 'Начат обратный перенос',
        'replay_completed' => 'Обратный перенос завершён',
        'mirror_error' => 'Ошибка синхронизации зеркала',
        'conflict_detected' => 'Обнаружен конфликт данных',
        'conflict_resolved' => 'Конфликт данных разрешён',
    ];
    return $map[$event] ?? ($event !== '' ? $event : 'Системное событие');
};
$historyTriggerTitle = static function (string $trigger): string {
    $map = [
        'automatic_http_pulse' => 'Автоматический служебный импульс',
        'admin_heartbeat' => 'Служебная проверка админки',
        'mysql_mutation' => 'Запись или изменение в MySQL',
        'manual' => 'Ручной запуск администратора',
        'dashboard' => 'Панель управления',
        'recovery' => 'Механизм восстановления',
        'bootstrap' => 'Первичная синхронизация',
    ];
    return $map[$trigger] ?? ($trigger !== '' ? $trigger : 'Системный механизм');
};
$historyDirection = static function (string $event, array $context): array {
    $explicitFrom = (string)($context['from'] ?? $context['source'] ?? '');
    $explicitTo = (string)($context['to'] ?? $context['target'] ?? '');
    if ($explicitFrom !== '' || $explicitTo !== '') {
        return [$explicitFrom !== '' ? $explicitFrom : 'Источник', $explicitTo !== '' ? $explicitTo : 'Приёмник', 'data'];
    }
    if (in_array($event, ['replay_started', 'replay_completed', 'failover_exit', 'recovery_started'], true)) {
        return ['SQLite', 'MySQL', 'reverse'];
    }
    if (in_array($event, ['failover_enter'], true)) {
        return ['MySQL', 'SQLite', 'switch'];
    }
    if (in_array($event, ['mirror_worker_pass', 'mirror_sync', 'mirror_bootstrap', 'mysql_mutation', 'mirror_error'], true)) {
        return ['MySQL', 'SQLite', 'forward'];
    }
    return ['CMS', 'Журнал', 'system'];
};
$historyResult = static function (string $event, array $context): array {
    $processed = (int)($context['processed'] ?? 0);
    $applied = (int)($context['applied'] ?? 0);
    $errors = (int)($context['errors'] ?? 0);
    $pendingBefore = isset($context['pending_before']) ? (int)$context['pending_before'] : null;
    $pendingAfter = isset($context['pending_after']) ? (int)$context['pending_after'] : null;
    $budgetExhausted = !empty($context['budget_exhausted']);
    if ($errors > 0 || strpos($event, 'error') !== false) {
        return ['Ошибка', 'danger', 'Ошибок: ' . max(1, $errors), false];
    }
    if ($processed === 0 && $applied === 0 && in_array($event, ['mirror_worker_pass', 'mirror_sync'], true)) {
        if (($pendingBefore ?? 0) > 0) {
            $text = 'В очереди ' . (int)$pendingBefore . ', но события не обработаны';
            if ($budgetExhausted) {
                $text .= ' · бюджет прохода исчерпан';
            }
            return [$budgetExhausted ? 'Нет прогресса' : 'Ожидание', 'warning', $text, false];
        }
        return ['Проверено', 'muted', 'Очередь пуста, перенос не требовался', true];
    }
    $parts = [];
    if ($processed > 0) { $parts[] = 'обработано ' . $processed; }
    if ($applied > 0) { $parts[] = 'применено ' . $applied; }
    if ($pendingBefore !== null) { $parts[] = 'до запуска ' . $pendingBefore; }
    if ($pendingAfter !== null) { $parts[] = 'осталось ' . $pendingAfter; }
    if (!$parts) { $parts[] = 'операция завершена'; }
    return ['Успешно', 'success', implode(' · ', $parts), false];
};
?>

<?php if ($flash): ?>
<div class="alert alert-<?= htmlspecialchars((string)($flash['level'] ?? 'info')) ?>">
    <?= htmlspecialchars((string)($flash['message'] ?? '')) ?>
</div>
<?php endif; ?>

<div class="failover-page-head failover-page-head-compact">
    <p>Контроль состояния, автоматической синхронизации и безопасного аварийного режима Enix Platform.</p>
    <span class="failover-head-badge failover-head-badge-<?= $statusClass ?>"><?= htmlspecialchars($label) ?></span>
</div>

<section class="card failover-card failover-current-card">
    <div class="failover-section-head">
        <div class="failover-section-title">
            <span class="failover-title-icon failover-icon-blue">◉</span>
            <div><h3>Текущее состояние</h3><p>Все показатели аварийного зеркала и готовности Enix Platform.</p></div>
        </div>
    </div>
    <div class="card-body">
        <div class="failover-state-banner failover-state-<?= $statusClass ?>">
            <span class="failover-state-mark">✓</span>
            <div>
                <strong><?= htmlspecialchars($label) ?></strong>
                <span>
                    <?php if ($mode === 'mysql'): ?>MySQL обслуживает запросы. SQLite получает события короткими автоматическими проходами и поддерживает горячее зеркало Enix Platform.<?php endif; ?>
                    <?php if ($mode === 'sqlite'): ?>MySQL недоступна. Новые записи сохраняются в SQLite и outbox до контролируемого replay.<?php endif; ?>
                    <?php if ($mode === 'recovery'): ?>MySQL снова доступна. Выполняется обратная репликация SQLite → MySQL.<?php endif; ?>
                    <?php if ($mode === 'degraded'): ?>MySQL и SQLite failover недоступны. Требуется вмешательство администратора.<?php endif; ?>
                    <?php if ($mode === 'sqlite_standalone'): ?>Это штатная автономная SQLite-установка без MySQL.<?php endif; ?>
                    <?php if ($mode === 'file'): ?>Активен JSON legacy-режим совместимости.<?php endif; ?>
                </span>
            </div>
        </div>

        <?php if (in_array($mode, ['sqlite', 'recovery'], true)): ?>
        <div class="failover-recovery-pipeline" data-recovery-panel data-recovery-phase="<?= htmlspecialchars($recoveryPhase) ?>">
            <div class="failover-recovery-head">
                <div><strong>Безопасный возврат на MySQL</strong><span data-recovery-reason><?= htmlspecialchars($recoveryReason !== '' ? $recoveryReason : ($mode === 'sqlite' ? 'Ожидается восстановление подключения к MySQL.' : 'Выполняется контролируемое восстановление.')) ?></span></div>
                <b data-recovery-generation><?= !empty($diagnostics['recovery_generation_id']) ? htmlspecialchars((string)$diagnostics['recovery_generation_id']) : 'аварийная сессия' ?></b>
            </div>
            <div class="failover-recovery-steps">
                <?php
                $steps = [
                    ['phase' => 'waiting_mysql', 'title' => '1. Ожидание MySQL', 'value' => 'SQLite обслуживает сайт'],
                    ['phase' => 'replay', 'title' => '2. Replay SQLite → MySQL', 'value' => $recoveryReplayPending . ' осталось · ' . $recoveryReplayApplied . ' перенесено'],
                    ['phase' => 'rebuild', 'title' => '3. Новое зеркало', 'value' => $recoveryRebuildPending . ' осталось · ' . $recoveryRebuildDone . '/' . $recoveryRebuildTotal],
                    ['phase' => 'cutover', 'title' => '4. Финальная сверка', 'value' => 'Короткая блокировка только записи'],
                ];
                foreach ($steps as $idx => $step):
                    $stepIndex = $idx;
                    $stepClass = $recoveryPhaseIndex > $stepIndex ? 'done' : ($recoveryPhaseIndex === $stepIndex ? 'active' : 'waiting');
                ?>
                <div class="failover-recovery-step <?= $stepClass ?>" data-recovery-step="<?= htmlspecialchars($step['phase']) ?>">
                    <i><?= $stepClass === 'done' ? '✓' : ($idx + 1) ?></i>
                    <span><strong><?= htmlspecialchars($step['title']) ?></strong><small data-recovery-step-value="<?= htmlspecialchars($step['phase']) ?>"><?= htmlspecialchars($step['value']) ?></small></span>
                </div>
                <?php endforeach; ?>
            </div>
            <div class="failover-recovery-note">
                Старое поколение MySQL → SQLite не отправляется обратно в MySQL. Оно архивируется для аудита: 
                <b data-retired-events><?= $recoveryRetiredEvents ?></b> событий, из них <b data-retired-unresolved><?= $recoveryRetiredUnresolved ?></b> незавершённых.
            </div>
        </div>
        <?php endif; ?>

        <div class="failover-grid failover-status-grid">
            <div><span>Режим</span><strong><?= htmlspecialchars($mode) ?></strong></div>
            <div><span>PDO SQLite</span><strong><?= !empty($diagnostics['sqlite_supported']) ? 'Доступен' : 'Не доступен' ?></strong></div>
            <div><span>SQLite → MySQL replay</span><strong><?= (int)($diagnostics['pending_events'] ?? 0) ?></strong></div>
            <div><span>Конфликтов</span><strong><?= (int)($diagnostics['conflicts'] ?? 0) ?></strong></div>
            <div><span>Полное зеркало завершено</span><strong><?= $fmtTime($diagnostics['last_mirror_sync_at'] ?? 0) ?></strong></div>
            <div><span>Последний replay</span><strong><?= $fmtTime($diagnostics['last_replay_at'] ?? 0) ?></strong></div>
            <div><span>Следующая проверка MySQL</span><strong><?= $fmtTime($diagnostics['next_ping_at'] ?? 0) ?></strong></div>
            <div><span>Размер SQLite</span><strong><?= $fmtBytes((int)($diagnostics['sqlite_size_bytes'] ?? 0)) ?></strong></div>
            <div><span>Размер WAL</span><strong><?= $fmtBytes((int)($diagnostics['wal_size_bytes'] ?? 0)) ?></strong></div>
            <div><span>Целостность SQLite</span><strong><?= ($diagnostics['sqlite_integrity_ok'] ?? null) === null ? 'Не проверялась' : (!empty($diagnostics['sqlite_integrity_ok']) ? 'OK' : 'Ошибка') ?></strong></div>
        </div>
        <details class="failover-advanced-status">
            <summary>Расширенные показатели</summary>
            <div class="failover-grid failover-status-grid failover-status-grid-advanced">
                <div><span>Аварийная запись</span><strong><?= !empty($diagnostics['write_enabled']) ? 'Разрешена' : 'Отключена' ?></strong></div>
                <div><span>Автоматический replay</span><strong><?= !empty($diagnostics['replay_enabled']) ? 'Включён' : 'Отключён' ?></strong></div>
                <div><span>Авторазбор конфликтов</span><strong><?= !empty($diagnostics['auto_resolve_conflicts']) ? 'SQLite имеет приоритет' : 'Ручной режим' ?></strong></div>
                <div><span>Синхронизация зеркала</span><strong><?= !empty($diagnostics['sync_enabled']) ? 'Включена' : 'Отключена' ?></strong></div>
                <div><span>Профиль зеркала</span><strong><?= in_array((string)($diagnostics['sync_profile'] ?? ''), ['full_schema', 'async_full_schema_events'], true) ? 'Полная operational-схема' : 'Требует первичной синхронизации' ?></strong></div>
                <div><span>Таблиц в зеркале</span><strong><?= (int)($diagnostics['sync_tables_count'] ?? count((array)($diagnostics['sync_tables'] ?? []))) ?></strong></div>
                <div><span>Строк в зеркале</span><strong><?= (int)($diagnostics['mirror_total_rows'] ?? 0) ?></strong></div>
                <div><span>Готовность всей платформы</span><strong><?= !empty($diagnostics['mirror_public_ready']) ? 'Готово' : 'Требует синхронизации' ?></strong></div>
                <div><span>Write-through зеркала</span><strong><?= (($diagnostics['write_through_scope'] ?? '') === 'all_tables') ? 'Все таблицы' : 'Требует настройки' ?></strong></div>
                <div><span>Авторизация в SQLite</span><strong><?= !empty($diagnostics['emergency_auth_ready']) ? 'Готова' : 'Не готова' ?></strong></div>
            </div>
        </details>

        <div class="failover-paths">
            <?php if (!empty($diagnostics['sqlite_path'])): ?>
            <div><span class="failover-path-icon failover-icon-blue">▣</span><strong>SQLite</strong><code><?= htmlspecialchars((string)$diagnostics['sqlite_path']) ?></code></div>
            <?php endif; ?>
            <?php if (!empty($diagnostics['outbox_dir'])): ?>
            <div><span class="failover-path-icon failover-icon-orange">▤</span><strong>Outbox</strong><code><?= htmlspecialchars((string)$diagnostics['outbox_dir']) ?></code></div>
            <?php endif; ?>
        </div>

        <div class="failover-protection-box">
            <div class="failover-protection-title">Защита failover at-rest</div>
            <div class="failover-grid">
                <div><span>Vault доступен</span><strong><?= !empty($diagnostics['failover_vault_available']) ? 'Да' : 'Нет, нужен sodium или openssl' ?></strong></div>
                <div><span>Vault включён</span><strong><?= !empty($diagnostics['failover_vault_enabled']) ? 'Да' : 'Нет' ?></strong></div>
                <div><span>SQLite encrypted</span><strong><?= !empty($diagnostics['sqlite_encrypted_exists']) ? 'Да' : (!empty($diagnostics['sqlite_plaintext_exists']) ? 'Открыт на время запроса' : 'Файл ещё не создан') ?></strong></div>
                <div><span>Размер encrypted SQLite</span><strong><?= $fmtBytes((int)($diagnostics['sqlite_encrypted_size_bytes'] ?? 0)) ?></strong></div>
            </div>
            <?php $protection = is_array($diagnostics['failover_protection'] ?? null) ? $diagnostics['failover_protection'] : []; ?>
            <?php if ($protection): ?>
            <div class="failover-protection-files">
                <?php foreach (['state' => 'Состояние и история', 'outbox' => 'Журнал событий', 'sqlite' => 'Хранилище SQLite'] as $groupKey => $groupLabel): ?>
                    <?php $group = is_array($protection[$groupKey] ?? null) ? $protection[$groupKey] : []; ?>
                    <div><strong><?= htmlspecialchars($groupLabel) ?></strong>
                        <?php if ($groupKey === 'sqlite'): ?>
                            <span><?= !empty($group['encrypted_exists']) ? 'Зашифровано' : (!empty($group['plaintext_exists']) ? 'Временно открыт в исходном виде' : 'Файл отсутствует') ?></span>
                        <?php else: ?>
                            <?php foreach ($group as $name => $info): if (!is_array($info)) { continue; } ?><span><?= htmlspecialchars((string)$name) ?>: <?= !empty($info['encrypted_exists']) ? 'Зашифровано' : (!empty($info['plaintext_exists']) ? 'Открытый файл' : 'Файл отсутствует') ?></span><?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
        </div>

        <?php if (!empty($diagnostics['sqlite_integrity_error'])): ?><div class="alert alert-warning failover-inline-alert"><strong>SQLite integrity:</strong> <?= htmlspecialchars((string)$diagnostics['sqlite_integrity_error']) ?></div><?php endif; ?>
        <?php if (!empty($diagnostics['mirror_last_error']) && $mode === 'mysql'): ?><div class="alert alert-warning failover-inline-alert"><strong>Замечание SQLite-зеркала:</strong> <?= htmlspecialchars((string)$diagnostics['mirror_last_error']) ?><br><small>MySQL работает штатно; обновите или пересоздайте зеркало кнопкой ниже.</small></div><?php endif; ?>
        <?php if (!empty($diagnostics['last_error'])): ?><div class="alert alert-danger failover-inline-alert"><strong>Последняя аварийная ошибка:</strong> <?= htmlspecialchars((string)$diagnostics['last_error']) ?></div><?php endif; ?>
    </div>
</section>

<section class="card failover-card failover-sync-card">
    <form method="post" action="?page=failover&action=save_pulse_settings" class="failover-pulse-settings" id="failoverPulseForm" data-pulse-effective-batch="<?= $workerEffectiveBatch ?>" data-pulse-effective-budget="<?= $workerEffectiveBudget ?>" data-pulse-effective-tier="<?= htmlspecialchars($workerAdaptiveTier) ?>">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">
        <div class="failover-section-head">
            <div class="failover-section-title">
                <span class="failover-title-icon failover-icon-blue">↻</span>
                <div><h3>Автоматическая синхронизация аварийного хранилища</h3><p>Короткие проходы MySQL → SQLite без cron и без задержки обычных операций сайта.</p></div>
            </div>
            <div class="failover-head-controls">
                <input type="hidden" name="failover_pulse_auto_tune" value="0">
                <label class="failover-mode-switch" title="Автоматический режим сам выбирает размер пачки и бюджет по очереди">
                    <input type="checkbox" name="failover_pulse_auto_tune" value="1" <?= $pulseAutoTune ? 'checked' : '' ?> data-pulse-auto-toggle>
                    <span class="failover-switch-track"><span class="failover-switch-knob"></span></span>
                    <span><strong data-pulse-mode-label><?= $pulseAutoTune ? 'Автоматический режим' : 'Ручной режим' ?></strong><small data-pulse-mode-hint><?= $pulseAutoTune ? 'Пачка и бюджет выбираются по очереди' : 'Используются значения ниже' ?></small></span>
                </label>
                <button class="btn btn-secondary failover-reset-btn" type="button" data-reset-pulse>↻ Сбросить к рекомендуемым</button>
            </div>
        </div>
        <div class="card-body">
            <div class="failover-setting-grid">
                <label class="failover-setting-field failover-setting-blue">
                    <span class="failover-setting-heading"><span class="failover-setting-icon">◷</span><span><b>Интервал автоматического запуска</b><small>секунд</small></span></span>
                    <div class="failover-number-control"><button type="button" data-step="-5">−</button><input type="number" name="failover_pulse_interval" min="15" max="600" step="5" value="<?= (int)($pulseSettings['interval'] ?? 60) ?>"><button type="button" data-step="5">+</button></div>
                    <input class="failover-range" type="range" min="15" max="600" step="5" value="<?= (int)($pulseSettings['interval'] ?? 60) ?>">
                    <div class="failover-range-labels"><span>15</span><span>60</span><span>300</span><span>600</span></div>
                    <p>Как часто CMS запускает следующий короткий проход. Меньшее значение быстрее обновляет SQLite, но чаще создаёт служебные запросы.</p>
                    <strong class="failover-recommend">Рекомендуется: 60 сек.</strong>
                </label>

                <label class="failover-setting-field failover-setting-green" data-manual-setting>
                    <span class="failover-setting-heading"><span class="failover-setting-icon">▤</span><span><b>Событий за один проход</b><small>штук</small></span></span>
                    <div class="failover-number-control"><button type="button" data-step="-1">−</button><input type="number" name="failover_mirror_batch_size" min="1" max="100" step="1" value="<?= (int)($pulseSettings['batch_size'] ?? 20) ?>"><button type="button" data-step="1">+</button></div>
                    <input class="failover-range" type="range" min="1" max="100" step="1" value="<?= (int)($pulseSettings['batch_size'] ?? 20) ?>">
                    <div class="failover-range-labels"><span>1</span><span>20</span><span>60</span><span>100</span></div>
                    <p>Сколько изменений из MySQL переносится в SQLite за проход. Большая пачка быстрее очищает очередь, но сильнее нагружает PHP и диск.</p>
                    <strong class="failover-recommend">Ручной профиль: 20 событий</strong>
                </label>

                <label class="failover-setting-field failover-setting-violet" data-manual-setting>
                    <span class="failover-setting-heading"><span class="failover-setting-icon">◴</span><span><b>Лимит времени worker</b><small>миллисекунд</small></span></span>
                    <div class="failover-number-control"><button type="button" data-step="-50">−</button><input type="number" name="failover_pulse_budget_ms" min="50" max="3000" step="50" value="<?= (int)($pulseSettings['budget_ms'] ?? 750) ?>"><button type="button" data-step="50">+</button></div>
                    <input class="failover-range" type="range" min="50" max="3000" step="50" value="<?= (int)($pulseSettings['budget_ms'] ?? 750) ?>">
                    <div class="failover-range-labels"><span>50</span><span>750</span><span>1800</span><span>3000</span></div>
                    <p>Максимальное время одного прохода. После исчерпания бюджета worker прекращает брать новые события и освобождает PHP-процесс.</p>
                    <strong class="failover-recommend">Ручной профиль: 750 мс.</strong>
                </label>
            </div>

            <div class="failover-profile-strip">
                <span class="failover-profile-icon">♧</span>
                <div><strong data-profile-mode><?= $pulseAutoTune ? 'Автоматический профиль' : 'Ручной профиль' ?></strong><span class="failover-profile-values"><b data-profile-interval><?= (int)($pulseSettings['interval'] ?? 60) ?> секунд</b><b data-profile-batch><?= $pulseAutoTune ? $workerEffectiveBatch : (int)($pulseSettings['batch_size'] ?? 20) ?> события</b><b data-profile-budget><?= $pulseAutoTune ? $workerEffectiveBudget : (int)($pulseSettings['budget_ms'] ?? 750) ?> мс.</b><b data-profile-tier<?= $pulseAutoTune ? '' : ' hidden' ?>><?= htmlspecialchars($workerAdaptiveTier) ?></b></span></div>
                <p data-profile-description><?= $pulseAutoTune ? 'Система сама выбирает пачку и бюджет по размеру очереди и снижает нагрузку после перегруженного прохода.' : 'Используются заданные вручную размер пачки и бюджет worker.' ?></p>
                <span class="failover-profile-status" data-pulse-state><?= $workerFresh ? '✓' : '⚠' ?> <?= htmlspecialchars($workerStateLabel) ?></span>
            </div>

            <div class="failover-sync-mini-grid">
                <div><span class="failover-mini-icon failover-icon-blue">∿</span><span>MySQL → SQLite</span><strong data-mirror-queue><?= $mirrorQueuePending ?></strong><small><?= $mirrorQueueUnresolved > $mirrorQueuePending ? 'всего нерешённых ' . $mirrorQueueUnresolved : 'событий в ожидании' ?></small></div>
                <div><span class="failover-mini-icon failover-icon-orange">⌛</span><span>Последний pulse</span><strong data-pulse-last-at><?= $fmtTime($workerLastAt) ?></strong><small data-pulse-last-result>применено <?= $workerLastApplied ?> · ошибок <?= $workerLastErrors ?></small></div>
                <div><span class="failover-mini-icon failover-icon-violet">◷</span><span>Среднее время pulse</span><strong data-pulse-duration><?= $workerAverageDuration ?> мс.</strong><small>последний <?= $workerLastDuration ?> мс. · рабочий бюджет <span data-effective-budget-label><?= $workerEffectiveBudget ?></span> мс.</small></div>
                <div><span class="failover-mini-icon failover-icon-<?= htmlspecialchars($workerStateClass) ?>">✓</span><span>Работоспособность</span><strong data-pulse-health><?= htmlspecialchars($workerStateLabel) ?></strong><small><?= $workerBudgetExhausted ? 'Прошлый проход исчерпал бюджет' : 'SQLite ' . (!empty($diagnostics['sqlite_supported']) ? 'OK' : 'ошибка') ?></small></div>
            </div>

            <div class="failover-form-actions">
                <button class="btn btn-primary" type="submit">▣ Сохранить параметры синхронизации</button>
            </div>
        </div>
    </form>
</section>

<div class="card failover-actions-card" style="margin-bottom:20px;">
    <div class="card-header"><h3>Контролируемые действия</h3></div>
    <div class="card-body">
        <p class="failover-actions-intro">Операции выполняются отдельно и не запускаются автоматически внутри обычных запросов CMS.</p>
        <div class="failover-action-grid">
            <form class="failover-action-card" method="post" action="?page=failover&action=mirror"><strong>Обновить зеркало</strong><span>Перенести актуальные данные из MySQL в SQLite.</span>
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">
                <button class="btn btn-secondary" type="submit">Обновить SQLite-зеркало из MySQL</button>
            </form>
            <form class="failover-action-card failover-action-warning" method="post" action="?page=failover&action=repair_mirror" onsubmit="return confirm('Повреждённое SQLite-зеркало будет временно переименовано, новое зеркало будет пересоздано из MySQL, а старый повреждённый файл после успешного восстановления будет удалён. Основная MySQL-база не будет изменена. Продолжить?');">
                <strong>Пересоздать зеркало</strong><span>Создать новое SQLite-зеркало из MySQL после повреждения.</span>
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">
                <button class="btn btn-secondary" type="submit">Пересоздать повреждённое зеркало</button>
            </form>
            <form class="failover-action-card failover-action-primary" method="post" action="?page=failover&action=replay"><strong>Обратный replay</strong><span>Перенести накопленные изменения SQLite обратно в MySQL.</span>
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">
                <button class="btn btn-primary" type="submit">Запустить replay SQLite → MySQL</button>
            </form>
            <form class="failover-action-card" method="post" action="?page=failover&action=protect"><strong>Защитить хранилище</strong><span>Зашифровать файлы аварийного контура на диске.</span>
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">
                <button class="btn btn-secondary" type="submit">Зашифровать failover сейчас</button>
            </form>
        </div>
    </div>
</div>

<div class="card" style="margin-bottom:20px;">
    <div class="card-header"><h3>Очистка failover-карантина</h3></div>
    <div class="card-body">
        <p style="margin-bottom:14px;">Эта задача удаляет только безопасный карантин повреждённых SQLite-файлов: <code>data/failover/*.corrupt*</code> и журнал <code>corrupt-*.log</code>. Активные файлы <code>emergency.sqlite</code>, <code>emergency.sqlite.enc</code>, state, history и outbox не трогаются.</p>
        <div class="failover-grid" style="margin-bottom:14px;">
            <div><span>Найдено файлов карантина</span><strong><?= (int)($corruptQuarantine['count'] ?? 0) ?></strong></div>
            <div><span>Занято места</span><strong><?= htmlspecialchars((string)($corruptQuarantine['size_human'] ?? '0 Б')) ?></strong></div>
            <div><span>В cloud backup</span><strong>Не включается</strong></div>
        </div>
        <?php $corruptFiles = array_slice((array)($corruptQuarantine['files'] ?? []), 0, 8); ?>
        <?php if ($corruptFiles): ?>
            <details class="failover-quarantine-details">
                <summary>Показать найденные файлы</summary>
                <div style="overflow:auto;margin-top:10px;">
                    <table class="table">
                        <thead><tr><th>Файл</th><th>Размер</th><th>Изменён</th></tr></thead>
                        <tbody>
                        <?php foreach ($corruptFiles as $file): ?>
                            <tr>
                                <td><code><?= htmlspecialchars((string)($file['path'] ?? '')) ?></code></td>
                                <td><?= htmlspecialchars((string)($file['size_human'] ?? '')) ?></td>
                                <td><?= htmlspecialchars((string)($file['mtime'] ?? '')) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                    <?php if ((int)($corruptQuarantine['count'] ?? 0) > count($corruptFiles)): ?>
                        <small>Показаны первые <?= count($corruptFiles) ?> файлов из <?= (int)($corruptQuarantine['count'] ?? 0) ?>.</small>
                    <?php endif; ?>
                </div>
            </details>
        <?php endif; ?>
        <form method="post" action="?page=failover&action=cleanup_corrupt" onsubmit="return confirm('Удалить только failover-карантин *.corrupt*? Активное зеркало и outbox не будут затронуты.');" style="margin-top:14px;">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">
            <button class="btn btn-secondary" type="submit" <?= ((int)($corruptQuarantine['count'] ?? 0) > 0) ? '' : 'disabled' ?>>Очистить failover *.corrupt</button>
        </form>
    </div>
</div>

<?php if ($conflicts): ?>
<div class="card" style="margin-bottom:20px;">
    <div class="card-header"><h3>Разбор конфликтов обратной репликации</h3></div>
    <div class="card-body">
        <div class="alert alert-warning">
            Повторные безопасные DDL-операции, у которых столбец, индекс или таблица уже существуют в MySQL, закрываются автоматически как выполненные. Здесь остаются только действительно нестандартные или повреждённые события; ручные кнопки используются как резервный инструмент.
        </div>
        <div style="overflow:auto;">
            <table class="table failover-conflicts-table">
                <thead><tr><th>Событие</th><th>Операция</th><th>Причина</th><th>Данные</th><th>Решение</th></tr></thead>
                <tbody>
                <?php foreach ($conflicts as $row): $event = is_array($row['event'] ?? null) ? $row['event'] : []; ?>
                    <tr>
                        <td><code><?= htmlspecialchars((string)($row['event_id'] ?? '')) ?></code><br><small><?= htmlspecialchars((string)($event['created_at'] ?? $row['updated_at'] ?? '')) ?></small></td>
                        <td><strong><?= htmlspecialchars((string)($event['table'] ?? '—')) ?></strong><br><code><?= htmlspecialchars((string)($event['operation'] ?? '—')) ?></code></td>
                        <td><?= htmlspecialchars((string)($row['message'] ?? '')) ?></td>
                        <td>
                            <details><summary>Показать payload</summary><pre><?= htmlspecialchars((string)json_encode([
                                'data' => $event['data'] ?? [],
                                'conditions' => $event['conditions'] ?? [],
                                'meta' => $event['meta'] ?? [],
                            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT)) ?></pre></details>
                        </td>
                        <td>
                            <div class="failover-conflict-actions">
                                <form method="post" action="?page=failover&action=resolve_conflict">
                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">
                                    <input type="hidden" name="event_id" value="<?= htmlspecialchars((string)($row['event_id'] ?? '')) ?>">
                                    <input type="hidden" name="strategy" value="retry">
                                    <button class="btn btn-secondary" type="submit">Повторить безопасно</button>
                                </form>
                                <form method="post" action="?page=failover&action=resolve_conflict" onsubmit="return confirm('Оставить значение основной MySQL и отбросить это SQLite-событие?');">
                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">
                                    <input type="hidden" name="event_id" value="<?= htmlspecialchars((string)($row['event_id'] ?? '')) ?>">
                                    <input type="hidden" name="strategy" value="keep_mysql">
                                    <button class="btn btn-secondary" type="submit">Оставить MySQL</button>
                                </form>
                                <form method="post" action="?page=failover&action=resolve_conflict" onsubmit="return confirm('Принудительно применить SQLite-событие поверх MySQL? Это может перезаписать актуальные данные основной базы.');">
                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">
                                    <input type="hidden" name="event_id" value="<?= htmlspecialchars((string)($row['event_id'] ?? '')) ?>">
                                    <input type="hidden" name="strategy" value="keep_sqlite">
                                    <button class="btn btn-primary" type="submit">Применить SQLite</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<?php endif; ?>

<section class="card failover-card failover-history-card">
    <div class="failover-section-head">
        <div class="failover-section-title">
            <span class="failover-title-icon failover-icon-blue">↔</span>
            <div><h3>История переключений и переливов</h3><p>Когда, откуда и куда перемещались данные, чем закончилась операция и что её запустило.</p></div>
        </div>
        <?php if ($history): ?>
        <label class="failover-history-toggle"><input type="checkbox" data-history-hide-empty checked> Скрывать пустые проверки</label>
        <?php endif; ?>
    </div>
    <div class="card-body">
        <?php if (!$history): ?>
            <div class="failover-history-empty">История пока отсутствует. После первого автоматического прохода здесь появится направление переноса и результат.</div>
        <?php else: ?>
        <div class="failover-history-summary">
            <span>Показаны последние события. Пустые проверки можно скрыть, но проходы без прогресса при непустой очереди всегда остаются видимыми.</span>
            <strong><span data-history-visible><?= count($history) ?></span> записей</strong>
        </div>
        <div class="failover-history-wrap">
            <table class="table failover-history-table">
                <thead><tr><th>Время</th><th>Событие</th><th>Перелив</th><th>Результат</th><th>Источник / детали</th></tr></thead>
                <tbody>
                <?php foreach ($history as $historyIndex => $row): ?>
                    <?php
                    $event = (string)($row['event'] ?? '');
                    $context = $historyContext($row['context'] ?? []);
                    [$from, $to, $directionType] = $historyDirection($event, $context);
                    [$resultTitle, $resultClass, $resultText, $isEmptyPass] = $historyResult($event, $context);
                    $trigger = (string)($context['trigger'] ?? '');
                    $rawContext = json_encode($context, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
                    $detailId = 'failoverHistoryDetail' . (int)$historyIndex;
                    $processed = (int)($context['processed'] ?? 0);
                    $applied = (int)($context['applied'] ?? 0);
                    $errors = (int)($context['errors'] ?? 0);
                    $pendingBefore = isset($context['pending_before']) ? (int)$context['pending_before'] : null;
                    $pendingAfter = isset($context['pending_after']) ? (int)$context['pending_after'] : null;
                    $durationMs = isset($context['duration_ms']) ? (int)$context['duration_ms'] : null;
                    $lastTable = (string)($context['last_table'] ?? '');
                    $historyAt = $row['at'] ?? '';
                    $historyTimestamp = is_numeric($historyAt) ? (int)$historyAt : (strtotime((string)$historyAt) ?: 0);
                    $historyDateLabel = $historyTimestamp > 0 ? date('d.m.Y', $historyTimestamp) : $fmtTime($historyAt);
                    $historyTimeLabel = $historyTimestamp > 0 ? date('H:i:s', $historyTimestamp) : '';
                    ?>
                    <tr class="failover-history-main-row" data-history-row data-empty-pass="<?= $isEmptyPass ? '1' : '0' ?>">
                        <td class="failover-history-time"><strong><?= htmlspecialchars($historyDateLabel) ?></strong><?php if ($historyTimeLabel !== ''): ?><small><?= htmlspecialchars($historyTimeLabel) ?></small><?php endif; ?></td>
                        <td><strong class="failover-history-event"><?= htmlspecialchars($historyEventTitle($event)) ?></strong><code><?= htmlspecialchars($event) ?></code></td>
                        <td><span class="failover-flow failover-flow-<?= htmlspecialchars($directionType) ?>"><b><?= htmlspecialchars($from) ?></b><i>→</i><b><?= htmlspecialchars($to) ?></b></span></td>
                        <td><span class="failover-result-badge failover-result-<?= htmlspecialchars($resultClass) ?>"><?= htmlspecialchars($resultTitle) ?></span><small class="failover-result-text"><?= htmlspecialchars($resultText) ?></small></td>
                        <td class="failover-history-source-cell">
                            <strong class="failover-history-source"><?= htmlspecialchars($historyTriggerTitle($trigger)) ?></strong>
                            <button class="failover-history-more failover-history-more-link" type="button" data-history-detail-toggle="<?= htmlspecialchars($detailId) ?>" aria-expanded="false"><span class="failover-history-more-label">Подробнее</span><span class="failover-history-more-arrow">⌄</span></button>
                        </td>
                    </tr>
                    <tr class="failover-history-detail-row" id="<?= htmlspecialchars($detailId) ?>" data-history-detail-for="<?= htmlspecialchars($detailId) ?>" hidden>
                        <td colspan="5">
                            <div class="failover-history-detail-panel">
                                <div class="failover-history-metrics">
                                    <h4>Сводка выполнения</h4>
                                    <div class="failover-history-metric-list">
                                        <div><span>Обработано</span><strong><?= $processed ?></strong></div>
                                        <div><span>Применено</span><strong><?= $applied ?></strong></div>
                                        <div><span>Ошибок</span><strong><?= $errors ?></strong></div>
                                        <div><span>В очереди до запуска</span><strong><?= $pendingBefore === null ? '—' : $pendingBefore ?></strong></div>
                                        <div><span>Осталось после прохода</span><strong><?= $pendingAfter === null ? '—' : $pendingAfter ?></strong></div>
                                        <div><span>Длительность</span><strong><?= $durationMs === null ? '—' : $durationMs . ' мс' ?></strong></div>
                                        <div><span>Последняя таблица</span><strong><?= $lastTable !== '' ? htmlspecialchars($lastTable) : '—' ?></strong></div>
                                    </div>
                                </div>
                                <div class="failover-history-json">
                                    <div class="failover-history-json-head"><h4>Технические детали JSON</h4><button type="button" data-copy-history-json>Копировать JSON</button></div>
                                    <pre><?= htmlspecialchars((string)$rawContext) ?></pre>
                                </div>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </div>
</section>
<style>
.failover-page-head{display:flex;align-items:flex-end;justify-content:space-between;gap:18px;margin:0 0 18px;padding:8px 2px 0}.failover-page-head h2{margin:0 0 7px;font-size:1.65rem;line-height:1.15;color:#12355f}.failover-page-head p{margin:0;color:#64748b}.failover-page-head .failover-head-badge{margin-bottom:2px}.failover-head-badge{display:inline-flex;align-items:center;padding:8px 13px;border-radius:999px;font-weight:800;white-space:nowrap}.failover-head-badge-success{background:#dcfce7;color:#15803d}.failover-head-badge-info{background:#dbeafe;color:#1d4ed8}.failover-head-badge-warning{background:#fef3c7;color:#a16207}.failover-head-badge-danger{background:#fee2e2;color:#b91c1c}
.failover-card{margin-bottom:20px;border:1px solid #dfe7f1;border-radius:16px;overflow:hidden;box-shadow:0 8px 25px rgba(15,23,42,.055)}.failover-card .card-body{padding:18px}.failover-section-head{display:flex;align-items:center;justify-content:space-between;gap:16px;padding:16px 18px;border-bottom:1px solid #e7edf5;background:#fff}.failover-section-title{display:flex;align-items:flex-start;gap:12px}.failover-section-title h3{margin:1px 0 4px;color:#0f172a;font-size:1.08rem}.failover-section-title p{margin:0;color:#64748b;line-height:1.45}.failover-title-icon,.failover-path-icon,.failover-mini-icon{display:inline-flex;align-items:center;justify-content:center;flex:0 0 auto;border-radius:11px;font-weight:900}.failover-title-icon{width:40px;height:40px;font-size:1.35rem}.failover-icon-blue{background:#e8f1ff;color:#1463df}.failover-icon-green{background:#dcfce7;color:#16a34a}.failover-icon-orange{background:#fff1df;color:#ea7600}.failover-icon-violet{background:#f0e7ff;color:#7137d6}
.failover-state-banner{display:flex;align-items:center;gap:14px;padding:16px 18px;border-radius:13px;margin-bottom:16px}.failover-state-banner strong,.failover-state-banner span{display:block}.failover-state-banner strong{font-size:1.02rem;margin-bottom:3px}.failover-state-banner span{line-height:1.45}.failover-state-mark{width:42px;height:42px;display:flex!important;align-items:center;justify-content:center;border:2px solid currentColor;border-radius:50%;font-weight:900;font-size:1.15rem}.failover-state-success{background:#edfdf3;color:#14803c}.failover-state-info{background:#eff6ff;color:#1d4ed8}.failover-state-warning{background:#fff8e6;color:#a16207}.failover-state-danger{background:#fff1f2;color:#be123c}
.failover-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(190px,1fr));gap:11px}.failover-grid>div{padding:13px 14px;border:1px solid #e1e8f0;border-radius:12px;background:linear-gradient(180deg,#fff,#f8fafc)}.failover-grid span{display:block;color:#64748b;font-size:.82rem;margin-bottom:5px}.failover-grid strong{display:block;color:#0f172a;word-break:break-word}.failover-status-grid{grid-template-columns:repeat(5,minmax(0,1fr))}
.failover-paths{display:grid;gap:9px;margin-top:14px}.failover-paths>div{display:grid;grid-template-columns:38px 90px minmax(0,1fr);align-items:center;gap:10px;padding:10px 12px;border:1px solid #e4eaf2;border-radius:12px;background:#fbfcfe}.failover-path-icon{width:34px;height:34px}.failover-paths code{display:block;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;padding:8px 10px;border-radius:8px;background:#f1f5f9;color:#334155}
.failover-protection-box{margin-top:14px;padding:15px;border:1px solid #d9d5ff;border-radius:13px;background:linear-gradient(135deg,#f6f4ff,#eef5ff)}.failover-protection-title{font-weight:850;color:#312e81;margin-bottom:11px}.failover-protection-files{display:grid;grid-template-columns:repeat(auto-fit,minmax(190px,1fr));gap:10px;margin-top:12px}.failover-protection-files>div{padding:10px;border-radius:10px;background:#fff;border:1px solid rgba(99,102,241,.13)}.failover-protection-files span{display:block;margin-top:4px;color:#475569;font-size:.84rem}.failover-inline-alert{margin-top:14px}
.failover-recovery-pipeline{margin:16px 0;padding:15px;border:1px solid #cbdaf5;border-radius:14px;background:linear-gradient(135deg,#f8fbff,#f7f4ff)}.failover-recovery-head{display:flex;align-items:flex-start;justify-content:space-between;gap:16px;margin-bottom:13px}.failover-recovery-head strong,.failover-recovery-head span{display:block}.failover-recovery-head strong{color:#123d73}.failover-recovery-head span{margin-top:3px;color:#52657f;font-size:.78rem}.failover-recovery-head>b{padding:5px 9px;border-radius:999px;background:#fff;color:#6d43bd;font-size:.68rem;word-break:break-all}.failover-recovery-steps{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:9px}.failover-recovery-step{display:flex;align-items:center;gap:9px;min-width:0;padding:10px;border:1px solid #dfe7f3;border-radius:11px;background:#fff}.failover-recovery-step i{display:flex;align-items:center;justify-content:center;width:27px;height:27px;flex:0 0 27px;border-radius:50%;background:#e8edf5;color:#607086;font-style:normal;font-weight:800}.failover-recovery-step span,.failover-recovery-step strong,.failover-recovery-step small{display:block;min-width:0}.failover-recovery-step strong{font-size:.75rem;color:#24364d}.failover-recovery-step small{margin-top:3px;color:#718096;font-size:.66rem;line-height:1.35}.failover-recovery-step.active{border-color:#7c5ce0;box-shadow:0 0 0 2px rgba(124,92,224,.1)}.failover-recovery-step.active i{background:#7146d9;color:#fff}.failover-recovery-step.done{border-color:#9ed8b2;background:#f4fff7}.failover-recovery-step.done i{background:#1fa45b;color:#fff}.failover-recovery-note{margin-top:11px;padding-top:10px;border-top:1px dashed #ccd7e7;color:#5c6b80;font-size:.72rem}.failover-recovery-note b{color:#1d4f8f}@media(max-width:900px){.failover-recovery-steps{grid-template-columns:1fr 1fr}}@media(max-width:560px){.failover-recovery-head{display:block}.failover-recovery-head>b{display:inline-block;margin-top:8px}.failover-recovery-steps{grid-template-columns:1fr}}
.failover-pulse-settings{display:block}.failover-reset-btn{white-space:nowrap}.failover-head-controls{display:flex;align-items:center;justify-content:flex-end;gap:12px;flex-wrap:wrap}.failover-mode-switch{display:flex;align-items:center;gap:10px;min-height:42px;padding:6px 11px;border:1px solid #d8e2ef;border-radius:12px;background:#fff;cursor:pointer;user-select:none}.failover-mode-switch>input{position:absolute;opacity:0;pointer-events:none}.failover-mode-switch strong,.failover-mode-switch small{display:block}.failover-mode-switch strong{color:#153f78;font-size:.82rem}.failover-mode-switch small{margin-top:2px;color:#64748b;font-size:.69rem}.failover-switch-track{position:relative;width:44px;height:24px;flex:0 0 44px;border-radius:999px;background:#cbd5e1;box-shadow:inset 0 0 0 1px rgba(15,23,42,.08);transition:.2s}.failover-switch-knob{position:absolute;top:3px;left:3px;width:18px;height:18px;border-radius:50%;background:#fff;box-shadow:0 2px 6px rgba(15,23,42,.25);transition:.2s}.failover-mode-switch input:checked+.failover-switch-track{background:linear-gradient(90deg,#2563eb,#7c3aed)}.failover-mode-switch input:checked+.failover-switch-track .failover-switch-knob{transform:translateX(20px)}.failover-pulse-settings.is-auto .failover-setting-field[data-manual-setting]{opacity:.58;background:#f8fafc}.failover-pulse-settings.is-auto .failover-setting-field[data-manual-setting] input,.failover-pulse-settings.is-auto .failover-setting-field[data-manual-setting] button{cursor:not-allowed}.failover-pulse-settings.is-auto .failover-setting-field[data-manual-setting] .failover-recommend:after{content:" · автоматикой не используется";font-weight:600;color:#64748b}.failover-setting-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:16px}.failover-setting-field{display:flex;flex-direction:column;min-width:0;padding:16px;border:1px solid #dfe7f1;border-radius:14px;background:linear-gradient(180deg,#fff,#fafcff)}.failover-setting-heading{display:flex;align-items:center;gap:11px;margin-bottom:14px}.failover-setting-heading b,.failover-setting-heading small{display:block}.failover-setting-heading b{color:#0f172a}.failover-setting-heading small{margin-top:2px;color:#64748b;font-weight:500}.failover-setting-icon{display:flex;align-items:center;justify-content:center;width:42px;height:42px;border-radius:12px;font-size:1.3rem;font-weight:900}.failover-setting-blue .failover-setting-icon{background:#e8f1ff;color:#1463df}.failover-setting-green .failover-setting-icon{background:#dcfce7;color:#16a34a}.failover-setting-violet .failover-setting-icon{background:#f0e7ff;color:#7137d6}
.failover-number-control{display:grid;grid-template-columns:42px minmax(0,1fr) 42px;border:1px solid #d5deea;border-radius:10px;overflow:hidden;background:#fff}.failover-number-control input{width:100%;border:0!important;text-align:center;font-weight:850;font-size:1rem;padding:10px 6px;background:#fff}.failover-number-control button{border:0;background:#f8fafc;color:#334155;font-size:1.1rem;font-weight:900;cursor:pointer}.failover-number-control button:hover{background:#eef4ff;color:#135fd3}.failover-range{width:100%;margin:17px 0 3px;accent-color:#2563eb}.failover-setting-green .failover-range{accent-color:#16a34a}.failover-setting-violet .failover-range{accent-color:#7c3aed}.failover-range-labels{display:flex;justify-content:space-between;color:#64748b;font-size:.76rem}.failover-setting-field p{flex:1;margin:14px 0 11px;color:#526174;font-size:.88rem;line-height:1.55}.failover-recommend{font-size:.86rem;color:#1463df}.failover-setting-green .failover-recommend{color:#159447}.failover-setting-violet .failover-recommend{color:#7137d6}
.failover-profile-strip{display:grid;grid-template-columns:38px auto minmax(240px,1fr) auto;align-items:center;gap:14px;margin-top:15px;padding:13px 15px;border:1px solid #bcd8ff;border-radius:13px;background:linear-gradient(90deg,#edf6ff,#f6f2ff)}.failover-profile-icon{display:flex;align-items:center;justify-content:center;width:38px;height:38px;border-radius:10px;background:#dbeafe;color:#1764d8;font-size:1.3rem}.failover-profile-strip strong{display:block;color:#184d9f}.failover-profile-strip p{margin:0;color:#475569;line-height:1.45}.failover-profile-values{display:flex;gap:6px;flex-wrap:wrap;margin-top:5px}.failover-profile-values b{padding:4px 8px;border-radius:999px;background:#fff;color:#334155;border:1px solid #dce6f3;font-size:.78rem}.failover-profile-status{color:#16803c;font-weight:800;white-space:nowrap}
.failover-sync-mini-grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:12px;margin-top:15px}.failover-sync-mini-grid>div{position:relative;display:grid;grid-template-columns:40px 1fr;grid-template-rows:auto auto auto;column-gap:10px;padding:13px;border:1px solid #e0e7ef;border-radius:13px;background:#fff}.failover-mini-icon{grid-row:1/4;width:38px;height:38px}.failover-sync-mini-grid span:not(.failover-mini-icon){color:#475569;font-size:.82rem}.failover-sync-mini-grid strong{color:#0f172a;margin-top:2px}.failover-sync-mini-grid small{color:#94a3b8;margin-top:3px}.failover-form-actions{display:flex;gap:12px;margin-top:15px}.failover-form-actions .btn-primary{min-width:320px;padding:11px 18px;background:linear-gradient(90deg,#3157d8,#7432b7);border-color:transparent}
.failover-conflicts-table{min-width:1050px}.failover-conflicts-table pre{max-width:480px;max-height:260px;overflow:auto;white-space:pre-wrap;word-break:break-word}.failover-conflict-actions{display:flex;gap:8px;flex-wrap:wrap}.failover-conflict-actions form{margin:0}.failover-quarantine-details summary{cursor:pointer;font-weight:800;color:#334155}
.failover-history-card{margin-top:20px}.failover-history-toggle{display:flex;align-items:center;gap:8px;color:#475569;font-weight:750;white-space:nowrap}.failover-history-toggle input{width:17px;height:17px;accent-color:#2563eb}.failover-history-summary{display:flex;align-items:center;justify-content:space-between;gap:12px;margin-bottom:12px;padding:10px 12px;border:1px solid #dbe6f3;border-radius:11px;background:#f8fbff;color:#526174}.failover-history-summary strong{color:#1d4ed8}.failover-history-wrap{overflow-x:auto;border:1px solid #e1e8f0;border-radius:13px}.failover-history-table{min-width:1120px;margin:0;border-collapse:separate;border-spacing:0}.failover-history-table th{background:#f6f9fd;color:#334155;font-size:.8rem;text-transform:uppercase;letter-spacing:.035em}.failover-history-table td{vertical-align:top;padding-top:14px;padding-bottom:14px}.failover-history-main-row>td{border-bottom:1px solid #e7edf5}.failover-history-time strong,.failover-history-time small,.failover-history-event,.failover-history-source,.failover-result-text{display:block}.failover-history-time{min-width:155px}.failover-history-time strong{color:#0f172a}.failover-history-time small{margin-top:4px;color:#94a3b8;font-size:.72rem;max-width:155px;word-break:break-all}.failover-history-event{color:#0f172a;margin-bottom:5px}.failover-history-table code{display:inline-block;max-width:260px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;padding:3px 6px;border-radius:6px;background:#f1f5f9;color:#64748b;font-size:.74rem}.failover-flow{display:inline-flex;align-items:center;gap:7px;padding:7px 9px;border-radius:10px;font-size:.82rem;white-space:nowrap}.failover-flow i{font-style:normal;font-weight:900}.failover-flow-forward{background:#eaf3ff;color:#145bc2}.failover-flow-reverse{background:#f2eaff;color:#6d28d9}.failover-flow-switch{background:#fff4df;color:#b45309}.failover-flow-system,.failover-flow-data{background:#eef2f7;color:#475569}.failover-result-badge{display:inline-flex;padding:5px 9px;border-radius:999px;font-size:.76rem;font-weight:850}.failover-result-success{background:#dcfce7;color:#15803d}.failover-result-danger{background:#fee2e2;color:#b91c1c}.failover-result-muted{background:#e9eef5;color:#64748b}.failover-result-text{margin-top:7px;color:#64748b;font-size:.78rem;line-height:1.4;max-width:250px}.failover-history-source{color:#334155;margin-bottom:8px}.failover-history-source-cell{min-width:245px}.failover-history-more{display:inline-flex;align-items:center;gap:7px;padding:6px 10px;border:1px solid #cfe0f7;border-radius:8px;background:#fff;color:#145bc2;font-weight:800;cursor:pointer}.failover-history-more:hover{background:#eff6ff}.failover-history-more span{font-size:1rem;transition:transform .18s}.failover-history-more[aria-expanded="true"] span{transform:rotate(180deg)}.failover-history-detail-row>td{padding:0!important;background:#fbfdff;border-bottom:1px solid #dce6f2}.failover-history-detail-panel{display:grid;grid-template-columns:minmax(330px,.78fr) minmax(520px,1.22fr);gap:14px;margin:12px;padding:14px;border:1px solid #dce6f2;border-radius:12px;background:#fff;box-shadow:0 7px 20px rgba(15,23,42,.04)}.failover-history-detail-panel h4{margin:0;color:#0f172a;font-size:.92rem}.failover-history-metrics,.failover-history-json{min-width:0}.failover-history-metric-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:8px;margin-top:12px}.failover-history-metric-grid>div{padding:10px 11px;border:1px solid #e2e8f0;border-radius:9px;background:#f8fafc}.failover-history-metric-grid span,.failover-history-metric-grid strong{display:block}.failover-history-metric-grid span{color:#64748b;font-size:.75rem;margin-bottom:4px}.failover-history-metric-grid strong{color:#0f172a}.failover-history-json-head{display:flex;align-items:center;justify-content:space-between;gap:12px;margin-bottom:10px}.failover-history-json-head button{padding:6px 9px;border:1px solid #cfe0f7;border-radius:8px;background:#fff;color:#145bc2;font-weight:750;cursor:pointer}.failover-history-json pre{margin:0;padding:12px;border:1px solid #dbe5f1;border-radius:10px;background:#f8fafc;color:#23334d;font-size:.73rem;line-height:1.45;white-space:pre-wrap;word-break:break-word;overflow-x:auto;overflow-y:visible;max-height:none}.failover-history-empty{padding:18px;border:1px dashed #cbd5e1;border-radius:12px;background:#f8fafc;color:#64748b;text-align:center}

.failover-advanced-status{margin-top:12px;border:1px solid #dfe7f1;border-radius:12px;background:#fbfcfe}.failover-advanced-status summary{cursor:pointer;padding:12px 14px;font-weight:800;color:#334155;list-style:none}.failover-advanced-status summary::-webkit-details-marker{display:none}.failover-advanced-status summary:after{content:"⌄";float:right;color:#64748b}.failover-advanced-status[open] summary:after{transform:rotate(180deg)}.failover-status-grid-advanced{padding:0 12px 12px}.failover-actions-intro{margin:0 0 14px;color:#64748b}.failover-action-grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:12px}.failover-action-card{display:flex;flex-direction:column;gap:8px;padding:14px;border:1px solid #dfe7f1;border-radius:12px;background:#fff}.failover-action-card strong{color:#0f172a}.failover-action-card span{flex:1;color:#64748b;font-size:.84rem;line-height:1.45}.failover-action-card .btn{width:100%}.failover-action-warning{background:#fffaf0;border-color:#f5d7a0}.failover-action-primary{background:#f5f7ff;border-color:#cdd7ff}.failover-protection-box{background:#fbfcfe;border-color:#dfe7f1}.failover-protection-title{color:#0f172a}.failover-protection-files>div{border-color:#e1e8f0}.failover-history-detail-panel{grid-template-columns:minmax(280px,.72fr) minmax(0,1.28fr);align-items:start}.failover-history-metric-list{display:grid;gap:0;margin-top:10px;border:1px solid #e2e8f0;border-radius:10px;overflow:hidden}.failover-history-metric-list>div{display:flex;align-items:center;justify-content:space-between;gap:14px;padding:9px 11px;background:#fff;border-bottom:1px solid #edf2f7}.failover-history-metric-list>div:last-child{border-bottom:0}.failover-history-metric-list span{color:#64748b;font-size:.78rem}.failover-history-metric-list strong{color:#0f172a}.failover-history-json pre{font-size:.72rem;line-height:1.35}.failover-history-time small{display:none!important}
@media(max-width:1280px){.failover-status-grid{grid-template-columns:repeat(4,minmax(0,1fr))}.failover-profile-strip{grid-template-columns:38px auto 1fr}.failover-profile-status{grid-column:2/4}.failover-sync-mini-grid{grid-template-columns:repeat(2,minmax(0,1fr))}}
@media(max-width:1100px){.failover-action-grid{grid-template-columns:repeat(2,minmax(0,1fr))}.failover-history-wrap{overflow-x:auto}.failover-history-table{min-width:980px}}

/* R12: single page title and roomier transfer history */
.failover-page-head-compact{margin:0 0 18px;padding:0 2px;display:flex;align-items:flex-end;justify-content:space-between;gap:18px}.failover-page-head-compact p{margin:0;color:#64748b;line-height:1.5}.failover-page-head-compact .failover-head-badge{margin-left:auto;transform:translateY(3px)}
.failover-history-card .card-body{padding-left:20px;padding-right:20px}.failover-history-wrap{overflow-x:auto;border-radius:14px}.failover-history-table{min-width:1320px;table-layout:fixed}.failover-history-table th,.failover-history-table td{padding-left:18px!important;padding-right:18px!important}.failover-history-table th:first-child,.failover-history-table td:first-child{padding-left:24px!important}.failover-history-table th:last-child,.failover-history-table td:last-child{padding-right:24px!important}.failover-history-table th:nth-child(1){width:190px}.failover-history-table th:nth-child(2){width:285px}.failover-history-table th:nth-child(3){width:175px}.failover-history-table th:nth-child(4){width:285px}.failover-history-table th:nth-child(5){width:auto}.failover-history-time{min-width:0}.failover-history-time strong{white-space:nowrap;line-height:1.35}.failover-history-event{line-height:1.35}.failover-history-source-cell{min-width:0;position:relative;padding-right:42px!important}.failover-history-source{margin-bottom:0;max-width:320px;line-height:1.4}.failover-history-more-link{display:flex;align-items:center;justify-content:flex-end;gap:5px;margin:8px 0 0 auto;padding:0;border:0;background:transparent;color:#145bc2;font-weight:800;box-shadow:none}.failover-history-more-link:hover{background:transparent;color:#0f4fae;text-decoration:underline}.failover-history-more-arrow{font-size:1rem;transition:transform .18s}.failover-history-more-link[aria-expanded="true"] .failover-history-more-arrow{transform:rotate(180deg)}
.failover-history-detail-panel{grid-template-columns:minmax(250px,.55fr) minmax(0,1.45fr);gap:18px;margin:14px 18px 18px;padding:16px 18px}.failover-history-metrics{max-width:360px}.failover-history-json{width:100%}.failover-history-json-head{margin-bottom:8px}.failover-history-json pre{width:100%;min-height:0;padding:16px 18px;box-sizing:border-box}.failover-history-detail-row>td{padding-left:0!important;padding-right:0!important}.failover-history-main-row>td{padding-top:16px!important;padding-bottom:16px!important}.failover-result-text{max-width:none}.failover-history-summary{margin-bottom:14px}

/* R13: fit history to the workspace and restore the compact detail link */
.failover-history-wrap{overflow-x:hidden}
.failover-history-table{width:100%;min-width:0;table-layout:fixed}
.failover-history-table th,.failover-history-table td{padding-left:14px!important;padding-right:14px!important}
.failover-history-table th:first-child,.failover-history-table td:first-child{padding-left:18px!important}
.failover-history-table th:last-child,.failover-history-table td:last-child{padding-right:18px!important}
.failover-history-table th:nth-child(1){width:15%}
.failover-history-table th:nth-child(2){width:23%}
.failover-history-table th:nth-child(3){width:14%}
.failover-history-table th:nth-child(4){width:22%}
.failover-history-table th:nth-child(5){width:26%}
.failover-history-time strong{white-space:nowrap}
.failover-history-time small{display:block!important;margin-top:3px;color:#94a3b8;font-size:.7rem;line-height:1.2;white-space:nowrap}
.failover-history-event,.failover-history-source,.failover-result-text{overflow-wrap:anywhere}
.failover-history-source{max-width:none;margin-bottom:4px}
.failover-history-source-cell{padding-right:14px!important}
.failover-history-more-link{gap:3px;margin:4px 0 0 auto;font-size:.7rem!important;line-height:1;padding:1px 0;color:#2563eb;text-decoration:none}
.failover-history-more-link:hover{text-decoration:none;color:#174fb0}
.failover-history-more-label{font-size:.7rem!important;line-height:1!important;transform:none!important;letter-spacing:0}
.failover-history-more-arrow{font-size:.68rem!important;line-height:1!important}
.failover-history-more-link[aria-expanded="true"] .failover-history-more-label{transform:none!important}
.failover-history-more-link[aria-expanded="true"] .failover-history-more-arrow{transform:rotate(180deg)!important}
@media(max-width:1100px){.failover-history-wrap{overflow-x:auto}.failover-history-table{min-width:980px}}
@media(max-width:900px){.failover-page-head,.failover-section-head{align-items:stretch;flex-direction:column}.failover-head-controls{align-items:stretch;flex-direction:column}.failover-mode-switch{justify-content:center}.failover-history-detail-panel{grid-template-columns:1fr}.failover-setting-grid{grid-template-columns:1fr}.failover-status-grid{grid-template-columns:repeat(2,minmax(0,1fr))}.failover-paths>div{grid-template-columns:38px 1fr}.failover-paths code{grid-column:1/3}.failover-profile-strip{grid-template-columns:38px 1fr}.failover-profile-strip p,.failover-profile-status{grid-column:1/3}.failover-form-actions .btn-primary{width:100%;min-width:0}}
@media(max-width:560px){.failover-action-grid{grid-template-columns:1fr}.failover-card .card-body,.failover-section-head{padding:13px}.failover-status-grid,.failover-sync-mini-grid{grid-template-columns:1fr}.failover-reset-btn{width:100%}}
</style>
<script>
(function(){
    var form=document.getElementById('failoverPulseForm');
    if(!form){return;}
    var groups=[
        {name:'failover_pulse_interval',profile:'[data-profile-interval]',suffix:' секунд',recommended:60},
        {name:'failover_mirror_batch_size',profile:'[data-profile-batch]',suffix:' события',recommended:20},
        {name:'failover_pulse_budget_ms',profile:'[data-profile-budget]',suffix:' мс.',recommended:750}
    ];
    function clamp(input,value){var min=Number(input.min),max=Number(input.max);return Math.max(min,Math.min(max,value));}
    function bind(group){
        var number=form.querySelector('input[name="'+group.name+'"]');
        var card=number.closest('.failover-setting-field');
        var range=card.querySelector('.failover-range');
        var profile=form.querySelector(group.profile);
        function sync(value){value=clamp(number,Number(value)||Number(number.min));number.value=value;range.value=value;if(profile){profile.textContent=value+group.suffix;}}
        number.addEventListener('input',function(){sync(number.value);});
        range.addEventListener('input',function(){sync(range.value);});
        card.querySelectorAll('[data-step]').forEach(function(btn){btn.addEventListener('click',function(){sync(Number(number.value)+Number(btn.getAttribute('data-step')));});});
        group.sync=sync;
    }
    groups.forEach(bind);
    var autoToggle=form.querySelector('[data-pulse-auto-toggle]');
    var modeLabel=form.querySelector('[data-pulse-mode-label]');
    var modeHint=form.querySelector('[data-pulse-mode-hint]');
    var profileMode=form.querySelector('[data-profile-mode]');
    var profileDescription=form.querySelector('[data-profile-description]');
    var manualCards=form.querySelectorAll('[data-manual-setting]');
    function applyMode(){
        var automatic=!!(autoToggle&&autoToggle.checked);
        form.classList.toggle('is-auto',automatic);
        if(modeLabel){modeLabel.textContent=automatic?'Автоматический режим':'Ручной режим';}
        if(modeHint){modeHint.textContent=automatic?'Пачка и бюджет выбираются по очереди':'Используются значения ниже';}
        if(profileMode){profileMode.textContent=automatic?'Автоматический профиль':'Ручной профиль';}
        if(profileDescription){profileDescription.textContent=automatic?'Система сама выбирает пачку и бюджет по размеру очереди и снижает нагрузку после перегруженного прохода.':'Используются заданные вручную размер пачки и бюджет worker.';}
        var profileBatch=form.querySelector('[data-profile-batch]');
        var profileBudget=form.querySelector('[data-profile-budget]');
        var profileTier=form.querySelector('[data-profile-tier]');
        if(automatic){
            if(profileBatch){profileBatch.textContent=String(form.getAttribute('data-pulse-effective-batch')||'1')+' события';}
            if(profileBudget){profileBudget.textContent=String(form.getAttribute('data-pulse-effective-budget')||'100')+' мс.';}
            if(profileTier){profileTier.hidden=false;profileTier.textContent=String(form.getAttribute('data-pulse-effective-tier')||'ожидание');}
        }else{
            var manualBatch=form.querySelector('input[name="failover_mirror_batch_size"]');
            var manualBudget=form.querySelector('input[name="failover_pulse_budget_ms"]');
            if(profileBatch&&manualBatch){profileBatch.textContent=manualBatch.value+' события';}
            if(profileBudget&&manualBudget){profileBudget.textContent=manualBudget.value+' мс.';}
            if(profileTier){profileTier.hidden=true;}
        }
        manualCards.forEach(function(card){card.querySelectorAll('input,button').forEach(function(control){control.disabled=automatic;});});
    }
    if(autoToggle){autoToggle.addEventListener('change',applyMode);}
    applyMode();
    form.addEventListener('submit',function(){manualCards.forEach(function(card){card.querySelectorAll('input,button').forEach(function(control){control.disabled=false;});});});
    var reset=form.querySelector('[data-reset-pulse]');
    if(reset){reset.addEventListener('click',function(){groups.forEach(function(group){group.sync(group.recommended);});});}
})();
</script>

<script>
(function(){
    function text(selector,value){var node=document.querySelector(selector);if(node){node.textContent=String(value);}}
    function formatNow(){var d=new Date();return String(d.getDate()).padStart(2,'0')+'.'+String(d.getMonth()+1).padStart(2,'0')+'.'+d.getFullYear()+' '+String(d.getHours()).padStart(2,'0')+':'+String(d.getMinutes()).padStart(2,'0')+':'+String(d.getSeconds()).padStart(2,'0');}
    window.addEventListener('enix:failover-heartbeat',function(event){
        var detail=event && event.detail ? event.detail : {};
        if(detail.skipped){return;}
        text('[data-pulse-last-at]',formatNow());
        if(typeof detail.pending_after!=='undefined'){text('[data-mirror-queue]',detail.pending_after);}
        var pulseForm=document.getElementById('failoverPulseForm');
        if(typeof detail.effective_batch_size!=='undefined'){text('[data-profile-batch]',detail.effective_batch_size+' события');if(pulseForm){pulseForm.setAttribute('data-pulse-effective-batch',detail.effective_batch_size);}}
        if(typeof detail.effective_budget_ms!=='undefined'){text('[data-profile-budget]',detail.effective_budget_ms+' мс.');text('[data-effective-budget-label]',detail.effective_budget_ms);if(pulseForm){pulseForm.setAttribute('data-pulse-effective-budget',detail.effective_budget_ms);}}
        if(typeof detail.adaptive_tier!=='undefined'){text('[data-profile-tier]',detail.adaptive_tier);if(pulseForm){pulseForm.setAttribute('data-pulse-effective-tier',detail.adaptive_tier);}}
        if(typeof detail.duration_ms!=='undefined'){text('[data-pulse-duration]',detail.duration_ms+' мс.');}
        text('[data-pulse-last-result]','применено '+Number(detail.applied||0)+' · ошибок '+Number(detail.errors||0));
        var healthy=Number(detail.errors||0)===0;
        text('[data-pulse-state]',healthy?'✓ Pulse: работает':'⚠ Pulse: ошибка');
        text('[data-pulse-health]',healthy?'Pulse: работает':'Pulse: ошибка');
        var recovery=detail.recovery_status||null;
        var panel=document.querySelector('[data-recovery-panel]');
        if(recovery&&panel){
            panel.setAttribute('data-recovery-phase',String(recovery.phase||''));
            text('[data-recovery-reason]',recovery.reason||'Выполняется контролируемое восстановление.');
            if(recovery.generation_id){text('[data-recovery-generation]',recovery.generation_id);}
            text('[data-recovery-step-value="replay"]',Number(recovery.replay_pending||0)+' осталось · '+Number(recovery.replay_applied_total||0)+' перенесено');
            text('[data-recovery-step-value="rebuild"]',Number(recovery.rebuild_pending||0)+' осталось · '+Number(recovery.rebuild_processed_total||0)+'/'+Number(recovery.rebuild_total_tables||0));
            text('[data-retired-events]',Number(recovery.retired_mirror_events||0));
            text('[data-retired-unresolved]',Number(recovery.retired_mirror_unresolved||0));
            var order={waiting_mysql:0,replay:1,rebuild:2,cutover:3,completed:4};
            var current=Object.prototype.hasOwnProperty.call(order,recovery.phase)?order[recovery.phase]:-1;
            panel.querySelectorAll('[data-recovery-step]').forEach(function(step,index){
                step.classList.remove('done','active','waiting');
                step.classList.add(current>index?'done':(current===index?'active':'waiting'));
                var icon=step.querySelector('i');if(icon){icon.textContent=current>index?'✓':String(index+1);}
            });
        }
    });
})();
</script>

<script>
(function(){
    var toggle=document.querySelector('[data-history-hide-empty]');
    var rows=Array.prototype.slice.call(document.querySelectorAll('[data-history-row]'));
    var visible=document.querySelector('[data-history-visible]');
    function closeDetailFor(row){
        var button=row.querySelector('[data-history-detail-toggle]');
        if(!button){return;}
        var id=button.getAttribute('data-history-detail-toggle');
        var detail=document.getElementById(id);
        if(detail){detail.hidden=true;}
        button.setAttribute('aria-expanded','false');
        var label=button.querySelector('.failover-history-more-label'); if(label){label.textContent='Подробнее';}
    }
    function apply(){
        var hideEmpty=toggle ? toggle.checked : false;
        var count=0;
        rows.forEach(function(row){
            var hidden=hideEmpty && row.getAttribute('data-empty-pass')==='1';
            row.style.display=hidden?'none':'';
            var button=row.querySelector('[data-history-detail-toggle]');
            var detail=button ? document.getElementById(button.getAttribute('data-history-detail-toggle')) : null;
            if(hidden && detail){detail.hidden=true;button.setAttribute('aria-expanded','false');var label=button.querySelector('.failover-history-more-label'); if(label){label.textContent='Подробнее';}}
            if(!hidden){count++;}
        });
        if(visible){visible.textContent=String(count);}
    }
    document.querySelectorAll('[data-history-detail-toggle]').forEach(function(button){
        button.addEventListener('click',function(){
            var detail=document.getElementById(button.getAttribute('data-history-detail-toggle'));
            if(!detail){return;}
            var open=detail.hidden;
            detail.hidden=!open;
            button.setAttribute('aria-expanded',open?'true':'false');
            var label=button.querySelector('.failover-history-more-label'); if(label){label.textContent=open?'Свернуть':'Подробнее';}
        });
    });
    document.querySelectorAll('[data-copy-history-json]').forEach(function(button){
        button.addEventListener('click',function(){
            var pre=button.closest('.failover-history-json').querySelector('pre');
            if(!pre || !navigator.clipboard){return;}
            navigator.clipboard.writeText(pre.textContent || '').then(function(){
                var old=button.textContent;button.textContent='Скопировано';setTimeout(function(){button.textContent=old;},1200);
            });
        });
    });
    if(toggle){toggle.addEventListener('change',apply);}
    apply();
})();
</script>
