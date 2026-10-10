<?php
namespace Enix\Services\Trading;

use Enix\Database\DatabaseInterface;
use RuntimeException;
use Throwable;

/**
 * Enix Platform 2.1.0 real-only explicit RUB subscription lifecycle.
 *
 * There is no hidden recurring debit. Expired subscriptions cannot open or modify copied positions, while close
 * events remain eligible to reduce exposure safely.
 */
final class TradingSignalSubscriptionLifecycleService
{
    public const GRACE_DAYS = 3;
    public const REAL_MONEY_ENABLED = true;
    private DatabaseInterface $db;
    private string $rootDir;
    public function __construct(DatabaseInterface $db,string $rootDir){$this->db=$db;$this->rootDir=rtrim($rootDir,'/\\');}

    /** @return array<string,mixed> */
    public function dashboard():array{return ['signal_subscription_lifecycle_events'=>$this->safeFindAll('trading_signal_subscription_lifecycle_events',[],['order'=>'id DESC','limit'=>200]),'signal_subscription_grace_days'=>self::GRACE_DAYS,'signal_subscription_real_money_enabled'=>true];}

    public function refreshAll():int{$count=0;foreach($this->safeFindAll('trading_signal_subscriptions') as $row){if($this->refreshSubscriptionState((int)$row['id'])){$count++;}}return $count;}

    public function refreshSubscriptionState(int $subscriptionId):bool
    {
        $row=$this->requireSubscription($subscriptionId);$status=(string)($row['status']??'');$end=(string)($row['current_period_end']??$row['expires_at']??'');
        if($end===''||(strtotime($end)?:0)>time()||!in_array($status,['active','grace'],true)){return false;}
        if($status==='active'&&!empty($row['cancel_at_period_end'])){$this->transition($row,'expired','period_end_cancelled',['period_end'=>$end]);$this->pause($subscriptionId,'RUB subscription expired after cancellation.');$this->queueSafeClose($subscriptionId,'period_end_cancelled');$this->refreshMetrics((int)$row['product_id']);return true;}
        if($status==='active'){$grace=date('Y-m-d H:i:s',time()+self::GRACE_DAYS*86400);$this->db->update('trading_signal_subscriptions',['status'=>'grace','grace_until'=>$grace,'updated_at'=>$this->now()],['id'=>$subscriptionId]);$this->record($subscriptionId,0,'grace_started','active','grace',['period_end'=>$end,'grace_until'=>$grace]);$this->pause($subscriptionId,'RUB subscription entered grace period. New real-copy opens and modifications are blocked; safe closes remain allowed.');$this->refreshMetrics((int)$row['product_id']);return true;}
        $grace=(string)($row['grace_until']??'');if($grace===''||(strtotime($grace)?:0)<=time()){$this->transition($row,'expired','grace_expired',['grace_until'=>$grace]);$this->pause($subscriptionId,'RUB subscription grace period expired.');$this->queueSafeClose($subscriptionId,'grace_expired');$this->refreshMetrics((int)$row['product_id']);return true;}
        return false;
    }

    /** @return array<int,array<string,mixed>> */
    public function eligibleSubscriptionsForEvent(int $productId,string $eventType):array
    {
        $out=[];foreach($this->safeFindAll('trading_signal_subscriptions',['product_id'=>$productId]) as $row){$id=(int)($row['id']??0);if($id<=0){continue;}$this->refreshSubscriptionState($id);$row=$this->requireSubscription($id);if($this->canFanoutEvent($row,$eventType)&&$this->hasPaidOrder($id)){$out[]=$row;}}return $out;
    }

    /** @param array<string,mixed> $subscription */
    public function canFanoutEvent(array $subscription,string $eventType):bool
    {
        $status=(string)($subscription['status']??'');if($eventType==='close'){return in_array($status,['active','grace','expired','cancelled'],true);}return $status==='active';
    }

    /** @return array<string,mixed> */
    public function requireAgentAccess(int $subscriptionId):array
    {
        $this->refreshSubscriptionState($subscriptionId);$row=$this->requireSubscription($subscriptionId);if(!in_array((string)($row['status']??''),['active','grace','expired','cancelled'],true)||!$this->hasPaidOrder($subscriptionId)){throw new RuntimeException('Agent доступен только для подтверждённой RUB или бесплатной подписки.');}return $row;
    }

    /** @return array<string,mixed> */
    public function requireActiveForNewAgent(int $subscriptionId):array
    {
        $this->refreshSubscriptionState($subscriptionId);$row=$this->requireSubscription($subscriptionId);if((string)($row['status']??'')!=='active'||!$this->hasPaidOrder($subscriptionId)){throw new RuntimeException('Новая agent-привязка доступна только для активной оплаченной или бесплатной RUB-подписки.');}return $row;
    }

    /** @return array<string,mixed> */
    public function subscriptionForUser(int $subscriptionId,int $userId):array{$row=$this->requireSubscription($subscriptionId);if($userId<=0||(int)($row['user_id']??0)!==$userId){throw new RuntimeException('Подписка не найдена.');}return $row;}

    public function requestCancellation(int $subscriptionId,int $userId,bool $immediate=false):array
    {
        $row=$this->subscriptionForUser($subscriptionId,$userId);$from=(string)($row['status']??'');$now=$this->now();if($immediate){$this->db->update('trading_signal_subscriptions',['status'=>'cancelled','cancel_at_period_end'=>1,'canceled_at'=>$now,'updated_at'=>$now],['id'=>$subscriptionId]);$this->record($subscriptionId,0,'cancelled_immediately',$from,'cancelled',[]);$this->pause($subscriptionId,'RUB subscription cancelled immediately.');$this->queueSafeClose($subscriptionId,'cancelled_immediately');$this->refreshMetrics((int)$row['product_id']);}
        else{$this->db->update('trading_signal_subscriptions',['cancel_at_period_end'=>1,'updated_at'=>$now],['id'=>$subscriptionId]);$this->record($subscriptionId,0,'cancellation_requested',$from,$from,['period_end'=>(string)($row['current_period_end']??$row['expires_at']??'')]);}
        return $this->requireSubscription($subscriptionId);
    }

    public function recordActivation(int $subscriptionId,int $orderId,string $fromStatus,string $periodStart,?string $periodEnd,string $orderKind):void{$this->record($subscriptionId,$orderId,$orderKind==='renewal'?'renewed':'activated',$fromStatus,'active',['service_period_start'=>$periodStart,'service_period_end'=>$periodEnd,'explicit_payment'=>true]);}

    private function transition(array $row,string $to,string $event,array $details=[]):void{$from=(string)($row['status']??'');$this->db->update('trading_signal_subscriptions',['status'=>$to,'updated_at'=>$this->now()],['id'=>(int)$row['id']]);$this->record((int)$row['id'],0,$event,$from,$to,$details);}
    private function record(int $subscriptionId,int $orderId,string $event,string $from,string $to,array $details):void{$this->db->insert('trading_signal_subscription_lifecycle_events',['subscription_id'=>$subscriptionId,'order_id'=>$orderId,'event_type'=>$event,'from_status'=>$from,'to_status'=>$to,'details_json'=>json_encode($details,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),'created_at'=>$this->now()]);}
    private function refreshMetrics(int $productId):void{if($productId>0){(new TradingSignalsCatalogService($this->db,$this->rootDir))->refreshProductMetrics($productId);}}
    private function pause(int $subscriptionId,string $reason):void{$now=$this->now();try{$this->db->insert('trading_signal_real_switches',['scope'=>'subscription','scope_ref_id'=>$subscriptionId,'state'=>'paused','reason'=>$reason,'changed_by'=>'subscription-lifecycle','created_at'=>$now]);}catch(Throwable $e){error_log('Enix Platform lifecycle pause failed: '.$e->getMessage());}}
    private function queueSafeClose(int $subscriptionId,string $reason):void{try{(new TradingSignalRealCopyService($this->db,$this->rootDir))->enqueueCloseOnUnsubscribe($subscriptionId,$reason);}catch(Throwable $e){error_log('Enix Platform close_on_unsubscribe queue failed: '.$e->getMessage());}}
    private function hasPaidOrder(int $subscriptionId):bool{return $this->safeFindOne('trading_signal_subscription_orders',['catalog_subscription_id'=>$subscriptionId,'status'=>'paid'])!==null;}
    private function requireSubscription(int $id):array{if($id<=0){throw new RuntimeException('Не выбрана подписка Signals.');}$row=$this->safeFindOne('trading_signal_subscriptions',['id'=>$id]);if(!$row){throw new RuntimeException('Подписка Signals не найдена.');}return $row;}
    private function now():string{return date('Y-m-d H:i:s');}
    private function safeFindAll(string $table,array $conditions=[],array $options=[]):array{try{return $this->db->findAll($table,$conditions,$options);}catch(Throwable $e){error_log('Enix Platform lifecycle read failed: '.$e->getMessage());return [];}}
    private function safeFindOne(string $table,array $conditions=[]):?array{try{return $this->db->findOne($table,$conditions);}catch(Throwable $e){error_log('Enix Platform lifecycle read failed: '.$e->getMessage());return null;}}
}
