<?php
require_once __DIR__ . '/_helpers.php';
$report = is_array($diagnosticsReport ?? null) ? $diagnosticsReport : null;
$GLOBALS['diagnosticsMessage'] = (string)($diagnosticsMessage ?? '');
$GLOBALS['diagnosticsError'] = (string)($diagnosticsError ?? '');
ob_start();
if ($report) { diag_module_attention_explainer($report); }
$explain = ob_get_clean();
diag_tab_page($report, 'database', 'База данных и контракты модулей', 'Показывает подозрительные таблицы, отсутствующие таблицы по контрактам модулей и потенциальные несоответствия. Удаление БД на этой вкладке не выполняется.', ['list_title'=>'Находки БД и контрактов', 'extra_html'=>$explain]);
?>
