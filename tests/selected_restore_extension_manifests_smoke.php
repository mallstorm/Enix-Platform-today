<?php
declare(strict_types=1);
$root=dirname(__DIR__); function check(bool $ok,string $m):void{if(!$ok){fwrite(STDERR,"FAIL: $m\n");exit(1);}}
$expected=['enix_commander'=>'1.4.0','enix_cron_center'=>'1.1.6','enix_vpn_watch'=>'1.4.5'];
foreach($expected as $id=>$version){$file=$root.'/extensions/vendor/'.$id.'/enix-extension.json';check(is_file($file),"manifest missing: $id");$j=json_decode((string)file_get_contents($file),true);check(is_array($j)&&($j['id']??'')===$id,"manifest id mismatch: $id");check(($j['version']??'')===$version,"manifest version changed: $id");}
foreach(['cron-center-run.php','vpn-watch-cron.php','vpn-watch-subscription.php'] as $f){check(is_file($root.'/'.$f),"runtime entrypoint missing: $f");}
echo "selected_restore_extension_manifests_smoke: OK\n";
