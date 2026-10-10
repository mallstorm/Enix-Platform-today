<?php
$root = dirname(__DIR__);
$dir = $root . '/workers/mt4_bridge';
foreach (['enix_mt4_bridge_collector.py','enix_gateway.py','EnixPlatform_MT4BridgeSnapshot.mq4','README_RU.md','config.example.json','EnixPlatform_MT4_ReadOnly_Bridge_Collector.zip','EnixPlatform_MT4_ReadOnly_Bridge_Collector.sha256'] as $file) {
    if (!is_file($dir . '/' . $file)) { throw new RuntimeException('Missing MT4 bridge file: ' . $file); }
}
$py = file_get_contents($dir . '/enix_mt4_bridge_collector.py');
$mq4 = file_get_contents($dir . '/EnixPlatform_MT4BridgeSnapshot.mq4');
foreach (['OrderSend(', 'OrderClose(', 'OrderModify('] as $bad) {
    if (strpos($py, $bad) !== false || preg_match('/(?<!No )' . preg_quote($bad, '/') . '/', $mq4)) { throw new RuntimeException('Trading command found: ' . $bad); }
}
if (strpos($py, 'client.claim') === false || strpos($py, 'client.submit') === false || strpos($py, 'client.fail') === false) { throw new RuntimeException('MT4 bridge worker does not use gateway claim/submit/fail.'); }
if (strpos($mq4, 'FILE_WRITE') === false || strpos($mq4, 'OrdersHistoryTotal') === false) { throw new RuntimeException('MT4 bridge snapshot writer incomplete.'); }
$shaFile = trim(file_get_contents($dir . '/EnixPlatform_MT4_ReadOnly_Bridge_Collector.sha256'));
if (!str_contains($shaFile, hash_file('sha256', $dir . '/EnixPlatform_MT4_ReadOnly_Bridge_Collector.zip'))) { throw new RuntimeException('MT4 bridge checksum mismatch.'); }
echo "TRADING MT4 BRIDGE WORKER 2.1.0 COMPATIBILITY STATIC: PASS\n";
