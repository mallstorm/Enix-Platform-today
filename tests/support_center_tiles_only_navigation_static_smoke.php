<?php
$root=dirname(__DIR__);
$view=(string)file_get_contents($root.'/admin/views/support/index.php');
$checks=[
 'верхняя плитка ведёт ко всем обращениям'=>str_contains($view,'href="?page=support&scope=all"')&&str_contains($view,'Всего обращений'),
 'верхняя плитка ведёт к активным обращениям'=>str_contains($view,'href="?page=support&scope=active"')&&str_contains($view,'В работе'),
 'верхняя плитка ведёт к завершённым обращениям'=>str_contains($view,'href="?page=support&scope=closed"')&&str_contains($view,'Завершённые'),
 'дублирующая секция вкладок удалена'=>!str_contains($view,'support-scope-tabs')&&!str_contains($view,'aria-label="Разделы центра поддержки"'),
];
foreach($checks as $name=>$ok){ if(!$ok){fwrite(STDERR,"FAIL: $name\n");exit(1);} }
echo "SUPPORT CENTER TILES ONLY NAVIGATION STATIC SMOKE: PASS\n";
