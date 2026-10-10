<?php
require_once __DIR__ . '/_helpers.php';
$report = is_array($diagnosticsReport ?? null) ? $diagnosticsReport : null;
$reports = is_array($diagnosticsReports ?? null) ? $diagnosticsReports : [];
$plans = is_array($diagnosticsPlans ?? null) ? $diagnosticsPlans : [];
$plan = is_array($diagnosticsPlan ?? null) ? $diagnosticsPlan : null;
$cleanup = is_array($cleanupResult ?? null) ? $cleanupResult : null;
$superResult = is_array($superCleanupResult ?? null) ? $superCleanupResult : null;
$superMode = !empty($diagnosticsSuperPrivileges) || diag_super_enabled();
diag_header($report, 'cleanup', (string)($diagnosticsMessage ?? ''), (string)($diagnosticsError ?? ''));
diag_tab_summary($report, 'cleanup');
echo '<div class="diag-mode-note"><strong>Очистка и план действий</strong>На этой вкладке находятся все действия: безопасная очистка, план, карантин и супер-очистка. Остальные вкладки теперь только анализируют и объясняют.</div>';

$candidates = [];
if ($report) {
    foreach ((array)($report['findings'] ?? []) as $f) {
        $f = (array)$f;
        if ($superMode || diag_can_select_finding($f)) { $candidates[] = $f; }
    }
}
if ($superMode) {
    $groups = [
        'delete' => ['title' => 'Удалить/очистить выбранное', 'desc' => 'Прямое действие без карантина и предварительной проверки. Элементы с меткой «🔒 Защищено ядром» не выбираются и не удаляются.', 'rows' => $candidates],
    ];
} else {
    $groups = [
        'quarantine' => ['title' => 'Файлы в карантин', 'desc' => 'Безопасное перемещение подозрительных CSS/JS/map/tmp/tools-файлов. Удаления нет, можно восстановить.', 'rows' => []],
        'database' => ['title' => 'Таблицы БД на ручную проверку', 'desc' => 'План только фиксирует необходимость проверки. Таблицы не удаляются и структура БД не меняется.', 'rows' => []],
        'updates' => ['title' => 'Центр обновлений и runtime-мусор', 'desc' => 'Кандидаты для безопасной очистки staging/tmp/cache или ручной проверки backup-retention.', 'rows' => []],
    ];
    foreach ($candidates as $f) {
        if (!empty($f['quarantineable'])) { $groups['quarantine']['rows'][] = $f; }
        elseif ((string)($f['section'] ?? '') === 'database') { $groups['database']['rows'][] = $f; }
        else { $groups['updates']['rows'][] = $f; }
    }
}
?>
<div class="diag-clean-layout">
    <div>
        <div class="diag-panel diag-safe-clean-panel">
            <h3>1. Безопасная очистка</h3>
            <p class="diag-muted">Удаляет только временные файлы: cache, tmp и staging Центра обновлений. Не трогает uploads, data/config, data/security, пользователей, публикации, форум и маркетплейс.</p>
            <form method="post" action="?page=diagnostics&action=safe_clean" class="diag-safe-clean-form diag-safe-clean-controls">
                <input type="hidden" name="csrf_token" value="<?= diag_h($csrf_token ?? '') ?>">
                <label class="diag-confirm-row"><input type="checkbox" name="confirm_safe_clean" value="1" required><span>Подтверждаю безопасную очистку cache/tmp/staging</span></label>
                <div class="diag-form-actions"><button class="btn btn-primary" type="submit">Очистить безопасный мусор</button></div>
            </form>
            <?php if ($cleanup): ?>
                <div class="diag-clean-result">
                    <div><strong><?= (int)($cleanup['deleted_count'] ?? 0) ?></strong><span>удалено</span></div>
                    <div><strong><?= (int)($cleanup['failed_count'] ?? 0) ?></strong><span>ошибок</span></div>
                    <div><strong><?= (int)($cleanup['skipped_count'] ?? 0) ?></strong><span>пропущено</span></div>
                </div>
            <?php endif; ?>
            <?php if ($superResult): ?>
                <div class="diag-super-result">
                    <div><strong><?= (int)($superResult['deleted_count'] ?? 0) ?></strong><span>файлов/папок</span></div>
                    <div><strong><?= (int)($superResult['dropped_tables_count'] ?? 0) ?></strong><span>таблиц</span></div>
                    <div><strong><?= (int)($superResult['skipped_count'] ?? 0) ?></strong><span>защищено</span></div>
                    <div><strong><?= (int)($superResult['failed_count'] ?? 0) ?></strong><span>ошибок</span></div>
                </div>
            <?php endif; ?>
        </div>

        <div class="diag-panel">
            <h3>3. История планов</h3>
            <?php if (empty($plans)): ?>
                <div class="diag-empty small">Планов пока нет.</div>
            <?php else: ?>
                <div class="diag-list">
                    <?php foreach ($plans as $p): ?>
                        <a class="diag-item" href="?page=diagnostics&action=cleanup&plan=<?= diag_h($p['id'] ?? '') ?>">
                            <strong><?= diag_h($p['id'] ?? '') ?></strong>
                            <div class="diag-muted">отчёт <?= diag_h($p['report_id'] ?? '') ?> · действий <?= (int)($p['summary']['total'] ?? 0) ?> <?= !empty($p['executed_at']) ? '· выполнен' : '' ?></div>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <div>
        <?php if ($superMode): ?>
        <form method="post" action="?page=diagnostics&action=super_clean" class="diag-panel" onsubmit="return confirm('Режим супер-привилегий: выбранные элементы будут удалены/очищены без карантина и проверки. Защита ядра остаётся активной. Продолжить?');">
        <?php else: ?>
        <form method="post" action="?page=diagnostics&action=create_plan" class="diag-panel">
        <?php endif; ?>
            <input type="hidden" name="csrf_token" value="<?= diag_h($csrf_token ?? '') ?>">
            <input type="hidden" name="report_id" value="<?= diag_h($report['id'] ?? '') ?>">
            <h3><?= $superMode ? '2. Супер-очистка' : '2. План очистки' ?></h3>
            <p class="diag-muted"><?= $superMode ? 'Выбери элементы для прямого удаления/очистки без карантина и предварительной проверки. Элементы ядра заблокированы меткой «🔒 Защищено ядром».' : 'Выбери элементы, из которых нужно собрать план. Чекбоксы показываются только там, где действие реально поддерживается: карантин файла, ручная проверка таблицы или безопасная очистка runtime-мусора.' ?></p>
            <?php if (!$report): ?>
                <div class="diag-empty small">Сначала запусти диагностику.</div>
            <?php elseif (empty($candidates)): ?>
                <div class="diag-empty small"><?= $superMode ? 'В отчёте нет элементов для супер-очистки.' : 'В отчёте нет элементов, по которым можно собрать план очистки.' ?></div>
            <?php else: ?>
                <?php foreach ($groups as $group): ?>
                    <?php if (empty($group['rows'])) { continue; } ?>
                    <div class="diag-group-title"><h4><?= diag_h($group['title']) ?></h4><span><?= count($group['rows']) ?> шт.</span></div>
                    <p class="diag-muted"><?= diag_h($group['desc']) ?></p>
                    <?php diag_findings_table($group['rows'], ['selectable' => true, 'show_section' => true]); ?>
                <?php endforeach; ?>
                <div class="diag-submitbar">
                    <?php if ($superMode): ?>
                        <span class="diag-muted">Супер-режим удаляет выбранное напрямую. Защита ядра остаётся включённой.</span>
                        <input type="hidden" name="confirm_super_clean" value="1">
                        <button class="btn btn-super-danger" type="submit">Удалить/очистить выбранное</button>
                    <?php else: ?>
                        <span class="diag-muted">Ничего не будет удалено без плана, backup/карантина и подтверждения.</span>
                        <button class="btn btn-primary" type="submit">Создать план по выбранному</button>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </form>

        <?php if (!$superMode && $plan): ?>
        <div class="diag-panel">
            <h3>План: <?= diag_h($plan['id'] ?? '') ?></h3>
            <div class="diag-plan-summary">
                <div class="diag-plan-stat"><strong><?= (int)($plan['summary']['total'] ?? 0) ?></strong><span>всего действий</span></div>
                <div class="diag-plan-stat"><strong><?= (int)($plan['summary']['quarantine'] ?? 0) ?></strong><span>карантин</span></div>
                <div class="diag-plan-stat"><strong><?= (int)($plan['summary']['manual'] ?? 0) ?></strong><span>ручная проверка</span></div>
                <div class="diag-plan-stat"><strong><?= (int)($plan['summary']['safe_clean_hints'] ?? 0) ?></strong><span>безопасная очистка</span></div>
            </div>
            <?php
            $planRows = array_map(static function($a){
                $type = (string)($a['type'] ?? 'manual_review');
                $msg = match ($type) {
                    'quarantine_file' => 'Файл будет перемещён в карантин. Можно восстановить из раздела “Карантин”.',
                    'safe_clean_hint' => 'Требуется запуск безопасной очистки cache/tmp/staging. Прямого удаления этим планом нет.',
                    'manual_db_review' => 'Только ручная проверка таблицы БД. Автоудаление запрещено.',
                    default => 'Ручная проверка. Автоматическое действие не выполняется.',
                };
                return [
                    'severity'=>(($a['risk'] ?? 'medium') === 'high' ? 'high' : (($a['risk'] ?? '') === 'low' ? 'low' : 'medium')),
                    'title'=>$a['title'] ?? '',
                    'message'=>$msg,
                    'path'=>$a['path'] ?? '',
                    'line'=>0,
                    'recommendation'=>$a['status'] ?? '',
                    'section'=>'plan'
                ];
            }, (array)($plan['actions'] ?? []));
            diag_findings_table($planRows, ['show_section'=>false]);
            ?>
            <form method="post" action="?page=diagnostics&action=execute_plan">
                <input type="hidden" name="csrf_token" value="<?= diag_h($csrf_token ?? '') ?>">
                <input type="hidden" name="plan_id" value="<?= diag_h($plan['id'] ?? '') ?>">
                <label class="diag-item"><input type="checkbox" name="confirm_execute_plan" value="1" required> Подтверждаю выполнение безопасной части плана</label>
                <br><button class="btn btn-warning" type="submit">Выполнить безопасную часть плана</button>
            </form>
        </div>
        <?php endif; ?>
    </div>
</div>
<?php diag_footer(); ?>
