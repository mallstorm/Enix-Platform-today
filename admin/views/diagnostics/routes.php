<?php
require_once __DIR__ . '/_helpers.php';
$report = is_array($diagnosticsReport ?? null) ? $diagnosticsReport : null;
$GLOBALS['diagnosticsMessage'] = (string)($diagnosticsMessage ?? '');
$GLOBALS['diagnosticsError'] = (string)($diagnosticsError ?? '');
diag_tab_page($report, 'routes', 'Маршруты и admin-view', 'Проверяется соответствие allowedActions и admin/views/{page}/{action}.php. Отсутствующие view могут влиять на админские страницы.', ['list_title'=>'Находки маршрутов']);
?>
