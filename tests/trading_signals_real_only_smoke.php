<?php
$root=dirname(__DIR__);$tmp=sys_get_temp_dir().'/enix_regression_real_only_'.bin2hex(random_bytes(5));@mkdir($tmp.'/data/keys',0700,true);
if(!defined('CORE_DIR'))define('CORE_DIR',$root.'/core');if(!defined('ROOT_DIR'))define('ROOT_DIR',$root);if(!defined('DATA_DIR'))define('DATA_DIR',$tmp.'/data');require_once $root.'/core/Autoloader.php';\Enix\Core\Autoloader::register();
$assert=static function(bool $ok,string $message):void{if(!$ok){fwrite(STDERR,"FAIL: {$message}\n");exit(1);}};
$throws=static function(callable $fn,string $message)use($assert):void{$caught=false;try{$fn();}catch(Throwable){$caught=true;}$assert($caught,$message);};
$json=static fn(array $payload):string=>(string)json_encode($payload,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
$headers=static function(string $scope,string $token,string $secret,string $raw,string $nonce):array{$ts=time();return ['token'=>$token,'timestamp'=>$ts,'nonce'=>$nonce,'signature'=>hash_hmac('sha256',$scope."\n".$ts."\n".$nonce."\n".$raw,$secret)];};
$db=new \Enix\Database\FileDatabase(['data_dir'=>$tmp.'/data/db','file_encryption_enabled'=>false]);
$catalog=new \Enix\Services\Trading\TradingSignalsCatalogService($db,$tmp);
$providerId=$catalog->createProvider(['display_name'=>'Real Provider','status'=>'active','verified'=>1]);
$productId=$catalog->createProduct(['provider_id'=>$providerId,'title'=>'EURUSD Real Strategy','slug'=>'eurusd-real-strategy','visibility'=>'private','status'=>'published','platform'=>'mt5','source_type'=>'manual']);
$planId=$catalog->createPlan(['product_id'=>$productId,'title'=>'RUB Monthly','billing_period'=>'monthly','price'=>990,'currency'=>'RUB','status'=>'active']);
$subscriptionId=$catalog->recordSubscription(['product_id'=>$productId,'plan_id'=>$planId,'subscriber_ref_masked'=>'user#42','status'=>'active']);
$now=date('Y-m-d H:i:s');$end=date('Y-m-d H:i:s',time()+86400*30);
$db->update('trading_signal_subscriptions',['user_id'=>42,'current_period_start'=>$now,'current_period_end'=>$end,'grace_until'=>null,'cancel_at_period_end'=>0,'canceled_at'=>null],['id'=>$subscriptionId]);
$db->insert('trading_signal_subscription_orders',['catalog_subscription_id'=>$subscriptionId,'product_id'=>$productId,'plan_id'=>$planId,'user_id'=>42,'order_code'=>'2.1.0-PAID-001','order_kind'=>'initial','amount'=>990,'currency'=>'RUB','status'=>'paid','paid_at'=>$now,'created_at'=>$now,'updated_at'=>$now]);

$real=new \Enix\Services\Trading\TradingSignalRealCopyService($db,$tmp);
$real->saveGlobalSettings(['global_enabled'=>1,'beta_mode'=>1,'updated_by'=>'test']);
$real->setProductRealCopyAllowed($productId,true);
$real->saveRiskProfile(['subscription_id'=>$subscriptionId,'status'=>'active','multiplier'=>1,'deposit_load_percent'=>25,'max_volume'=>0.1,'max_open_positions'=>3,'allowed_symbols'=>'EURUSD','copy_stop_levels'=>1,'copy_only_new_positions'=>1,'protect_manual_positions'=>1,'close_on_unsubscribe'=>1]);
$consentId=$real->recordConsentForUser(42,$subscriptionId,['ack_automatic_execution'=>1,'ack_loss_risk'=>1,'ack_own_account'=>1,'ack_no_profit_guarantee'=>1,'ack_risk_settings'=>1],'127.0.0.1','2.1.0-smoke');
$consent=$db->findOne('trading_signal_real_consents',['id'=>$consentId]);$assert(strlen((string)($consent['consent_hash']??''))===64,'consent evidence stored as SHA-256');$assert((string)($consent['ip_hash']??'')!== '127.0.0.1','raw consent IP not stored');
$agentCred=$real->issueAgentTokenForUser(42,$subscriptionId,['agent_kind'=>'mt5_real','label'=>'2.1.0 MT5','real_account_ack'=>1]);
$agentRow=$db->findOne('trading_signal_real_agent_tokens',['id'=>(int)$agentCred['id']]);$assert(!str_contains(json_encode($agentRow),(string)$agentCred['token'])&&!str_contains(json_encode($agentRow),(string)$agentCred['secret']),'raw agent credentials not stored');

$gateway=new \Enix\Services\Trading\TradingSignalProviderGatewayService($db,$tmp);
$providerCred=$gateway->issueProviderToken($productId,'2.1.0 Provider Relay');
$providerRow=$db->findOne('trading_signal_real_provider_tokens',['id'=>(int)$providerCred['id']]);$assert(!str_contains(json_encode($providerRow),(string)$providerCred['token'])&&!str_contains(json_encode($providerRow),(string)$providerCred['secret']),'raw provider credentials not stored');
$heartbeat=['relay_id'=>'relay-2.1.0-001','read_only'=>true,'terminal_platform'=>'mt5','account_masked'=>'12345678','server_masked'=>'Broker-Real','relay_version'=>'2.1.0','hostname'=>'provider-vps','positions_count'=>0,'outbox_count'=>0,'bootstrapped'=>true];
$raw=$json($heartbeat);$nonce='provider-heartbeat-'.bin2hex(random_bytes(8));$signed=$headers('heartbeat',$providerCred['token'],$providerCred['secret'],$raw,$nonce);$hb=$gateway->providerHeartbeat($raw,$signed,'127.0.0.1');$assert(!empty($hb['ok'])&&!empty($hb['provider_relay']['observed']),'provider HMAC heartbeat accepted');
$providerNonce=$db->findOne('trading_signal_real_provider_nonces',['provider_token_id'=>(int)$providerCred['id']]);$assert(strlen((string)($providerNonce['nonce_hash']??''))===64&&!str_contains(json_encode($providerNonce),$nonce),'provider nonce stored only as SHA-256');
$throws(fn()=>$gateway->providerHeartbeat($raw,$signed,'127.0.0.1'),'provider replay blocked');

$event=['event_uuid'=>'evt-2.1.0-open-001','sequence_no'=>1,'event_type'=>'open','provider_position_ref'=>'provider-pos-001','symbol'=>'EURUSD','side'=>'buy','volume'=>0.1,'price'=>1.1000,'stop_loss'=>1.0900,'take_profit'=>1.1200,'occurred_at'=>$now];
$eventRaw=$json($event);$eventHeaders=$headers('event',$providerCred['token'],$providerCred['secret'],$eventRaw,'provider-event-'.bin2hex(random_bytes(8)));$accepted=$gateway->ingestProviderEvent($eventRaw,$eventHeaders,'127.0.0.1');$assert(($accepted['real_jobs_created']??0)===1,'provider event creates one real job');
$job=$db->findOne('trading_signal_real_jobs',['event_id'=>(int)$accepted['event_id'],'subscription_id'=>$subscriptionId]);$decision=json_decode((string)($job['risk_decision_json']??''),true);$assert(($job['status']??'')==='pending'&&strlen((string)($job['idempotency_key_hash']??''))===64,'real job queued with DB idempotency hash');$assert(is_array($decision)&&array_key_exists('allowed',$decision)&&$decision['allowed']===true,'risk_decision preserves associative keys');

$attestation=['execution_mode'=>'real_terminal','real_money_enabled'=>true,'real_account_verified'=>true,'account_masked'=>'12345678','server_masked'=>'Broker-Real','hostname'=>'subscriber-vps','agent_version'=>'2.1.0-smoke'];
$claimRaw=$json($attestation);$claimHeaders=$headers('claim',$agentCred['token'],$agentCred['secret'],$claimRaw,'agent-claim-'.bin2hex(random_bytes(8)));$claimed=$real->claimAgentJob($claimRaw,$claimHeaders,'127.0.0.2');$assert((int)($claimed['job_id']??0)>0&&!empty($claimed['terminal_command_key']),'real agent claims queued job');$assert(isset($claimed['risk_decision']['allowed'])&&$claimed['risk_decision']['allowed']===true,'claim returns associative risk_decision');
$processing=$db->findOne('trading_signal_real_jobs',['id'=>(int)$claimed['job_id']]);$assert(!str_contains(json_encode($processing),(string)$claimed['terminal_command_key']),'terminal command key stored only as hash');

$result=$attestation+['status'=>'real_executed','terminal_command_key'=>$claimed['terminal_command_key'],'local_position_ref'=>'local-pos-001','terminal_ticket_masked'=>'123456789','terminal_platform'=>'mt5','symbol'=>'EURUSD','side'=>'buy','volume'=>(float)$claimed['calculated_volume'],'price'=>1.1001,'requested_price'=>1.1000,'slippage_points'=>1,'client_execution_ref'=>'client-exec-001'];
$submitPayload=['job_id'=>(int)$claimed['job_id'],'result'=>$result,'agent'=>$attestation];$submitRaw=$json($submitPayload);$submitHeaders=$headers('submit',$agentCred['token'],$agentCred['secret'],$submitRaw,'agent-submit-'.bin2hex(random_bytes(8)));$submitted=$real->submitAgentResult($submitRaw,$submitHeaders,'127.0.0.2');$assert(!empty($submitted['ok'])&&($submitted['status']??'')==='real_executed','real execution result accepted');
$storedJob=$db->findOne('trading_signal_real_jobs',['id'=>(int)$claimed['job_id']]);$report=$db->findOne('trading_signal_real_execution_reports',['job_id'=>(int)$claimed['job_id']]);$assert(($storedJob['status']??'')==='success'&&is_array($report),'immutable execution report created');$assert(!str_contains((string)($storedJob['result_json']??''),(string)$claimed['terminal_command_key'])&&!str_contains((string)($report['result_json']??''),(string)$claimed['terminal_command_key']),'terminal command key excluded from persisted JSON');
$position=$db->findOne('trading_signal_real_position_map',['subscription_id'=>$subscriptionId,'provider_position_ref'=>'provider-pos-001']);$assert(($position['status']??'')==='open','provider position mapped to subscriber position');

$reconcile=$attestation+['balance'=>1000,'equity'=>1000,'positions'=>[['provider_position_ref'=>'provider-pos-001','volume'=>(float)$claimed['calculated_volume']],['manual_position'=>true,'symbol'=>'XAUUSD','volume'=>0.01]]];$reconcileRaw=$json($reconcile);$reconcileHeaders=$headers('reconcile',$agentCred['token'],$agentCred['secret'],$reconcileRaw,'agent-reconcile-'.bin2hex(random_bytes(8)));$reconciled=$real->reconcileAgentState($reconcileRaw,$reconcileHeaders,'127.0.0.2');$assert(($reconciled['status']??'')==='clean'&&(int)($reconciled['manual_positions_protected']??0)===1,'manual position protected during reconciliation');

$real->setSwitch(['scope'=>'agent','scope_ref_id'=>(int)$agentCred['id'],'state'=>'paused','reason'=>'2.1.0 test agent kill-switch','changed_by'=>'test']);
$event2=['event_uuid'=>'evt-2.1.0-open-002','sequence_no'=>2,'event_type'=>'open','provider_position_ref'=>'provider-pos-002','symbol'=>'EURUSD','side'=>'buy','volume'=>0.1,'price'=>1.1010,'occurred_at'=>$now];$event2Raw=$json($event2);$accepted2=$gateway->ingestProviderEvent($event2Raw,$headers('event',$providerCred['token'],$providerCred['secret'],$event2Raw,'provider-event-'.bin2hex(random_bytes(8))),'127.0.0.1');$assert(($accepted2['real_jobs_created']??0)===1,'second provider event queued before agent claim');
$claim2Raw=$json($attestation);$claim2=$real->claimAgentJob($claim2Raw,$headers('claim',$agentCred['token'],$agentCred['secret'],$claim2Raw,'agent-claim-'.bin2hex(random_bytes(8))),'127.0.0.2');$assert((int)($claim2['job_id']??0)===0,'agent-level pause blocks real job claim');$job2=$db->findOne('trading_signal_real_jobs',['event_id'=>(int)$accepted2['event_id'],'subscription_id'=>$subscriptionId]);$assert(($job2['status']??'')==='skipped'&&str_contains((string)($job2['last_error']??''),'kill-switch'),'blocked job skipped with kill-switch reason');

$lifecycle=new \Enix\Services\Trading\TradingSignalSubscriptionLifecycleService($db,$tmp);$lifecycle->requestCancellation($subscriptionId,42,true);
$closeEvent=$db->findOne('trading_signal_real_provider_events',['event_uuid'=>'lifecycle-close-'.$subscriptionId.'-'.(int)$position['id']]);$assert(is_array($closeEvent)&&($closeEvent['event_type']??'')==='close','close_on_unsubscribe creates safe close event');
$closeJob=$db->findOne('trading_signal_real_jobs',['subscription_id'=>$subscriptionId,'event_id'=>(int)$closeEvent['id']]);$assert(is_array($closeJob)&&($closeJob['status']??'')==='pending','close_on_unsubscribe queues safe close job');

echo "TRADING SIGNALS REAL-ONLY 2.1.0 SMOKE: PASS\n";
