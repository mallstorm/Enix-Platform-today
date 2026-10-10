<?php
namespace Enix\Services\Trading;

use Enix\Database\DatabaseInterface;
use RuntimeException;
use Throwable;

/**
 * Enix Platform 2.1.0 real-only operator gate for proprietary read-only Provider Relay sources.
 *
 * This service certifies observation relays only. It does not enable real-money
 * subscriber execution and does not contain broker order methods.
 */
final class TradingSignalProviderRelayCertificationService
{
    public const REAL_MONEY_ENABLED = true;
    public const CERTIFICATION_VALID_DAYS = 30;
    public const REQUIRED_CHECKS = [
        'relay_heartbeat_received',
        'read_only_surface_reviewed',
        'masked_account_reviewed',
        'masked_server_reviewed',
        'baseline_bootstrapped_reviewed',
        'outbox_retry_tested',
        'sequence_monotonic_tested',
        'provider_stale_tested',
    ];

    private DatabaseInterface $db;
    private string $rootDir;

    public function __construct(DatabaseInterface $db,string $rootDir)
    {
        $this->db=$db;$this->rootDir=rtrim($rootDir,'/\\');
    }

    /** @return array<string,mixed> */
    public function dashboard():array
    {
        return [
            'signal_provider_relay_bindings'=>$this->safeFindAll('trading_signal_provider_relay_bindings',[],['order'=>'id DESC','limit'=>100]),
            'signal_provider_relay_certifications'=>$this->safeFindAll('trading_signal_provider_relay_certifications',[],['order'=>'id DESC','limit'=>100]),
            'signal_provider_relay_certification_checks'=>$this->safeFindAll('trading_signal_provider_relay_certification_checks',[],['order'=>'id DESC','limit'=>200]),
            'signal_provider_relay_required_checks'=>self::REQUIRED_CHECKS,
            'signal_provider_relay_certification_valid_days'=>self::CERTIFICATION_VALID_DAYS,
            'signal_provider_relay_real_money_enabled'=>self::REAL_MONEY_ENABLED,
        ];
    }

    /** @param array<string,mixed> $provider @param array<string,mixed> $payload @return array<string,mixed> */
    public function observeHeartbeat(array $provider,array $payload):array
    {
        $relayId=substr(trim((string)($payload['relay_id']??'')),0,191);
        if($relayId===''){return ['observed'=>false,'reason'=>'legacy_or_generic_provider_heartbeat'];}
        if(empty($payload['read_only'])){throw new RuntimeException('Provider Relay обязан подтвердить read_only=true.');}
        $platform=$this->enum(strtolower(trim((string)($payload['terminal_platform']??''))),['mt4','mt5'],'');
        if($platform===''){return ['observed'=>false,'reason'=>'provider_relay_heartbeat_without_terminal_platform_requires_regression_upgrade'];}
        $providerTokenId=(int)($provider['id']??0);$productId=(int)($provider['product_id']??0);
        if($providerTokenId<=0||$productId<=0){throw new RuntimeException('Provider Relay token не привязан к стратегии.');}
        $now=$this->now();$row=[
            'provider_token_id'=>$providerTokenId,'product_id'=>$productId,'relay_id'=>$relayId,'terminal_platform'=>$platform,
            'account_masked'=>$this->maskValue((string)($payload['account_masked']??'')),'server_masked'=>$this->maskValue((string)($payload['server_masked']??'')),
            'read_only_attested'=>1,'source_version'=>substr(trim((string)($payload['relay_version']??$payload['source_version']??'')),0,64),
            'hostname'=>substr(trim((string)($payload['hostname']??'')),0,191),'positions_count'=>max(0,(int)($payload['positions_count']??0)),
            'outbox_count'=>max(0,(int)($payload['outbox_count']??0)),'baseline_bootstrapped'=>!empty($payload['bootstrapped'])?1:0,
            'last_heartbeat_at'=>$now,'updated_at'=>$now,
        ];
        $existing=$this->safeFindOne('trading_signal_provider_relay_bindings',['provider_token_id'=>$providerTokenId]);
        $sourceChanged=$existing&&$this->sourceChanged($existing,$row);
        if($existing){
            if($sourceChanged){$row['status']='source_changed';$row['certification_status']='invalidated';$row['certification_expires_at']=null;}
            elseif((string)($existing['certification_status']??'')==='passed'&&$this->future((string)($existing['certification_expires_at']??''))){$row['status']='certified_read_only';}
            else{$row['status']='observed_read_only';}
            $this->db->update('trading_signal_provider_relay_bindings',$row,['id'=>(int)$existing['id']]);$id=(int)$existing['id'];
        }else{
            $row+=['status'=>'observed_read_only','certification_required'=>0,'certification_status'=>'not_started','certification_expires_at'=>null,'last_event_at'=>null,'created_at'=>$now];
            $id=$this->db->insert('trading_signal_provider_relay_bindings',$row);
        }
        return ['observed'=>true,'binding_id'=>$id,'source_changed'=>(bool)$sourceChanged,'status'=>(string)($row['status']??'observed_read_only'),'real_money_enabled'=>true];
    }

    /** @param array<string,mixed> $provider */
    public function recordEvent(array $provider):void
    {
        $id=(int)($provider['id']??0);if($id<=0){return;}
        $binding=$this->safeFindOne('trading_signal_provider_relay_bindings',['provider_token_id'=>$id]);if(!$binding){return;}
        $this->db->update('trading_signal_provider_relay_bindings',['last_event_at'=>$this->now(),'updated_at'=>$this->now()],['id'=>(int)$binding['id']]);
    }

    /** @param array<string,mixed> $provider */
    public function assertProviderEventAllowed(array $provider):void
    {
        $id=(int)($provider['id']??0);if($id<=0){return;}
        $binding=$this->safeFindOne('trading_signal_provider_relay_bindings',['provider_token_id'=>$id]);
        if(!$binding||(int)($binding['certification_required']??0)!==1){return;}
        $this->assertBindingCertified($binding);
    }

    /** @param array<string,mixed> $input */
    public function setCertificationGate(array $input):void
    {
        $binding=$this->requireBinding((int)($input['binding_id']??0));$enabled=!empty($input['certification_required']);
        $this->requiredActor((string)($input['reviewed_by']??''));
        if($enabled){$this->assertBindingCertified($binding);}
        $this->db->update('trading_signal_provider_relay_bindings',['certification_required'=>$enabled?1:0,'updated_at'=>$this->now()],['id'=>(int)$binding['id']]);
    }

    /** @param array<string,mixed> $input */
    public function startCertification(array $input):int
    {
        $binding=$this->requireBinding((int)($input['binding_id']??0));
        if((int)($binding['read_only_attested']??0)!==1){throw new RuntimeException('Provider Relay не подтвердил read-only поверхность.');}
        $actor=$this->requiredActor((string)($input['started_by']??''));$now=$this->now();
        $id=$this->db->insert('trading_signal_provider_relay_certifications',[
            'binding_id'=>(int)$binding['id'],'provider_token_id'=>(int)$binding['provider_token_id'],'product_id'=>(int)$binding['product_id'],
            'status'=>'in_progress','checks_required'=>count(self::REQUIRED_CHECKS),'checks_passed'=>0,'evidence_summary_hash'=>'',
            'started_by'=>$actor,'certified_by'=>'','started_at'=>$now,'certified_at'=>null,'expires_at'=>null,'created_at'=>$now,'updated_at'=>$now,
        ]);
        $this->db->update('trading_signal_provider_relay_bindings',['status'=>'pending_review','certification_status'=>'in_progress','certification_expires_at'=>null,'updated_at'=>$now],['id'=>(int)$binding['id']]);
        return $id;
    }

    /** @param array<string,mixed> $input */
    public function recordCheck(array $input):int
    {
        $cert=$this->requireCertification((int)($input['certification_id']??0));
        if((string)($cert['status']??'')!=='in_progress'){throw new RuntimeException('Изменять можно только незавершённую сертификацию Provider Relay.');}
        $code=$this->enum((string)($input['check_code']??''),self::REQUIRED_CHECKS,'');if($code===''){throw new RuntimeException('Неподдерживаемый пункт проверки Provider Relay.');}
        $status=$this->enum((string)($input['status']??'pending'),['pending','passed','failed'],'pending');$actor=$this->requiredActor((string)($input['reviewed_by']??''));
        $evidence=(string)($input['evidence_ref']??'');if($status==='passed'&&trim($evidence)===''){throw new RuntimeException('Для passed-проверки нужен evidence_ref. В базе сохранится только SHA-256 hash.');}
        $now=$this->now();$row=['status'=>$status,'evidence_hash'=>$evidence!==''?hash('sha256',$evidence):'','review_note'=>substr(trim((string)($input['review_note']??'')),0,2000),'reviewed_by'=>$actor,'reviewed_at'=>$now,'updated_at'=>$now];
        $existing=$this->safeFindOne('trading_signal_provider_relay_certification_checks',['certification_id'=>(int)$cert['id'],'check_code'=>$code]);
        if($existing){$this->db->update('trading_signal_provider_relay_certification_checks',$row,['id'=>(int)$existing['id']]);$id=(int)$existing['id'];}
        else{$row+=['certification_id'=>(int)$cert['id'],'check_code'=>$code,'created_at'=>$now];$id=$this->db->insert('trading_signal_provider_relay_certification_checks',$row);}
        $this->refreshCounters((int)$cert['id']);return $id;
    }

    /** @param array<string,mixed> $input @return array<string,mixed> */
    public function finalizeCertification(array $input):array
    {
        $cert=$this->requireCertification((int)($input['certification_id']??0));if((string)($cert['status']??'')!=='in_progress'){throw new RuntimeException('Сертификация Provider Relay уже завершена.');}
        $binding=$this->requireBinding((int)$cert['binding_id']);if((int)($binding['read_only_attested']??0)!==1){throw new RuntimeException('Read-only attestation Provider Relay потеряна.');}
        if((int)($binding['baseline_bootstrapped']??0)!==1){throw new RuntimeException('Baseline Provider Relay ещё не зафиксирован.');}
        $checks=$this->checksByCode((int)$cert['id']);$missing=[];foreach(self::REQUIRED_CHECKS as $code){if(($checks[$code]['status']??'')!=='passed'){$missing[]=$code;}}
        if($missing){throw new RuntimeException('Нельзя завершить сертификацию Provider Relay. Не пройдены: '.implode(', ',$missing));}
        $actor=$this->requiredActor((string)($input['certified_by']??''));$now=$this->now();$expires=date('Y-m-d H:i:s',time()+self::CERTIFICATION_VALID_DAYS*86400);
        $summary=[];foreach(self::REQUIRED_CHECKS as $code){$summary[]=$code.':'.(string)($checks[$code]['evidence_hash']??'');}$summaryHash=hash('sha256',implode('|',$summary));
        $this->db->update('trading_signal_provider_relay_certifications',['status'=>'passed','checks_passed'=>count(self::REQUIRED_CHECKS),'evidence_summary_hash'=>$summaryHash,'certified_by'=>$actor,'certified_at'=>$now,'expires_at'=>$expires,'updated_at'=>$now],['id'=>(int)$cert['id']]);
        $this->db->update('trading_signal_provider_relay_bindings',['status'=>'certified_read_only','certification_status'=>'passed','certification_expires_at'=>$expires,'updated_at'=>$now],['id'=>(int)$binding['id']]);
        return ['certification_id'=>(int)$cert['id'],'status'=>'passed','expires_at'=>$expires,'real_money_enabled'=>true];
    }

    public function expireCertifications():int
    {
        $count=0;$now=$this->now();
        foreach($this->safeFindAll('trading_signal_provider_relay_certifications',['status'=>'passed']) as $cert){if(!$this->future((string)($cert['expires_at']??''))){$this->db->update('trading_signal_provider_relay_certifications',['status'=>'expired','updated_at'=>$now],['id'=>(int)$cert['id']]);$this->db->update('trading_signal_provider_relay_bindings',['status'=>'certification_expired','certification_status'=>'expired','certification_expires_at'=>(string)($cert['expires_at']??''),'updated_at'=>$now],['id'=>(int)$cert['binding_id']]);$count++;}}
        return $count;
    }

    /** @param array<string,mixed> $binding */
    private function assertBindingCertified(array $binding):void
    {
        if((string)($binding['status']??'')!=='certified_read_only'||(string)($binding['certification_status']??'')!=='passed'||!$this->future((string)($binding['certification_expires_at']??''))){throw new RuntimeException('Provider Relay certification отсутствует, истекла или аннулирована после смены источника.');}
    }
    /** @param array<string,mixed> $old @param array<string,mixed> $new */
    private function sourceChanged(array $old,array $new):bool
    {
        foreach(['relay_id','terminal_platform','account_masked','server_masked'] as $field){$a=(string)($old[$field]??'');$b=(string)($new[$field]??'');if($a!==''&&$b!==''&&$a!==$b){return true;}}
        return false;
    }
    private function refreshCounters(int $id):void{$checks=$this->checksByCode($id);$passed=0;foreach(self::REQUIRED_CHECKS as $code){if(($checks[$code]['status']??'')==='passed'){$passed++;}}$this->db->update('trading_signal_provider_relay_certifications',['checks_required'=>count(self::REQUIRED_CHECKS),'checks_passed'=>$passed,'updated_at'=>$this->now()],['id'=>$id]);}
    /** @return array<string,array<string,mixed>> */ private function checksByCode(int $id):array{$out=[];foreach($this->safeFindAll('trading_signal_provider_relay_certification_checks',['certification_id'=>$id]) as $row){$out[(string)$row['check_code']]=$row;}return $out;}
    private function requireBinding(int $id):array{$row=$id>0?$this->safeFindOne('trading_signal_provider_relay_bindings',['id'=>$id]):null;if(!$row){throw new RuntimeException('Provider Relay binding не найден.');}return $row;}
    private function requireCertification(int $id):array{$row=$id>0?$this->safeFindOne('trading_signal_provider_relay_certifications',['id'=>$id]):null;if(!$row){throw new RuntimeException('Сертификация Provider Relay не найдена.');}return $row;}
    private function requiredActor(string $value):string{$value=substr(trim($value),0,191);if($value===''){throw new RuntimeException('Не указан оператор Provider Relay review.');}return $value;}
    private function maskValue(string $value):string{$value=trim($value);if($value===''){return '';}$tail=substr($value,-4);return str_repeat('*',max(4,min(12,max(0,strlen($value)-4)))).$tail;}
    private function enum(string $value,array $allowed,string $default):string{return in_array($value,$allowed,true)?$value:$default;}
    private function future(string $value):bool{return $value!==''&&(strtotime($value)?:0)>time();}
    private function now():string{return date('Y-m-d H:i:s');}
    private function safeFindAll(string $table,array $conditions=[],array $options=[]):array{try{return $this->db->findAll($table,$conditions,$options);}catch(Throwable $e){error_log('Enix Platform provider relay certification read failed: '.$e->getMessage());return [];}}
    private function safeFindOne(string $table,array $conditions=[]):?array{try{return $this->db->findOne($table,$conditions);}catch(Throwable $e){error_log('Enix Platform provider relay certification read failed: '.$e->getMessage());return null;}}
}
