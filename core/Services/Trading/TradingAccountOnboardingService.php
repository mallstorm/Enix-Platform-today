<?php
namespace Enix\Services\Trading;

use Enix\Database\DatabaseInterface;
use RuntimeException;
use Throwable;

/**
 * 2.1.0 Myfxbook-like account onboarding, ownership verification and registry moderation.
 *
 * This service accepts an investor password only. It queues a read-only collector
 * job and never enables trade execution. Real copy-trading remains an isolated
 * local-agent contour managed by TradingSignalRealCopyService.
 */
final class TradingAccountOnboardingService
{
    private DatabaseInterface $db;
    private string $rootDir;
    private TradingPortfolioService $portfolio;
    private TradingPublisherService $publisher;
    private TradingSecretVault $vault;

    public function __construct(DatabaseInterface $db, string $rootDir)
    {
        $this->db = $db;
        $this->rootDir = rtrim($rootDir, '/\\');
        $this->portfolio = new TradingPortfolioService($db, $this->rootDir);
        $this->publisher = new TradingPublisherService($db, $this->rootDir);
        $this->vault = new TradingSecretVault($this->rootDir);
    }

    /** @return array<string,mixed> */
    public function dashboard(): array
    {
        return [
            'broker_registry_requests' => $this->safeFindAll('trading_broker_registry_requests', [], ['order'=>'id DESC', 'limit'=>100]),
            'broker_registry_stats' => [
                'brokers' => $this->safeCount('trading_brokers'),
                'servers' => $this->safeCount('trading_broker_servers'),
                'pending_requests' => $this->safeCount('trading_broker_registry_requests', ['moderation_status'=>'pending']),
                'connected_user_accounts' => $this->safeCount('trading_accounts'),
                'pending_ownership_challenges' => $this->safeCount('trading_account_ownership_challenges', ['status'=>['awaiting_password_change','queued','processing']]),
                'ownership_verified_accounts' => $this->safeCount('trading_accounts', ['ownership_verified'=>1]),
            ],
            'broker_registry_import_format' => 'broker_name;website;platform;server_name;host;port;environment;source',
        ];
    }

    /** @return array<int,array<string,mixed>> */
    public function searchBrokers(string $query = '', string $platform = 'mt5', int $limit = 30): array
    {
        $platform = $this->platform($platform);
        $query = $this->lower(trim($query));
        $limit = min(100, max(1, $limit));
        $out = [];
        foreach ($this->safeFindAll('trading_brokers', ['status'=>'active'], ['order'=>'name ASC, id ASC']) as $broker) {
            $name = trim((string)($broker['name'] ?? ''));
            $aliases = trim((string)($broker['aliases_json'] ?? ''));
            $haystack = $this->lower($name . ' ' . $aliases);
            if ($query !== '' && !str_contains($haystack, $query)) { continue; }
            $servers = $this->serversForBroker((int)($broker['id'] ?? 0), $platform);
            if (!$servers) { continue; }
            $out[] = [
                'id' => (int)($broker['id'] ?? 0),
                'name' => $name,
                'website' => (string)($broker['website'] ?? ''),
                'logo_path' => (string)($broker['logo_path'] ?? ''),
                'servers_count' => count($servers),
                'verified' => !empty($broker['verified_at']),
            ];
            if (count($out) >= $limit) { break; }
        }
        return $out;
    }

    /** @return array<int,array<string,mixed>> */
    public function serversForBroker(int $brokerId, string $platform = 'mt5'): array
    {
        if ($brokerId <= 0) { return []; }
        $platform = $this->platform($platform);
        $out = [];
        foreach ($this->safeFindAll('trading_broker_servers', ['broker_id'=>$brokerId, 'platform'=>$platform, 'status'=>'active'], ['order'=>'name ASC, id ASC']) as $server) {
            $out[] = [
                'id' => (int)($server['id'] ?? 0),
                'broker_id' => (int)($server['broker_id'] ?? 0),
                'name' => (string)($server['name'] ?? ''),
                'platform' => (string)($server['platform'] ?? $platform),
                'environment' => (string)($server['environment'] ?? 'unknown'),
                'health_status' => (string)($server['health_status'] ?? 'unknown'),
                'tcp_latency_ms' => (int)($server['health_latency_ms'] ?? 0),
                'terminal_ping_ms' => (int)($server['terminal_ping_ms'] ?? 0),
                'terminal_ping_at' => (string)($server['terminal_ping_at'] ?? ''),
                'verified' => !empty($server['verified_at']),
            ];
        }
        return $out;
    }

    /** @return array<int,array<string,mixed>> */
    public function portfoliosForUser(int $userId): array
    {
        if ($userId <= 0) { return []; }
        return $this->safeFindAll('trading_portfolios', ['user_id'=>$userId, 'is_active'=>1], ['order'=>'title ASC, id ASC']);
    }

    /** @return array<int,array<string,mixed>> */
    public function accountsForUser(int $userId): array
    {
        if ($userId <= 0) { return []; }
        return $this->portfolio->accountsForOwner($userId);
    }

    /** @return array<string,mixed>|null */
    public function accountForUser(int $userId, int $accountId): ?array
    {
        if ($userId <= 0 || $accountId <= 0) { return null; }
        return $this->portfolio->accountForOwner($accountId, $userId);
    }

    public function createPortfolioForUser(int $userId, array $input): int
    {
        if ($userId <= 0) { throw new RuntimeException('Необходимо войти в личный кабинет.'); }
        $title = trim((string)($input['new_portfolio_title'] ?? $input['title'] ?? ''));
        $slugSeed = $title . '-' . $userId . '-' . substr(bin2hex(random_bytes(4)), 0, 8);

        return $this->portfolio->createPortfolio([
            'user_id'=>$userId,
            'title'=>$title,
            'slug'=>$slugSeed,
            'description'=>$input['description'] ?? '',
            'visibility'=>'private',
            'base_currency'=>$input['base_currency'] ?? 'USD',
            'ranking_enabled'=>0,
        ]);
    }

    /** @return array<string,mixed> */
    public function createAccountForUser(int $userId, array $input): array
    {
        if ($userId <= 0) { throw new RuntimeException('Необходимо войти в личный кабинет.'); }
        $platform = $this->platform((string)($input['platform'] ?? 'mt5'));
        $brokerId = max(0, (int)($input['broker_id'] ?? 0));
        $serverId = max(0, (int)($input['broker_server_id'] ?? 0));
        $broker = $this->safeFindOne('trading_brokers', ['id'=>$brokerId, 'status'=>'active']);
        if (!$broker) { throw new RuntimeException('Выберите брокера из справочника.'); }
        $server = $this->safeFindOne('trading_broker_servers', ['id'=>$serverId, 'broker_id'=>$brokerId, 'platform'=>$platform, 'status'=>'active']);
        if (!$server) { throw new RuntimeException('Выберите активный торговый сервер выбранного брокера и платформы.'); }

        $portfolioId = max(0, (int)($input['portfolio_id'] ?? 0));
        if (!empty($input['create_portfolio']) && trim((string)($input['new_portfolio_title'] ?? '')) !== '') {
            $portfolioId = $this->createPortfolioForUser($userId, $input);
        }
        if ($portfolioId > 0 && !$this->safeFindOne('trading_portfolios', ['id'=>$portfolioId, 'user_id'=>$userId, 'is_active'=>1])) {
            throw new RuntimeException('Выбранное портфолио не принадлежит текущему пользователю.');
        }

        $accountId = $this->portfolio->createAccount([
            'user_id'=>$userId,
            'portfolio_id'=>$portfolioId,
            'robot_id'=>0,
            'broker_id'=>$brokerId,
            'broker_server_id'=>$serverId,
            'title'=>$input['title'] ?? '',
            'platform'=>$platform,
            'connection_mode'=>'auto_update',
            'refresh_minutes'=>5,
            'account_login'=>$input['account_login'] ?? '',
            'investor_password'=>$input['investor_password'] ?? '',
            'currency'=>'USD',
            'visibility'=>'private',
        ]);
        $queued = $this->publisher->enqueueAccountJob($accountId, true);
        $this->audit($userId, $accountId, 'account_onboarding_created', [
            'broker_id'=>$brokerId,
            'server_id'=>$serverId,
            'platform'=>$platform,
            'portfolio_id'=>$portfolioId,
            'queued'=>$queued,
        ]);
        return $this->statusForUser($userId, $accountId);
    }

    /** @return array<string,mixed> */
    public function retrySync(int $userId, int $accountId): array
    {
        $account = $this->requireOwnedAccount($userId, $accountId);
        $queued = $this->publisher->enqueueAccountJob((int)$account['id'], true);
        $this->audit($userId, $accountId, 'account_sync_retry_requested', ['queued'=>$queued]);
        return $this->statusForUser($userId, $accountId);
    }

    public function deleteAccountForUser(int $userId, int $accountId): void
    {
        $this->requireOwnedAccount($userId, $accountId);
        $this->audit($userId, $accountId, 'account_deleted_by_owner', []);
        $this->portfolio->deleteAccount($accountId);
    }

    /** @return array<string,mixed> */
    public function statusForUser(int $userId, int $accountId): array
    {
        $account = $this->requireOwnedAccount($userId, $accountId);
        $connection = $this->safeFindOne('trading_account_connections', ['account_id'=>$accountId]) ?? [];
        $jobs = $this->safeFindAll('trading_connector_jobs', ['account_id'=>$accountId], ['order'=>'id DESC', 'limit'=>10]);
        $job = $jobs[0] ?? [];
        $broker = $this->safeFindOne('trading_brokers', ['id'=>(int)($account['broker_id'] ?? 0)]) ?? [];
        $server = $this->safeFindOne('trading_broker_servers', ['id'=>(int)($account['broker_server_id'] ?? 0)]) ?? [];
        $syncStep = trim((string)($account['sync_step'] ?? ''));
        if ($syncStep === '') { $syncStep = $this->deriveSyncStep($account, $connection, $job); }
        $status = (string)($account['sync_status'] ?? 'queued');
        $steps = $this->progressSteps($syncStep, $status);
        return [
            'account_id'=>$accountId,
            'title'=>(string)($account['title'] ?? ''),
            'platform'=>(string)($account['platform'] ?? ''),
            'account_login_masked'=>(string)($account['account_login_masked'] ?? ''),
            'broker'=>['id'=>(int)($broker['id'] ?? 0), 'name'=>(string)($broker['name'] ?? '')],
            'server'=>['id'=>(int)($server['id'] ?? 0), 'name'=>(string)($server['name'] ?? '')],
            'sync_status'=>$status,
            'sync_step'=>$syncStep,
            'readonly_verified'=>!empty($account['readonly_verified']),
            'ownership_verified'=>!empty($account['ownership_verified']),
            'last_sync_at'=>(string)($account['last_sync_at'] ?? ''),
            'terminal_ping_ms'=>(int)($account['terminal_ping_ms'] ?? 0),
            'terminal_ping_at'=>(string)($account['terminal_ping_at'] ?? ''),
            'connection_diagnostics'=>$this->safeJsonObject((string)($account['connection_diagnostics_json'] ?? '')),
            'last_error_code'=>(string)($account['last_error_code'] ?? ''),
            'last_error_message'=>(string)($account['last_error_message'] ?? $job['last_error'] ?? ''),
            'connector_status'=>(string)($connection['connector_status'] ?? ''),
            'connector_message'=>(string)($connection['connector_message'] ?? ''),
            'steps'=>$steps,
            'completed'=>$syncStep === 'connected' || $status === 'active',
            'failed'=>in_array($syncStep, ['credentials_invalid','server_unavailable','readonly_not_confirmed','unsupported_server','sync_failed'], true),
            'ownership_challenge'=>$this->ownershipChallengeForUser($userId, $accountId),
        ];
    }

    /**
     * Generate a one-time ownership challenge. The plaintext value is returned only
     * from this call and must be temporarily set as investor password at the broker.
     * The normal monitoring investor password remains encrypted and unchanged.
     * @return array<string,mixed>
     */
    public function issueOwnershipChallenge(int $userId, int $accountId, int $ttlHours = 24): array
    {
        $account = $this->requireOwnedAccount($userId, $accountId);
        if (empty($account['readonly_verified'])) { throw new RuntimeException('Сначала дождитесь успешного read-only подключения счёта.'); }
        $ttlHours = min(72, max(1, $ttlHours));
        $now = date('Y-m-d H:i:s');
        foreach ($this->safeFindAll('trading_account_ownership_challenges', ['account_id'=>$accountId,'user_id'=>$userId]) as $old) {
            if (in_array((string)($old['status'] ?? ''), ['awaiting_password_change','queued','processing','retry'], true)) {
                $this->db->update('trading_account_ownership_challenges', ['status'=>'superseded','updated_at'=>$now], ['id'=>(int)($old['id'] ?? 0)]);
            }
        }
        $secret = 'ENIX-OWN-' . strtoupper(bin2hex(random_bytes(8)));
        $id = $this->db->insert('trading_account_ownership_challenges', [
            'account_id'=>$accountId,'user_id'=>$userId,'challenge_hash'=>hash('sha256',$secret),
            'challenge_cipher'=>$this->vault->encrypt($secret,'ownership-challenge'),
            'challenge_prefix'=>substr($secret,0,13),'status'=>'awaiting_password_change',
            'attempts'=>0,'last_error_message'=>'','verification_job_id'=>0,
            'expires_at'=>date('Y-m-d H:i:s',time()+$ttlHours*3600),'verified_at'=>null,
            'created_at'=>$now,'updated_at'=>$now,
        ]);
        $this->audit($userId,$accountId,'ownership_challenge_issued',['challenge_id'=>$id,'expires_at'=>date('Y-m-d H:i:s',time()+$ttlHours*3600)]);
        return array_merge($this->decorateOwnershipChallenge($this->safeFindOne('trading_account_ownership_challenges',['id'=>$id]) ?? ['id'=>$id]), ['challenge_secret'=>$secret]);
    }

    /** Queue a special read-only login proof without replacing monitoring credentials. */
    public function queueOwnershipVerification(int $userId, int $accountId): array
    {
        $this->requireOwnedAccount($userId,$accountId);
        $challenge=$this->activeOwnershipChallenge($userId,$accountId);
        if (!$challenge) { throw new RuntimeException('Создайте новый challenge подтверждения владения.'); }
        if ((strtotime((string)($challenge['expires_at'] ?? '')) ?: 0) <= time()) { $this->expireOwnershipChallenges(); throw new RuntimeException('Challenge истёк. Создайте новый.'); }
        foreach ($this->safeFindAll('trading_connector_jobs',['account_id'=>$accountId,'status'=>['pending','processing']]) as $job) {
            if ((string)($job['job_type'] ?? 'sync_snapshot') === 'ownership_verify') { return $this->ownershipChallengeForUser($userId,$accountId) ?? []; }
            throw new RuntimeException('Дождитесь завершения текущей синхронизации счёта и повторите проверку владения.');
        }
        $now=date('Y-m-d H:i:s');
        $jobId=$this->db->insert('trading_connector_jobs',[
            'account_id'=>$accountId,'connection_mode'=>'auto_update','job_type'=>'ownership_verify',
            'ownership_challenge_id'=>(int)$challenge['id'],'status'=>'pending','attempts'=>0,
            'available_at'=>$now,'last_error'=>'','created_at'=>$now,'updated_at'=>$now,
        ]);
        $this->db->update('trading_account_ownership_challenges',['status'=>'queued','verification_job_id'=>$jobId,'updated_at'=>$now],['id'=>(int)$challenge['id']]);
        $this->audit($userId,$accountId,'ownership_verification_queued',['challenge_id'=>(int)$challenge['id'],'job_id'=>$jobId]);
        return $this->ownershipChallengeForUser($userId,$accountId) ?? [];
    }

    /** @return array<string,mixed>|null */
    public function ownershipChallengeForUser(int $userId, int $accountId): ?array
    {
        if ($userId<=0 || $accountId<=0) { return null; }
        $this->expireOwnershipChallenges();
        $rows=$this->safeFindAll('trading_account_ownership_challenges',['account_id'=>$accountId,'user_id'=>$userId],['order'=>'id DESC','limit'=>1]);
        return $rows ? $this->decorateOwnershipChallenge($rows[0]) : null;
    }

    /** Called only by the signed server-side collector gateway. */
    public function completeOwnershipChallengeFromCollector(int $challengeId, int $accountId, array $payload, string $ip=''): array
    {
        $challenge=$this->safeFindOne('trading_account_ownership_challenges',['id'=>$challengeId,'account_id'=>$accountId]);
        if (!$challenge || !in_array((string)($challenge['status'] ?? ''),['queued','processing','retry'],true)) { throw new RuntimeException('Challenge владения не найден или уже завершён.'); }
        if ((strtotime((string)($challenge['expires_at'] ?? '')) ?: 0) <= time()) { $this->db->update('trading_account_ownership_challenges',['status'=>'expired','updated_at'=>date('Y-m-d H:i:s')],['id'=>$challengeId]); throw new RuntimeException('Challenge владения истёк.'); }
        $this->publisher->assertReadOnlyPayloadMatchesAccount($accountId,$payload);
        $now=date('Y-m-d H:i:s');
        $this->db->update('trading_account_ownership_challenges',['status'=>'verified','verified_at'=>$now,'last_error_message'=>'','updated_at'=>$now],['id'=>$challengeId]);
        $this->db->update('trading_accounts',['ownership_verified'=>1,'ownership_verified_at'=>$now,'verification_status'=>'verified','updated_at'=>$now],['id'=>$accountId]);
        $this->upsertVerification($accountId,'ownership','verified',['source'=>'investor_password_challenge','challenge_id'=>$challengeId,'verified_at'=>$now,'ip_hash'=>$ip!==''?hash('sha256',$ip):'']);
        $this->audit((int)($challenge['user_id'] ?? 0),$accountId,'ownership_verified',['challenge_id'=>$challengeId,'verified_at'=>$now]);
        return ['ok'=>true,'account_id'=>$accountId,'challenge_id'=>$challengeId,'ownership_verified'=>true,'verified_at'=>$now];
    }

    public function markOwnershipChallengeFailed(int $challengeId, string $message, bool $terminal=false): void
    {
        if ($challengeId<=0) { return; }
        $row=$this->safeFindOne('trading_account_ownership_challenges',['id'=>$challengeId]);
        if (!$row) { return; }
        $now=date('Y-m-d H:i:s');
        $this->db->update('trading_account_ownership_challenges',[
            'status'=>$terminal?'failed':'retry','attempts'=>((int)($row['attempts'] ?? 0))+1,
            'last_error_message'=>substr(trim($message),0,1000),'updated_at'=>$now,
        ],['id'=>$challengeId]);
        $this->audit((int)($row['user_id'] ?? 0),(int)($row['account_id'] ?? 0),'ownership_verification_failed',['challenge_id'=>$challengeId,'terminal'=>$terminal,'message'=>substr($message,0,500)]);
    }

    public function expireOwnershipChallenges(): int
    {
        $changed=0;$now=date('Y-m-d H:i:s');
        foreach ($this->safeFindAll('trading_account_ownership_challenges') as $row) {
            if (!in_array((string)($row['status'] ?? ''),['awaiting_password_change','queued','processing','retry'],true)) { continue; }
            if ((strtotime((string)($row['expires_at'] ?? '')) ?: 0) > time()) { continue; }
            $this->db->update('trading_account_ownership_challenges',['status'=>'expired','updated_at'=>$now],['id'=>(int)($row['id'] ?? 0)]);$changed++;
        }
        return $changed;
    }

    public function createBrokerRegistryRequest(int $userId, array $input): int
    {
        if ($userId <= 0) { throw new RuntimeException('Необходимо войти в личный кабинет.'); }
        $broker = $this->required($input['broker_name'] ?? '', 'Название брокера');
        $server = $this->required($input['server_name'] ?? '', 'Название торгового сервера');
        $platform = $this->platform((string)($input['platform'] ?? 'mt5'));
        $now = date('Y-m-d H:i:s');
        return $this->db->insert('trading_broker_registry_requests', [
            'user_id'=>$userId,
            'broker_name'=>$broker,
            'platform'=>$platform,
            'server_name'=>$server,
            'broker_website'=>substr(trim((string)($input['broker_website'] ?? '')), 0, 1000),
            'comment'=>substr(trim((string)($input['comment'] ?? '')), 0, 4000),
            'moderation_status'=>'pending',
            'moderator_id'=>0,
            'moderator_note'=>'',
            'created_at'=>$now,
            'reviewed_at'=>null,
        ]);
    }

    public function moderateBrokerRegistryRequest(int $requestId, string $status, int $moderatorId = 0, string $note = ''): void
    {
        if ($requestId <= 0) { throw new RuntimeException('Запрос справочника не найден.'); }
        $status = in_array($status, ['pending','approved','rejected','resolved'], true) ? $status : 'pending';
        $this->db->update('trading_broker_registry_requests', [
            'moderation_status'=>$status,
            'moderator_id'=>max(0, $moderatorId),
            'moderator_note'=>substr(trim($note), 0, 4000),
            'reviewed_at'=>$status === 'pending' ? null : date('Y-m-d H:i:s'),
        ], ['id'=>$requestId]);
    }

    /** Resolve a user request by creating a curated broker/server row after operator review. */
    public function resolveBrokerRegistryRequest(int $requestId, array $input, int $moderatorId=0): array
    {
        $request=$this->safeFindOne('trading_broker_registry_requests',['id'=>$requestId]);
        if (!$request) { throw new RuntimeException('Запрос справочника не найден.'); }
        $broker=$this->findBrokerByName((string)($request['broker_name'] ?? ''));
        if (!$broker) {
            $brokerId=$this->portfolio->createBroker(['name'=>$request['broker_name'] ?? '','website'=>$request['broker_website'] ?? '','source'=>'user_request_moderated','verified'=>!empty($input['verify_broker'])]);
            $broker=$this->safeFindOne('trading_brokers',['id'=>$brokerId]) ?? ['id'=>$brokerId];
        }
        $platform=$this->platform((string)($request['platform'] ?? 'mt5'));
        $serverName=$this->required($request['server_name'] ?? '','Название торгового сервера');
        $server=null;
        foreach($this->safeFindAll('trading_broker_servers',['broker_id'=>(int)$broker['id'],'platform'=>$platform]) as $row){if($this->lower((string)($row['name']??''))===$this->lower($serverName)){$server=$row;break;}}
        if(!$server){$serverId=$this->portfolio->createBrokerServer(['broker_id'=>(int)$broker['id'],'name'=>$serverName,'platform'=>$platform,'host'=>$input['host']??'','port'=>$input['port']??0,'environment'=>$input['environment']??'unknown','source'=>'user_request_moderated','verified'=>!empty($input['verify_server']),'verified_by'=>'admin']);$server=$this->safeFindOne('trading_broker_servers',['id'=>$serverId])??['id'=>$serverId];}
        else {
            $serverUpdate=['source'=>'user_request_moderated','updated_at'=>date('Y-m-d H:i:s')];
            if(trim((string)($input['host']??''))!==''){$serverUpdate['host']=trim((string)$input['host']);}
            if((int)($input['port']??0)>0){$serverUpdate['port']=max(1,min(65535,(int)$input['port']));}
            if(trim((string)($input['environment']??''))!==''){$serverUpdate['environment']=in_array((string)$input['environment'],['live','demo','contest','unknown'],true)?(string)$input['environment']:'unknown';}
            if(!empty($input['verify_server'])){$serverUpdate['verified_at']=date('Y-m-d H:i:s');$serverUpdate['verified_by']='admin';}
            $this->db->update('trading_broker_servers',$serverUpdate,['id'=>(int)$server['id']]);
        }
        if(!empty($input['verify_broker'])){$this->db->update('trading_brokers',['verified_at'=>date('Y-m-d H:i:s'),'updated_at'=>date('Y-m-d H:i:s')],['id'=>(int)$broker['id']]);}
        $now=date('Y-m-d H:i:s');
        $this->db->update('trading_broker_registry_requests',['moderation_status'=>'resolved','moderator_id'=>max(0,$moderatorId),'moderator_note'=>substr(trim((string)($input['moderator_note']??'')),0,4000),'linked_broker_id'=>(int)$broker['id'],'linked_server_id'=>(int)$server['id'],'reviewed_at'=>$now],['id'=>$requestId]);
        return ['broker_id'=>(int)$broker['id'],'server_id'=>(int)$server['id']];
    }

    /**
     * Import curated broker registry rows from semicolon-separated text.
     * No discovered server becomes trusted automatically: verified_at remains NULL.
     * @return array<string,int>
     */
    public function importRegistryCsv(string $csvText): array
    {
        $createdBrokers = 0; $createdServers = 0; $skipped = 0;
        $lines = preg_split('/\r\n|\r|\n/', trim($csvText)) ?: [];
        foreach ($lines as $index => $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#')) { continue; }
            $parts = array_map('trim', str_getcsv($line, ';'));
            if ($index === 0 && $this->lower((string)($parts[0] ?? '')) === 'broker_name') { continue; }
            [$brokerName,$website,$platform,$serverName,$host,$port,$environment,$source] = array_pad($parts, 8, '');
            if ($brokerName === '' || $serverName === '') { $skipped++; continue; }
            try {
                $platform = $this->platform($platform !== '' ? $platform : 'mt5');
                $broker = $this->findBrokerByName($brokerName);
                if (!$broker) {
                    $id = $this->portfolio->createBroker(['name'=>$brokerName, 'website'=>$website, 'source'=>$source !== '' ? $source : 'admin_import']);
                    $broker = $this->safeFindOne('trading_brokers', ['id'=>$id]) ?? ['id'=>$id];
                    $createdBrokers++;
                }
                $exists = null;
                foreach ($this->safeFindAll('trading_broker_servers', ['broker_id'=>(int)$broker['id'], 'platform'=>$platform]) as $row) {
                    if ($this->lower((string)($row['name'] ?? '')) === $this->lower($serverName)) { $exists = $row; break; }
                }
                if ($exists) { $skipped++; continue; }
                $this->portfolio->createBrokerServer([
                    'broker_id'=>(int)$broker['id'], 'name'=>$serverName, 'platform'=>$platform,
                    'host'=>$host, 'port'=>$port, 'environment'=>$environment !== '' ? $environment : 'unknown',
                    'source'=>$source !== '' ? $source : 'admin_import',
                ]);
                $createdServers++;
            } catch (Throwable $e) {
                $skipped++;
            }
        }
        return ['created_brokers'=>$createdBrokers, 'created_servers'=>$createdServers, 'skipped'=>$skipped];
    }

    /** @return array<string,mixed> */
    private function requireOwnedAccount(int $userId, int $accountId): array
    {
        if ($userId <= 0 || $accountId <= 0) { throw new RuntimeException('Торговый счёт не найден.'); }
        $account = $this->safeFindOne('trading_accounts', ['id'=>$accountId, 'user_id'=>$userId]);
        if (!$account) { throw new RuntimeException('Торговый счёт не найден или недоступен.'); }
        return $account;
    }

    private function deriveSyncStep(array $account, array $connection, array $job): string
    {
        $status = (string)($account['sync_status'] ?? '');
        if ($status === 'active') { return 'connected'; }
        if ($status === 'delayed') { return 'sync_failed'; }
        $jobStatus = (string)($job['status'] ?? '');
        if ($jobStatus === 'processing') { return 'authenticating'; }
        if ($jobStatus === 'error') { return 'sync_failed'; }
        $connector = (string)($connection['connector_status'] ?? '');
        if ($connector === 'authenticating') { return 'authenticating'; }
        return 'queued';
    }

    /** @return array<int,array<string,mixed>> */
    private function progressSteps(string $current, string $status): array
    {
        $order = [
            'queued'=>'Поставили подключение в очередь',
            'connecting'=>'Проверяем торговый сервер',
            'authenticating'=>'Проверяем номер счёта и инвестиционный пароль',
            'readonly_verified'=>'Подтверждаем режим только для чтения',
            'syncing_history'=>'Загружаем историю сделок',
            'calculating_statistics'=>'Рассчитываем статистику',
            'connected'=>'Формируем страницу счёта',
        ];
        $failures = ['credentials_invalid','server_unavailable','readonly_not_confirmed','unsupported_server','sync_failed'];
        $position = array_search($current, array_keys($order), true);
        $position = $position === false ? 0 : (int)$position;
        $out = [];
        foreach ($order as $key=>$label) {
            $index = array_search($key, array_keys($order), true);
            $state = $index < $position ? 'done' : ($index === $position ? 'current' : 'pending');
            if ($current === 'connected' || $status === 'active') { $state = 'done'; }
            $out[] = ['key'=>$key, 'label'=>$label, 'state'=>$state];
        }
        if (in_array($current, $failures, true)) {
            $out[] = ['key'=>$current, 'label'=>'Подключение требует внимания', 'state'=>'error'];
        }
        return $out;
    }

    private function findBrokerByName(string $name): ?array
    {
        $needle = $this->lower(trim($name));
        foreach ($this->safeFindAll('trading_brokers') as $row) {
            if ($this->lower((string)($row['name'] ?? '')) === $needle) { return $row; }
        }
        return null;
    }

    private function audit(int $userId, int $accountId, string $eventType, array $details): void
    {
        try {
            $this->db->insert('trading_account_onboarding_audit', [
                'user_id'=>$userId, 'account_id'=>$accountId, 'event_type'=>$eventType,
                'details_json'=>json_encode($details, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),
                'created_at'=>date('Y-m-d H:i:s'),
            ]);
        } catch (Throwable $e) { /* migration 038 may not be applied yet */ }
    }

    /** @return array<string,mixed>|null */
    private function activeOwnershipChallenge(int $userId,int $accountId): ?array
    {
        $rows=$this->safeFindAll('trading_account_ownership_challenges',['account_id'=>$accountId,'user_id'=>$userId],['order'=>'id DESC']);
        foreach($rows as $row){if(in_array((string)($row['status']??''),['awaiting_password_change','queued','processing','retry'],true)){return $row;}}
        return null;
    }

    /** @return array<string,mixed> */
    private function decorateOwnershipChallenge(array $row): array
    {
        unset($row['challenge_hash'],$row['challenge_cipher']);
        return $row;
    }

    private function upsertVerification(int $accountId,string $type,string $status,array $details): void
    {
        $old=$this->safeFindOne('trading_account_verifications',['account_id'=>$accountId,'verification_type'=>$type]);
        $data=['status'=>$status,'details_json'=>json_encode($details,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),'created_at'=>date('Y-m-d H:i:s')];
        if($old){$this->db->update('trading_account_verifications',$data,['id'=>(int)$old['id']]);}else{$data['account_id']=$accountId;$data['verification_type']=$type;$this->db->insert('trading_account_verifications',$data);}
    }

    /** @return array<string,mixed> */
    private function safeJsonObject(string $json): array
    {
        if(trim($json)===''){return [];}$decoded=json_decode($json,true);return is_array($decoded)?$decoded:[];
    }

    private function platform(string $value): string
    {
        $value = strtolower(trim($value));
        if (!in_array($value, ['mt4','mt5'], true)) { throw new RuntimeException('На первом этапе поддерживаются только MT4 и MT5.'); }
        return $value;
    }
    private function required(mixed $value, string $label): string { $value=trim((string)$value); if($value===''){throw new RuntimeException('Заполните поле: '.$label);} return $value; }
    private function lower(string $value): string { return function_exists('mb_strtolower') ? mb_strtolower($value, 'UTF-8') : strtolower($value); }
    private function safeFindAll(string $table,array $conditions=[],array $options=[]):array{try{return $this->db->findAll($table,$conditions,$options);}catch(Throwable $e){return [];}}
    private function safeFindOne(string $table,array $conditions=[]):?array{try{return $this->db->findOne($table,$conditions);}catch(Throwable $e){return null;}}
    private function safeCount(string $table,array $conditions=[]):int{try{return $this->db->count($table,$conditions);}catch(Throwable $e){return 0;}}
}
