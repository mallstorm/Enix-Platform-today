<?php
require_once __DIR__ . '/_helpers.php';
$report = is_array($diagnosticsReport ?? null) ? $diagnosticsReport : null;
$GLOBALS['diagnosticsMessage'] = (string)($diagnosticsMessage ?? '');
$GLOBALS['diagnosticsError'] = (string)($diagnosticsError ?? '');
diag_tab_page($report, 'conflicts', 'Конфликты и места, где «пошло не так»', 'Критические/высокие проблемы, hotfix-остатки, ошибки журналов и отсутствующие admin-view. Вкладка только для анализа; действия выполняются через «Очистка» или «Карантин».', ['list_title'=>'Проблемы и конфликты']);
?>
