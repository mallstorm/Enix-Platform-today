<?php
declare(strict_types=1);
$root=dirname(__DIR__); function check(bool $ok,string $m):void{if(!$ok){fwrite(STDERR,"FAIL: $m\n");exit(1);}}
foreach(['database/sqlite/emergency.sqlite','database/sqlite/emergency.sqlite-wal','database/sqlite/emergency.sqlite-shm'] as $f){check(!file_exists($root.'/'.$f),"plaintext SQLite artifact packaged: $f");}
$bad=[]; $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/uploads',FilesystemIterator::SKIP_DOTS));
foreach($it as $f){if($f->isFile() && $f->getFilename()!=='.htaccess'){$bad[]=$f->getPathname();}}
check($bad===[],'clean uploads contain user files: '.implode(',',$bad));
check(str_contains((string)file_get_contents($root.'/core/Database/FailoverDatabase.php'),"DATA_DIR") || str_contains((string)file_get_contents($root.'/core/Database/FailoverDatabase.php'),'data/failover'),'runtime SQLite remains lazy under data/failover');
echo "selected_restore_clean_artifact_smoke: OK\n";
