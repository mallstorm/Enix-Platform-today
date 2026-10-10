<?php
require_once __DIR__ . '/_helpers.php';
$report = is_array($diagnosticsReport ?? null) ? $diagnosticsReport : null;
$reports = is_array($diagnosticsReports ?? null) ? array_slice($diagnosticsReports, 0, 4) : [];
$message = (string)($diagnosticsMessage ?? '');
$error = (string)($diagnosticsError ?? '');
diag_header($report, 'overview', $message, $error);
diag_operational_dashboard($report);
if ($report) {
    diag_processes_panel($report);
    diag_components_panel($report);
    diag_module_attention_explainer($report);
    $health = diag_health($report);
    $liveCritical = diag_live_findings($report, ['critical','high']);
    $releaseCritical = diag_release_findings($report, ['critical','high']);
    echo '<div class="diag-split-summary">';
    echo '<div class="diag-split-card live"><h3>Живая CMS</h3><p>Проблемы, которые могут влиять на текущий сайт, админку, БД, шаблоны или runtime.</p><strong>' . count($liveCritical) . '</strong></div>';
    echo '<div class="diag-split-card release"><h3>LTS-релиз</h3><p>Проблемы, которые мешают упаковать текущую копию как чистый релиз. Не всегда означают поломку сайта.</p><strong>' . count($releaseCritical) . '</strong></div>';
    echo '</div>';
}
diag_section_cards($report);
?>
<div class="diag-two">
    <div class="diag-panel">
        <h3>Как теперь читать диагностику</h3>
        <div class="diag-list">
            <div class="diag-item"><strong>Индекс здоровья CMS</strong><div class="diag-muted">Показывает состояние живой CMS: БД, сайт, админка, шаблоны, маршруты, runtime и ошибки. Релизные хвосты не должны обнулять этот индекс.</div></div>
            <div class="diag-item"><strong>Нагрузка CMS</strong><div class="diag-muted">Показывает внутреннюю занятость: отчёты, логи, карантин, update-runtime, backup/runtime и временные данные.</div></div>
            <div class="diag-item"><strong>Использование возможностей</strong><div class="diag-muted">Показывает, что подключено и работает, что готово, что есть, но не используется, и что требует внимания.</div></div>
            <div class="diag-item"><strong>Готовность LTS-релиза</strong><div class="diag-muted">Отдельная проверка clean/LTS-сборки. Низкий LTS-score не всегда означает, что живой сайт сломан.</div></div>
        </div>
    </div>
    <div class="diag-panel">
        <div class="diag-panel-headline">
            <div>
                <h3>Последние отчёты</h3>
                <p class="diag-muted">Показываются только 4 последних отчёта. Старые можно удалить вручную.</p>
            </div>
            <a class="btn" href="?page=diagnostics&action=history">История</a>
        </div>
        <?php if (empty($reports)): ?>
            <div class="diag-empty small">Истории диагностик пока нет.</div>
        <?php else: ?>
            <div class="diag-report-list">
            <?php foreach ($reports as $r): ?>
                <div class="diag-report-row">
                    <a class="diag-report-main" href="?page=diagnostics&action=report&id=<?= diag_h($r['id'] ?? '') ?>">
                        <strong><?= diag_h($r['id'] ?? '') ?></strong>
                        <span>health <?= (int)($r['score'] ?? 0) ?> · проблем <?= (int)($r['summary']['total'] ?? 0) ?></span>
                        <small><?= diag_h($r['created_at'] ?? '') ?></small>
                    </a>
                    <form method="post" action="?page=diagnostics&action=delete_report" class="diag-inline-delete" onsubmit="return confirm('Удалить этот диагностический отчёт? Это действие не трогает сайт, базу и файлы CMS.');">
                        <input type="hidden" name="csrf_token" value="<?= diag_h($csrf_token ?? '') ?>">
                        <input type="hidden" name="report_id" value="<?= diag_h($r['id'] ?? '') ?>">
                        <input type="hidden" name="confirm_delete_report" value="1">
                        <button class="btn btn-danger-soft" type="submit">Удалить</button>
                    </form>
                </div>
            <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</div>
<?php if ($report): ?>
<div class="diag-panel">
    <h3>Влияет на живую CMS</h3>
    <p class="diag-muted">Это то, что действительно может влиять на сайт, админку, БД, шаблон, маршруты или runtime.</p>
    <?php diag_findings_table(diag_live_findings($report, ['critical','high','medium']), ['show_section' => true]); ?>
</div>
<div class="diag-panel">
    <h3>Влияет на LTS-релиз</h3>
    <p class="diag-muted">Это важно для упаковки чистого релиза, но не всегда означает поломку установленной CMS.</p>
    <?php diag_findings_table(diag_release_findings($report, ['critical','high','medium']), ['show_section' => true]); ?>
</div>
<?php endif; ?>
<?php diag_footer(); ?>
