<?php
namespace Enix\Services\Trading;

use Enix\Database\DatabaseInterface;
use RuntimeException;
use Throwable;

/**
 * Enix Platform 2.1.0 controlled real-copy contour for proprietary Enix Platform Signals.
 *
 * There is no MQL5 integration. A subscriber runs a local MT4/MT5 terminal
 * agent on their own VPS. CMS stores only HMAC token hashes, encrypted HMAC
 * secrets, masked account/server identifiers and execution audit rows.
 * Broker passwords never enter CMS.
 *
 * Real execution is operational only when ALL independent gates pass:
 * global admin gate, strategy gate, paid subscription lifecycle, active user
 * consent, active risk profile, active local token and real-account attestation.
 */
final class TradingSignalRealCopyService
{
    public const REAL_MONEY_SUPPORTED = true;
    public const EXECUTION_MODE = 'real_terminal';
    public const AGENT_KINDS = ['mt5_real','mt4_real'];
    public const EVENT_TYPES = ['open','modify','close'];
    public const SWITCH_STATES = ['active','paused','blocked'];
    public const POLICY_VERSION = '2.1.0-real-only';

    private DatabaseInterface $db;
    private string $rootDir;
    private TradingSecretVault $vault;

    public function __construct(DatabaseInterface $db,string $rootDir)
    {
        $this->db=$db;$this->rootDir=rtrim($rootDir,'/\\');$this->vault=new TradingSecretVault($this->rootDir);
    }

    public static function agentHeartbeatPath():string{return '/api/trading/signals/real/v1/agents/heartbeat';}
    public static function agentClaimPath():string{return '/api/trading/signals/real/v1/agents/jobs/claim';}
    public static function agentSubmitPath():string{return '/api/trading/signals/real/v1/agents/jobs/submit';}
    public static function agentFailPath():string{return '/api/trading/signals/real/v1/agents/jobs/fail';}
    public static function agentReconcilePath():string{return '/api/trading/signals/real/v1/agents/reconcile';}

    /** @return array<string,mixed> */
    public function dashboard():array
    {
        return [
            'signal_real_supported'=>self::REAL_MONEY_SUPPORTED,
            'signal_real_execution_mode'=>self::EXECUTION_MODE,
            'signal_real_agent_stale_seconds'=>180,
            'signal_real_settings'=>$this->settings(),
            'signal_real_provider_events'=>$this->safeFindAll('trading_signal_real_provider_events',[],['order'=>'id DESC','limit'=>100]),
            'signal_real_execution_reports'=>$this->safeFindAll('trading_signal_real_execution_reports',[],['order'=>'id DESC','limit'=>100]),
            'signal_real_audit_log'=>$this->safeFindAll('trading_signal_real_audit_log',[],['order'=>'id DESC','limit'=>100]),
            'signal_real_agent_tokens'=>array_map(fn(array $r):array=>$this->decorateToken($r),$this->safeFindAll('trading_signal_real_agent_tokens',[],['order'=>'id DESC','limit'=>100])),
            'signal_real_risk_profiles'=>$this->safeFindAll('trading_signal_real_risk_profiles',[],['order'=>'id DESC','limit'=>100]),
            'signal_real_consents'=>$this->safeFindAll('trading_signal_real_consents',[],['order'=>'id DESC','limit'=>100]),
            'signal_real_jobs'=>$this->safeFindAll('trading_signal_real_jobs',[],['order'=>'id DESC','limit'=>100]),
            'signal_real_positions'=>$this->safeFindAll('trading_signal_real_position_map',[],['order'=>'id DESC','limit'=>100]),
            'signal_real_logs'=>$this->safeFindAll('trading_signal_real_execution_logs',[],['order'=>'id DESC','limit'=>100]),
            'signal_real_risk_events'=>$this->safeFindAll('trading_signal_real_risk_events',[],['order'=>'id DESC','limit'=>100]),
            'signal_real_switches'=>$this->safeFindAll('trading_signal_real_switches',[],['order'=>'id DESC','limit'=>100]),
            'signal_real_reconciliations'=>$this->safeFindAll('trading_signal_real_reconciliations',[],['order'=>'id DESC','limit'=>100]),
            'signal_real_discrepancies'=>$this->safeFindAll('trading_signal_real_discrepancies',[],['order'=>'id DESC','limit'=>100]),
            'signal_real_downloads'=>$this->downloads(),
        ];
    }

    /** @return array<string,mixed> */
    public function settings():array
    {
        $rows=$this->safeFindAll('trading_signal_real_settings',[],['order'=>'id DESC','limit'=>1]);
        return $rows[0]??['id'=>0,'global_enabled'=>0,'beta_mode'=>1,'policy_version'=>self::POLICY_VERSION,'updated_by'=>'','updated_at'=>''];
    }

    /** @param array<string,mixed> $input */
    public function saveGlobalSettings(array $input):int
    {
        $row=['global_enabled'=>!empty($input['global_enabled'])?1:0,'beta_mode'=>array_key_exists('beta_mode',$input)?(!empty($input['beta_mode'])?1:0):1,'policy_version'=>substr(trim((string)($input['policy_version']??self::POLICY_VERSION)),0,64)?:self::POLICY_VERSION,'updated_by'=>substr(trim((string)($input['updated_by']??'admin')),0,191),'updated_at'=>$this->now()];
        $existing=$this->settings();if((int)($existing['id']??0)>0){$this->db->update('trading_signal_real_settings',$row,['id'=>(int)$existing['id']]);return (int)$existing['id'];}
        return $this->db->insert('trading_signal_real_settings',$row);
    }

    public function setProductRealCopyAllowed(int $productId,bool $allowed):void
    {
        $product=$this->requirePublishedProduct($productId);$this->db->update('trading_signal_products',['real_copy_allowed'=>$allowed?1:0,'updated_at'=>$this->now()],['id'=>(int)$product['id']]);
    }

    /** @param array<string,mixed> $input */
    public function setSwitch(array $input):int
    {
        $scope=$this->enum((string)($input['scope']??'global'),['global','product','subscription','agent'],'global');$ref=$scope==='global'?0:max(0,(int)($input['scope_ref_id']??0));$state=$this->enum((string)($input['state']??'blocked'),self::SWITCH_STATES,'blocked');
        return $this->db->insert('trading_signal_real_switches',['scope'=>$scope,'scope_ref_id'=>$ref,'state'=>$state,'reason'=>substr(trim((string)($input['reason']??'')),0,512),'changed_by'=>substr(trim((string)($input['changed_by']??'admin')),0,191),'created_at'=>$this->now()]);
    }

    /** @param array<string,mixed> $input */
    public function saveRiskProfile(array $input):int
    {
        $subscriptionId=(int)($input['subscription_id']??0);$this->requireActiveSubscription($subscriptionId);$symbols=$this->normalizeSymbols($input['allowed_symbols']??$input['allowed_symbols_json']??[]);
        $row=['subscription_id'=>$subscriptionId,'multiplier'=>max(0.0001,min(100,(float)($input['multiplier']??1))),'deposit_load_percent'=>max(1,min(100,(float)($input['deposit_load_percent']??25))),'max_volume'=>max(0.0001,min(100000,(float)($input['max_volume']??0.1))),'max_open_positions'=>max(1,min(1000,(int)($input['max_open_positions']??3))),'max_daily_loss'=>max(0,(float)($input['max_daily_loss']??0)),'max_daily_loss_percent'=>max(0,min(100,(float)($input['max_daily_loss_percent']??0))),'max_drawdown_percent'=>max(0,min(100,(float)($input['max_drawdown_percent']??0))),'stop_if_equity_below'=>max(0,(float)($input['stop_if_equity_below']??0)),'max_slippage_points'=>max(0,(float)($input['max_slippage_points']??30)),'copy_stop_levels'=>array_key_exists('copy_stop_levels',$input)?(!empty($input['copy_stop_levels'])?1:0):1,'allowed_symbols_json'=>json_encode($symbols,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),'close_on_unsubscribe'=>!empty($input['close_on_unsubscribe'])?1:0,'copy_only_new_positions'=>array_key_exists('copy_only_new_positions',$input)?(!empty($input['copy_only_new_positions'])?1:0):1,'protect_manual_positions'=>array_key_exists('protect_manual_positions',$input)?(!empty($input['protect_manual_positions'])?1:0):1,'status'=>$this->enum((string)($input['status']??'paused'),['active','paused'],'paused'),'updated_at'=>$this->now()];
        $existing=$this->safeFindOne('trading_signal_real_risk_profiles',['subscription_id'=>$subscriptionId]);if($existing){$this->db->update('trading_signal_real_risk_profiles',$row,['id'=>(int)$existing['id']]);return (int)$existing['id'];}$row['created_at']=$this->now();return $this->db->insert('trading_signal_real_risk_profiles',$row);
    }

    /** @param array<string,mixed> $input */
    public function recordConsentForUser(int $userId,int $subscriptionId,array $input,string $ip='',string $userAgent=''):int
    {
        $this->requireOwnedSubscription($subscriptionId,$userId);$this->assertGlobalAndProductEnabled($subscriptionId);
        foreach(['ack_automatic_execution','ack_loss_risk','ack_own_account','ack_no_profit_guarantee','ack_risk_settings'] as $field){if(empty($input[$field])){throw new RuntimeException('Не подтверждён обязательный пункт согласия: '.$field);}}
        foreach($this->safeFindAll('trading_signal_real_consents',['subscription_id'=>$subscriptionId,'user_id'=>$userId,'status'=>'active']) as $row){$this->db->update('trading_signal_real_consents',['status'=>'replaced','revoked_at'=>$this->now()],['id'=>(int)$row['id']]);}
        $evidence=['subscription_id'=>$subscriptionId,'user_id'=>$userId,'policy_version'=>self::POLICY_VERSION,'ack_automatic_execution'=>true,'ack_loss_risk'=>true,'ack_own_account'=>true,'ack_no_profit_guarantee'=>true,'ack_risk_settings'=>true,'created_at'=>$this->now()];
        return $this->db->insert('trading_signal_real_consents',['subscription_id'=>$subscriptionId,'user_id'=>$userId,'policy_version'=>self::POLICY_VERSION,'consent_hash'=>hash('sha256',json_encode($evidence,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)),'ip_hash'=>$ip!==''?hash('sha256',$ip):'','user_agent_hash'=>$userAgent!==''?hash('sha256',$userAgent):'','status'=>'active','created_at'=>$evidence['created_at'],'revoked_at'=>null]);
    }

    public function revokeConsentForUser(int $userId,int $subscriptionId):void
    {
        $this->requireOwnedSubscription($subscriptionId,$userId);foreach($this->safeFindAll('trading_signal_real_consents',['subscription_id'=>$subscriptionId,'user_id'=>$userId,'status'=>'active']) as $row){$this->db->update('trading_signal_real_consents',['status'=>'revoked','revoked_at'=>$this->now()],['id'=>(int)$row['id']]);}$this->setSwitch(['scope'=>'subscription','scope_ref_id'=>$subscriptionId,'state'=>'paused','reason'=>'Real-copy consent revoked','changed_by'=>'subscriber']);
    }

    /** Credentials are returned once. @param array<string,mixed> $input @return array<string,mixed> */
    public function issueAgentTokenForUser(int $userId,int $subscriptionId,array $input):array
    {
        $this->requireOwnedSubscription($subscriptionId,$userId);$this->assertOperationalSubscription($subscriptionId);$profile=$this->ensureRiskProfile($subscriptionId);if((string)($profile['status']??'')!=='active'){throw new RuntimeException('Сначала сохраните активный risk-профиль real-copy.');}
        $kind=$this->enum(strtolower(trim((string)($input['agent_kind']??''))),self::AGENT_KINDS,'');if($kind===''){throw new RuntimeException('Выберите MT4 или MT5 real-agent.');}if(empty($input['real_account_ack'])){throw new RuntimeException('Подтвердите подключение собственного реального торгового счёта.');}
        $platform=$kind==='mt5_real'?'mt5':'mt4';$token='sr_'.$this->base64Url(random_bytes(24));$secret=$this->base64Url(random_bytes(32));$now=$this->now();$id=$this->db->insert('trading_signal_real_agent_tokens',['subscription_id'=>$subscriptionId,'label'=>substr(trim((string)($input['label']??'Мой real-agent')),0,191),'agent_kind'=>$kind,'terminal_platform'=>$platform,'token_hash'=>hash('sha256',$token),'token_prefix'=>substr($token,0,14),'secret_cipher'=>$this->vault->encrypt($secret,'signal-real-agent-secret'),'status'=>'active','real_account_ack'=>1,'real_account_verified'=>0,'account_masked'=>'','server_masked'=>'','hostname'=>'','agent_version'=>'','last_ip'=>'','last_seen_at'=>null,'last_used_at'=>null,'created_at'=>$now,'revoked_at'=>null]);
        $this->log(0,$subscriptionId,0,'agent_token_issued','Выпущен real-agent token.',['agent_token_id'=>$id,'agent_kind'=>$kind]);
        return ['id'=>$id,'token'=>$token,'secret'=>$secret,'agent_kind'=>$kind,'terminal_platform'=>$platform,'execution_mode'=>self::EXECUTION_MODE,'real_money_enabled'=>true,'heartbeat_endpoint'=>self::agentHeartbeatPath(),'claim_endpoint'=>self::agentClaimPath(),'submit_endpoint'=>self::agentSubmitPath(),'fail_endpoint'=>self::agentFailPath(),'reconcile_endpoint'=>self::agentReconcilePath()];
    }

    public function revokeAgentTokenForUser(int $userId,int $subscriptionId,int $tokenId):void
    {
        $this->requireOwnedSubscription($subscriptionId,$userId);$token=$this->safeFindOne('trading_signal_real_agent_tokens',['id'=>$tokenId,'subscription_id'=>$subscriptionId]);if(!$token){throw new RuntimeException('Real-agent token не найден.');}$this->db->update('trading_signal_real_agent_tokens',['status'=>'revoked','revoked_at'=>$this->now()],['id'=>$tokenId]);$this->log(0,$subscriptionId,0,'agent_token_revoked','Real-agent token отозван.',['agent_token_id'=>$tokenId]);
    }

    /** @return array<int,array<string,string>> */
    public function downloads():array
    {
        return [
            ['title'=>'MT5 real-terminal agent','description'=>'Локальный агент для собственного реального MT5-счёта. Терминал заранее открыт пользователем на VPS.','file'=>'workers/signal_subscriber_mt5_real/EnixPlatform_Signals_MT5_Real_Terminal_Agent.zip'],
            ['title'=>'MT4 real-terminal bridge','description'=>'Python worker и локальный MQL4 EA для собственного реального MT4-счёта.','file'=>'workers/signal_subscriber_mt4_real/EnixPlatform_Signals_MT4_Real_Terminal_Bridge.zip'],
        ];
    }

    /** @return array<int,array<string,mixed>> */
    public function listForUser(int $userId):array
    {
        if($userId<=0){throw new RuntimeException('Требуется вход пользователя.');}
        $lifecycle=new TradingSignalSubscriptionLifecycleService($this->db,$this->rootDir);$out=[];
        foreach($this->safeFindAll('trading_signal_subscriptions',['user_id'=>$userId],['order'=>'id DESC']) as $row){$sid=(int)($row['id']??0);if($sid<=0){continue;}$lifecycle->refreshSubscriptionState($sid);$subscription=(array)($this->safeFindOne('trading_signal_subscriptions',['id'=>$sid])??[]);$product=(array)($this->safeFindOne('trading_signal_products',['id'=>(int)($subscription['product_id']??0)])??[]);$plan=(array)($this->safeFindOne('trading_signal_plans',['id'=>(int)($subscription['plan_id']??0)])??[]);$profile=(array)($this->safeFindOne('trading_signal_real_risk_profiles',['subscription_id'=>$sid])??[]);$out[]=array_merge($subscription,['product'=>$product,'plan'=>$plan,'real_risk_profile'=>$profile,'consent_active'=>$this->hasActiveConsent($sid),'real_agent_active'=>$this->hasActiveAgent($sid)]);}
        return $out;
    }

    /** @return array<string,mixed> */
    public function setupForUser(int $userId,int $subscriptionId):array
    {
        $subscription=$this->requireOwnedSubscription($subscriptionId,$userId);$profile=$this->ensureRiskProfile($subscriptionId);$consent=$this->latestActiveConsent($subscriptionId,$userId);$product=$this->safeFindOne('trading_signal_products',['id'=>(int)($subscription['product_id']??0)])??[];$plan=$this->safeFindOne('trading_signal_plans',['id'=>(int)($subscription['plan_id']??0)])??[];
        return ['subscription'=>array_merge($subscription,['product'=>$product,'plan'=>$plan]),'settings'=>$this->settings(),'product_real_copy_allowed'=>!empty($product['real_copy_allowed']),'risk_profile'=>$this->decorateRiskProfile($profile),'consent_active'=>is_array($consent),'agent_tokens'=>array_map(fn(array $r):array=>$this->decorateToken($r),$this->safeFindAll('trading_signal_real_agent_tokens',['subscription_id'=>$subscriptionId],['order'=>'id DESC'])),'downloads'=>$this->downloads(),'real_money_supported'=>true,'execution_notice'=>'Реальные сделки выполняются локальным агентом на вашем VPS только после явных разрешений и согласия.'];
    }

    /** Called after provider read-only event was accepted. */
    public function fanoutAcceptedProviderEvent(int $eventId):int
    {
        try{$settings=$this->settings();if(empty($settings['global_enabled'])){return 0;}$event=$this->safeFindOne('trading_signal_real_provider_events',['id'=>$eventId]);if(!$event){return 0;}$product=$this->safeFindOne('trading_signal_products',['id'=>(int)$event['product_id']]);if(!$product||empty($product['real_copy_allowed'])){return 0;}$lifecycle=new TradingSignalSubscriptionLifecycleService($this->db,$this->rootDir);$created=0;foreach($lifecycle->eligibleSubscriptionsForEvent((int)$event['product_id'],(string)$event['event_type']) as $subscription){$sid=(int)($subscription['id']??0);if($sid<=0||!$this->hasActiveConsent($sid)||!$this->hasActiveAgent($sid)){continue;}if($this->safeFindOne('trading_signal_real_jobs',['subscription_id'=>$sid,'event_id'=>$eventId])){continue;}$profile=$this->ensureRiskProfile($sid);if((string)($event['event_type']??'')==='open'&&!empty($profile['copy_only_new_positions'])&&(strtotime((string)($event['created_at']??''))?:0)<(strtotime((string)($profile['created_at']??''))?:0)){continue;}$decision=$this->riskDecision($sid,$event);$status=!empty($decision['allowed'])?'pending':'skipped';$idempotency=hash('sha256',$sid.'|'.(string)($event['event_uuid']??$eventId).'|'.(string)($event['event_type']??''));$jobId=$this->db->insert('trading_signal_real_jobs',['subscription_id'=>$sid,'event_id'=>$eventId,'idempotency_key_hash'=>$idempotency,'status'=>$status,'attempts'=>0,'claimed_by_agent_token_id'=>0,'terminal_command_key_hash'=>'','calculated_volume'=>(float)($decision['calculated_volume']??0),'risk_decision_json'=>json_encode($decision,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),'lease_expires_at'=>null,'available_at'=>$this->now(),'result_json'=>null,'last_error'=>$status==='skipped'?(string)($decision['reason']??'Risk Engine blocked real job'):'','created_at'=>$this->now(),'updated_at'=>$this->now()]);$this->log($jobId,$sid,$eventId,$status==='pending'?'queued':'risk_blocked',$status==='pending'?'Real-copy job поставлен в очередь.':'Real-copy job заблокирован Risk Engine.',$decision);$created++;}return $created;}catch(Throwable $e){error_log('Enix Platform real-copy fanout failed: '.$e->getMessage());$this->audit('system',0,'fanout_failed','Ошибка fanout real-copy.',['event_id'=>$eventId,'error'=>$e->getMessage()]);return 0;}
    }

    /** @return array<string,mixed> */
    public function agentHeartbeat(string $raw,array $headers,string $ip=''):array
    {
        $agent=$this->verifySignedRequest($raw,$headers,'heartbeat');$payload=json_decode($raw!==''?$raw:'{}',true);if(!is_array($payload)){$payload=[];}$this->attestRealAccount($agent,$payload);$this->updateHeartbeat($agent,$payload,$ip);return ['ok'=>true,'agent_token_id'=>(int)$agent['id'],'subscription_id'=>(int)$agent['subscription_id'],'execution_mode'=>self::EXECUTION_MODE,'real_money_enabled'=>true];
    }

    /** @return array<string,mixed> */
    public function claimAgentJob(string $raw,array $headers,string $ip=''):array
    {
        $agent=$this->verifySignedRequest($raw,$headers,'claim');$payload=json_decode($raw!==''?$raw:'{}',true);if(!is_array($payload)){$payload=[];}$this->attestRealAccount($agent,$payload);$this->updateHeartbeat($agent,$payload,$ip);$this->releaseExpiredJobs();$sid=(int)$agent['subscription_id'];$jobs=$this->safeFindAll('trading_signal_real_jobs',['subscription_id'=>$sid,'status'=>'pending'],['order'=>'available_at ASC, id ASC','limit'=>20]);foreach($jobs as $job){if((strtotime((string)($job['available_at']??''))?:0)>time()){continue;}$event=$this->safeFindOne('trading_signal_real_provider_events',['id'=>(int)$job['event_id']]);if(!$event){$this->skipJob((int)$job['id'],'Событие поставщика отсутствует.');continue;}try{if((string)($event['event_type']??'')==='close'){$this->assertCloseJobAllowed($sid);}else{$this->assertOperationalSubscription($sid,(int)$agent['id']);}}catch(Throwable $e){$this->skipJob((int)$job['id'],$e->getMessage());continue;}$command=$this->base64Url(random_bytes(24));$this->db->update('trading_signal_real_jobs',['status'=>'processing','attempts'=>((int)($job['attempts']??0))+1,'claimed_by_agent_token_id'=>(int)$agent['id'],'terminal_command_key_hash'=>hash('sha256',$command),'lease_expires_at'=>date('Y-m-d H:i:s',time()+120),'updated_at'=>$this->now()],['id'=>(int)$job['id']]);$profile=$this->ensureRiskProfile($sid);$this->log((int)$job['id'],$sid,(int)$event['id'],'claimed','Real-copy job выдан локальному terminal-agent.',['agent_kind'=>(string)$agent['agent_kind'],'ip'=>$ip]);return ['job_id'=>(int)$job['id'],'execution_mode'=>self::EXECUTION_MODE,'agent_kind'=>(string)$agent['agent_kind'],'real_money_enabled'=>true,'terminal_command_key'=>$command,'required_action'=>'real_'.(string)$event['event_type'],'event'=>$this->publicEventForProfile($event,$profile),'calculated_volume'=>(float)($job['calculated_volume']??0),'copy_settings'=>$this->publicCopySettings($profile),'risk_decision'=>$this->jsonValue((string)($job['risk_decision_json']??''))];}return ['job_id'=>0,'execution_mode'=>self::EXECUTION_MODE,'agent_kind'=>(string)$agent['agent_kind'],'real_money_enabled'=>true,'message'=>'Нет доступных real-copy заданий.'];
    }

    /** @return array<string,mixed> */
    public function submitAgentResult(string $raw,array $headers,string $ip=''):array
    {
        $agent=$this->verifySignedRequest($raw,$headers,'submit');$payload=json_decode($raw,true);if(!is_array($payload)){throw new RuntimeException('Результат real-agent должен быть JSON.');}$job=$this->requireProcessingJob((int)($payload['job_id']??0),(int)$agent['subscription_id'],(int)$agent['id']);$result=(array)($payload['result']??[]);$this->validateCommandKey($job,$result);$this->attestRealAccount($agent,$result);$event=$this->safeFindOne('trading_signal_real_provider_events',['id'=>(int)$job['event_id']]);if(!$event){throw new RuntimeException('Событие real-copy job отсутствует.');}$status=$this->enum((string)($result['status']??'real_executed'),['real_executed','skipped'],'real_executed');if($status==='real_executed'){$this->applyPositionMap((int)$job['subscription_id'],$event,$result);}$this->observeSlippage((int)$job['subscription_id'],$event,$result);$this->db->update('trading_signal_real_jobs',['status'=>$status==='real_executed'?'success':'skipped','lease_expires_at'=>null,'result_json'=>json_encode($this->sanitizeAgentResult($result),JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),'updated_at'=>$this->now()],['id'=>(int)$job['id']]);$sanitized=$this->sanitizeAgentResult($result);if(!$this->safeFindOne('trading_signal_real_execution_reports',['job_id'=>(int)$job['id']])){$this->db->insert('trading_signal_real_execution_reports',['job_id'=>(int)$job['id'],'subscription_id'=>(int)$job['subscription_id'],'event_id'=>(int)$event['id'],'agent_token_id'=>(int)$agent['id'],'event_uuid'=>(string)($event['event_uuid']??''),'action'=>(string)($event['event_type']??''),'status'=>$status,'client_execution_ref'=>substr(trim((string)($result['client_execution_ref']??'')),0,191),'terminal_ticket_masked'=>$this->mask((string)($result['terminal_ticket_masked']??'')),'result_hash'=>hash('sha256',json_encode($sanitized,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)),'result_json'=>json_encode($sanitized,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),'created_at'=>$this->now()]);}$this->updateHeartbeat($agent,(array)($payload['agent']??[]),$ip);$this->log((int)$job['id'],(int)$job['subscription_id'],(int)$event['id'],$status,'Real-terminal agent сообщил результат торговой команды.',$this->sanitizeAgentResult($result));return ['ok'=>true,'job_id'=>(int)$job['id'],'status'=>$status,'execution_mode'=>self::EXECUTION_MODE,'real_money_enabled'=>true];
    }

    /** @return array<string,mixed> */
    public function reportAgentFailure(string $raw,array $headers,string $ip=''):array
    {
        $agent=$this->verifySignedRequest($raw,$headers,'fail');$payload=json_decode($raw,true);if(!is_array($payload)){throw new RuntimeException('Отчёт real-agent должен быть JSON.');}$job=$this->requireProcessingJob((int)($payload['job_id']??0),(int)$agent['subscription_id'],(int)$agent['id']);$attempts=(int)($job['attempts']??0);$status=$attempts>=5?'failed':'pending';$available=$status==='pending'?date('Y-m-d H:i:s',time()+min(300,15*(2**max(0,$attempts-1)))):$this->now();$message=substr(trim((string)($payload['message']??'Ошибка real-agent.')),0,2000);$this->db->update('trading_signal_real_jobs',['status'=>$status,'available_at'=>$available,'lease_expires_at'=>null,'last_error'=>$message,'updated_at'=>$this->now()],['id'=>(int)$job['id']]);$this->log((int)$job['id'],(int)$job['subscription_id'],(int)$job['event_id'],'fail',$message,['attempts'=>$attempts,'next_status'=>$status]);$this->updateHeartbeat($agent,(array)($payload['agent']??[]),$ip);return ['ok'=>true,'job_id'=>(int)$job['id'],'status'=>$status];
    }

    /** @return array<string,mixed> */
    public function reconcileAgentState(string $raw,array $headers,string $ip=''):array
    {
        $agent=$this->verifySignedRequest($raw,$headers,'reconcile');$payload=json_decode($raw,true);if(!is_array($payload)){throw new RuntimeException('Reconciliation real-agent должен быть JSON.');}$this->attestRealAccount($agent,$payload);$this->updateHeartbeat($agent,(array)($payload['agent']??[]),$ip);$sid=(int)$agent['subscription_id'];$profile=$this->ensureRiskProfile($sid);$protectManual=!empty($profile['protect_manual_positions']);
        $expected=[];foreach($this->safeFindAll('trading_signal_real_position_map',['subscription_id'=>$sid,'status'=>'open']) as $row){$expected[(string)$row['provider_position_ref']]=$row;}
        $reported=[];$manualProtected=0;foreach((array)($payload['positions']??[]) as $row){if(!is_array($row)){continue;}$ref=trim((string)($row['provider_position_ref']??''));$manual=!empty($row['manual_position'])||$ref==='';if($manual&&$protectManual){$manualProtected++;continue;}if($ref!==''){$reported[$ref]=$row;}elseif(!$protectManual){$reported['manual:'.count($reported)]=$row;}}
        $diff=[];foreach($expected as $ref=>$row){if(!isset($reported[$ref])){$diff[]=['provider_position_ref'=>$ref,'type'=>'missing_on_terminal'];continue;}if(abs((float)$row['volume']-(float)($reported[$ref]['volume']??0))>0.000001){$diff[]=['provider_position_ref'=>$ref,'type'=>'volume_mismatch','expected'=>(float)$row['volume'],'reported'=>(float)($reported[$ref]['volume']??0)];}}
        foreach($reported as $ref=>$row){if(!isset($expected[$ref])){$diff[]=['provider_position_ref'=>$ref,'type'=>'unexpected_terminal_position'];}}
        $status=$diff?'discrepancy':'clean';$rid=$this->db->insert('trading_signal_real_reconciliations',['subscription_id'=>$sid,'agent_token_id'=>(int)$agent['id'],'status'=>$status,'expected_positions'=>count($expected),'reported_positions'=>count($reported),'discrepancies_count'=>count($diff),'manual_positions_protected'=>$manualProtected,'balance'=>max(0,(float)($payload['balance']??0)),'equity'=>max(0,(float)($payload['equity']??0)),'details_json'=>json_encode($diff,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),'created_at'=>$this->now()]);
        foreach($diff as $row){$this->db->insert('trading_signal_real_discrepancies',['reconciliation_id'=>$rid,'subscription_id'=>$sid,'provider_position_ref'=>(string)($row['provider_position_ref']??''),'discrepancy_type'=>(string)($row['type']??'unknown'),'details_json'=>json_encode($row,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),'status'=>'open','created_at'=>$this->now()]);}
        if($diff){$this->setSwitch(['scope'=>'subscription','scope_ref_id'=>$sid,'state'=>'paused','reason'=>'Real-copy reconciliation discrepancy','changed_by'=>'reconciliation']);}$financial=$this->evaluateFinancialLimits($sid,0);$this->log(0,$sid,0,'reconcile_'.$status,'Real-copy reconciliation завершён.',['reconciliation_id'=>$rid,'discrepancies_count'=>count($diff),'manual_positions_protected'=>$manualProtected,'financial_risk'=>$financial]);return ['ok'=>true,'id'=>$rid,'status'=>$status,'discrepancies_count'=>count($diff),'manual_positions_protected'=>$manualProtected,'financial_risk'=>$financial];
    }

    public function evaluateStaleAgents(int $staleSeconds=180):int{$staleSeconds=max(30,$staleSeconds);$count=0;$now=time();foreach($this->safeFindAll('trading_signal_real_agent_tokens',['status'=>'active']) as $agent){$created=strtotime((string)($agent['created_at']??''))?:$now;$last=strtotime((string)($agent['last_seen_at']??$agent['last_used_at']??''))?:$created;if($now-$last<=$staleSeconds){continue;}$sid=(int)($agent['subscription_id']??0);if($sid<=0){continue;}$latest=$this->safeFindAll('trading_signal_real_switches',['scope'=>'subscription','scope_ref_id'=>$sid],['order'=>'id DESC','limit'=>1]);if($latest&&($latest[0]['state']??'')==='paused'&&($latest[0]['reason']??'')==='Real-agent heartbeat stale. Manual review required.'){continue;}$this->setSwitch(['scope'=>'subscription','scope_ref_id'=>$sid,'state'=>'paused','reason'=>'Real-agent heartbeat stale. Manual review required.','changed_by'=>'real-health-2.1.0']);$this->financialLimitBlocked($sid,0,'agent_stale','Real-agent heartbeat просрочен.',['agent_token_id'=>(int)$agent['id'],'stale_seconds'=>$now-$last],false);$count++;}return $count;}

    /** Queue close commands for mapped positions when an ended subscription explicitly requested it. */
    public function enqueueCloseOnUnsubscribe(int $sid,string $reason='subscription_ended'):int
    {
        $profile=$this->ensureRiskProfile($sid);if(empty($profile['close_on_unsubscribe'])){return 0;}$sub=$this->safeFindOne('trading_signal_subscriptions',['id'=>$sid]);if(!$sub){return 0;}$created=0;foreach($this->safeFindAll('trading_signal_real_position_map',['subscription_id'=>$sid,'status'=>'open']) as $map){$uuid='lifecycle-close-'.$sid.'-'.(int)$map['id'];$event=$this->safeFindOne('trading_signal_real_provider_events',['event_uuid'=>$uuid]);if(!$event){$eventId=$this->db->insert('trading_signal_real_provider_events',['product_id'=>(int)($sub['product_id']??0),'provider_token_id'=>0,'event_uuid'=>$uuid,'sequence_no'=>0,'event_type'=>'close','provider_position_ref'=>(string)$map['provider_position_ref'],'symbol'=>(string)$map['symbol'],'side'=>(string)$map['side'],'volume'=>(float)$map['volume'],'price'=>(float)$map['current_price'],'stop_loss'=>0,'take_profit'=>0,'occurred_at'=>$this->now(),'payload_json'=>json_encode(['source'=>'subscription_lifecycle','reason'=>$reason],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),'status'=>'accepted','created_at'=>$this->now()]);}else{$eventId=(int)$event['id'];}if($this->safeFindOne('trading_signal_real_jobs',['subscription_id'=>$sid,'event_id'=>$eventId])){continue;}$decision=$this->riskDecision($sid,(array)$this->safeFindOne('trading_signal_real_provider_events',['id'=>$eventId]));$this->db->insert('trading_signal_real_jobs',['subscription_id'=>$sid,'event_id'=>$eventId,'idempotency_key_hash'=>hash('sha256',$sid.'|'.$uuid.'|close'),'status'=>'pending','attempts'=>0,'claimed_by_agent_token_id'=>0,'terminal_command_key_hash'=>'','calculated_volume'=>(float)($decision['calculated_volume']??(float)$map['volume']),'risk_decision_json'=>json_encode($decision,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),'lease_expires_at'=>null,'available_at'=>$this->now(),'result_json'=>null,'last_error'=>'','created_at'=>$this->now(),'updated_at'=>$this->now()]);$created++;}$this->audit('subscription',$sid,'close_on_unsubscribe_queued','Сформированы команды безопасного закрытия после завершения подписки.',['reason'=>$reason,'jobs_created'=>$created]);return $created;
    }

    private function audit(string $scopeType,int $scopeId,string $eventType,string $message,array $details=[]):void{try{$json=json_encode($details,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);$this->db->insert('trading_signal_real_audit_log',['scope_type'=>$scopeType,'scope_ref_id'=>$scopeId,'event_type'=>$eventType,'message'=>$message,'details_hash'=>hash('sha256',(string)$json),'details_json'=>$json,'created_at'=>$this->now()]);}catch(Throwable $e){error_log('Enix Platform real-copy audit failed: '.$e->getMessage());}}

    public function releaseExpiredJobs():int{$count=0;foreach($this->safeFindAll('trading_signal_real_jobs',['status'=>'processing']) as $job){if((strtotime((string)($job['lease_expires_at']??''))?:0)>time()){continue;}$this->db->update('trading_signal_real_jobs',['status'=>'pending','lease_expires_at'=>null,'available_at'=>$this->now(),'last_error'=>'Lease real-agent истёк. Задание возвращено в очередь.','updated_at'=>$this->now()],['id'=>(int)$job['id']]);$count++;}return $count;}
    public function pruneNonces():int{$count=0;foreach($this->safeFindAll('trading_signal_real_nonces') as $row){if((strtotime((string)($row['expires_at']??''))?:0)<time()){$count+=$this->db->delete('trading_signal_real_nonces',['id'=>(int)$row['id']]);}}return $count;}

    /** @return array<string,mixed> */
    private function verifySignedRequest(string $raw,array $headers,string $scope):array
    {
        $token=trim((string)($headers['token']??''));$ts=(int)($headers['timestamp']??0);$nonce=trim((string)($headers['nonce']??''));$signature=trim((string)($headers['signature']??''));if($token===''||$ts<=0||$nonce===''||$signature===''){throw new RuntimeException('Не заполнены HMAC-заголовки real-agent.');}if(abs(time()-$ts)>300){throw new RuntimeException('Timestamp real-agent просрочен.');}$row=$this->safeFindOne('trading_signal_real_agent_tokens',['token_hash'=>hash('sha256',$token),'status'=>'active']);if(!$row){throw new RuntimeException('Real-agent token не найден или отозван.');}$nonceHash=hash('sha256',$nonce);if($this->safeFindOne('trading_signal_real_nonces',['agent_token_id'=>(int)$row['id'],'nonce_hash'=>$nonceHash])){throw new RuntimeException('Повтор real-agent nonce заблокирован.');}$secret=$this->vault->decrypt((string)$row['secret_cipher'],'signal-real-agent-secret');$expected=hash_hmac('sha256',$scope."\n".$ts."\n".$nonce."\n".$raw,$secret);if(!hash_equals($expected,$signature)){throw new RuntimeException('Некорректная HMAC-подпись real-agent.');}$this->db->insert('trading_signal_real_nonces',['agent_token_id'=>(int)$row['id'],'scope'=>$scope,'nonce_hash'=>$nonceHash,'expires_at'=>date('Y-m-d H:i:s',time()+600),'created_at'=>$this->now()]);return $row;
    }

    /** @param array<string,mixed> $agent @param array<string,mixed> $payload */
    private function attestRealAccount(array $agent,array $payload):void
    {
        if(empty($agent['real_account_ack'])){throw new RuntimeException('Real-agent token не имеет обязательного подтверждения счёта.');}if(($payload['execution_mode']??'')!==self::EXECUTION_MODE||($payload['real_money_enabled']??null)!==true||($payload['real_account_verified']??null)!==true){throw new RuntimeException('Real-agent обязан повторно подтвердить реальный счёт и execution_mode=real_terminal.');}$account=$this->mask((string)($payload['account_masked']??''));$server=$this->mask((string)($payload['server_masked']??''));if($account===''||$server===''){throw new RuntimeException('Real-agent не передал маскированные account/server.');}$this->db->update('trading_signal_real_agent_tokens',['real_account_verified'=>1,'account_masked'=>$account,'server_masked'=>$server,'last_used_at'=>$this->now()],['id'=>(int)$agent['id']]);
    }

    /** @param array<string,mixed> $agent @param array<string,mixed> $payload */
    private function updateHeartbeat(array $agent,array $payload,string $ip):void{$row=['hostname'=>substr(trim((string)($payload['hostname']??'')),0,191),'agent_version'=>substr(trim((string)($payload['agent_version']??'')),0,64),'last_ip'=>substr($ip,0,64),'last_seen_at'=>$this->now(),'last_used_at'=>$this->now()];$this->db->update('trading_signal_real_agent_tokens',$row,['id'=>(int)$agent['id']]);(new TradingSignalRealHealthService($this->db,$this->rootDir))->observeAgentActivity(array_merge($agent,$row),$payload,$ip);}

    /** @param array<string,mixed> $event @param array<string,mixed> $result */
    private function applyPositionMap(int $sid,array $event,array $result):void{$ref=(string)$event['provider_position_ref'];$existing=$this->safeFindOne('trading_signal_real_position_map',['subscription_id'=>$sid,'provider_position_ref'=>$ref]);$type=(string)$event['event_type'];$now=$this->now();$local=$this->safeRef((string)($result['local_position_ref']??''),'local_position_ref');if($type==='open'){$row=['subscription_id'=>$sid,'provider_position_ref'=>$ref,'subscriber_position_ref'=>$local,'ticket_masked'=>$this->mask((string)($result['terminal_ticket_masked']??'')),'symbol'=>(string)$event['symbol'],'side'=>(string)$event['side'],'volume'=>(float)($result['volume']??0),'entry_price'=>(float)($result['price']??0),'current_price'=>(float)($result['price']??0),'status'=>'open','opened_at'=>$now,'closed_at'=>null,'updated_at'=>$now];if($existing){$this->db->update('trading_signal_real_position_map',$row,['id'=>(int)$existing['id']]);}else{$this->db->insert('trading_signal_real_position_map',$row);}return;}if(!$existing){throw new RuntimeException('Не найдена связанная real-позиция для modify/close.');}if($type==='modify'){$this->db->update('trading_signal_real_position_map',['volume'=>(float)($result['volume']??$existing['volume']),'current_price'=>(float)($result['price']??$event['price']),'updated_at'=>$now],['id'=>(int)$existing['id']]);return;}$this->db->update('trading_signal_real_position_map',['current_price'=>(float)($result['price']??$event['price']),'status'=>'closed','closed_at'=>$now,'updated_at'=>$now],['id'=>(int)$existing['id']]);}

    /** @param array<string,mixed> $event @param array<string,mixed> $result */
    private function observeSlippage(int $sid,array $event,array $result):void{$profile=$this->ensureRiskProfile($sid);$limit=max(0,(float)($profile['max_slippage_points']??0));$points=max(0,(float)($result['slippage_points']??0));if($limit>0&&$points>$limit){$this->setSwitch(['scope'=>'subscription','scope_ref_id'=>$sid,'state'=>'paused','reason'=>'Real-copy slippage limit exceeded','changed_by'=>'risk-engine']);$this->log(0,$sid,(int)$event['id'],'slippage_limit','Real-copy остановлен из-за превышения проскальзывания.',['points'=>$points,'limit'=>$limit]);}}

    /** @param array<string,mixed> $event @return array<string,mixed> */
    private function riskDecision(int $sid,array $event):array{$profile=$this->ensureRiskProfile($sid);$type=(string)$event['event_type'];if($type==='close'){return ['allowed'=>true,'reason'=>'close is allowed to reduce real exposure safely','calculated_volume'=>max(0,(float)($event['volume']??0)),'execution_mode'=>self::EXECUTION_MODE];}$state=$this->effectiveSwitchState($sid,(int)$event['product_id']);if($state!=='active'){return ['allowed'=>false,'reason'=>'Real-copy kill-switch: '.$state,'calculated_volume'=>0];}if((string)($profile['status']??'paused')!=='active'){return ['allowed'=>false,'reason'=>'Real-copy risk profile paused','calculated_volume'=>0];}$financial=$this->evaluateFinancialLimits($sid,(int)($event['id']??0),false);if(empty($financial['allowed'])){return ['allowed'=>false,'reason'=>(string)($financial['reason']??'financial risk limit exceeded'),'calculated_volume'=>0,'financial'=>$financial];}$symbol=(string)$event['symbol'];$allowed=$this->jsonArray((string)($profile['allowed_symbols_json']??''));if($allowed&&!in_array($symbol,$allowed,true)){return ['allowed'=>false,'reason'=>'Symbol is not allowed','calculated_volume'=>0];}$volume=round(max(0,(float)$event['volume'])*max(0.0001,(float)$profile['multiplier'])*max(0.01,min(1,(float)$profile['deposit_load_percent']/100)),4);if($volume>(float)$profile['max_volume']){return ['allowed'=>false,'reason'=>'max_volume exceeded','calculated_volume'=>$volume];}if($type==='open'){if(count($this->safeFindAll('trading_signal_real_position_map',['subscription_id'=>$sid,'status'=>'open']))>=(int)$profile['max_open_positions']){return ['allowed'=>false,'reason'=>'max_open_positions reached','calculated_volume'=>$volume];}}return ['allowed'=>true,'reason'=>'real-copy risk checks passed','calculated_volume'=>$volume,'execution_mode'=>self::EXECUTION_MODE,'financial'=>$financial];}

    /** @return array<string,mixed> */
    private function evaluateFinancialLimits(int $sid,int $eventId=0,bool $pause=true):array{$profile=$this->ensureRiskProfile($sid);$rows=$this->safeFindAll('trading_signal_real_reconciliations',['subscription_id'=>$sid],['order'=>'id ASC']);if(!$rows){return ['allowed'=>true,'reason'=>'no reconciliation snapshot yet'];}$latest=end($rows);$equity=max(0,(float)($latest['equity']??0));$stop=max(0,(float)($profile['stop_if_equity_below']??0));if($stop>0&&$equity<$stop){return $this->financialLimitBlocked($sid,$eventId,'equity_stop','Equity ниже установленного порога.',['equity'=>$equity,'limit'=>$stop],$pause);}$today=date('Y-m-d');$dayRows=array_values(array_filter($rows,static fn(array $r):bool=>str_starts_with((string)($r['created_at']??''),$today)));$dayStart=$dayRows?max(0,(float)($dayRows[0]['equity']??0)):$equity;$dayLoss=max(0,$dayStart-$equity);$maxLoss=max(0,(float)($profile['max_daily_loss']??0));if($maxLoss>0&&$dayLoss>$maxLoss){return $this->financialLimitBlocked($sid,$eventId,'max_daily_loss','Превышен дневной денежный лимит потерь.',['loss'=>$dayLoss,'limit'=>$maxLoss],$pause);}$dayLossPct=$dayStart>0?($dayLoss/$dayStart*100):0;$maxLossPct=max(0,(float)($profile['max_daily_loss_percent']??0));if($maxLossPct>0&&$dayLossPct>$maxLossPct){return $this->financialLimitBlocked($sid,$eventId,'max_daily_loss_percent','Превышен дневной процентный лимит потерь.',['loss_percent'=>$dayLossPct,'limit'=>$maxLossPct],$pause);}$peak=0.0;foreach($rows as $row){$peak=max($peak,max(0,(float)($row['equity']??0)));}$drawdown=$peak>0?max(0,($peak-$equity)/$peak*100):0;$maxDrawdown=max(0,(float)($profile['max_drawdown_percent']??0));if($maxDrawdown>0&&$drawdown>$maxDrawdown){return $this->financialLimitBlocked($sid,$eventId,'max_drawdown_percent','Превышен лимит просадки.',['drawdown_percent'=>$drawdown,'limit'=>$maxDrawdown],$pause);}return ['allowed'=>true,'reason'=>'financial limits passed','equity'=>$equity,'daily_loss'=>$dayLoss,'daily_loss_percent'=>$dayLossPct,'drawdown_percent'=>$drawdown];}
    /** @return array<string,mixed> */
    private function financialLimitBlocked(int $sid,int $eventId,string $type,string $reason,array $details,bool $pause):array{try{$this->db->insert('trading_signal_real_risk_events',['subscription_id'=>$sid,'event_id'=>$eventId,'event_type'=>$type,'severity'=>'critical','details_json'=>json_encode($details,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),'created_at'=>$this->now()]);}catch(Throwable){}if($pause){$this->setSwitch(['scope'=>'subscription','scope_ref_id'=>$sid,'state'=>'paused','reason'=>$reason,'changed_by'=>'real-risk-engine']);}$this->log(0,$sid,$eventId,'risk_'.$type,$reason,$details);return array_merge(['allowed'=>false,'reason'=>$reason],$details);}
    private function assertCloseJobAllowed(int $sid):void{$this->requireAgentAccess($sid);}
    /** @return array<string,mixed> */ private function requireAgentAccess(int $sid):array{return (new TradingSignalSubscriptionLifecycleService($this->db,$this->rootDir))->requireAgentAccess($sid);}

    private function assertOperationalSubscription(int $sid,int $agentId=0):void{$this->assertGlobalAndProductEnabled($sid);$subscription=$this->requireActiveSubscription($sid);$state=$this->effectiveSwitchState($sid,(int)($subscription['product_id']??0),$agentId);if($state!=='active'){throw new RuntimeException('Real-copy остановлен kill-switch: '.$state.'.');}if(!$this->hasActiveConsent($sid)){throw new RuntimeException('Нет активного согласия пользователя на автоматическое real-copy.');}$profile=$this->ensureRiskProfile($sid);if((string)($profile['status']??'')!=='active'){throw new RuntimeException('Real-copy risk-профиль не активирован.');}}
    private function assertGlobalAndProductEnabled(int $sid):void{$settings=$this->settings();if(empty($settings['global_enabled'])){throw new RuntimeException('Администратор ещё не включил глобальный controlled real-copy gate.');}$sub=$this->requireActiveSubscription($sid);$product=$this->safeFindOne('trading_signal_products',['id'=>(int)$sub['product_id']]);if(!$product||empty($product['real_copy_allowed'])){throw new RuntimeException('Для выбранной стратегии real-copy не разрешён администратором.');}}
    /** @return array<string,mixed> */ private function requireActiveSubscription(int $sid):array{return (new TradingSignalSubscriptionLifecycleService($this->db,$this->rootDir))->requireActiveForNewAgent($sid);}
    /** @return array<string,mixed> */ private function requireOwnedSubscription(int $sid,int $userId):array{return (new TradingSignalSubscriptionLifecycleService($this->db,$this->rootDir))->subscriptionForUser($sid,$userId);}
    /** @return array<string,mixed> */ private function requirePublishedProduct(int $id):array{$r=$this->safeFindOne('trading_signal_products',['id'=>$id]);if(!$r||(string)($r['status']??'')!=='published'){throw new RuntimeException('Опубликованная стратегия не найдена.');}return $r;}
    /** @return array<string,mixed> */ private function ensureRiskProfile(int $sid):array{$r=$this->safeFindOne('trading_signal_real_risk_profiles',['subscription_id'=>$sid]);if($r){return $r;}$id=$this->db->insert('trading_signal_real_risk_profiles',['subscription_id'=>$sid,'multiplier'=>1,'deposit_load_percent'=>25,'max_volume'=>0.1,'max_open_positions'=>3,'max_daily_loss'=>0,'max_daily_loss_percent'=>0,'max_drawdown_percent'=>0,'stop_if_equity_below'=>0,'max_slippage_points'=>30,'copy_stop_levels'=>1,'allowed_symbols_json'=>'[]','close_on_unsubscribe'=>0,'copy_only_new_positions'=>1,'protect_manual_positions'=>1,'status'=>'paused','created_at'=>$this->now(),'updated_at'=>$this->now()]);return (array)$this->safeFindOne('trading_signal_real_risk_profiles',['id'=>$id]);}
    private function hasActiveConsent(int $sid):bool{return (bool)$this->safeFindOne('trading_signal_real_consents',['subscription_id'=>$sid,'status'=>'active']);}
    private function hasActiveAgent(int $sid):bool{return (bool)$this->safeFindOne('trading_signal_real_agent_tokens',['subscription_id'=>$sid,'status'=>'active']);}
    /** @return array<string,mixed>|null */ private function latestActiveConsent(int $sid,int $userId):?array{$rows=$this->safeFindAll('trading_signal_real_consents',['subscription_id'=>$sid,'user_id'=>$userId,'status'=>'active'],['order'=>'id DESC','limit'=>1]);return $rows[0]??null;}
    private function effectiveSwitchState(int $sid,int $productId,int $agentId=0):string{$states=[];$scopes=[['subscription',$sid],['product',$productId],['global',0]];if($agentId>0){array_unshift($scopes,['agent',$agentId]);}foreach($scopes as [$scope,$ref]){$rows=$this->safeFindAll('trading_signal_real_switches',['scope'=>$scope,'scope_ref_id'=>$ref],['order'=>'id DESC','limit'=>1]);if($rows){$states[]=(string)($rows[0]['state']??'active');}}if(in_array('blocked',$states,true)){return 'blocked';}if(in_array('paused',$states,true)){return 'paused';}return 'active';}
    /** @return array<string,mixed> */ private function requireProcessingJob(int $id,int $sid,int $agentId):array{$job=$this->safeFindOne('trading_signal_real_jobs',['id'=>$id,'subscription_id'=>$sid,'status'=>'processing']);if(!$job){throw new RuntimeException('Real-copy job не найден или не находится в обработке.');}if((int)($job['claimed_by_agent_token_id']??0)!==$agentId){throw new RuntimeException('Real-copy job был выдан другому agent-token.');}return $job;}
    /** @param array<string,mixed> $job @param array<string,mixed> $result */ private function validateCommandKey(array $job,array $result):void{$plain=trim((string)($result['terminal_command_key']??''));$hash=(string)($job['terminal_command_key_hash']??'');if($plain===''||$hash===''||!hash_equals($hash,hash('sha256',$plain))){throw new RuntimeException('Terminal command key отсутствует или устарел.');}}
    private function skipJob(int $id,string $message):void{$this->db->update('trading_signal_real_jobs',['status'=>'skipped','last_error'=>$message,'updated_at'=>$this->now()],['id'=>$id]);}
    private function log(int $jobId,int $sid,int $eventId,string $type,string $message,array $details=[]):void{try{$this->db->insert('trading_signal_real_execution_logs',['job_id'=>$jobId,'subscription_id'=>$sid,'event_id'=>$eventId,'log_type'=>$type,'message'=>$message,'details_json'=>json_encode($details,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),'created_at'=>$this->now()]);}catch(Throwable){}}
    /** @param array<string,mixed> $event @param array<string,mixed> $profile @return array<string,mixed> */ private function publicEventForProfile(array $event,array $profile):array{$r=['event_uuid'=>(string)$event['event_uuid'],'sequence_no'=>(int)$event['sequence_no'],'event_type'=>(string)$event['event_type'],'provider_position_ref'=>(string)$event['provider_position_ref'],'symbol'=>(string)$event['symbol'],'side'=>(string)$event['side'],'volume'=>(float)$event['volume'],'price'=>(float)$event['price'],'stop_loss'=>(float)$event['stop_loss'],'take_profit'=>(float)$event['take_profit'],'occurred_at'=>(string)$event['occurred_at']];if(empty($profile['copy_stop_levels'])){$r['stop_loss']=0.0;$r['take_profit']=0.0;}return $r;}
    /** @param array<string,mixed> $profile @return array<string,mixed> */ private function publicCopySettings(array $profile):array{return ['deposit_load_percent'=>(float)$profile['deposit_load_percent'],'copy_stop_levels'=>!empty($profile['copy_stop_levels']),'close_on_unsubscribe'=>!empty($profile['close_on_unsubscribe']),'copy_only_new_positions'=>!empty($profile['copy_only_new_positions']),'protect_manual_positions'=>!empty($profile['protect_manual_positions'])];}
    /** @param array<string,mixed> $row @return array<string,mixed> */ private function decorateRiskProfile(array $row):array{return array_merge(['multiplier'=>1,'deposit_load_percent'=>25,'max_volume'=>0.1,'max_open_positions'=>3,'max_slippage_points'=>30,'copy_stop_levels'=>1,'close_on_unsubscribe'=>0,'copy_only_new_positions'=>1,'protect_manual_positions'=>1,'status'=>'paused'],$row,['allowed_symbols'=>implode(', ',(array)json_decode((string)($row['allowed_symbols_json']??'[]'),true))]);}
    /** @param array<string,mixed> $row @return array<string,mixed> */ private function decorateToken(array $row):array{unset($row['token_hash'],$row['secret_cipher']);$row['token_display']=(string)($row['token_prefix']??'').'…';return $row;}
    /** @param array<string,mixed> $result @return array<string,mixed> */ private function sanitizeAgentResult(array $result):array{return array_intersect_key($result,array_flip(['status','local_position_ref','terminal_ticket_masked','terminal_platform','symbol','side','volume','price','requested_price','slippage_points','balance','equity','message','event_uuid','client_execution_ref','idempotent_replay','execution_mode','real_money_enabled','real_account_verified','account_masked','server_masked']));}
    /** @return array<int,string> */ private function normalizeSymbols(mixed $input):array{if(is_string($input)){$input=preg_split('/[\s,;]+/u',$input,-1,PREG_SPLIT_NO_EMPTY)?:[];}$out=[];foreach((array)$input as $s){$s=strtoupper(substr(preg_replace('/[^A-Za-z0-9._-]/','',trim((string)$s))??'',0,64));if($s!==''){$out[$s]=true;}}return array_keys($out);}
    private function safeRef(string $v,string $label):string{$v=substr(preg_replace('/[^A-Za-z0-9_.:@*#-]/','',trim($v))??'',0,191);if($v===''){throw new RuntimeException('Не указан '.$label.'.');}return $v;}
    private function mask(string $v):string{$v=substr(preg_replace('/[^A-Za-z0-9._:@*#-]/','',trim($v))??'',0,191);if($v===''){return '';}$len=strlen($v);if($len<=4){return str_repeat('*',$len);}return str_repeat('*',max(3,$len-4)).substr($v,-4);}
    /** @return array<mixed> */ private function jsonArray(string $json):array{$v=json_decode($json,true);return is_array($v)?array_values($v):[];}
    /** @return array<mixed> */ private function jsonValue(string $json):array{$v=json_decode($json,true);return is_array($v)?$v:[];}
    private function enum(string $v,array $allowed,string $default):string{return in_array($v,$allowed,true)?$v:$default;}
    private function base64Url(string $v):string{return rtrim(strtr(base64_encode($v),'+/','-_'),'=');}
    private function now():string{return date('Y-m-d H:i:s');}
    private function safeFindAll(string $table,array $where=[],array $options=[]):array{try{return $this->db->findAll($table,$where,$options);}catch(Throwable $e){error_log('Enix Platform real-copy read failed: '.$e->getMessage());return [];}}
    private function safeFindOne(string $table,array $where=[]):?array{try{return $this->db->findOne($table,$where);}catch(Throwable $e){error_log('Enix Platform real-copy read failed: '.$e->getMessage());return null;}}
}
