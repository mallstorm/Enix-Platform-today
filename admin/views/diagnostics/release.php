<?php
require_once __DIR__ . '/_helpers.php';
$report = is_array($diagnosticsReport ?? null) ? $diagnosticsReport : null;
$GLOBALS['diagnosticsMessage'] = (string)($diagnosticsMessage ?? '');
$GLOBALS['diagnosticsError'] = (string)($diagnosticsError ?? '');

$extra = '<div class="diag-panel"><div class="diag-panel-headline"><div><h3>Команды строгой проверки</h3><p class="diag-muted">Это справка для разработчика релиза. В админке опасных действий на этой вкладке нет.</p></div><a class="btn btn-primary" href="?page=diagnostics&action=scan">Запустить проверку</a></div><div class="diag-code">php tools/core_release_validator.php
php tools/core_release_validator.php --full-lint
php tools/core_release_validator.php --json
php tools/install_self_test.php
php tools/install_self_test.php --json</div></div>';
diag_tab_page($report, 'release', 'Валидатор LTS-релиза', 'Проверяет готовность текущей копии CMS к clean/LTS-упаковке: manifest, install self-test, эталонную схему 2.3.46n16, миграции, контракты модулей, update/backup policy и runtime-чистоту.', ['list_title'=>'Находки LTS-релиза', 'extra_html'=>$extra]);
?>
