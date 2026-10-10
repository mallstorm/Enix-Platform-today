<?php
require_once __DIR__ . '/_helpers.php';
$report = is_array($diagnosticsReport ?? null) ? $diagnosticsReport : null;
$GLOBALS['diagnosticsMessage'] = (string)($diagnosticsMessage ?? '');
$GLOBALS['diagnosticsError'] = (string)($diagnosticsError ?? '');
diag_tab_page($report, 'migrations', 'Миграции и совместимость базы', 'Дубликаты номеров, checksum применённых миграций, отсутствующие файлы, lock и PHP-миграции без обязательного return true. Исторические миграции оцениваются отдельно для LTS-релиза.', ['list_title'=>'Находки миграций']);
?>
