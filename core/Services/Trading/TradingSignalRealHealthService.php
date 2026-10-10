<?php
namespace Enix\Services\Trading;

use Enix\Database\DatabaseInterface;
use RuntimeException;
use Throwable;

/** Real-only health monitor and circuit breaker for provider relays and subscriber agents. */
final class TradingSignalRealHealthService
{
    public const DEFAULT_PROVIDER_STALE_SECONDS=120;
    public const DEFAULT_AGENT_STALE_SECONDS=180;
    private DatabaseInterface $db;
    private string $rootDir;
    public function __construct(DatabaseInterface $db,string $rootDir){$this->db=$db;$this->rootDir=rtrim($rootDir,'/\\');}

    /** @return array<string,mixed> */
    public function dashboard():array{$settings=$this->settings();return [
        'signal_real_health_settings'=>$settings,
        'signal_real_health_states'=>$this->safeFindAll('trading_signal_real_health_states',[],['order'=>'id DESC','limit'=>200]),
        'signal_real_health_incidents'=>$this->safeFindAll('trading_signal_real_health_incidents',[],['order'=>'id DESC','limit'=>200]),
        'signal_real_health_provider_stale_seconds'=>(int)($settings['provider_stale_seconds']??self::DEFAULT_PROVIDER_STALE_SECONDS),
        'signal_real_health_agent_stale_seconds'=>(int)($settings['agent_stale_seconds']??self::DEFAULT_AGENT_STALE_SECONDS),
    ];}
    /** @return array<string,mixed> */
    public function settings():array{$rows=$this->safeFindAll('trading_signal_real_health_settings',[],['order'=>'id DESC','limit'=>1]);return $rows[0]??['id'=>0,'provider_stale_seconds'=>self::DEFAULT_PROVIDER_STALE_SECONDS,'agent_stale_seconds'=>self::DEFAULT_AGENT_STALE_SECONDS,'updated_by'=>'','updated_at'=>''];}
    /** @param array<string,mixed> $input */
    public function saveSettings(array $input):int{$row=['provider_stale_seconds'=>max(30,min(86400,(int)($input['provider_stale_seconds']??self::DEFAULT_PROVIDER_STALE_SECONDS))),'agent_stale_seconds'=>max(30,min(86400,(int)($input['agent_stale_seconds']??self::DEFAULT_AGENT_STALE_SECONDS))),'updated_by'=>substr(trim((string)($input['updated_by']??'admin')),0,191),'updated_at'=>$this->now()];$current=$this->settings();if((int)($current['id']??0)>0){$this->db->update('trading_signal_real_health_settings',$row,['id'=>(int)$current['id']]);return (int)$current['id'];}return $this->db->insert('trading_signal_real_health_settings',$row);}

    /** @param array<string,mixed> $provider @param array<string,mixed> $payload */
    public function observeProviderActivity(array $provider,array $payload,string $ip=''):void{$productId=(int)($provider['product_id']??0);if($productId<=0){return;}$this->upsertState('product',$productId,['provider_token_id'=>(int)($provider['id']??0),'last_provider_heartbeat_at'=>$this->now(),'last_ip'=>substr($ip,0,64),'details_json'=>json_encode(['relay_id'=>(string)($payload['relay_id']??''),'hostname'=>(string)($payload['hostname']??''),'read_only'=>!empty($payload['read_only'])],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)]);}
    /** @param array<string,mixed> $agent @param array<string,mixed> $payload */
    public function observeAgentActivity(array $agent,array $payload,string $ip=''):void{$sid=(int)($agent['subscription_id']??0);if($sid<=0){return;}$this->upsertState('subscription',$sid,['agent_token_id'=>(int)($agent['id']??0),'last_agent_heartbeat_at'=>$this->now(),'last_ip'=>substr($ip,0,64),'details_json'=>json_encode(['hostname'=>(string)($payload['hostname']??''),'agent_version'=>(string)($payload['agent_version']??'')],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)]);}

    /** @return array<string,int> */
    public function evaluateAll():array{$settings=$this->settings();$now=time();$providerIncidents=0;$agentIncidents=0;
        foreach($this->safeFindAll('trading_signal_real_provider_tokens',['status'=>'active']) as $token){$last=strtotime((string)($token['last_heartbeat_at']??$token['last_used_at']??$token['created_at']??''))?:$now;if($now-$last>(int)$settings['provider_stale_seconds']){$product=(int)($token['product_id']??0);if($product>0&&!$this->hasOpenIncident('product',$product,'provider_stale')){$this->openIncident('product',$product,$product,0,'provider_stale','critical','Provider Relay heartbeat просрочен.',['provider_token_id'=>(int)$token['id'],'stale_seconds'=>$now-$last]);$this->pause('product',$product,'Provider Relay heartbeat stale. Manual review required.');$providerIncidents++;}}}
        foreach($this->safeFindAll('trading_signal_real_agent_tokens',['status'=>'active']) as $token){$last=strtotime((string)($token['last_seen_at']??$token['last_used_at']??$token['created_at']??''))?:$now;if($now-$last>(int)$settings['agent_stale_seconds']){$sid=(int)($token['subscription_id']??0);if($sid>0&&!$this->hasOpenIncident('subscription',$sid,'agent_stale')){$this->openIncident('subscription',$sid,0,$sid,'agent_stale','critical','Real-agent heartbeat просрочен.',['agent_token_id'=>(int)$token['id'],'stale_seconds'=>$now-$last]);$this->pause('agent',(int)$token['id'],'Real-agent heartbeat stale. Manual review required.');$agentIncidents++;}}}
        return ['provider_incidents'=>$providerIncidents,'agent_incidents'=>$agentIncidents];
    }
    /** @param array<string,mixed> $input */
    public function reviewIncident(array $input):void{$id=(int)($input['incident_id']??0);$row=$this->safeFindOne('trading_signal_real_health_incidents',['id'=>$id]);if(!$row){throw new RuntimeException('Signals Health incident не найден.');}$status=$this->enum((string)($input['status']??'acknowledged'),['acknowledged','resolved'],'acknowledged');$this->db->update('trading_signal_real_health_incidents',['status'=>$status,'review_note'=>substr(trim((string)($input['review_note']??'')),0,2000),'reviewed_by'=>substr(trim((string)($input['reviewed_by']??'admin')),0,191),'reviewed_at'=>$this->now(),'updated_at'=>$this->now()],['id'=>$id]);}
    /** @param array<string,mixed> $input */
    public function resumeAfterReview(array $input):void{$scope=$this->enum((string)($input['scope']??''),['product','subscription','agent'],'');$ref=max(0,(int)($input['scope_ref_id']??0));if($scope===''||$ref<=0){throw new RuntimeException('Не выбран health scope.');}foreach($this->safeFindAll('trading_signal_real_health_incidents',['scope_type'=>$scope,'scope_ref_id'=>$ref]) as $row){if(in_array((string)($row['status']??''),['open','acknowledged'],true)){throw new RuntimeException('Сначала закройте все incidents выбранного scope.');}}$this->db->insert('trading_signal_real_switches',['scope'=>$scope,'scope_ref_id'=>$ref,'state'=>'active','reason'=>'Health scope resumed after manual review.','changed_by'=>substr(trim((string)($input['reviewed_by']??'admin')),0,191),'created_at'=>$this->now()]);}

    private function upsertState(string $scope,int $ref,array $data):void{$existing=$this->safeFindOne('trading_signal_real_health_states',['scope_type'=>$scope,'scope_ref_id'=>$ref]);$data+=['scope_type'=>$scope,'scope_ref_id'=>$ref,'updated_at'=>$this->now()];if($existing){$this->db->update('trading_signal_real_health_states',$data,['id'=>(int)$existing['id']]);}else{$data['created_at']=$this->now();$this->db->insert('trading_signal_real_health_states',$data);}}
    private function openIncident(string $scope,int $ref,int $productId,int $subscriptionId,string $type,string $severity,string $message,array $details=[]):int{return $this->db->insert('trading_signal_real_health_incidents',['scope_type'=>$scope,'scope_ref_id'=>$ref,'product_id'=>$productId,'subscription_id'=>$subscriptionId,'incident_type'=>$type,'severity'=>$severity,'status'=>'open','message'=>$message,'details_json'=>json_encode($details,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),'review_note'=>'','reviewed_by'=>'','reviewed_at'=>null,'created_at'=>$this->now(),'updated_at'=>$this->now()]);}
    private function hasOpenIncident(string $scope,int $ref,string $type=''):bool{foreach($this->safeFindAll('trading_signal_real_health_incidents',['scope_type'=>$scope,'scope_ref_id'=>$ref]) as $row){if($type!==''&&(string)($row['incident_type']??'')!==$type){continue;}if(in_array((string)($row['status']??''),['open','acknowledged'],true)){return true;}}return false;}
    private function pause(string $scope,int $ref,string $reason):void{$latest=$this->safeFindAll('trading_signal_real_switches',['scope'=>$scope,'scope_ref_id'=>$ref],['order'=>'id DESC','limit'=>1]);if($latest&&($latest[0]['state']??'')==='paused'&&($latest[0]['reason']??'')===$reason){return;}$this->db->insert('trading_signal_real_switches',['scope'=>$scope,'scope_ref_id'=>$ref,'state'=>'paused','reason'=>$reason,'changed_by'=>'signals-health-2.1.0','created_at'=>$this->now()]);}
    private function enum(string $v,array $allowed,string $fallback):string{return in_array($v,$allowed,true)?$v:$fallback;}
    private function now():string{return date('Y-m-d H:i:s');}
    private function safeFindAll(string $table,array $where=[],array $options=[]):array{try{return $this->db->findAll($table,$where,$options);}catch(Throwable $e){error_log('Enix Platform real health read failed: '.$e->getMessage());return [];}}
    private function safeFindOne(string $table,array $where=[]):?array{try{return $this->db->findOne($table,$where);}catch(Throwable $e){error_log('Enix Platform real health read failed: '.$e->getMessage());return null;}}
}
