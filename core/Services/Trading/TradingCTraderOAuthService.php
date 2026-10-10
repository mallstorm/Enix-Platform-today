<?php
namespace Enix\Services\Trading;

use Enix\Database\DatabaseInterface;
use RuntimeException;
use Throwable;

/**
 * Enix Platform 2.1.0: separate cTrader Open API read-only OAuth gateway.
 * The OAuth scope is intentionally hard-coded to "accounts". This service
 * never asks for trading permission and never contains execution commands.
 */
final class TradingCTraderOAuthService
{
    private const AUTH_URL = 'https://id.ctrader.com/my/settings/openapi/grantingaccess/';
    private const TOKEN_URL = 'https://openapi.ctrader.com/apps/token';
    private DatabaseInterface $db;
    private string $rootDir;
    private TradingSecretVault $vault;
    /** @var null|callable(string,array):array */
    private $httpGetJson;

    public function __construct(DatabaseInterface $db, string $rootDir, ?callable $httpGetJson = null)
    {
        $this->db=$db;$this->rootDir=rtrim($rootDir,'/\\');$this->vault=new TradingSecretVault($this->rootDir);$this->httpGetJson=$httpGetJson;
    }

    public static function callbackPath(): string { return '/api/trading/ctrader/oauth/callback'; }
    public static function claimPath(): string { return '/api/trading/ctrader/v1/jobs/claim'; }
    public static function submitPath(): string { return '/api/trading/ctrader/v1/jobs/submit'; }
    public static function failPath(): string { return '/api/trading/ctrader/v1/jobs/fail'; }

    public function dashboard(): array
    {
        return [
            'ctrader_settings'=>$this->decorateSettings($this->safeFindOne('trading_ctrader_app_settings')??[]),
            'ctrader_connections'=>array_map(fn(array $r):array=>$this->decorateConnection($r),$this->safeFindAll('trading_ctrader_connections',[],['order'=>'id DESC'])),
            'ctrader_accounts'=>$this->safeFindAll('trading_ctrader_accounts',[],['order'=>'id DESC']),
            'ctrader_worker_tokens'=>array_map(fn(array $r):array=>$this->decorateWorkerToken($r),$this->safeFindAll('trading_ctrader_worker_tokens',[],['order'=>'id DESC'])),
            'ctrader_jobs'=>$this->safeFindAll('trading_ctrader_jobs',[],['order'=>'id DESC','limit'=>40]),
            'ctrader_events'=>$this->safeFindAll('trading_ctrader_events',[],['order'=>'id DESC','limit'=>40]),
            'ctrader_callback_endpoint'=>self::callbackPath(),
            'ctrader_claim_endpoint'=>self::claimPath(),
            'ctrader_submit_endpoint'=>self::submitPath(),
            'ctrader_fail_endpoint'=>self::failPath(),
            'ctrader_worker_downloads'=>[
                ['title'=>'Скачать cTrader OAuth Collector','file'=>'../workers/ctrader_oauth/EnixPlatform_cTrader_OAuth_Collector.zip'],
                ['title'=>'Инструкция cTrader OAuth Collector','file'=>'../workers/ctrader_oauth/README_RU.md'],
                ['title'=>'Пример конфигурации worker-а','file'=>'../workers/ctrader_oauth/config.example.json'],
            ],
        ];
    }

    public function saveAppSettings(array $input): int
    {
        $clientId=trim((string)($input['client_id']??''));$clientSecret=trim((string)($input['client_secret']??''));$redirect=trim((string)($input['redirect_uri']??''));
        $existing=$this->safeFindOne('trading_ctrader_app_settings');
        if($clientId===''&&$existing){$clientId=$this->vault->decrypt((string)($existing['client_id_cipher']??''),'ctrader-client-id');}
        if($clientSecret===''&&$existing){$clientSecret=$this->vault->decrypt((string)($existing['client_secret_cipher']??''),'ctrader-client-secret');}
        if($clientId===''||$clientSecret===''){throw new RuntimeException('Укажите Client ID и Client Secret приложения cTrader Open API.');}
        if(!filter_var($redirect,FILTER_VALIDATE_URL)){throw new RuntimeException('Укажите корректный callback URL cTrader OAuth.');}
        $scheme=strtolower((string)parse_url($redirect,PHP_URL_SCHEME));
        if(!in_array($scheme,['https','http'],true)){throw new RuntimeException('Callback URL должен использовать HTTP или HTTPS.');}
        $now=date('Y-m-d H:i:s');$data=['client_id_cipher'=>$this->vault->encrypt($clientId,'ctrader-client-id'),'client_secret_cipher'=>$this->vault->encrypt($clientSecret,'ctrader-client-secret'),'redirect_uri'=>$redirect,'scope'=>'accounts','status'=>'configured','updated_at'=>$now];
        if($existing){$this->db->update('trading_ctrader_app_settings',$data,['id'=>(int)$existing['id']]);return (int)$existing['id'];}
        $data['created_at']=$now;return $this->db->insert('trading_ctrader_app_settings',$data);
    }

    /** @return array{url:string,state:string,expires_at:string} */
    public function beginAuthorization(): array
    {
        $settings=$this->requireSettings();$state=$this->base64Url(random_bytes(32));$expires=date('Y-m-d H:i:s',time()+600);$now=date('Y-m-d H:i:s');
        $this->pruneStates();$this->db->insert('trading_ctrader_oauth_states',['state_hash'=>hash('sha256',$state),'expires_at'=>$expires,'used_at'=>null,'created_at'=>$now]);
        $query=http_build_query(['client_id'=>$this->vault->decrypt((string)$settings['client_id_cipher'],'ctrader-client-id'),'redirect_uri'=>(string)$settings['redirect_uri'],'scope'=>'accounts','product'=>'web','state'=>$state],'','&',PHP_QUERY_RFC3986);
        return ['url'=>self::AUTH_URL.'?'.$query,'state'=>$state,'expires_at'=>$expires];
    }

    public function completeAuthorization(string $code,string $state,string $label='cTrader OAuth'): int
    {
        $code=trim($code);$state=trim($state);if($code===''||$state===''){throw new RuntimeException('OAuth callback cTrader не содержит code или state.');}
        $row=$this->safeFindOne('trading_ctrader_oauth_states',['state_hash'=>hash('sha256',$state)]);
        if(!$row||!empty($row['used_at'])||(strtotime((string)($row['expires_at']??''))?:0)<time()){throw new RuntimeException('OAuth state cTrader просрочен, уже использован или неизвестен.');}
        $settings=$this->requireSettings();$response=$this->requestToken([
            'grant_type'=>'authorization_code','code'=>$code,'client_id'=>$this->vault->decrypt((string)$settings['client_id_cipher'],'ctrader-client-id'),
            'client_secret'=>$this->vault->decrypt((string)$settings['client_secret_cipher'],'ctrader-client-secret'),'redirect_uri'=>(string)$settings['redirect_uri'],
        ]);
        $access=trim((string)($response['accessToken']??$response['access_token']??''));$refresh=trim((string)($response['refreshToken']??$response['refresh_token']??''));$seconds=max(60,(int)($response['expiresIn']??$response['expires_in']??2628000));
        if($access===''||$refresh===''){throw new RuntimeException('cTrader не вернул access token или refresh token.');}
        $now=date('Y-m-d H:i:s');$this->db->update('trading_ctrader_oauth_states',['used_at'=>$now],['id'=>(int)$row['id']]);
        $id=$this->db->insert('trading_ctrader_connections',['label'=>trim($label)!==''?trim($label):'cTrader OAuth','access_token_cipher'=>$this->vault->encrypt($access,'ctrader-access-token'),'refresh_token_cipher'=>$this->vault->encrypt($refresh,'ctrader-refresh-token'),'token_type'=>(string)($response['tokenType']??$response['token_type']??'bearer'),'permission_scope'=>'accounts','expires_at'=>date('Y-m-d H:i:s',time()+$seconds),'status'=>'active','last_error'=>'','last_sync_at'=>null,'created_at'=>$now,'updated_at'=>$now]);
        $this->event(0,$id,'oauth_connected','Создано read-only OAuth-подключение cTrader.',['scope'=>'accounts']);$this->queueDiscoverAccounts($id);return $id;
    }

    public function refreshConnectionToken(int $connectionId): void
    {
        $connection=$this->requireConnection($connectionId);$settings=$this->requireSettings();$response=$this->requestToken([
            'grant_type'=>'refresh_token','refresh_token'=>$this->vault->decrypt((string)$connection['refresh_token_cipher'],'ctrader-refresh-token'),
            'client_id'=>$this->vault->decrypt((string)$settings['client_id_cipher'],'ctrader-client-id'),'client_secret'=>$this->vault->decrypt((string)$settings['client_secret_cipher'],'ctrader-client-secret'),
        ]);
        $access=trim((string)($response['accessToken']??$response['access_token']??''));$refresh=trim((string)($response['refreshToken']??$response['refresh_token']??''));$seconds=max(60,(int)($response['expiresIn']??$response['expires_in']??2628000));
        if($access===''||$refresh===''){throw new RuntimeException('Не удалось обновить токены cTrader.');}
        $now=date('Y-m-d H:i:s');$this->db->update('trading_ctrader_connections',['access_token_cipher'=>$this->vault->encrypt($access,'ctrader-access-token'),'refresh_token_cipher'=>$this->vault->encrypt($refresh,'ctrader-refresh-token'),'expires_at'=>date('Y-m-d H:i:s',time()+$seconds),'status'=>'active','last_error'=>'','updated_at'=>$now],['id'=>$connectionId]);
        $this->event(0,$connectionId,'token_refreshed','Access token cTrader обновлён.');
    }

    public function revokeConnection(int $connectionId): void
    {
        if($connectionId<=0){return;}$now=date('Y-m-d H:i:s');$this->db->update('trading_ctrader_connections',['status'=>'revoked','updated_at'=>$now],['id'=>$connectionId]);
        foreach($this->safeFindAll('trading_ctrader_jobs',['connection_id'=>$connectionId]) as $job){if(in_array((string)($job['status']??''),['pending','processing'],true)){$this->db->update('trading_ctrader_jobs',['status'=>'cancelled','updated_at'=>$now],['id'=>(int)$job['id']]);}}
        $this->event(0,$connectionId,'revoked','OAuth-подключение cTrader отозвано в Enix Platform.');
    }

    /** Token and HMAC secret are shown only once. */
    public function issueWorkerToken(string $label='cTrader OAuth Collector'): array
    {
        $token='ctw_'.$this->base64Url(random_bytes(24));$secret=$this->base64Url(random_bytes(32));$now=date('Y-m-d H:i:s');
        $id=$this->db->insert('trading_ctrader_worker_tokens',['label'=>trim($label)!==''?trim($label):'cTrader OAuth Collector','token_hash'=>hash('sha256',$token),'token_prefix'=>substr($token,0,16),'secret_cipher'=>$this->vault->encrypt($secret,'ctrader-worker-secret'),'status'=>'active','last_seen_at'=>null,'last_used_at'=>null,'hostname'=>'','collector_version'=>'','revoked_at'=>null,'created_at'=>$now]);
        return ['id'=>$id,'token'=>$token,'secret'=>$secret,'claim_endpoint'=>self::claimPath(),'submit_endpoint'=>self::submitPath(),'fail_endpoint'=>self::failPath()];
    }

    public function revokeWorkerToken(int $id): void { if($id>0){$this->db->update('trading_ctrader_worker_tokens',['status'=>'revoked','revoked_at'=>date('Y-m-d H:i:s')],['id'=>$id]);} }

    public function queueDiscoverAccounts(int $connectionId): int { $this->requireConnection($connectionId); return $this->queueJob($connectionId,0,'discover_accounts'); }

    public function queueSyncAccounts(int $connectionId=0): int
    {
        $count=0;$rows=$connectionId>0?$this->safeFindAll('trading_ctrader_accounts',['connection_id'=>$connectionId]):$this->safeFindAll('trading_ctrader_accounts');
        foreach($rows as $row){if((int)($row['linked_trading_account_id']??0)>0&&($this->safeFindOne('trading_ctrader_connections',['id'=>(int)$row['connection_id'],'status'=>'active']))){$count+=$this->queueJob((int)$row['connection_id'],(int)$row['id'],'sync_account')>0?1:0;}}
        return $count;
    }

    public function linkDiscoveredAccount(int $ctraderAccountId,string $visibility='private'): int
    {
        $row=$this->safeFindOne('trading_ctrader_accounts',['id'=>$ctraderAccountId]);if(!$row){throw new RuntimeException('Найденный cTrader-счёт не существует.');}
        $linked=(int)($row['linked_trading_account_id']??0);if($linked>0){return $linked;}
        $broker=$this->ensureCTraderBroker((string)($row['broker_title']??'cTrader Broker'));$visibility=in_array($visibility,['public','private','unlisted'],true)?$visibility:'private';$now=date('Y-m-d H:i:s');
        $this->db->beginTransaction();try{
            $id=$this->db->insert('trading_accounts',['portfolio_id'=>0,'robot_id'=>0,'broker_id'=>$broker,'broker_server_id'=>0,'title'=>'cTrader '.((string)($row['account_login_masked']??'')),'platform'=>'ctrader','account_login_masked'=>(string)($row['account_login_masked']??''),'account_type'=>(string)($row['account_type']??'unknown'),'currency'=>(string)($row['currency']??'USD'),'leverage'=>(string)($row['leverage']??''),'visibility'=>$visibility,'verification_status'=>'pending','sync_status'=>'awaiting_ctrader_sync','started_at'=>$now,'last_sync_at'=>null,'created_at'=>$now,'updated_at'=>$now]);
            $this->db->insert('trading_account_permissions',['account_id'=>$id,'permissions_json'=>json_encode(TradingPortfolioService::defaultPublicPermissions(),JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),'created_at'=>$now]);
            foreach(['connection','history','ownership','real_account'] as $type){$this->db->insert('trading_account_verifications',['account_id'=>$id,'verification_type'=>$type,'status'=>'pending','details_json'=>'{}','created_at'=>$now]);}
            $this->db->update('trading_ctrader_accounts',['linked_trading_account_id'=>$id,'is_selected'=>1,'status'=>'linked','updated_at'=>$now],['id'=>$ctraderAccountId]);$this->db->commit();$this->queueJob((int)$row['connection_id'],$ctraderAccountId,'sync_account');return $id;
        }catch(Throwable $e){$this->db->rollback();throw $e;}
    }

    /** @return array<string,mixed> */
    public function claimJob(string $rawBody,array $headers,string $ip=''): array
    {
        $worker=$this->verifyWorkerRequest($rawBody,$headers,'claim');$payload=json_decode($rawBody!==''?$rawBody:'{}',true);if(!is_array($payload)){$payload=[];}$this->updateWorkerHeartbeat($worker,$payload,$ip);$this->releaseExpiredProcessingJobs();$now=date('Y-m-d H:i:s');
        foreach($this->safeFindAll('trading_ctrader_jobs',['status'=>'pending'],['order'=>'available_at ASC, id ASC','limit'=>30]) as $job){
            if((strtotime((string)($job['available_at']??''))?:0)>time()){continue;}$connection=$this->safeFindOne('trading_ctrader_connections',['id'=>(int)$job['connection_id'],'status'=>'active']);if(!$connection){$this->failJob((int)$job['id'],'Активное OAuth-подключение cTrader не найдено.');continue;}
            if((strtotime((string)($connection['expires_at']??''))?:0)<time()+86400){$this->refreshConnectionToken((int)$connection['id']);$connection=$this->requireConnection((int)$connection['id']);}
            $settings=$this->requireSettings();$account=(int)($job['ctrader_account_id']??0)>0?$this->safeFindOne('trading_ctrader_accounts',['id'=>(int)$job['ctrader_account_id']]):null;
            $this->db->update('trading_ctrader_jobs',['status'=>'processing','attempts'=>((int)($job['attempts']??0))+1,'lease_until'=>date('Y-m-d H:i:s',time()+180),'updated_at'=>$now],['id'=>(int)$job['id']]);$this->db->update('trading_ctrader_worker_tokens',['last_used_at'=>$now],['id'=>(int)$worker['id']]);
            $this->event((int)$job['id'],(int)$connection['id'],'claimed','Задание выдано отдельному read-only cTrader worker-у.',['ip'=>$ip,'worker'=>(int)$worker['id']]);
            return ['job_id'=>(int)$job['id'],'action'=>(string)$job['action'],'history_days'=>365,'oauth'=>['scope'=>'accounts','client_id'=>$this->vault->decrypt((string)$settings['client_id_cipher'],'ctrader-client-id'),'client_secret'=>$this->vault->decrypt((string)$settings['client_secret_cipher'],'ctrader-client-secret'),'access_token'=>$this->vault->decrypt((string)$connection['access_token_cipher'],'ctrader-access-token')],'account'=>$account?['row_id'=>(int)$account['id'],'ctid_trader_account_id'=>(string)$account['ctid_trader_account_id'],'linked_trading_account_id'=>(int)($account['linked_trading_account_id']??0),'currency'=>(string)($account['currency']??'USD')]:null];
        }
        return ['job_id'=>0,'message'=>'Нет заданий cTrader OAuth.'];
    }

    /** @return array<string,mixed> */
    public function submitJob(string $rawBody,array $headers,string $ip=''): array
    {
        $worker=$this->verifyWorkerRequest($rawBody,$headers,'submit');$payload=json_decode($rawBody,true);if(!is_array($payload)){throw new RuntimeException('Пакет cTrader collector должен быть JSON.');}$jobId=(int)($payload['job_id']??0);$job=$this->safeFindOne('trading_ctrader_jobs',['id'=>$jobId]);if(!$job||(string)($job['status']??'')!=='processing'){throw new RuntimeException('Задание cTrader не найдено или не находится в обработке.');}$data=(array)($payload['payload']??[]);$action=(string)($job['action']??'');
        try{
            if($action==='discover_accounts'){$accepted=$this->storeDiscoveredAccounts((int)$job['connection_id'],(array)($data['accounts']??[]));}
            elseif($action==='sync_account'){$row=$this->safeFindOne('trading_ctrader_accounts',['id'=>(int)$job['ctrader_account_id']]);$linked=(int)($row['linked_trading_account_id']??0);if(!$row||$linked<=0){throw new RuntimeException('cTrader-счёт не привязан к торговому счёту Enix Platform.');}$data['platform']='ctrader';$accepted=(new TradingPublisherService($this->db,$this->rootDir))->storeReadOnlyAdapterPayload($linked,$data,'ctrader_oauth',$ip);$this->db->update('trading_ctrader_accounts',['status'=>'active','last_sync_at'=>date('Y-m-d H:i:s'),'updated_at'=>date('Y-m-d H:i:s')],['id'=>(int)$row['id']]);}
            else{throw new RuntimeException('Неизвестное действие cTrader worker-а.');}
            $now=date('Y-m-d H:i:s');$this->db->update('trading_ctrader_jobs',['status'=>'success','lease_until'=>null,'last_error'=>'','updated_at'=>$now],['id'=>$jobId]);$this->db->update('trading_ctrader_connections',['last_sync_at'=>$now,'last_error'=>'','updated_at'=>$now],['id'=>(int)$job['connection_id']]);$this->db->update('trading_ctrader_worker_tokens',['last_used_at'=>$now],['id'=>(int)$worker['id']]);$this->event($jobId,(int)$job['connection_id'],'success','Результат cTrader worker-а принят.',['accepted'=>$accepted]);return ['ok'=>true,'job_id'=>$jobId,'accepted'=>$accepted];
        }catch(Throwable $e){$this->failJob($jobId,$e->getMessage());throw $e;}
    }

    public function reportJobFailure(string $rawBody,array $headers,string $ip=''): array
    {
        $worker=$this->verifyWorkerRequest($rawBody,$headers,'fail');$payload=json_decode($rawBody,true);if(!is_array($payload)){throw new RuntimeException('Отчёт cTrader worker-а должен быть JSON.');}$jobId=(int)($payload['job_id']??0);if($jobId<=0){throw new RuntimeException('Не указан job_id cTrader.');}$this->updateWorkerHeartbeat($worker,(array)($payload['details']??[]),$ip);$this->failJob($jobId,substr(trim((string)($payload['message']??'Ошибка cTrader worker-а.')),0,1000));return ['ok'=>true,'job_id'=>$jobId,'status'=>'reported'];
    }

    public function releaseExpiredProcessingJobs(): int
    {
        $released=0;foreach($this->safeFindAll('trading_ctrader_jobs',['status'=>'processing']) as $job){$until=strtotime((string)($job['lease_until']??''))?:0;if($until<=0||$until>time()){continue;}$attempts=(int)($job['attempts']??0);$status=$attempts>=3?'error':'pending';$message='Lease cTrader worker-а истёк до submit или fail.';$this->db->update('trading_ctrader_jobs',['status'=>$status,'available_at'=>date('Y-m-d H:i:s'),'lease_until'=>null,'last_error'=>$message,'updated_at'=>date('Y-m-d H:i:s')],['id'=>(int)$job['id']]);$this->event((int)$job['id'],(int)$job['connection_id'],'lease_expired',$message,['attempts'=>$attempts]);$released++;}return $released;
    }

    public function pruneNonces(): int
    {
        $count=0;foreach($this->safeFindAll('trading_ctrader_worker_nonces') as $row){if((strtotime((string)($row['expires_at']??''))?:0)<time()){$count+=$this->db->delete('trading_ctrader_worker_nonces',['id'=>(int)$row['id']]);}}return $count;
    }

    private function storeDiscoveredAccounts(int $connectionId,array $accounts): array
    {
        $count=0;$now=date('Y-m-d H:i:s');foreach($accounts as $account){if(!is_array($account)){continue;}$id=(string)($account['ctid_trader_account_id']??$account['account_id']??'');if($id===''||!preg_match('/^\d+$/',$id)){continue;}$row=$this->safeFindOne('trading_ctrader_accounts',['connection_id'=>$connectionId,'ctid_trader_account_id'=>$id]);$data=['account_login_masked'=>substr((string)($account['account_login_masked']??$this->maskLogin($id)),0,64),'broker_title'=>substr(trim((string)($account['broker_title']??'cTrader Broker')),0,255),'account_type'=>in_array((string)($account['account_type']??''),['real','demo','contest','unknown'],true)?(string)$account['account_type']:'unknown','currency'=>$this->currency((string)($account['currency']??'USD')),'leverage'=>substr(trim((string)($account['leverage']??'')),0,64),'status'=>$row&&((int)($row['linked_trading_account_id']??0)>0)?'linked':'discovered','updated_at'=>$now];if($row){$this->db->update('trading_ctrader_accounts',$data,['id'=>(int)$row['id']]);}else{$data+=['connection_id'=>$connectionId,'ctid_trader_account_id'=>$id,'is_selected'=>0,'linked_trading_account_id'=>0,'last_sync_at'=>null,'created_at'=>$now];$this->db->insert('trading_ctrader_accounts',$data);}$count++;}return ['accounts'=>$count];
    }

    private function queueJob(int $connectionId,int $ctraderAccountId,string $action): int
    {
        foreach($this->safeFindAll('trading_ctrader_jobs',['connection_id'=>$connectionId,'ctrader_account_id'=>$ctraderAccountId,'action'=>$action]) as $job){if(in_array((string)($job['status']??''),['pending','processing'],true)){return (int)$job['id'];}}
        $now=date('Y-m-d H:i:s');$id=$this->db->insert('trading_ctrader_jobs',['connection_id'=>$connectionId,'ctrader_account_id'=>$ctraderAccountId,'action'=>$action,'status'=>'pending','attempts'=>0,'available_at'=>$now,'lease_until'=>null,'last_error'=>'','created_at'=>$now,'updated_at'=>$now]);$this->event($id,$connectionId,'queued','Задание cTrader поставлено в очередь.',['action'=>$action,'ctrader_account_id'=>$ctraderAccountId]);return $id;
    }

    private function failJob(int $jobId,string $message): void
    {
        $job=$this->safeFindOne('trading_ctrader_jobs',['id'=>$jobId]);if(!$job){throw new RuntimeException('Задание cTrader не найдено.');}$attempts=(int)($job['attempts']??0);$status=$attempts>=3?'error':'pending';$this->db->update('trading_ctrader_jobs',['status'=>$status,'available_at'=>date('Y-m-d H:i:s',time()+min(3600,max(30,$attempts*120))),'lease_until'=>null,'last_error'=>$message,'updated_at'=>date('Y-m-d H:i:s')],['id'=>$jobId]);$this->db->update('trading_ctrader_connections',['last_error'=>$message,'updated_at'=>date('Y-m-d H:i:s')],['id'=>(int)$job['connection_id']]);$this->event($jobId,(int)$job['connection_id'],'error',$message,['attempts'=>$attempts]);
    }

    private function verifyWorkerRequest(string $rawBody,array $headers,string $scope): array
    {
        if(strlen($rawBody)>2*1024*1024){throw new RuntimeException('Пакет cTrader collector превышает 2 МБ.');}$token=trim((string)($headers['token']??''));$timestamp=(int)($headers['timestamp']??0);$nonce=trim((string)($headers['nonce']??''));$signature=strtolower(trim((string)($headers['signature']??'')));
        if($token===''||$timestamp<=0||$nonce===''||$signature===''){throw new RuntimeException('Отсутствуют заголовки cTrader collector.');}if(abs(time()-$timestamp)>300){throw new RuntimeException('Пакет cTrader collector просрочен.');}if(!preg_match('/^[A-Za-z0-9_.:-]{12,128}$/',$nonce)){throw new RuntimeException('Некорректный nonce cTrader collector.');}if(!preg_match('/^[a-f0-9]{64}$/',$signature)){throw new RuntimeException('Некорректная подпись cTrader collector.');}
        $this->pruneNonces();$worker=$this->safeFindOne('trading_ctrader_worker_tokens',['token_hash'=>hash('sha256',$token),'status'=>'active']);if(!$worker){throw new RuntimeException('Токен cTrader collector не найден или отозван.');}if($this->safeFindOne('trading_ctrader_worker_nonces',['worker_token_id'=>(int)$worker['id'],'nonce'=>$scope.':'.$nonce])){throw new RuntimeException('Повторная отправка cTrader collector заблокирована.');}$canonical=$timestamp."\n".$nonce."\n".hash('sha256',$rawBody);$expected=hash_hmac('sha256',$canonical,$this->vault->decrypt((string)$worker['secret_cipher'],'ctrader-worker-secret'));if(!hash_equals($expected,$signature)){throw new RuntimeException('Подпись cTrader collector не подтверждена.');}$this->db->insert('trading_ctrader_worker_nonces',['worker_token_id'=>(int)$worker['id'],'nonce'=>$scope.':'.$nonce,'expires_at'=>date('Y-m-d H:i:s',time()+900),'created_at'=>date('Y-m-d H:i:s')]);return $worker;
    }

    private function updateWorkerHeartbeat(array $worker,array $payload,string $ip): void
    {
        $this->db->update('trading_ctrader_worker_tokens',['last_seen_at'=>date('Y-m-d H:i:s'),'last_used_at'=>date('Y-m-d H:i:s'),'hostname'=>substr(trim((string)($payload['hostname']??'')),0,255),'collector_version'=>substr(preg_replace('/[^A-Za-z0-9_.+-]/','',(string)($payload['collector_version']??''))??'',0,64)],['id'=>(int)$worker['id']]);
    }

    private function requestToken(array $query): array
    {
        if($this->httpGetJson){$data=($this->httpGetJson)(self::TOKEN_URL,$query);if(!is_array($data)){throw new RuntimeException('Некорректный ответ OAuth cTrader.');}return $data;}
        $url=self::TOKEN_URL.'?'.http_build_query($query,'','&',PHP_QUERY_RFC3986);$raw='';if(function_exists('curl_init')){$ch=curl_init($url);curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>20,CURLOPT_CONNECTTIMEOUT=>8,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_HTTPHEADER=>['Accept: application/json']]);$raw=(string)curl_exec($ch);$code=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE);$error=(string)curl_error($ch);curl_close($ch);if($raw===''||$code<200||$code>=300){throw new RuntimeException('Ошибка OAuth cTrader: '.($error!==''?$error:'HTTP '.$code));}}else{$raw=(string)@file_get_contents($url,false,stream_context_create(['http'=>['timeout'=>20,'header'=>"Accept: application/json\r\n"],'ssl'=>['verify_peer'=>true,'verify_peer_name'=>true]]));if($raw===''){throw new RuntimeException('Не удалось получить OAuth token cTrader.');}}
        $data=json_decode($raw,true);if(!is_array($data)){throw new RuntimeException('OAuth cTrader вернул некорректный JSON.');}if(!empty($data['error'])){throw new RuntimeException('OAuth cTrader: '.(string)($data['error_description']??$data['error']));}return $data;
    }

    private function ensureCTraderBroker(string $name): int
    {
        $name=trim($name)!==''?trim($name):'cTrader Broker';$slug='ctrader-'.substr(hash('sha256',strtolower($name)),0,12);$row=$this->safeFindOne('trading_brokers',['slug'=>$slug]);if($row){return (int)$row['id'];}return $this->db->insert('trading_brokers',['name'=>$name,'slug'=>$slug,'website'=>'','status'=>'active','created_at'=>date('Y-m-d H:i:s'),'updated_at'=>date('Y-m-d H:i:s')]);
    }

    private function requireSettings(): array { $row=$this->safeFindOne('trading_ctrader_app_settings');if(!$row){throw new RuntimeException('Сначала сохраните Client ID, Client Secret и callback URL приложения cTrader.');}return $row; }
    private function requireConnection(int $id): array { $row=$this->safeFindOne('trading_ctrader_connections',['id'=>$id,'status'=>'active']);if(!$row){throw new RuntimeException('Активное OAuth-подключение cTrader не найдено.');}return $row; }
    private function pruneStates(): void { foreach($this->safeFindAll('trading_ctrader_oauth_states') as $row){if((strtotime((string)($row['expires_at']??''))?:0)<time()-86400){$this->db->delete('trading_ctrader_oauth_states',['id'=>(int)$row['id']]);}} }
    private function event(int $jobId,int $connectionId,string $type,string $message,array $details=[]): void { $this->db->insert('trading_ctrader_events',['job_id'=>$jobId,'connection_id'=>$connectionId,'event_type'=>$type,'message'=>$message,'details_json'=>json_encode($details,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),'created_at'=>date('Y-m-d H:i:s')]); }
    private function decorateSettings(array $r): array { if(!$r){return [];}unset($r['client_id_cipher'],$r['client_secret_cipher']);$r['client_id_configured']=true;$r['client_secret_configured']=true;return $r; }
    private function decorateConnection(array $r): array { unset($r['access_token_cipher'],$r['refresh_token_cipher']);return $r; }
    private function decorateWorkerToken(array $r): array { unset($r['token_hash'],$r['secret_cipher']);$r['token_display']=(string)($r['token_prefix']??'').'…';return $r; }
    private function safeFindAll(string $t,array $c=[],array $o=[]): array { try{return $this->db->findAll($t,$c,$o);}catch(Throwable $e){return [];} }
    private function safeFindOne(string $t,array $c=[]): ?array { try{return $this->db->findOne($t,$c);}catch(Throwable $e){return null;} }
    private function currency(string $v): string { return strtoupper(substr(preg_replace('/[^A-Za-z]/','',$v)??'',0,12))?:'USD'; }
    private function maskLogin(string $v): string { return strlen($v)<=4?str_repeat('*',strlen($v)):str_repeat('*',max(2,strlen($v)-4)).substr($v,-4); }
    private function base64Url(string $v): string { return rtrim(strtr(base64_encode($v),'+/','-_'),'='); }
}
