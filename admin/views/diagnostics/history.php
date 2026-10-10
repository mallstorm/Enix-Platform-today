<?php
require_once __DIR__ . '/_helpers.php';
$report = is_array($diagnosticsReport ?? null) ? $diagnosticsReport : null;
$reports = is_array($diagnosticsReports ?? null) ? array_slice($diagnosticsReports, 0, 4) : [];
diag_header($report, 'history', (string)($diagnosticsMessage ?? ''), (string)($diagnosticsError ?? ''));
?>
<div class="diag-panel">
    <div class="diag-panel-headline">
        <div>
            <h3>История диагностик</h3>
            <p class="diag-muted">В разделе отображаются только 4 последних отчёта. Каждый отчёт можно открыть, скачать JSON или удалить.</p>
        </div>
        <a class="btn btn-primary" href="?page=diagnostics&action=scan">Запустить новую диагностику</a>
    </div>
    <?php if (empty($reports)): ?>
        <div class="diag-empty small">Отчётов пока нет.</div>
    <?php else: ?>
        <div class="diag-report-list wide">
        <?php foreach ($reports as $r): ?>
            <div class="diag-report-row">
                <a class="diag-report-main" href="?page=diagnostics&action=report&id=<?= diag_h($r['id'] ?? '') ?>">
                    <strong><?= diag_h($r['id'] ?? '') ?></strong>
                    <span>Дата: <?= diag_h($r['created_at'] ?? '') ?> · Score: <?= (int)($r['score'] ?? 0) ?> · Проблем: <?= (int)($r['summary']['total'] ?? 0) ?></span>
                    <small>Размер файла: <?= number_format((int)($r['size'] ?? 0), 0, '.', ' ') ?> байт</small>
                </a>
                <div class="diag-report-actions">
                    <a class="btn" href="?page=diagnostics&action=report&id=<?= diag_h($r['id'] ?? '') ?>">Открыть</a>
                    <a class="btn" href="?page=diagnostics&action=download_report&id=<?= diag_h($r['id'] ?? '') ?>">JSON</a>
                    <form method="post" action="?page=diagnostics&action=delete_report" class="diag-inline-delete" onsubmit="return confirm('Удалить этот диагностический отчёт? Это действие не трогает сайт, базу и файлы CMS.');">
                        <input type="hidden" name="csrf_token" value="<?= diag_h($csrf_token ?? '') ?>">
                        <input type="hidden" name="report_id" value="<?= diag_h($r['id'] ?? '') ?>">
                        <input type="hidden" name="confirm_delete_report" value="1">
                        <button class="btn btn-danger-soft" type="submit">Удалить</button>
                    </form>
                </div>
            </div>
        <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>
<?php diag_footer(); ?>
