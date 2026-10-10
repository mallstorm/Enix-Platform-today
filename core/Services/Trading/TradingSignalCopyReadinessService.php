<?php
namespace Enix\Services\Trading;

use Enix\Database\DatabaseInterface;
use RuntimeException;
use Throwable;

/**
 * Enix Platform 2.1.0 blocking readiness gate for a possible future signal-copying system.
 *
 * Security boundary: this class records policies, audits, masked consent evidence,
 * kill-switch state and readiness snapshots only. It cannot enable execution,
 * generate trading instructions or submit orders to a broker.
 */
final class TradingSignalCopyReadinessService
{
    public const EXECUTION_ENABLED=false;
    public const GATE_MODE='monitor_only';

    private DatabaseInterface $db;
    private string $rootDir;

    /** @var array<int,string> */
    private const REQUIRED_AUDIT_SCOPES=[
        'architecture','authentication','replay_protection','idempotency',
        'reconciliation','kill_switch','audit_logging','legal_review','data_protection',
    ];
    /** @var array<int,string> */
    private const REQUIRED_CONSENT_TYPES=[
        'risk_notice','terms','privacy','suitability','appropriateness','cost_disclosure',
    ];

    public function __construct(DatabaseInterface $db,string $rootDir)
    {
        $this->db=$db;$this->rootDir=rtrim($rootDir,'/\\');
    }

    /** @return array<string,mixed> */
    public function dashboard(): array
    {
        return [
            'copy_readiness_execution_enabled'=>self::EXECUTION_ENABLED,
            'copy_readiness_gate_mode'=>self::GATE_MODE,
            'copy_required_audit_scopes'=>self::REQUIRED_AUDIT_SCOPES,
            'copy_required_consent_types'=>self::REQUIRED_CONSENT_TYPES,
            'copy_readiness_policies'=>$this->safeFindAll('trading_signal_copy_policies',[],['order'=>'id DESC']),
            'copy_readiness_audits'=>$this->safeFindAll('trading_signal_copy_security_audits',[],['order'=>'id DESC']),
            'copy_readiness_consents'=>$this->safeFindAll('trading_signal_copy_consents',[],['order'=>'id DESC']),
            'copy_kill_switches'=>$this->safeFindAll('trading_signal_copy_kill_switches',[],['order'=>'id DESC']),
            'copy_readiness_snapshots'=>$this->decorateSnapshots($this->safeFindAll('trading_signal_copy_readiness_snapshots',[],['order'=>'id DESC','limit'=>100])),
        ];
    }

    /** @param array<string,mixed> $input */
    public function createPolicy(array $input): int
    {
        $now=$this->now();$id=(int)($input['id']??0);
        $data=[
            'version'=>$this->required($input['version']??'','Версия политики'),
            'title'=>$this->required($input['title']??'','Название политики'),
            'jurisdiction'=>$this->slugToken((string)($input['jurisdiction']??'unset'),'unset'),
            'legal_model'=>$this->slugToken((string)($input['legal_model']??'undetermined'),'undetermined'),
            'risk_notice'=>trim((string)($input['risk_notice']??'')),
            'terms_text'=>trim((string)($input['terms_text']??'')),
            'privacy_text'=>trim((string)($input['privacy_text']??'')),
            'suitability_required'=>$this->flag($input,'suitability_required',true),
            'appropriateness_required'=>$this->flag($input,'appropriateness_required',true),
            'cost_disclosure_required'=>$this->flag($input,'cost_disclosure_required',true),
            'conflict_review_required'=>$this->flag($input,'conflict_review_required',true),
            'status'=>$this->enum((string)($input['status']??'draft'),['draft','review_required','approved','retired'],'draft'),
            'updated_at'=>$now,
        ];
        if($data['status']==='approved'){$this->assertPolicyCanBeApproved($data);$data['approved_by']=$this->required($input['approved_by']??'','Проверяющий');$data['approved_at']=$now;}
        else{$data['approved_by']='';$data['approved_at']=null;}
        if($id>0&&$this->safeFindOne('trading_signal_copy_policies',['id'=>$id])){$this->db->update('trading_signal_copy_policies',$data,['id'=>$id]);return $id;}
        if($this->safeFindOne('trading_signal_copy_policies',['version'=>$data['version']])){throw new RuntimeException('Версия политики уже существует.');}
        $data['created_at']=$now;return $this->db->insert('trading_signal_copy_policies',$data);
    }

    public function setPolicyStatus(int $policyId,string $status,string $reviewedBy=''): void
    {
        $policy=$this->requirePolicy($policyId);$status=$this->enum($status,['draft','review_required','approved','retired'],'draft');$now=$this->now();$data=['status'=>$status,'updated_at'=>$now];
        if($status==='approved'){$this->assertPolicyCanBeApproved($policy);$data['approved_by']=$this->required($reviewedBy,'Проверяющий');$data['approved_at']=$now;}
        elseif($status!=='retired'){$data['approved_by']='';$data['approved_at']=null;}
        $this->db->update('trading_signal_copy_policies',$data,['id'=>$policyId]);
    }

    /** @param array<string,mixed> $input */
    public function recordAudit(array $input): int
    {
        $scope=$this->enum((string)($input['scope']??''),self::REQUIRED_AUDIT_SCOPES,'');if($scope===''){throw new RuntimeException('Выберите поддерживаемую область аудита.');}$now=$this->now();$status=$this->enum((string)($input['status']??'pending'),['pending','passed','failed','waived'],'pending');
        return $this->db->insert('trading_signal_copy_security_audits',[
            'scope'=>$scope,'title'=>$this->required($input['title']??'','Название проверки'),'status'=>$status,
            'evidence_ref'=>trim((string)($input['evidence_ref']??'')),'findings'=>trim((string)($input['findings']??'')),
            'reviewed_by'=>trim((string)($input['reviewed_by']??'')),'reviewed_at'=>$status==='pending'?null:$now,'created_at'=>$now,'updated_at'=>$now,
        ]);
    }

    /** @param array<string,mixed> $input */
    public function recordConsent(array $input): int
    {
        $policyId=(int)($input['policy_id']??0);$this->requirePolicy($policyId);$type=$this->enum((string)($input['consent_type']??''),self::REQUIRED_CONSENT_TYPES,'');if($type===''){throw new RuntimeException('Выберите поддерживаемый тип согласия.');}
        $masked=$this->maskedReference((string)($input['subscriber_ref_masked']??''));$status=$this->enum((string)($input['status']??'accepted'),['pending','accepted','revoked','expired'],'pending');$now=$this->now();$acceptedAt=$status==='accepted'?$now:null;$revokedAt=$status==='revoked'?$now:null;$expires=trim((string)($input['expires_at']??''))?:null;
        $evidenceHash=hash('sha256',implode('|',[$masked,(string)$policyId,$type,$status,(string)$acceptedAt,(string)$expires,bin2hex(random_bytes(16))]));
        return $this->db->insert('trading_signal_copy_consents',['subscriber_ref_masked'=>$masked,'policy_id'=>$policyId,'consent_type'=>$type,'status'=>$status,'accepted_at'=>$acceptedAt,'revoked_at'=>$revokedAt,'expires_at'=>$expires,'evidence_hash'=>$evidenceHash,'created_at'=>$now,'updated_at'=>$now]);
    }

    public function revokeConsent(int $consentId): void
    {
        $row=$this->safeFindOne('trading_signal_copy_consents',['id'=>$consentId]);if(!$row){throw new RuntimeException('Согласие не найдено.');}$now=$this->now();$this->db->update('trading_signal_copy_consents',['status'=>'revoked','revoked_at'=>$now,'updated_at'=>$now],['id'=>$consentId]);
    }

    /** @param array<string,mixed> $input */
    public function setKillSwitch(array $input): int
    {
        $scope=$this->enum((string)($input['scope']??'global'),['global','provider','product','subscriber'],'global');$state=$this->enum((string)($input['state']??'blocked'),['blocked','paused','monitor_only'],'');if($state===''){throw new RuntimeException('Readiness Gate не поддерживает включение исполнения. Допустимы только blocked, paused и monitor_only.');}$now=$this->now();
        return $this->db->insert('trading_signal_copy_kill_switches',['scope'=>$scope,'scope_ref_id'=>max(0,(int)($input['scope_ref_id']??0)),'state'=>$state,'reason'=>$this->required($input['reason']??'','Причина'),'changed_by'=>trim((string)($input['changed_by']??'')),'changed_at'=>$now,'created_at'=>$now,'updated_at'=>$now]);
    }

    /** @return array<string,mixed> */
    public function evaluateProduct(int $productId,string $subscriberRefMasked=''): array
    {
        $product=$this->safeFindOne('trading_signal_products',['id'=>$productId]);if(!$product){throw new RuntimeException('Стратегия каталога не найдена.');}
        $policy=$this->latestApprovedPolicy();$switch=$this->latestKillSwitch('global',0);$checks=[];
        $checks['product_publication']=['passed'=>(string)($product['status']??'')==='published'&&in_array((string)($product['visibility']??''),['public','unlisted'],true),'details'=>'Карточка опубликована и не является приватной.'];
        $checks['verified_monitoring_source']=['passed'=>$this->isVerifiedMonitoringSource($product),'details'=>'Источник должен быть публичным подтверждённым read-only счётом или портфелем.'];
        $checks['approved_policy']=['passed'=>(bool)$policy,'details'=>'Требуется утверждённая версия политики.'];
        $checks['global_kill_switch']=['passed'=>(string)($switch['state']??'')==='monitor_only','details'=>'Даже monitor_only не включает исполнение: это только режим подготовки.'];
        foreach(self::REQUIRED_AUDIT_SCOPES as $scope){$checks['audit_'.$scope]=['passed'=>$this->hasPassedAudit($scope),'details'=>'Требуется пройденная проверка: '.$scope.'.'];}
        $masked=trim($subscriberRefMasked);if($masked!==''){$masked=$this->maskedReference($masked);foreach(self::REQUIRED_CONSENT_TYPES as $type){$checks['consent_'.$type]=['passed'=>$this->hasAcceptedConsent($masked,(int)($policy['id']??0),$type),'details'=>'Требуется актуальное согласие: '.$type.'.'];}}
        else{$checks['subscriber_consents']=['passed'=>false,'details'=>'Индивидуальная готовность подписчика оценивается только по маскированной ссылке.'];}
        $allPassed=true;foreach($checks as $check){if(empty($check['passed'])){$allPassed=false;break;}}
        return ['product_id'=>$productId,'policy_id'=>(int)($policy['id']??0),'readiness_status'=>$allPassed?'review_required':'not_ready','execution_enabled'=>self::EXECUTION_ENABLED,'gate_mode'=>self::GATE_MODE,'checks'=>$checks,'generated_at'=>$this->now()];
    }

    /** @return array<string,mixed> */
    public function snapshotProductReadiness(int $productId,string $subscriberRefMasked=''): array
    {
        $row=$this->evaluateProduct($productId,$subscriberRefMasked);$now=$this->now();$id=$this->db->insert('trading_signal_copy_readiness_snapshots',['product_id'=>$productId,'policy_id'=>(int)$row['policy_id'],'readiness_status'=>(string)$row['readiness_status'],'checks_json'=>json_encode($row,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),'generated_at'=>$now,'created_at'=>$now]);$row['snapshot_id']=$id;return $row;
    }

    public function refreshAllReadiness(): int
    {
        $count=0;foreach($this->safeFindAll('trading_signal_products',[],['order'=>'id ASC']) as $product){$this->snapshotProductReadiness((int)$product['id']);$count++;}return $count;
    }

    /** @return array<string,mixed> */
    private function latestApprovedPolicy(): ?array { $rows=$this->safeFindAll('trading_signal_copy_policies',['status'=>'approved'],['order'=>'id DESC','limit'=>1]);return $rows[0]??null; }
    /** @return array<string,mixed>|null */
    private function latestKillSwitch(string $scope,int $refId): ?array { $rows=$this->safeFindAll('trading_signal_copy_kill_switches',['scope'=>$scope,'scope_ref_id'=>$refId],['order'=>'id DESC','limit'=>1]);return $rows[0]??null; }
    private function hasPassedAudit(string $scope): bool { $rows=$this->safeFindAll('trading_signal_copy_security_audits',['scope'=>$scope],['order'=>'id DESC','limit'=>1]);return (string)(($rows[0]['status']??''))==='passed'; }
    private function hasAcceptedConsent(string $masked,int $policyId,string $type): bool
    {
        if($policyId<=0){return false;}$rows=$this->safeFindAll('trading_signal_copy_consents',['subscriber_ref_masked'=>$masked,'policy_id'=>$policyId,'consent_type'=>$type],['order'=>'id DESC','limit'=>1]);$row=$rows[0]??null;if(!$row||(string)($row['status']??'')!=='accepted'){return false;}$expires=trim((string)($row['expires_at']??''));return $expires===''||strtotime($expires)>time();
    }
    /** @return array<string,mixed> */
    private function requirePolicy(int $id): array { $row=$this->safeFindOne('trading_signal_copy_policies',['id'=>$id]);if(!$row){throw new RuntimeException('Политика Readiness Gate не найдена.');}return $row; }
    private function maskedReference(string $value): string { $value=trim($value);if($value===''||strlen($value)>191){throw new RuntimeException('Укажите короткую маскированную ссылку подписчика.');}if(str_contains($value,'@')||preg_match('/\d{7,}/',$value)){throw new RuntimeException('Не сохраняйте email, номер счёта или персональные данные: используйте маскированную ссылку.');}return $value; }
    /** @param array<string,mixed> $input */
    private function flag(array $input,string $key,bool $default): int { return array_key_exists($key,$input)?(!empty($input[$key])?1:0):($default?1:0); }
    private function slugToken(string $value,string $fallback): string { $value=strtolower(trim($value));$value=preg_replace('/[^a-z0-9_-]+/','-',$value)??'';return trim($value,'-_')?:$fallback; }
    private function required(mixed $value,string $label): string { $value=trim((string)$value);if($value===''){throw new RuntimeException($label.' обязательно.');}return $value; }
    private function enum(string $value,array $allowed,string $fallback): string { return in_array($value,$allowed,true)?$value:$fallback; }
    private function now(): string { return date('Y-m-d H:i:s'); }
    /** @param array<int,array<string,mixed>> $rows @return array<int,array<string,mixed>> */
    private function decorateSnapshots(array $rows): array { foreach($rows as &$row){$decoded=json_decode((string)($row['checks_json']??''),true);$row['checks']=is_array($decoded)?$decoded:[];unset($row['checks_json']);}unset($row);return $rows; }
    /** @return array<int,array<string,mixed>> */
    private function safeFindAll(string $table,array $where=[],array $options=[]): array { try{return $this->db->findAll($table,$where,$options);}catch(Throwable $e){return [];} }
    /** @return array<string,mixed>|null */
    private function safeFindOne(string $table,array $where=[]): ?array { try{return $this->db->findOne($table,$where);}catch(Throwable $e){return null;} }
}
