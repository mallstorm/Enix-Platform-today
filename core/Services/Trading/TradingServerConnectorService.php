<?php
namespace Enix\Services\Trading;

use Enix\Database\DatabaseInterface;
use RuntimeException;
use Throwable;

/**
 * 2.1.0 server-side Live/Auto connector gateway.
 * It does not trade and it does not contain broker-specific MT APIs yet; it provides a secure worker protocol.
 */
final class TradingServerConnectorService
{
    private DatabaseInterface $db;
    private string $rootDir;
    private TradingSecretVault $vault;

    public function __construct(DatabaseInterface $db, string $rootDir)
    {
        $this->db = $db;
        $this->rootDir = rtrim($rootDir, '/\\');
        $this->vault = new TradingSecretVault($this->rootDir);
    }

    public static function claimPath(): string { return '/api/trading/connector/v1/jobs/claim'; }
    public static function submitPath(): string { return '/api/trading/connector/v1/jobs/submit'; }
    public static function failPath(): string { return '/api/trading/connector/v1/jobs/fail'; }

    public function dashboard(): array
    {
        return [
            'connector_worker_tokens' => array_map(fn(array $r): array => $this->decorateWorkerToken($r), $this->safeFindAll('trading_connector_worker_tokens', [], ['order'=>'id DESC'])),
            'connector_events' => $this->safeFindAll('trading_connector_events', [], ['order'=>'id DESC','limit'=>30]),
            'connector_claim_endpoint' => self::claimPath(),
            'connector_submit_endpoint' => self::submitPath(),
            'connector_fail_endpoint' => self::failPath(),
            'connector_worker_downloads' => [
                ['title'=>'Скачать MT5 Python Read-Only Collector','file'=>'../workers/mt5_python/EnixPlatform_MT5_Python_ReadOnly_Collector.zip','platform'=>'MT5','driver'=>'mt5_python'],
                ['title'=>'Скачать MT4 Read-Only Bridge Collector','file'=>'../workers/mt4_bridge/EnixPlatform_MT4_ReadOnly_Bridge_Collector.zip','platform'=>'MT4','driver'=>'mt4_bridge'],
                ['title'=>'Инструкция MT5 Python Collector','file'=>'../workers/mt5_python/README_RU.md','platform'=>'MT5','driver'=>'mt5_python'],
                ['title'=>'Инструкция MT4 Bridge Collector','file'=>'../workers/mt4_bridge/README_RU.md','platform'=>'MT4','driver'=>'mt4_bridge'],
                ['title'=>'MT4 bridge source','file'=>'../workers/mt4_bridge/EnixPlatform_MT4BridgeSnapshot.mq4','platform'=>'MT4','driver'=>'mt4_bridge'],
                ['title'=>'MT4 config example','file'=>'../workers/mt4_bridge/config.example.json','platform'=>'MT4','driver'=>'mt4_bridge'],
                ['title'=>'MT5 collector source','file'=>'../workers/mt5_python/enix_mt5_collector.py','platform'=>'MT5','driver'=>'mt5_python'],
                ['title'=>'MT5 config example','file'=>'../workers/mt5_python/config.example.json','platform'=>'MT5','driver'=>'mt5_python'],
            ],
        ];
    }

    /** Token and HMAC secret are returned only once. */
    public function issueWorkerToken(string $label = 'Live/Auto Collector'): array
    {
        $token = 'tc_' . $this->base64Url(random_bytes(24));
        $secret = $this->base64Url(random_bytes(32));
        $now = date('Y-m-d H:i:s');
        $id = $this->db->insert('trading_connector_worker_tokens', [
            'label' => trim($label) !== '' ? trim($label) : 'Live/Auto Collector',
            'token_hash' => hash('sha256', $token),
            'token_prefix' => substr($token, 0, 14),
            'secret_cipher' => $this->vault->encrypt($secret, 'connector-worker-secret'),
            'status' => 'active',
            'last_used_at' => null,
            'revoked_at' => null,
            'created_at' => $now,
        ]);
        return ['id'=>$id,'token'=>$token,'secret'=>$secret,'claim_endpoint'=>self::claimPath(),'submit_endpoint'=>self::submitPath()];
    }

    public function revokeWorkerToken(int $id): void
    {
        if ($id <= 0) { return; }
        $this->db->update('trading_connector_worker_tokens', ['status'=>'revoked','revoked_at'=>date('Y-m-d H:i:s')], ['id'=>$id]);
    }

    /** @return array<string,mixed> */
    public function claimJob(string $rawBody, array $headers, string $ip = ''): array
    {
        $worker = $this->verifyWorkerRequest($rawBody, $headers, 'claim');
        $payload = json_decode($rawBody !== '' ? $rawBody : '{}', true);
        if (!is_array($payload)) { $payload = []; }
        $platforms = array_map('strtolower', (array)($payload['platforms'] ?? ['mt4','mt5']));
        $this->updateWorkerHeartbeat($worker, $payload, $ip);
        $now = date('Y-m-d H:i:s');
        $jobs = $this->safeFindAll('trading_connector_jobs', ['status'=>'pending'], ['order'=>'available_at ASC, id ASC', 'limit'=>20]);
        foreach ($jobs as $job) {
            if (strtotime((string)($job['available_at'] ?? '')) > time()) { continue; }
            $accountId = (int)($job['account_id'] ?? 0);
            $account = $this->safeFindOne('trading_accounts', ['id'=>$accountId]);
            $connection = $this->safeFindOne('trading_account_connections', ['account_id'=>$accountId]);
            if (!$account || !$connection) { $this->failJob((int)$job['id'], 'Счёт или подключение не найдено.'); continue; }
            $platform = strtolower((string)($account['platform'] ?? ''));
            if ($platforms && !in_array($platform, $platforms, true)) { continue; }
            $server = $this->safeFindOne('trading_broker_servers', ['id'=>(int)($account['broker_server_id'] ?? 0)]);
            $broker = $this->safeFindOne('trading_brokers', ['id'=>(int)($account['broker_id'] ?? 0)]);
            $jobType = (string)($job['job_type'] ?? 'sync_snapshot');
            $challengeId = (int)($job['ownership_challenge_id'] ?? 0);
            $investorPassword = $this->vault->decrypt((string)($connection['investor_password_cipher'] ?? ''), 'investor-password');
            if ($jobType === 'ownership_verify') {
                $challenge = $this->safeFindOne('trading_account_ownership_challenges', ['id'=>$challengeId,'account_id'=>$accountId]);
                if (!$challenge || !in_array((string)($challenge['status'] ?? ''), ['queued','retry'], true)) { $this->failJob((int)$job['id'], 'Challenge владения не найден или недоступен.'); continue; }
                if ((strtotime((string)($challenge['expires_at'] ?? '')) ?: 0) <= time()) { $this->failJob((int)$job['id'], 'Challenge владения истёк.'); continue; }
                $investorPassword = $this->vault->decrypt((string)($challenge['challenge_cipher'] ?? ''), 'ownership-challenge');
            }
            $this->db->update('trading_connector_jobs', ['status'=>'processing','attempts'=>((int)($job['attempts']??0))+1,'updated_at'=>$now], ['id'=>(int)$job['id']]);
            if ($jobType === 'ownership_verify') {
                $this->db->update('trading_account_ownership_challenges', ['status'=>'processing','updated_at'=>$now], ['id'=>$challengeId]);
            } else {
                $this->db->update('trading_accounts', ['sync_status'=>'connecting','sync_step'=>'authenticating','updated_at'=>$now], ['id'=>$accountId]);
                $this->db->update('trading_account_connections', ['connector_status'=>'authenticating','connector_message'=>'Проверяем торговый сервер, номер счёта и инвестиционный пароль.','updated_at'=>$now], ['account_id'=>$accountId]);
            }
            $this->db->update('trading_connector_worker_tokens', ['last_used_at'=>$now], ['id'=>(int)$worker['id']]);
            $this->event((int)$job['id'], $accountId, 'claimed', $jobType === 'ownership_verify' ? 'Выдано read-only задание подтверждения владения.' : 'Задание выдано внешнему read-only collector.', ['ip'=>$ip,'worker'=>(int)$worker['id'],'job_type'=>$jobType,'ownership_challenge_id'=>$challengeId]);
            return [
                'job_id'=>(int)$job['id'],
                'job_type'=>$jobType,
                'purpose'=>$jobType === 'ownership_verify' ? 'ownership_verify' : 'sync_snapshot',
                'mode'=>(string)($job['connection_mode'] ?? 'auto_update'),
                'account'=>[
                    'id'=>$accountId,
                    'title'=>(string)($account['title'] ?? ''),
                    'platform'=>$platform,
                    'login'=>$this->vault->decrypt((string)($connection['account_login_cipher'] ?? ''), 'login'),
                    'investor_password'=>$investorPassword,
                    'masked'=>(string)($account['account_login_masked'] ?? ''),
                    'currency'=>(string)($account['currency'] ?? 'USD'),
                ],
                'broker'=>['name'=>(string)($broker['name'] ?? ''),'server'=>(string)($server['name'] ?? ''),'endpoint_hint'=>(string)($server['endpoint_hint'] ?? '')],
                'required_payload'=>$jobType === 'ownership_verify' ? 'read-only identity proof snapshot; login must match; statistics are not persisted' : 'snapshot + positions + orders + deals + cash_flows, read-only only',
                'driver_hint'=>$platform === 'mt5' ? 'mt5_python' : ($platform === 'mt4' ? 'mt4_bridge' : 'custom_read_only_driver'),
                'history_days'=>$jobType === 'ownership_verify' ? 1 : 365,
            ];
        }
        return ['job_id'=>0,'message'=>'Нет доступных Live/Auto заданий.'];
    }

    /** @return array<string,mixed> */
    public function submitJobSnapshot(string $rawBody, array $headers, string $ip = ''): array
    {
        $worker = $this->verifyWorkerRequest($rawBody, $headers, 'submit');
        $payload = json_decode($rawBody, true);
        if (!is_array($payload)) { throw new RuntimeException('Пакет collector должен быть JSON.'); }
        $jobId = (int)($payload['job_id'] ?? 0);
        $snapshotPayload = (array)($payload['payload'] ?? []);
        if ($jobId <= 0 || !$snapshotPayload) { throw new RuntimeException('Не указан job_id или payload.'); }
        $job = $this->safeFindOne('trading_connector_jobs', ['id'=>$jobId]);
        if (!$job || (string)($job['status'] ?? '') !== 'processing') { throw new RuntimeException('Задание collector не найдено или не находится в обработке.'); }
        $accountId = (int)($job['account_id'] ?? 0);
        $mode = (string)($job['connection_mode'] ?? 'auto_update');
        $jobType = (string)($job['job_type'] ?? 'sync_snapshot');
        try {
            if ($jobType === 'ownership_verify') {
                $challengeId=(int)($job['ownership_challenge_id'] ?? 0);
                $result=(new TradingAccountOnboardingService($this->db,$this->rootDir))->completeOwnershipChallengeFromCollector($challengeId,$accountId,$snapshotPayload,$ip);
                $message='Read-only challenge владения подтверждён.';
            } else {
                $result = (new TradingPublisherService($this->db, $this->rootDir))->storeExternalConnectorPayload($accountId, $snapshotPayload, $mode, $ip);
                $message='Снимок Live/Auto принят.';
            }
            $now = date('Y-m-d H:i:s');
            $this->db->update('trading_connector_jobs', ['status'=>'success','last_error'=>'','updated_at'=>$now], ['id'=>$jobId]);
            $this->db->update('trading_connector_worker_tokens', ['last_used_at'=>$now], ['id'=>(int)$worker['id']]);
            $this->event($jobId, $accountId, 'success', $message, ['counts'=>$result,'job_type'=>$jobType]);
            return ['ok'=>true,'job_id'=>$jobId,'job_type'=>$jobType,'accepted'=>$result];
        } catch (Throwable $e) {
            $this->failJob($jobId, $e->getMessage());
            throw $e;
        }
    }

    /** Accept a signed diagnostic message from a worker that could not collect a snapshot. */
    public function reportJobFailure(string $rawBody, array $headers, string $ip = ''): array
    {
        $worker = $this->verifyWorkerRequest($rawBody, $headers, 'fail');
        $payload = json_decode($rawBody, true);
        if (!is_array($payload)) { throw new RuntimeException('Отчёт collector должен быть JSON.'); }
        $jobId = (int)($payload['job_id'] ?? 0);
        $message = trim((string)($payload['message'] ?? 'Ошибка внешнего collector.'));
        if ($jobId <= 0) { throw new RuntimeException('Не указан job_id collector.'); }
        $job = $this->safeFindOne('trading_connector_jobs', ['id'=>$jobId]);
        if (!$job || !in_array((string)($job['status'] ?? ''), ['processing','pending'], true)) {
            throw new RuntimeException('Задание collector не найдено или уже завершено.');
        }
        $this->updateWorkerHeartbeat($worker, (array)($payload['details'] ?? []), $ip);
        $this->failJob($jobId, substr($message !== '' ? $message : 'Ошибка внешнего collector.', 0, 1000));
        return ['ok'=>true,'job_id'=>$jobId,'status'=>'reported'];
    }

    public function failJob(int $jobId, string $message): void
    {
        $job = $this->safeFindOne('trading_connector_jobs', ['id'=>$jobId]);
        if (!$job) { return; }
        $attempts = (int)($job['attempts'] ?? 0);
        $status = $attempts >= 3 ? 'error' : 'pending';
        $delay = min(60, max(5, $attempts * 10));
        $now = date('Y-m-d H:i:s');
        $accountId = (int)($job['account_id'] ?? 0);
        $jobType = (string)($job['job_type'] ?? 'sync_snapshot');
        $errorCode = $this->classifyConnectionError($message);
        $this->db->update('trading_connector_jobs', [
            'status'=>$status,
            'available_at'=>date('Y-m-d H:i:s', time()+$delay*60),
            'last_error'=>$message,
            'updated_at'=>$now,
        ], ['id'=>$jobId]);
        if ($jobType === 'ownership_verify') {
            (new TradingAccountOnboardingService($this->db,$this->rootDir))->markOwnershipChallengeFailed((int)($job['ownership_challenge_id'] ?? 0),$message,$status==='error');
        } elseif ($accountId > 0) {
            $this->db->update('trading_accounts', [
                'sync_status'=>$status === 'error' ? 'error' : 'queued',
                'sync_step'=>$status === 'error' ? $errorCode : 'queued',
                'last_error_code'=>$errorCode,
                'last_error_message'=>substr($message, 0, 1000),
                'updated_at'=>$now,
            ], ['id'=>$accountId]);
            $this->db->update('trading_account_connections', [
                'connector_status'=>$status === 'error' ? 'error' : 'retry_scheduled',
                'connector_message'=>substr($message, 0, 1000),
                'updated_at'=>$now,
            ], ['account_id'=>$accountId]);
        }
        $this->event($jobId, $accountId, 'error', $message, ['attempts'=>$attempts,'error_code'=>$errorCode,'job_type'=>$jobType]);
    }

    private function verifyWorkerRequest(string $rawBody, array $headers, string $scope): array
    {
        if (strlen($rawBody) > 2 * 1024 * 1024) { throw new RuntimeException('Пакет collector превышает 2 МБ.'); }
        $token = trim((string)($headers['token'] ?? ''));
        $timestamp = (int)($headers['timestamp'] ?? 0);
        $nonce = trim((string)($headers['nonce'] ?? ''));
        $signature = strtolower(trim((string)($headers['signature'] ?? '')));
        if ($token === '' || $timestamp <= 0 || $nonce === '' || $signature === '') { throw new RuntimeException('Отсутствуют заголовки collector.'); }
        if (abs(time() - $timestamp) > 300) { throw new RuntimeException('Пакет collector просрочен.'); }
        if (!preg_match('/^[A-Za-z0-9_.:-]{12,128}$/', $nonce)) { throw new RuntimeException('Некорректный nonce collector.'); }
        if (!preg_match('/^[a-f0-9]{64}$/', $signature)) { throw new RuntimeException('Некорректная подпись collector.'); }
        $this->pruneNonces();
        $worker = $this->safeFindOne('trading_connector_worker_tokens', ['token_hash'=>hash('sha256', $token),'status'=>'active']);
        if (!$worker) { throw new RuntimeException('Токен collector не найден или отозван.'); }
        if ($this->safeFindOne('trading_connector_nonces', ['worker_token_id'=>(int)$worker['id'],'nonce'=>$scope.':'.$nonce])) { throw new RuntimeException('Повторная отправка collector заблокирована.'); }
        $secret = $this->vault->decrypt((string)($worker['secret_cipher'] ?? ''), 'connector-worker-secret');
        $canonical = $timestamp . "\n" . $nonce . "\n" . hash('sha256', $rawBody);
        $expected = hash_hmac('sha256', $canonical, $secret);
        if (!hash_equals($expected, $signature)) { throw new RuntimeException('Подпись collector не подтверждена.'); }
        $this->db->insert('trading_connector_nonces', ['worker_token_id'=>(int)$worker['id'],'nonce'=>$scope.':'.$nonce,'expires_at'=>date('Y-m-d H:i:s', time()+900),'created_at'=>date('Y-m-d H:i:s')]);
        return $worker;
    }


    /** Return abandoned processing jobs to the queue after a short worker lease. */
    public function releaseExpiredProcessingJobs(int $leaseMinutes = 10): int
    {
        $released = 0; $leaseMinutes = min(120, max(1, $leaseMinutes)); $threshold = time() - $leaseMinutes * 60;
        foreach ($this->safeFindAll('trading_connector_jobs', ['status'=>'processing'], ['order'=>'id ASC']) as $job) {
            $updated = strtotime((string)($job['updated_at'] ?? '')) ?: 0;
            if ($updated <= 0 || $updated > $threshold) { continue; }
            $attempts = (int)($job['attempts'] ?? 0); $status = $attempts >= 3 ? 'error' : 'pending';
            $message = 'Lease внешнего collector истёк: worker не отправил snapshot или fail.';
            $now=date('Y-m-d H:i:s'); $accountId=(int)($job['account_id']??0);$jobType=(string)($job['job_type']??'sync_snapshot');
            $this->db->update('trading_connector_jobs', ['status'=>$status,'available_at'=>$now,'last_error'=>$message,'updated_at'=>$now], ['id'=>(int)($job['id']??0)]);
            if($jobType==='ownership_verify'){
                (new TradingAccountOnboardingService($this->db,$this->rootDir))->markOwnershipChallengeFailed((int)($job['ownership_challenge_id']??0),$message,$status==='error');
            }elseif($accountId>0){
                $this->db->update('trading_accounts',['sync_status'=>$status==='error'?'error':'queued','sync_step'=>$status==='error'?'sync_failed':'queued','last_error_code'=>'collector_lease_expired','last_error_message'=>$message,'updated_at'=>$now],['id'=>$accountId]);
            }
            $this->event((int)($job['id']??0), $accountId, 'lease_expired', $message, ['attempts'=>$attempts,'lease_minutes'=>$leaseMinutes,'job_type'=>$jobType]);
            $released++;
        }
        return $released;
    }

    private function classifyConnectionError(string $message): string
    {
        $lower = function_exists('mb_strtolower') ? mb_strtolower($message, 'UTF-8') : strtolower($message);
        foreach (['read-only','read only','только для чтения','master password'] as $needle) { if (str_contains($lower, $needle)) { return 'readonly_not_confirmed'; } }
        foreach (['password','парол','login','логин','authorization','authentication','auth'] as $needle) { if (str_contains($lower, $needle)) { return 'credentials_invalid'; } }
        foreach (['server','сервер','connect','connection','socket','timeout'] as $needle) { if (str_contains($lower, $needle)) { return 'server_unavailable'; } }
        return 'sync_failed';
    }

    private function pruneNonces(): void
    {
        foreach ($this->safeFindAll('trading_connector_nonces') as $row) {
            if ((strtotime((string)($row['expires_at'] ?? '')) ?: 0) < time()) { $this->db->delete('trading_connector_nonces', ['id'=>(int)($row['id']??0)]); }
        }
    }

    private function updateWorkerHeartbeat(array $worker, array $payload, string $ip): void
    {
        $driver = substr(preg_replace('/[^A-Za-z0-9_.:-]/', '', (string)($payload['driver'] ?? '')) ?? '', 0, 64);
        $version = substr(preg_replace('/[^A-Za-z0-9_.+-]/', '', (string)($payload['collector_version'] ?? '')) ?? '', 0, 64);
        $hostname = substr(trim((string)($payload['hostname'] ?? '')), 0, 191);
        $capabilities = array_values(array_slice(array_filter(array_map(static fn($v): string => substr(preg_replace('/[^A-Za-z0-9_.:-]/', '', (string)$v) ?? '', 0, 64), (array)($payload['capabilities'] ?? []))), 0, 50));
        try {
            $this->db->update('trading_connector_worker_tokens', [
                'driver_name'=>$driver, 'collector_version'=>$version, 'hostname'=>$hostname,
                'capabilities_json'=>json_encode($capabilities, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),
                'last_ip'=>substr($ip,0,64), 'last_seen_at'=>date('Y-m-d H:i:s'), 'last_used_at'=>date('Y-m-d H:i:s'),
            ], ['id'=>(int)($worker['id'] ?? 0)]);
        } catch (Throwable $e) {
            // 2.1.0 databases without migration 017 remain compatible until the admin applies migrations.
            $this->db->update('trading_connector_worker_tokens', ['last_used_at'=>date('Y-m-d H:i:s')], ['id'=>(int)($worker['id'] ?? 0)]);
        }
    }

    private function event(int $jobId, int $accountId, string $type, string $message, array $details = []): void
    {
        $this->db->insert('trading_connector_events', ['job_id'=>$jobId,'account_id'=>$accountId,'event_type'=>$type,'message'=>$message,'details_json'=>json_encode($details, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),'created_at'=>date('Y-m-d H:i:s')]);
    }

    private function decorateWorkerToken(array $row): array { unset($row['token_hash'],$row['secret_cipher']); $row['token_display']=(string)($row['token_prefix']??'').'…'; return $row; }
    private function safeFindAll(string $t,array $c=[],array $o=[]):array{try{return $this->db->findAll($t,$c,$o);}catch(Throwable $e){return [];}}
    private function safeFindOne(string $t,array $c=[]):?array{try{return $this->db->findOne($t,$c);}catch(Throwable $e){return null;}}
    private function base64Url(string $v):string{return rtrim(strtr(base64_encode($v),'+/','-_'),'=');}
}
