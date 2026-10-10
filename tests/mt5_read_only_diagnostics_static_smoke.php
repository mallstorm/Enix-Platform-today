<?php
$root=dirname(__DIR__);$assert=static function(bool $ok,string $m):void{if(!$ok){fwrite(STDERR,"FAIL: $m\n");exit(1);}};
$migration=file_get_contents($root.'/data/migrations/042_mt5_read_only_diagnostics.sql');foreach(['terminal_ping_ms','terminal_ping_at','connection_diagnostics_json'] as $needle){$assert(str_contains($migration,$needle),'diagnostics schema contains '.$needle);}
$publisher=file_get_contents($root.'/core/Services/Trading/TradingPublisherService.php');$assert(str_contains($publisher,'storeTerminalDiagnostics')&&str_contains($publisher,"'terminal_ping_ms'")&&str_contains($publisher,"'read_only_verified'"),'server stores safe terminal diagnostics');$assert(!str_contains($publisher,"'master_password'"),'publisher diagnostics do not introduce master password');
$driver=file_get_contents($root.'/workers/mt5_python/mt5_driver.py');$assert(str_contains($driver,'terminal_info()')&&str_contains($driver,'ping_last_ms')&&str_contains($driver,'company')&&str_contains($driver,'server'),'MT5 worker emits terminal ping and identity');
$private=file_get_contents($root.'/templates/_trading/account-private.php');$connect=file_get_contents($root.'/templates/_trading/accounts-connect.php');$assert(str_contains($private,'terminal_ping_ms')&&str_contains($connect,'terminal_ping_ms'),'user UI exposes terminal ping');
echo "MT5 READ-ONLY DIAGNOSTICS 2.1.0 STATIC: PASS\n";
