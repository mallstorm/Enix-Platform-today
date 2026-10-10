<?php
require_once __DIR__ . '/_helpers.php';
$report = is_array($diagnosticsReport ?? null) ? $diagnosticsReport : null;
$GLOBALS['diagnosticsMessage'] = (string)($diagnosticsMessage ?? '');
$GLOBALS['diagnosticsError'] = (string)($diagnosticsError ?? '');
diag_tab_page($report, 'code', 'Код, сироты и мёртвые включения', 'Repair/hotfix tools, backup/tmp-файлы в рабочем коде, контроллеры без views и views без контроллеров. Это кандидаты для ревизии, а не команда на удаление.', ['list_title'=>'Кодовые находки']);
?>
