<?php
require_once __DIR__ . '/_helpers.php';
$report = is_array($diagnosticsReport ?? null) ? $diagnosticsReport : null;
$GLOBALS['diagnosticsMessage'] = (string)($diagnosticsMessage ?? '');
$GLOBALS['diagnosticsError'] = (string)($diagnosticsError ?? '');
diag_tab_page($report, 'assets', 'Assets CSS/JS', 'Показывает CSS/JS/map-файлы, которые не найдены в подключениях или выглядят устаревшими. Такие файлы сначала попадают в анализ/карантин, не удаляются сразу.', ['list_title'=>'Находки assets']);
?>
