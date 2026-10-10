<?php
require_once __DIR__ . '/_helpers.php';
$report = is_array($diagnosticsReport ?? null) ? $diagnosticsReport : null;
$GLOBALS['diagnosticsMessage'] = (string)($diagnosticsMessage ?? '');
$GLOBALS['diagnosticsError'] = (string)($diagnosticsError ?? '');
diag_tab_page($report, 'logs', 'Журналы ошибок', 'Разбор admin_runtime_errors.log, migrations.log, update-center.log и bootstrap_errors.log. Старые записи показывают историю, не всегда текущую аварию.', ['list_title'=>'Находки журналов']);
?>
