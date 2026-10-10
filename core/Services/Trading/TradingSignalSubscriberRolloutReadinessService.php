<?php
namespace Enix\Services\Trading;

use Enix\Database\DatabaseInterface;
use RuntimeException;
use Throwable;

/**
 * Enix Platform 2.1.0 real-only subscriber rollout dossier.
 *
 * The dossier remains an operator review artifact. Actual execution is controlled
 * independently by global, product, subscription and agent kill-switches.
 */
final class TradingSignalSubscriberRolloutReadinessService
{
    public const REAL_MONEY_ENABLED=true;
    public const MAX_STATUS='ready_for_controlled_activation';
    public const REQUESTED_STAGE='controlled_activation';
    public const REQUIRED_REVIEW_SCOPES=['security','legal','risk','operations','billing'];

    private DatabaseInterface $db;private string $rootDir;
    public function __construct(DatabaseInterface $db,string $rootDir){$this->db=$db;$this->rootDir=rtrim($rootDir,'/\\');}

    /** @return array<string,mixed> */
    public function dashboard():array{return [
        'signal_rollout_profiles'=>$this->decorateProfiles($this->safeFindAll('trading_signal_subscriber_rollout_profiles',[],['order'=>'id DESC','limit'=>100])),
        'signal_rollout_reviews'=>$this->safeFindAll('trading_signal_subscriber_rollout_reviews',[],['order'=>'id DESC','limit'=>200]),
        'signal_rollout_events'=>$this->safeFindAll('trading_signal_subscriber_rollout_events',[],['order'=>'id DESC','limit'=>200]),
        'signal_rollout_required_review_scopes'=>self::REQUIRED_REVIEW_SCOPES,
        'signal_rollout_max_status'=>self::MAX_STATUS,
        'signal_rollout_real_money_enabled'=>self::REAL_MONEY_ENABLED,
    ];}

    /** @param array<string,mixed> $input */
    public function createOrRefreshProfile(array $input):array
    {
        $subscriptionId=(int)($input['subscription_id']??0);$actor=$this->actor((string)($input['created_by']??$input['reviewed_by']??''));$subscription=$this->requireSubscription($subscriptionId);$productId=(int)($subscription['product_id']??0);
        $evaluation=$this->evaluateSubscription($subscriptionId);$now=$this->now();$json=json_encode($evaluation,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);$hash=hash('sha256',(string)$json);$existing=$this->safeFindOne('trading_signal_subscriber_rollout_profiles',['subscription_id'=>$subscriptionId]);$row=['product_id'=>$productId,'requested_stage'=>self::REQUESTED_STAGE,'status'=>$evaluation['all_passed']?'review_required':'not_ready','checks_json'=>$json,'checks_hash'=>$hash,'reviews_required'=>count(self::REQUIRED_REVIEW_SCOPES),'reviews_passed'=>$existing?(int)($existing['reviews_passed']??0):0,'bundle_hash'=>'','real_money_enabled'=>1,'updated_at'=>$now];
        if($existing){$this->db->update('trading_signal_subscriber_rollout_profiles',$row,['id'=>(int)$existing['id']]);$id=(int)$existing['id'];}else{$row+=['subscription_id'=>$subscriptionId,'created_by'=>$actor,'finalized_by'=>'','finalized_at'=>null,'created_at'=>$now];$id=$this->db->insert('trading_signal_subscriber_rollout_profiles',$row);}
        $this->event($id,$subscriptionId,'profile_evaluated',(string)$row['status'],'Subscriber rollout dossier evaluated.',['checks_hash'=>$hash],$actor);return $this->requireProfile($id);
    }

    /** @return array<string,mixed> */
    public function evaluateSubscription(int $subscriptionId):array
    {
        $subscription=$this->requireSubscription($subscriptionId);$productId=(int)($subscription['product_id']??0);$checks=[];
        $checks['active_rub_subscription']=['passed'=>(string)($subscription['status']??'')==='active'&&$this->hasPaidOrder($subscriptionId),'details'=>'Требуется активная подтверждённая RUB или бесплатная RUB-подписка.'];
        $checks['active_risk_profile']=['passed'=>$this->safeFindOne('trading_signal_real_risk_profiles',['subscription_id'=>$subscriptionId,'status'=>'active'])!==null,'details'=>'Risk Engine профиль real-copy подписчика должен быть активен.'];
        $checks['readiness_snapshot']=['passed'=>$this->latestReadinessReviewRequired($productId),'details'=>'Требуется свежий readiness snapshot со статусом review_required.'];
        $checks['certified_provider_relay']=['passed'=>$this->certifiedProviderRelay($productId),'details'=>'Read-only Provider Relay должен иметь обязательный действующий certificate.'];
        $checks['verified_real_terminal']=['passed'=>$this->verifiedRealTerminal($subscriptionId),'details'=>'Должен существовать активный real-agent с подтверждённым реальным счётом.'];
        $checks['no_open_health_incidents']=['passed'=>!$this->hasOpenHealthIncident($productId,$subscriptionId),'details'=>'Открытые или acknowledged Signals Health incidents запрещают rollout review.'];
        $checks['no_open_discrepancies']=['passed'=>$this->safeFindOne('trading_signal_real_discrepancies',['subscription_id'=>$subscriptionId,'status'=>'open'])===null,'details'=>'Все reconciliation discrepancies должны быть закрыты вручную.'];
        $checks['real_only_contour']=['passed'=>self::REAL_MONEY_ENABLED===true,'details'=>'Dossier проверяет только real-only контур; demo-сценарии удалены.'];
        $all=true;foreach($checks as $check){if(empty($check['passed'])){$all=false;break;}}
        return ['subscription_id'=>$subscriptionId,'product_id'=>$productId,'all_passed'=>$all,'max_status'=>self::MAX_STATUS,'real_money_enabled'=>true,'checks'=>$checks,'generated_at'=>$this->now()];
    }

    /** @param array<string,mixed> $input */
    public function recordReview(array $input):int
    {
        $profile=$this->requireProfile((int)($input['profile_id']??0));$scope=$this->enum((string)($input['review_scope']??''),self::REQUIRED_REVIEW_SCOPES,'');if($scope===''){throw new RuntimeException('Неподдерживаемая область rollout review.');}$status=$this->enum((string)($input['status']??'pending'),['pending','passed','failed'],'pending');$actor=$this->actor((string)($input['reviewed_by']??''));$evidence=(string)($input['evidence_ref']??'');if($status==='passed'&&trim($evidence)===''){throw new RuntimeException('Для passed review нужен evidence_ref. В БД сохранится только SHA-256 hash.');}$now=$this->now();$row=['status'=>$status,'evidence_hash'=>$evidence!==''?hash('sha256',$evidence):'','review_note'=>substr(trim((string)($input['review_note']??'')),0,2000),'reviewed_by'=>$actor,'reviewed_at'=>$now,'updated_at'=>$now];$existing=$this->safeFindOne('trading_signal_subscriber_rollout_reviews',['profile_id'=>(int)$profile['id'],'review_scope'=>$scope]);if($existing){$this->db->update('trading_signal_subscriber_rollout_reviews',$row,['id'=>(int)$existing['id']]);$id=(int)$existing['id'];}else{$row+=['profile_id'=>(int)$profile['id'],'review_scope'=>$scope,'created_at'=>$now];$id=$this->db->insert('trading_signal_subscriber_rollout_reviews',$row);}$this->refreshReviewCounter((int)$profile['id']);return $id;
    }

    /** @param array<string,mixed> $input */
    public function finalizeExternalReviewBundle(array $input):array
    {
        $profile=$this->requireProfile((int)($input['profile_id']??0));$actor=$this->actor((string)($input['finalized_by']??''));$profile=$this->createOrRefreshProfile(['subscription_id'=>(int)$profile['subscription_id'],'created_by'=>$actor]);if((string)($profile['status']??'')!=='review_required'){throw new RuntimeException('Rollout dossier не прошёл обязательные технические проверки.');}$reviews=$this->reviewsByScope((int)$profile['id']);$missing=[];foreach(self::REQUIRED_REVIEW_SCOPES as $scope){if(($reviews[$scope]['status']??'')!=='passed'){$missing[]=$scope;}}if($missing){throw new RuntimeException('Нельзя завершить rollout dossier. Не пройдены review: '.implode(', ',$missing));}$parts=[(string)$profile['checks_hash']];foreach(self::REQUIRED_REVIEW_SCOPES as $scope){$parts[]=$scope.':'.(string)($reviews[$scope]['evidence_hash']??'');}$hash=hash('sha256',implode('|',$parts));$now=$this->now();$this->db->update('trading_signal_subscriber_rollout_profiles',['status'=>self::MAX_STATUS,'bundle_hash'=>$hash,'reviews_required'=>count(self::REQUIRED_REVIEW_SCOPES),'reviews_passed'=>count(self::REQUIRED_REVIEW_SCOPES),'finalized_by'=>$actor,'finalized_at'=>$now,'real_money_enabled'=>1,'updated_at'=>$now],['id'=>(int)$profile['id']]);$this->event((int)$profile['id'],(int)$profile['subscription_id'],'bundle_finalized',self::MAX_STATUS,'Subscriber rollout dossier готов к controlled activation после ручной проверки gates.',['bundle_hash'=>$hash,'real_money_enabled'=>true],$actor);return ['profile_id'=>(int)$profile['id'],'status'=>self::MAX_STATUS,'bundle_hash'=>$hash,'real_money_enabled'=>true];
    }

    /** @param array<string,mixed> $input */
    public function requestProductionActivation(array $input):void
    {
        $profile=$this->requireProfile((int)($input['profile_id']??0));$actor=$this->actor((string)($input['requested_by']??''));$this->event((int)$profile['id'],(int)$profile['subscription_id'],'activation_gate_review_required','manual_gates_required','Активация выполняется только явным включением global/product gates и risk-профиля после ручной проверки dossier.',[], $actor);throw new RuntimeException('Автоматическая активация запрещена. Включите controlled real-copy вручную через независимые global/product gates после проверки dossier.');
    }

    private function certifiedProviderRelay(int $productId):bool{foreach($this->safeFindAll('trading_signal_provider_relay_bindings',['product_id'=>$productId]) as $row){if((int)($row['certification_required']??0)===1&&(string)($row['status']??'')==='certified_read_only'&&(string)($row['certification_status']??'')==='passed'&&$this->future((string)($row['certification_expires_at']??''))){return true;}}return false;}
    private function verifiedRealTerminal(int $subscriptionId):bool{foreach($this->safeFindAll('trading_signal_real_agent_tokens',['subscription_id'=>$subscriptionId,'status'=>'active']) as $row){if((int)($row['real_account_ack']??0)===1&&(int)($row['real_account_verified']??0)===1){return true;}}return false;}
    private function latestReadinessReviewRequired(int $productId):bool{$rows=$this->safeFindAll('trading_signal_copy_readiness_snapshots',['product_id'=>$productId],['order'=>'id DESC','limit'=>1]);return (string)(($rows[0]['readiness_status']??''))==='review_required';}
    private function hasOpenHealthIncident(int $productId,int $subscriptionId):bool{foreach($this->safeFindAll('trading_signal_real_health_incidents') as $row){if(!in_array((string)($row['status']??''),['open','acknowledged'],true)){continue;}if(((string)($row['scope_type']??'')==='product'&&(int)($row['scope_ref_id']??0)===$productId)||((string)($row['scope_type']??'')==='subscription'&&(int)($row['scope_ref_id']??0)===$subscriptionId)){return true;}}return false;}
    private function hasPaidOrder(int $subscriptionId):bool{return $this->safeFindOne('trading_signal_subscription_orders',['catalog_subscription_id'=>$subscriptionId,'status'=>'paid'])!==null;}
    /** @return array<string,array<string,mixed>> */ private function reviewsByScope(int $id):array{$out=[];foreach($this->safeFindAll('trading_signal_subscriber_rollout_reviews',['profile_id'=>$id]) as $row){$out[(string)$row['review_scope']]=$row;}return $out;}
    private function refreshReviewCounter(int $id):void{$reviews=$this->reviewsByScope($id);$passed=0;foreach(self::REQUIRED_REVIEW_SCOPES as $scope){if(($reviews[$scope]['status']??'')==='passed'){$passed++;}}$this->db->update('trading_signal_subscriber_rollout_profiles',['reviews_required'=>count(self::REQUIRED_REVIEW_SCOPES),'reviews_passed'=>$passed,'updated_at'=>$this->now()],['id'=>$id]);}
    private function event(int $profileId,int $subscriptionId,string $type,string $status,string $message,array $details,string $actor):void{$this->db->insert('trading_signal_subscriber_rollout_events',['profile_id'=>$profileId,'subscription_id'=>$subscriptionId,'event_type'=>$type,'status'=>$status,'message'=>$message,'details_json'=>json_encode($details,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),'created_by'=>$actor,'created_at'=>$this->now()]);}
    private function requireProfile(int $id):array{$row=$id>0?$this->safeFindOne('trading_signal_subscriber_rollout_profiles',['id'=>$id]):null;if(!$row){throw new RuntimeException('Subscriber rollout profile не найден.');}return $row;}
    private function requireSubscription(int $id):array{$row=$id>0?$this->safeFindOne('trading_signal_subscriptions',['id'=>$id]):null;if(!$row){throw new RuntimeException('Trading Signals подписка не найдена.');}return $row;}
    private function actor(string $value):string{$value=substr(trim($value),0,191);if($value===''){throw new RuntimeException('Не указан оператор rollout review.');}return $value;}
    private function enum(string $value,array $allowed,string $fallback):string{return in_array($value,$allowed,true)?$value:$fallback;}
    private function future(string $value):bool{return $value!==''&&(strtotime($value)?:0)>time();}
    private function now():string{return date('Y-m-d H:i:s');}
    /** @param array<int,array<string,mixed>> $rows @return array<int,array<string,mixed>> */ private function decorateProfiles(array $rows):array{foreach($rows as &$row){$json=json_decode((string)($row['checks_json']??''),true);$row['checks']=is_array($json)?$json:[];unset($row['checks_json']);}unset($row);return $rows;}
    private function safeFindAll(string $table,array $conditions=[],array $options=[]):array{try{return $this->db->findAll($table,$conditions,$options);}catch(Throwable $e){error_log('Enix Platform rollout read failed: '.$e->getMessage());return [];}}
    private function safeFindOne(string $table,array $conditions=[]):?array{try{return $this->db->findOne($table,$conditions);}catch(Throwable $e){error_log('Enix Platform rollout read failed: '.$e->getMessage());return null;}}
}
