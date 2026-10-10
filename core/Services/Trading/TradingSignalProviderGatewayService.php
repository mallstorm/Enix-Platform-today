<?php
namespace Enix\Services\Trading;

use Enix\Database\DatabaseInterface;
use RuntimeException;
use Throwable;

/**
 * Enix Platform 2.1.0 real-only provider gateway.
 * A provider relay is read-only: it observes provider positions and publishes
 * signed normalized events. It never receives subscriber credentials and it
 * never sends broker commands.
 */
final class TradingSignalProviderGatewayService
{
    public const EVENT_TYPES=['open','modify','close'];
    private DatabaseInterface $db;
    private string $rootDir;
    private TradingSecretVault $vault;

    public function __construct(DatabaseInterface $db,string $rootDir){$this->db=$db;$this->rootDir=rtrim($rootDir,'/\\');$this->vault=new TradingSecretVault($this->rootDir);}
    public static function providerEventPath():string{return '/api/trading/signals/real/v1/provider/events';}
    public static function providerHeartbeatPath():string{return '/api/trading/signals/real/v1/provider/heartbeat';}

    /** @return array<string,mixed> */
    public function dashboard():array{return [
        'signal_real_provider_tokens'=>array_map(fn(array $r):array=>$this->decorateToken($r),$this->safeFindAll('trading_signal_real_provider_tokens',[],['order'=>'id DESC','limit'=>100])),
        'signal_real_provider_events'=>$this->safeFindAll('trading_signal_real_provider_events',[],['order'=>'id DESC','limit'=>100]),
        'signal_real_provider_event_endpoint'=>self::providerEventPath(),
        'signal_real_provider_heartbeat_endpoint'=>self::providerHeartbeatPath(),
        'signal_real_provider_downloads'=>[
            ['title'=>'MT5 read-only Provider Relay','file'=>'workers/signal_provider_mt5/EnixPlatform_Signals_MT5_ReadOnly_Provider_Relay.zip'],
            ['title'=>'MT4 read-only Provider Bridge','file'=>'workers/signal_provider_mt4_bridge/EnixPlatform_Signals_MT4_ReadOnly_Provider_Bridge.zip'],
        ],
    ];}

    /** Credentials are returned once. @return array<string,mixed> */
    public function issueProviderToken(int $productId,string $label='Signal Provider Relay'):array
    {
        $product=$this->safeFindOne('trading_signal_products',['id'=>$productId]);
        if(!$product||(string)($product['status']??'')!=='published'){throw new RuntimeException('Опубликованная стратегия не найдена.');}
        $token='sp_'.$this->base64Url(random_bytes(24));$secret=$this->base64Url(random_bytes(32));$now=$this->now();
        $id=$this->db->insert('trading_signal_real_provider_tokens',[
            'product_id'=>$productId,'label'=>substr(trim($label),0,191)?:'Signal Provider Relay','token_hash'=>hash('sha256',$token),'token_prefix'=>substr($token,0,14),'secret_cipher'=>$this->vault->encrypt($secret,'signal-real-provider-secret'),'status'=>'active','last_sequence_no'=>0,'last_ip'=>'','last_heartbeat_at'=>null,'last_event_at'=>null,'last_used_at'=>null,'created_at'=>$now,'revoked_at'=>null,
        ]);
        return ['id'=>$id,'token'=>$token,'secret'=>$secret,'product_id'=>$productId,'event_endpoint'=>self::providerEventPath(),'heartbeat_endpoint'=>self::providerHeartbeatPath(),'read_only'=>true];
    }
    public function revokeProviderToken(int $id):void{if($id>0){$this->db->update('trading_signal_real_provider_tokens',['status'=>'revoked','revoked_at'=>$this->now()],['id'=>$id]);}}
    public function pruneNonces():int{$count=0;foreach($this->safeFindAll('trading_signal_real_provider_nonces') as $row){if((strtotime((string)($row['expires_at']??''))?:0)<time()){$count+=$this->db->delete('trading_signal_real_provider_nonces',['id'=>(int)($row['id']??0)]);}}return $count;}

    /** @return array<string,mixed> */
    public function providerHeartbeat(string $raw,array $headers,string $ip=''):array
    {
        $provider=$this->verifySignedRequest($raw,$headers,'heartbeat');$payload=json_decode($raw!==''?$raw:'{}',true);if(!is_array($payload)){$payload=[];}
        $row=['last_ip'=>substr($ip,0,64),'last_heartbeat_at'=>$this->now(),'last_used_at'=>$this->now()];$this->db->update('trading_signal_real_provider_tokens',$row,['id'=>(int)$provider['id']]);(new TradingSignalRealHealthService($this->db,$this->rootDir))->observeProviderActivity(array_merge($provider,$row),$payload,$ip);$relay=(new TradingSignalProviderRelayCertificationService($this->db,$this->rootDir))->observeHeartbeat(array_merge($provider,$row),$payload);
        return ['ok'=>true,'provider_token_id'=>(int)$provider['id'],'product_id'=>(int)$provider['product_id'],'read_only'=>true,'provider_relay'=>$relay];
    }

    /** @return array<string,mixed> */
    public function ingestProviderEvent(string $raw,array $headers,string $ip=''):array
    {
        $provider=$this->verifySignedRequest($raw,$headers,'event');$payload=json_decode($raw,true);if(!is_array($payload)){throw new RuntimeException('Событие поставщика должно быть JSON.');}
        $productId=(int)($provider['product_id']??0);$product=$this->safeFindOne('trading_signal_products',['id'=>$productId]);if(!$product||(string)($product['status']??'')!=='published'){throw new RuntimeException('Опубликованная стратегия не найдена.');}
        $cert=new TradingSignalProviderRelayCertificationService($this->db,$this->rootDir);$cert->assertProviderEventAllowed($provider);
        $uuid=$this->safeRef((string)($payload['event_uuid']??''),'event_uuid');$sequence=max(0,(int)($payload['sequence_no']??0));if($sequence<=0){throw new RuntimeException('sequence_no должен быть положительным.');}
        $type=$this->enum(strtolower((string)($payload['event_type']??'')),self::EVENT_TYPES,'');if($type===''){throw new RuntimeException('Неподдерживаемый event_type.');}
        $existing=$this->safeFindOne('trading_signal_real_provider_events',['event_uuid'=>$uuid]);if($existing){return ['ok'=>true,'duplicate'=>true,'event_id'=>(int)$existing['id'],'real_jobs_created'=>0];}
        if($this->safeFindOne('trading_signal_real_provider_events',['product_id'=>$productId,'sequence_no'=>$sequence])){throw new RuntimeException('sequence_no уже использован для этой стратегии.');}
        $positionRef=$this->safeRef((string)($payload['provider_position_ref']??''),'provider_position_ref');$symbol=$this->safeSymbol((string)($payload['symbol']??''));$side=$this->enum(strtolower((string)($payload['side']??'buy')),['buy','sell'],'buy');$volume=max(0,(float)($payload['volume']??0));if($type==='open'&&$volume<=0){throw new RuntimeException('Для open-события нужен положительный volume.');}
        $now=$this->now();$id=$this->db->insert('trading_signal_real_provider_events',[
            'product_id'=>$productId,'provider_token_id'=>(int)$provider['id'],'event_uuid'=>$uuid,'sequence_no'=>$sequence,'event_type'=>$type,'provider_position_ref'=>$positionRef,'symbol'=>$symbol,'side'=>$side,'volume'=>$volume,'price'=>max(0,(float)($payload['price']??0)),'stop_loss'=>max(0,(float)($payload['stop_loss']??0)),'take_profit'=>max(0,(float)($payload['take_profit']??0)),'occurred_at'=>$this->safeDateTime((string)($payload['occurred_at']??''))?:$now,'payload_json'=>json_encode($this->sanitizePayload($payload),JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),'status'=>'accepted','created_at'=>$now,
        ]);
        $this->db->update('trading_signal_real_provider_tokens',['last_sequence_no'=>$sequence,'last_ip'=>substr($ip,0,64),'last_event_at'=>$now,'last_used_at'=>$now],['id'=>(int)$provider['id']]);$cert->recordEvent($provider);
        $jobs=(new TradingSignalRealCopyService($this->db,$this->rootDir))->fanoutAcceptedProviderEvent($id);
        return ['ok'=>true,'duplicate'=>false,'event_id'=>$id,'real_jobs_created'=>$jobs];
    }

    /** @return array<string,mixed> */
    private function verifySignedRequest(string $raw,array $headers,string $scope):array
    {
        $token=trim((string)($headers['token']??''));$ts=(int)($headers['timestamp']??0);$nonce=trim((string)($headers['nonce']??''));$signature=trim((string)($headers['signature']??''));
        if($token===''||$ts<=0||$nonce===''||$signature===''){throw new RuntimeException('Не заполнены HMAC-заголовки Provider Relay.');}if(abs(time()-$ts)>300){throw new RuntimeException('Timestamp Provider Relay просрочен.');}
        $row=$this->safeFindOne('trading_signal_real_provider_tokens',['token_hash'=>hash('sha256',$token),'status'=>'active']);if(!$row){throw new RuntimeException('Provider Relay token не найден или отозван.');}
        $nonceHash=hash('sha256',$nonce);if($this->safeFindOne('trading_signal_real_provider_nonces',['provider_token_id'=>(int)$row['id'],'nonce_hash'=>$nonceHash])){throw new RuntimeException('Повтор Provider Relay nonce заблокирован.');}
        $secret=$this->vault->decrypt((string)$row['secret_cipher'],'signal-real-provider-secret');$expected=hash_hmac('sha256',$scope."\n".$ts."\n".$nonce."\n".$raw,$secret);if(!hash_equals($expected,$signature)){throw new RuntimeException('Некорректная HMAC-подпись Provider Relay.');}
        $this->db->insert('trading_signal_real_provider_nonces',['provider_token_id'=>(int)$row['id'],'scope'=>$scope,'nonce_hash'=>$nonceHash,'expires_at'=>date('Y-m-d H:i:s',time()+600),'created_at'=>$this->now()]);return $row;
    }
    /** @return array<string,mixed> */ private function decorateToken(array $row):array{unset($row['token_hash'],$row['secret_cipher']);$row['token_display']=(string)($row['token_prefix']??'').'…';return $row;}
    /** @return array<string,mixed> */ private function sanitizePayload(array $p):array{return array_intersect_key($p,array_flip(['event_uuid','sequence_no','event_type','provider_position_ref','symbol','side','volume','price','stop_loss','take_profit','occurred_at']));}
    private function safeRef(string $v,string $label):string{$v=substr(preg_replace('/[^A-Za-z0-9_.:@-]/','',trim($v))??'',0,191);if($v===''){throw new RuntimeException('Не указан '.$label.'.');}return $v;}
    private function safeSymbol(string $v):string{$v=strtoupper(substr(preg_replace('/[^A-Za-z0-9._-]/','',trim($v))??'',0,64));if($v===''){throw new RuntimeException('Не указан symbol.');}return $v;}
    private function safeDateTime(string $v):string{$ts=strtotime(trim($v));return $ts?date('Y-m-d H:i:s',$ts):'';}
    private function enum(string $v,array $allowed,string $fallback):string{return in_array($v,$allowed,true)?$v:$fallback;}
    private function base64Url(string $v):string{return rtrim(strtr(base64_encode($v),'+/','-_'),'=');}
    private function now():string{return date('Y-m-d H:i:s');}
    private function safeFindAll(string $table,array $where=[],array $options=[]):array{try{return $this->db->findAll($table,$where,$options);}catch(Throwable $e){error_log('Enix Platform Provider Gateway read failed: '.$e->getMessage());return [];}}
    private function safeFindOne(string $table,array $where=[]):?array{try{return $this->db->findOne($table,$where);}catch(Throwable $e){error_log('Enix Platform Provider Gateway read failed: '.$e->getMessage());return null;}}
}
