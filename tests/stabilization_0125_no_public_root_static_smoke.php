<?php
$root=dirname(__DIR__); function check(bool $ok,string $m):void{if(!$ok){fwrite(STDERR,"FAIL: $m\n");exit(1);}}
check(is_file($root.'/index.php'),'root public front controller retained'); check(is_file($root.'/admin/index.php'),'root admin front controller retained');
$install=(string)file_get_contents($root.'/install/index.php'); check(!str_contains($install,"DocumentRoot=/public"),'installer does not require /public');
check(!is_dir($root.'/public') || !is_file($root.'/public/index.php'),'no canonical /public deployment introduced');
echo "stabilization_0125_no_public_root_static_smoke: OK\n";
