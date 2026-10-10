<?php
require_once __DIR__ . '/_helpers.php';
$report = is_array($diagnosticsReport ?? null) ? $diagnosticsReport : null;
diag_header($report, 'history', (string)($diagnosticsMessage ?? ''), (string)($diagnosticsError ?? ''));
diag_tab_summary($report, 'history');
if ($report): ?>
<form method="post" action="?page=diagnostics&action=create_plan" class="diag-panel"><input type="hidden" name="csrf_token" value="<?= diag_h($csrf_token ?? '') ?>"><input type="hidden" name="report_id" value="<?= diag_h($report['id'] ?? '') ?>"><h3>Все находки отчёта</h3><?php diag_findings_table((array)($report['findings'] ?? []), ['show_section' => true, 'selectable' => true]); ?><br><button class="btn btn-primary" type="submit">Создать план по выбранным</button></form>
<div class="diag-panel"><h3>Сырые данные отчёта</h3><div class="diag-code"><?= diag_h(json_encode($report['runtime'] ?? [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT)) ?></div></div>
<?php endif; diag_footer(); ?>
