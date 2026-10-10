<?php
require_once __DIR__ . '/_helpers.php';
$report = is_array($diagnosticsReport ?? null) ? $diagnosticsReport : null;
$GLOBALS['diagnosticsMessage'] = (string)($diagnosticsMessage ?? '');
$GLOBALS['diagnosticsError'] = (string)($diagnosticsError ?? '');
diag_tab_page($report, 'templates', 'Шаблоны', 'Проверяется наличие layout.php, template.json, assets/theme.css, JSON-синтаксис и признаки активного шаблона. Это live-зона: активный шаблон влияет на сайт напрямую.', ['list_title'=>'Находки шаблонов']);
?>
