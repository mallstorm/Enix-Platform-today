<?php
require_once __DIR__ . '/_helpers.php';
$report = is_array($diagnosticsReport ?? null) ? $diagnosticsReport : null;
$GLOBALS['diagnosticsMessage'] = (string)($diagnosticsMessage ?? '');
$GLOBALS['diagnosticsError'] = (string)($diagnosticsError ?? '');

$extra = '<div class="diag-panel"><h3>Что означает внимание Центра обновлений</h3><p class="diag-muted">Эта отметка появляется при update-runtime/staging/tmp/backup-policy находках. Обычно это не поломка Центра обновлений, а хвосты после обновлений, старые staging/tmp или правило backup/retention, которое стоит проверить.</p><form method="post" action="?page=diagnostics&action=safe_clean"><input type="hidden" name="csrf_token" value="' . diag_h($csrf_token ?? '') . '"><label class="diag-confirm-row"><input type="checkbox" name="confirm_safe_clean" value="1" required><span>Подтверждаю безопасную очистку cache/tmp/staging</span></label><div class="diag-form-actions"><button class="btn btn-primary" type="submit">Запустить безопасную очистку</button></div></form></div>';
ob_start();
if ($report) { diag_module_attention_explainer($report); }
$explain = ob_get_clean();
$extra .= $explain;
diag_tab_page($report, 'updates', 'Центр обновлений и backup policy', 'Проверяются staging/tmp/current, старые update-архивы, backup-retention и protected paths. Цель — чтобы обновления не оставляли runtime-мусор.', ['list_title'=>'Находки Центра обновлений', 'extra_html'=>$extra]);
?>
