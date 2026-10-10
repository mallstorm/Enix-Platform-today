<?php
declare(strict_types=1);
$root=dirname(__DIR__); function check(bool $ok,string $m):void{if(!$ok){fwrite(STDERR,"FAIL: $m\n");exit(1);}}
$s=(string)file_get_contents($root.'/admin/views/templates/builder.php');
$classic=$root.'/admin/views/templates/builder_classic.php';
if(is_file($classic)){$s.=(string)file_get_contents($classic);}
check(str_contains($s,"matchMedia('(hover: none) and (pointer: coarse)')"),'coarse pointer mode present');
check(str_contains($s,'node.draggable = !touchMode'),'desktop drag and mobile drag disable present');
check(str_contains($s,"data-action=\"up\"") && str_contains($s,'moveBlock('),'mobile arrow movement present');
check(str_contains($s,'builder-touch-helper'),'mobile tap/select helper present');
echo "selected_restore_layout_builder_smoke: OK\n";
