<?php
$root=dirname(__DIR__);$assert=static function(bool $ok,string $m):void{if(!$ok){fwrite(STDERR,"FAIL: $m\n");exit(1);}};
$router=(string)file_get_contents($root.'/core/Core/Router.php');
$service=(string)file_get_contents($root.'/core/Services/Trading/TradingServerConnectorService.php');
$controller=(string)file_get_contents($root.'/core/Controllers/TradingConnectorController.php');
$admin=(string)file_get_contents($root.'/admin/views/trading_portfolio/index.php');
$utilities=(string)file_get_contents($root.'/admin/controllers/UtilitiesController.php');
$migration=(string)file_get_contents($root.'/data/migrations/017_mt5_python_collector.sql');
$worker=(string)file_get_contents($root.'/workers/mt5_python/enix_mt5_collector.py');
$driver=(string)file_get_contents($root.'/workers/mt5_python/mt5_driver.py');
$gateway=(string)file_get_contents($root.'/workers/mt5_python/enix_gateway.py');
foreach(['README_RU.md','requirements.txt','config.example.json','enix_mt5_collector.py','enix_gateway.py','mt5_driver.py','run-worker.bat','EnixPlatform_MT5_Python_ReadOnly_Collector.zip','EnixPlatform_MT5_Python_ReadOnly_Collector.sha256'] as $file){$assert(is_file($root.'/workers/mt5_python/'.$file),'worker file '.$file);}
$assert(str_contains($router,'api/trading/connector/v1/jobs/fail')&&str_contains($controller,'failAction'),'worker fail endpoint');
$assert(str_contains($service,'reportJobFailure')&&str_contains($service,'updateWorkerHeartbeat')&&str_contains($service,'connector_fail_endpoint'),'gateway diagnostics and heartbeat');
$assert(str_contains($migration,'driver_name')&&str_contains($migration,'collector_version')&&str_contains($migration,'last_seen_at'),'2.1.0 metadata migration');
$assert(str_contains($admin,'Готовые read-only workers')&&str_contains($admin,'MT5 Python Collector')&&str_contains($admin,'Последний heartbeat'),'worker admin UI');
$assert(substr_count($utilities,"ROOT_DIR . '/workers'")>=2&&substr_count($utilities,"'py'")>=2,'worker python files covered by antivirus baseline');
$assert(str_contains($worker,'gateway.claim')&&str_contains($worker,'gateway.submit')&&str_contains($worker,'gateway.fail'),'worker claim submit fail cycle');
$assert(str_contains($gateway,'HMAC')||str_contains($gateway,'hmac.new'),'worker gateway HMAC');
foreach(['initialize(','login(','account_info(','positions_get(','orders_get(','history_deals_get('] as $needle){$assert(str_contains($driver,$needle),'MT5 read-only method '.$needle);}
$assert(!preg_match('/\border_send\s*\(|\bOrderSend\s*\(|\btrade\.Buy\s*\(|\btrade\.Sell\s*\(/i',$driver.$worker),'python collector contains no trade commands');
echo "TRADING MT5 PYTHON WORKER 2.1.0/2.1.0 STATIC: PASS\n";
