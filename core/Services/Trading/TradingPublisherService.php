<?php
namespace Enix\Services\Trading;

use Enix\Database\DatabaseInterface;
use RuntimeException;
use Throwable;

/**
 * Read-only EA Publisher receiver for MT4/MT5 snapshots.
 * This service never sends trade commands and never accepts a master password.
 */
final class TradingPublisherService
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

    public static function apiPath(): string { return '/api/trading/publisher/v1/snapshot'; }

    public function dashboard(): array
    {
        return [
            'publisher_tokens' => array_map(fn(array $row): array => $this->decorateToken($row), $this->safeFindAll('trading_publisher_tokens', [], ['order'=>'id DESC'])),
            'connector_jobs' => $this->safeFindAll('trading_connector_jobs', [], ['order'=>'id DESC','limit'=>30]),
            'publisher_endpoint' => self::apiPath(),
            'publisher_agents' => [
                ['platform'=>'MT4','file'=>'../agents/mt4/EnixPlatformPublisher.mq4'],
                ['platform'=>'MT5','file'=>'../agents/mt5/EnixPlatformPublisher.mq5'],
            ],
        ];
    }

    /** Token and HMAC secret are returned only once. */
    public function issueToken(int $accountId, string $label = 'EA Publisher'): array
    {
        $account = $this->requireAccount($accountId);
        $conn = $this->safeFindOne('trading_account_connections', ['account_id'=>$accountId]);
        if (!$conn || (string)($conn['connection_mode'] ?? '') !== 'ea_publisher') {
            throw new RuntimeException('Токен EA Publisher можно создать только для счёта в режиме EA Publisher.');
        }
        $token = 'ep_' . $this->base64Url(random_bytes(24));
        $secret = $this->base64Url(random_bytes(32));
        $now = date('Y-m-d H:i:s');
        foreach ($this->safeFindAll('trading_publisher_tokens', ['account_id'=>$accountId,'status'=>'active']) as $old) {
            $this->db->update('trading_publisher_tokens', ['status'=>'revoked','revoked_at'=>$now], ['id'=>(int)($old['id']??0)]);
        }
        $id = $this->db->insert('trading_publisher_tokens', [
            'account_id'=>$accountId,
            'label'=>trim($label) !== '' ? trim($label) : 'EA Publisher',
            'token_hash'=>hash('sha256', $token),
            'token_prefix'=>substr($token, 0, 14),
            'secret_cipher'=>$this->vault->encrypt($secret, 'publisher-secret'),
            'status'=>'active',
            'last_used_at'=>null,
            'revoked_at'=>null,
            'created_at'=>$now,
        ]);
        $this->db->update('trading_account_connections', [
            'connector_status'=>'ea_token_issued',
            'connector_message'=>'Токен EA Publisher создан. Установите агент MT4/MT5 и добавьте HTTPS URL в список разрешённых WebRequest.',
            'updated_at'=>$now,
        ], ['account_id'=>$accountId]);
        return ['id'=>$id,'account_id'=>$accountId,'account_title'=>(string)($account['title']??''),'token'=>$token,'secret'=>$secret,'endpoint'=>self::apiPath()];
    }

    public function revokeToken(int $id): void
    {
        if ($id <= 0) { return; }
        $this->db->update('trading_publisher_tokens', ['status'=>'revoked','revoked_at'=>date('Y-m-d H:i:s')], ['id'=>$id]);
    }

    /** @return array<string,mixed> */
    public function acceptSnapshot(string $rawBody, array $headers, string $ip = ''): array
    {
        if ($rawBody === '' || strlen($rawBody) > 2 * 1024 * 1024) { throw new RuntimeException('Пакет EA Publisher пуст или превышает 2 МБ.'); }
        $token = trim((string)($headers['token'] ?? ''));
        $timestamp = (int)($headers['timestamp'] ?? 0);
        $nonce = trim((string)($headers['nonce'] ?? ''));
        $signature = strtolower(trim((string)($headers['signature'] ?? '')));
        if ($token === '' || $timestamp <= 0 || $nonce === '' || $signature === '') { throw new RuntimeException('Отсутствуют заголовки авторизации EA Publisher.'); }
        if (abs(time() - $timestamp) > 300) { throw new RuntimeException('Пакет EA Publisher просрочен. Проверьте время терминала.'); }
        if (!preg_match('/^[A-Za-z0-9_.:-]{12,128}$/', $nonce)) { throw new RuntimeException('Некорректный nonce EA Publisher.'); }
        if (!preg_match('/^[a-f0-9]{64}$/', $signature)) { throw new RuntimeException('Некорректная подпись EA Publisher.'); }
        $tokenRow = $this->safeFindOne('trading_publisher_tokens', ['token_hash'=>hash('sha256', $token),'status'=>'active']);
        if (!$tokenRow) { throw new RuntimeException('Токен EA Publisher не найден или отозван.'); }
        $tokenId = (int)($tokenRow['id'] ?? 0); $accountId = (int)($tokenRow['account_id'] ?? 0);
        if ($tokenId <= 0 || $accountId <= 0) { throw new RuntimeException('Повреждена привязка токена EA Publisher.'); }
        $this->pruneNonces();
        if ($this->safeFindOne('trading_publisher_nonces', ['token_id'=>$tokenId,'nonce'=>$nonce])) { throw new RuntimeException('Повторная отправка пакета заблокирована.'); }
        $bodyHash = hash('sha256', $rawBody);
        $canonical = $timestamp . "\n" . $nonce . "\n" . $bodyHash;
        $secret = $this->vault->decrypt((string)($tokenRow['secret_cipher'] ?? ''), 'publisher-secret');
        $expected = hash_hmac('sha256', $canonical, $secret);
        if (!hash_equals($expected, $signature)) { throw new RuntimeException('Подпись EA Publisher не подтверждена.'); }
        $payload = json_decode($rawBody, true);
        if (!is_array($payload)) { throw new RuntimeException('Пакет EA Publisher должен быть корректным JSON.'); }
        $account = $this->requireAccount($accountId);
        $connection = $this->safeFindOne('trading_account_connections', ['account_id'=>$accountId]);
        if (!$connection) { throw new RuntimeException('Не найдено read-only подключение счёта.'); }
        if (($payload['read_only_verified'] ?? null) !== true) { throw new RuntimeException('Read-only режим EA Publisher не подтверждён. Войдите в терминал с инвестиционным паролем, а не master password.'); }
        $this->assertPayloadMatchesAccount($payload, $account, $connection);
        $now = date('Y-m-d H:i:s');
        $this->db->insert('trading_publisher_nonces', ['token_id'=>$tokenId,'account_id'=>$accountId,'nonce'=>$nonce,'expires_at'=>date('Y-m-d H:i:s', time()+900),'created_at'=>$now]);
        $runId = $this->db->insert('trading_sync_runs', ['account_id'=>$accountId,'mode'=>'ea_publisher','status'=>'processing','message'=>'Получен подписанный пакет EA Publisher.','started_at'=>$now,'finished_at'=>null,'created_at'=>$now]);
        try {
            $this->db->beginTransaction();
            $counts = $this->storePayload($accountId, $payload, $now);
            $this->db->update('trading_accounts', [
                'sync_status'=>'active','sync_step'=>'connected','readonly_verified'=>1,'last_error_code'=>'','last_error_message'=>'','last_sync_at'=>$now,'currency'=>$this->currency((string)($payload['account']['currency']??$account['currency']??'USD')),
                'leverage'=>trim((string)($payload['account']['leverage']??$account['leverage']??'')),'updated_at'=>$now,
            ], ['id'=>$accountId]);
            $this->storeTerminalDiagnostics($accountId, $payload, $now);
            $this->db->update('trading_account_connections', ['connector_status'=>'active','connector_message'=>'Последний подписанный пакет EA Publisher принят: '.$now,'updated_at'=>$now], ['account_id'=>$accountId]);
            $this->db->update('trading_publisher_tokens', ['last_used_at'=>$now], ['id'=>$tokenId]);
            $this->verifyAccount($accountId, 'connection', 'verified', ['source'=>'ea_publisher','received_at'=>$now,'ip'=>$ip]);
            if (!empty($payload['deals'])) { $this->verifyAccount($accountId, 'history', 'verified', ['source'=>'ea_publisher','deals'=>count((array)$payload['deals'])]); }
            if (!empty($payload['account']['type'])) { $this->verifyAccount($accountId, 'real_account', 'verified', ['reported_type'=>(string)$payload['account']['type']]); }
            $this->db->update('trading_sync_runs', ['status'=>'success','message'=>'Пакет принят. '.json_encode($counts, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),'finished_at'=>$now], ['id'=>$runId]);
            $this->db->commit();
            return ['account_id'=>$accountId,'accepted'=>$counts,'received_at'=>$now,'next_refresh_minutes'=>(int)($connection['refresh_minutes']??15)];
        } catch (Throwable $e) {
            $this->db->rollback();
            $this->db->update('trading_sync_runs', ['status'=>'error','message'=>$e->getMessage(),'finished_at'=>date('Y-m-d H:i:s')], ['id'=>$runId]);
            $this->createAlert($accountId, 'error', 'Ошибка EA Publisher', $e->getMessage());
            throw $e;
        }
    }


    /** Validate a read-only identity proof without persisting statistics. */
    public function assertReadOnlyPayloadMatchesAccount(int $accountId, array $payload): void
    {
        $account = $this->requireAccount($accountId);
        $connection = $this->safeFindOne('trading_account_connections', ['account_id'=>$accountId]);
        if (!$connection) { throw new RuntimeException('Не найдено read-only подключение счёта.'); }
        if (($payload['read_only_verified'] ?? null) !== true) { throw new RuntimeException('Read-only режим торгового терминала не подтверждён. Используйте инвестиционный пароль, а не master password.'); }
        $this->assertPayloadMatchesAccount($payload, $account, $connection);
    }

    /** Store a read-only snapshot received by a trusted server-side Live/Auto connector worker. */
    public function storeExternalConnectorPayload(int $accountId, array $payload, string $mode, string $ip = ''): array
    {
        $account = $this->requireAccount($accountId);
        $connection = $this->safeFindOne('trading_account_connections', ['account_id'=>$accountId]);
        if (!$connection) { throw new RuntimeException('Не найдено read-only подключение счёта.'); }
        $mode = in_array($mode, ['live_update','auto_update'], true) ? $mode : 'auto_update';
        if ((string)($connection['connection_mode'] ?? '') !== $mode) { throw new RuntimeException('Режим задания не совпадает с подключением счёта.'); }
        if (($payload['read_only_verified'] ?? null) !== true) { throw new RuntimeException('Read-only режим торгового терминала не подтверждён. Используйте инвестиционный пароль, а не master password.'); }
        $this->assertPayloadMatchesAccount($payload, $account, $connection);
        $now = date('Y-m-d H:i:s');
        $runId = $this->db->insert('trading_sync_runs', ['account_id'=>$accountId,'mode'=>$mode,'status'=>'processing','message'=>'Получен пакет серверного read-only connector.','started_at'=>$now,'finished_at'=>null,'created_at'=>$now]);
        try {
            $this->db->beginTransaction();
            $counts = $this->storePayload($accountId, $payload, $now);
            $this->db->update('trading_accounts', [
                'sync_status'=>'active','sync_step'=>'connected','readonly_verified'=>1,'last_error_code'=>'','last_error_message'=>'','last_sync_at'=>$now,
                'currency'=>$this->currency((string)($payload['account']['currency']??$account['currency']??'USD')),
                'leverage'=>trim((string)($payload['account']['leverage']??$account['leverage']??'')),
                'updated_at'=>$now,
            ], ['id'=>$accountId]);
            $this->storeTerminalDiagnostics($accountId, $payload, $now);
            $this->db->update('trading_account_connections', ['connector_status'=>'active','connector_message'=>'Последний пакет Live/Auto принят: '.$now,'updated_at'=>$now], ['account_id'=>$accountId]);
            $this->verifyAccount($accountId, 'connection', 'verified', ['source'=>$mode,'received_at'=>$now,'ip'=>$ip]);
            if (!empty($payload['deals'])) { $this->verifyAccount($accountId, 'history', 'verified', ['source'=>$mode,'deals'=>count((array)$payload['deals'])]); }
            if (!empty($payload['account']['type'])) { $this->verifyAccount($accountId, 'real_account', 'verified', ['reported_type'=>(string)$payload['account']['type']]); }
            $this->db->update('trading_sync_runs', ['status'=>'success','message'=>'Пакет принят. '.json_encode($counts, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),'finished_at'=>$now], ['id'=>$runId]);
            $this->db->commit();
            return $counts;
        } catch (Throwable $e) {
            $this->db->rollback();
            $this->db->update('trading_sync_runs', ['status'=>'error','message'=>$e->getMessage(),'finished_at'=>date('Y-m-d H:i:s')], ['id'=>$runId]);
            $this->createAlert($accountId, 'error', 'Ошибка Live/Auto connector', $e->getMessage());
            throw $e;
        }
    }

    /** Store a normalized snapshot produced by an independent read-only OAuth/API adapter. */
    public function storeReadOnlyAdapterPayload(int $accountId, array $payload, string $source, string $ip = ''): array
    {
        $account=$this->requireAccount($accountId);$source=trim($source);
        if(!in_array($source,['ctrader_oauth','ibkr_read_only','alpaca_read_only','crypto_read_only'],true)){throw new RuntimeException('Неизвестный read-only адаптер.');}
        $platform=strtolower((string)($payload['platform']??''));
        if($platform===''||$platform!==strtolower((string)($account['platform']??''))){throw new RuntimeException('Платформа адаптера не совпадает с зарегистрированным счётом.');}
        $now=date('Y-m-d H:i:s');$runId=$this->db->insert('trading_sync_runs',['account_id'=>$accountId,'mode'=>$source,'status'=>'processing','message'=>'Получен пакет независимого read-only API адаптера.','started_at'=>$now,'finished_at'=>null,'created_at'=>$now]);
        try{$this->db->beginTransaction();$counts=$this->storePayload($accountId,$payload,$now);$this->db->update('trading_accounts',['sync_status'=>'active','sync_step'=>'connected','readonly_verified'=>1,'last_error_code'=>'','last_error_message'=>'','last_sync_at'=>$now,'currency'=>$this->currency((string)($payload['account']['currency']??$account['currency']??'USD')),'leverage'=>trim((string)($payload['account']['leverage']??$account['leverage']??'')),'updated_at'=>$now],['id'=>$accountId]);$this->storeTerminalDiagnostics($accountId,$payload,$now);$this->verifyAccount($accountId,'connection','verified',['source'=>$source,'received_at'=>$now,'ip'=>$ip]);if(!empty($payload['deals'])){$this->verifyAccount($accountId,'history','verified',['source'=>$source,'deals'=>count((array)$payload['deals'])]);}$this->db->update('trading_sync_runs',['status'=>'success','message'=>'Пакет принят. '.json_encode($counts,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),'finished_at'=>$now],['id'=>$runId]);$this->db->commit();return $counts;}catch(Throwable $e){$this->db->rollback();$this->db->update('trading_sync_runs',['status'=>'error','message'=>$e->getMessage(),'finished_at'=>date('Y-m-d H:i:s')],['id'=>$runId]);$this->createAlert($accountId,'error','Ошибка read-only API адаптера',$e->getMessage());throw $e;}
    }

    public function markStaleAccounts(): int
    {
        $changed = 0; $now = time();
        foreach ($this->safeFindAll('trading_account_connections') as $conn) {
            $mode=(string)($conn['connection_mode']??''); if(!in_array($mode,['ea_publisher','live_update','auto_update'],true)){continue;}
            $accountId=(int)($conn['account_id']??0); $account=$this->safeFindOne('trading_accounts',['id'=>$accountId]); if(!$account){continue;}
            $last=strtotime((string)($account['last_sync_at']??'')) ?: 0; $limit=max(5,(int)($conn['refresh_minutes']??15))*120;
            if($last>0 && ($now-$last)>$limit && (string)($account['sync_status']??'')!=='delayed'){
                $this->db->update('trading_accounts',['sync_status'=>'delayed','sync_step'=>'sync_failed','last_error_code'=>'stale_sync','last_error_message'=>'Счёт не обновлялся более двух заданных интервалов.','updated_at'=>date('Y-m-d H:i:s')],['id'=>$accountId]);
                $label=$mode==='ea_publisher'?'EA Publisher':'Live / Auto connector';
                $this->createAlert($accountId,'warning','Задержка '.$label,'Счёт не обновлялся более двух заданных интервалов.'); $changed++;
            }
        }
        return $changed;
    }

    /** Queue a single read-only collector job for Myfxbook-like onboarding or a manual retry. */
    public function enqueueAccountJob(int $accountId, bool $force = false): bool
    {
        if ($accountId <= 0) { throw new RuntimeException('Торговый счёт не указан.'); }
        $this->requireAccount($accountId);
        $connection = $this->safeFindOne('trading_account_connections', ['account_id'=>$accountId]);
        if (!$connection) { throw new RuntimeException('Read-only подключение счёта не найдено.'); }
        $mode = (string)($connection['connection_mode'] ?? '');
        if (!in_array($mode, ['live_update','auto_update'], true)) { return false; }
        if ($this->safeFindOne('trading_connector_jobs', ['account_id'=>$accountId,'status'=>['pending','processing']])) { return false; }
        $now = date('Y-m-d H:i:s');
        $this->db->insert('trading_connector_jobs', [
            'account_id'=>$accountId,'connection_mode'=>$mode,'job_type'=>'sync_snapshot','ownership_challenge_id'=>0,'status'=>'pending','attempts'=>0,
            'available_at'=>$now,'last_error'=>'','created_at'=>$now,'updated_at'=>$now,
        ]);
        $this->db->update('trading_accounts', [
            'sync_status'=>'queued','sync_step'=>'queued','last_error_code'=>'','last_error_message'=>'','updated_at'=>$now,
        ], ['id'=>$accountId]);
        $this->db->update('trading_account_connections', [
            'connector_status'=>'queued','connector_message'=>'Read-only подключение поставлено в очередь.','updated_at'=>$now,
        ], ['account_id'=>$accountId]);
        return true;
    }

    /** Queue periodic jobs for the broker-side Live/Auto collector service. */
    public function enqueueDueServerJobs(): int
    {
        $created=0;
        foreach($this->safeFindAll('trading_account_connections') as $conn){
            $mode=(string)($conn['connection_mode']??''); if(!in_array($mode,['live_update','auto_update'],true)){continue;}
            $accountId=(int)($conn['account_id']??0); if($accountId<=0){continue;}
            if($this->enqueueAccountJob($accountId)){ $created++; }
        }
        return $created;
    }

    private function storePayload(int $accountId,array $payload,string $now): array
    {
        $snap=(array)($payload['snapshot']??[]); $captured=$this->dateTime((string)($payload['captured_at']??$snap['captured_at']??$now),$now);
        $this->db->insert('trading_snapshots',['account_id'=>$accountId,'captured_at'=>$captured,'balance'=>$this->num($snap['balance']??0),'equity'=>$this->num($snap['equity']??0),'margin'=>$this->num($snap['margin']??0),'free_margin'=>$this->num($snap['free_margin']??0),'floating_profit'=>$this->num($snap['floating_profit']??0),'drawdown_percent'=>$this->num($snap['drawdown_percent']??0),'created_at'=>$now]);
        $positions=array_slice((array)($payload['positions']??[]),0,500); $orders=array_slice((array)($payload['orders']??[]),0,500); $deals=array_slice((array)($payload['deals']??[]),0,1500); $flows=array_slice((array)($payload['cash_flows']??[]),0,500); $assets=array_slice((array)($payload['assets']??[]),0,500);
        $this->db->delete('trading_positions',['account_id'=>$accountId]);
        foreach($positions as $r){if(!is_array($r))continue;$ticket=$this->ticket($r['ticket']??'');if($ticket==='')continue;$this->db->insert('trading_positions',['account_id'=>$accountId,'ticket'=>$ticket,'magic_number'=>(int)($r['magic_number']??$r['magic']??0),'symbol'=>$this->symbol($r['symbol']??''),'side'=>$this->side($r['side']??''),'volume'=>$this->num($r['volume']??0),'open_price'=>$this->num($r['open_price']??0),'current_price'=>$this->num($r['current_price']??0),'profit'=>$this->num($r['profit']??0),'opened_at'=>$this->nullableDate($r['opened_at']??null),'status'=>'open','updated_at'=>$now,'created_at'=>$now]);}
        $this->db->delete('trading_orders',['account_id'=>$accountId]);
        foreach($orders as $r){if(!is_array($r))continue;$ticket=$this->ticket($r['ticket']??'');if($ticket==='')continue;$this->db->insert('trading_orders',['account_id'=>$accountId,'ticket'=>$ticket,'magic_number'=>(int)($r['magic_number']??$r['magic']??0),'symbol'=>$this->symbol($r['symbol']??''),'side'=>$this->side($r['side']??''),'volume'=>$this->num($r['volume']??0),'price'=>$this->num($r['price']??0),'status'=>$this->clean((string)($r['status']??'pending'),32),'created_at'=>$now]);}
        foreach($deals as $r){if(!is_array($r))continue;$ticket=$this->ticket($r['ticket']??'');if($ticket==='')continue;$data=['account_id'=>$accountId,'ticket'=>$ticket,'magic_number'=>(int)($r['magic_number']??$r['magic']??0),'symbol'=>$this->symbol($r['symbol']??''),'side'=>$this->side($r['side']??''),'volume'=>$this->num($r['volume']??0),'open_price'=>$this->num($r['open_price']??0),'close_price'=>$this->num($r['close_price']??0),'commission'=>$this->num($r['commission']??0),'swap'=>$this->num($r['swap']??0),'profit'=>$this->num($r['profit']??0),'opened_at'=>$this->nullableDate($r['opened_at']??null),'closed_at'=>$this->nullableDate($r['closed_at']??null),'status'=>'closed','created_at'=>$now];$old=$this->safeFindOne('trading_deals',['account_id'=>$accountId,'ticket'=>$ticket]);if($old){unset($data['created_at']);$this->db->update('trading_deals',$data,['id'=>(int)$old['id']]);}else{$this->db->insert('trading_deals',$data);}}
        foreach($flows as $r){if(!is_array($r))continue;$key=$this->ticket($r['external_id']??$r['ticket']??'');if($key==='')continue;if($this->safeFindOne('trading_cash_flow_keys',['account_id'=>$accountId,'external_id'=>$key]))continue;$flowId=$this->db->insert('trading_cash_flows',['account_id'=>$accountId,'flow_type'=>$this->clean((string)($r['flow_type']??'other'),32),'amount'=>$this->num($r['amount']??0),'occurred_at'=>$this->dateTime((string)($r['occurred_at']??$now),$now),'created_at'=>$now]);$this->db->insert('trading_cash_flow_keys',['account_id'=>$accountId,'cash_flow_id'=>$flowId,'external_id'=>$key,'created_at'=>$now]);}
        try{$this->db->delete('trading_asset_allocations',['account_id'=>$accountId]);foreach($assets as $r){if(!is_array($r))continue;$asset=$this->symbol($r['asset']??$r['symbol']??'');if($asset==='')continue;$this->db->insert('trading_asset_allocations',['account_id'=>$accountId,'provider'=>$this->clean((string)($r['provider']??$payload['provider']??''),32),'asset'=>$asset,'quantity'=>$this->num($r['quantity']??$r['volume']??0),'market_value'=>$this->num($r['market_value']??$r['value']??0),'currency'=>$this->currency((string)($r['currency']??$payload['account']['currency']??'USD')),'allocation_percent'=>$this->num($r['allocation_percent']??$r['percent']??0),'captured_at'=>$captured,'created_at'=>$now]);}}catch(Throwable $e){/* databases before migration 021 remain compatible */}
        $stats=['balance'=>$this->num($snap['balance']??0),'equity'=>$this->num($snap['equity']??0),'drawdown_percent'=>$this->num($snap['drawdown_percent']??0),'positions'=>count($positions),'orders'=>count($orders),'assets'=>count($assets),'received_at'=>$now];
        $this->upsertStats('trading_daily_stats',['account_id'=>$accountId,'stat_date'=>substr($captured,0,10)],['stats_json'=>json_encode($stats,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),'created_at'=>$now]);
        $this->upsertStats('trading_monthly_stats',['account_id'=>$accountId,'stat_month'=>substr($captured,0,7)],['stats_json'=>json_encode($stats,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),'created_at'=>$now]);
        (new TradingAnalyticsService($this->db))->refreshAccount($accountId);
        return ['snapshots'=>1,'positions'=>count($positions),'orders'=>count($orders),'deals'=>count($deals),'cash_flows'=>count($flows),'assets'=>count($assets),'analytics'=>1];
    }

    private function assertPayloadMatchesAccount(array $payload,array $account,array $connection): void
    {
        $platform=strtolower((string)($payload['platform']??'')); if(!in_array($platform,['mt4','mt5'],true)){throw new RuntimeException('EA Publisher принимает только MT4 или MT5.');}
        if($platform!==strtolower((string)($account['platform']??''))){throw new RuntimeException('Платформа пакета не совпадает с зарегистрированным счётом.');}
        $login=preg_replace('/[^A-Za-z0-9_.@-]/','',trim((string)($payload['account']['login']??''))); if($login===''){throw new RuntimeException('В пакете отсутствует номер торгового счёта.');}
        $stored=$this->vault->decrypt((string)($connection['account_login_cipher']??''),'login'); if(!hash_equals($stored,$login)){throw new RuntimeException('Номер счёта в пакете не совпадает с зарегистрированным.');}
    }

    /** Persist only safe terminal connectivity diagnostics. No passwords or secrets. */
    private function storeTerminalDiagnostics(int $accountId, array $payload, string $now): void
    {
        $terminal=(array)($payload['terminal']??[]);$account=(array)($payload['account']??[]);
        $ping=max(0,min(600000,(int)($terminal['ping_last_ms']??$terminal['ping_ms']??$payload['terminal_ping_ms']??0)));
        $safe=[
            'platform'=>strtolower(trim((string)($payload['platform']??''))),
            'company'=>substr(trim((string)($account['company']??'')),0,191),
            'server'=>substr(trim((string)($account['server']??'')),0,191),
            'terminal_connected'=>isset($terminal['connected'])?(bool)$terminal['connected']:null,
            'terminal_ping_ms'=>$ping,
            'read_only_verified'=>($payload['read_only_verified']??null)===true,
            'captured_at'=>substr(trim((string)($payload['captured_at']??$now)),0,32),
        ];
        try{
            $this->db->update('trading_accounts',['terminal_ping_ms'=>$ping,'terminal_ping_at'=>$ping>0?$now:null,'connection_diagnostics_json'=>json_encode($safe,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),'updated_at'=>$now],['id'=>$accountId]);
            $registered=$this->safeFindOne('trading_accounts',['id'=>$accountId]);$serverId=(int)($registered['broker_server_id']??0);
            if($serverId>0&&$ping>0){$this->db->update('trading_broker_servers',['terminal_ping_ms'=>$ping,'terminal_ping_at'=>$now,'updated_at'=>$now],['id'=>$serverId]);}
        }catch(Throwable $e){/* Migration 042 not yet applied: statistics remain available. */}
    }

    private function verifyAccount(int $accountId,string $type,string $status,array $details): void
    {
        $old=$this->safeFindOne('trading_account_verifications',['account_id'=>$accountId,'verification_type'=>$type]);$data=['status'=>$status,'details_json'=>json_encode($details,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),'created_at'=>date('Y-m-d H:i:s')];if($old){$this->db->update('trading_account_verifications',$data,['id'=>(int)$old['id']]);}else{$data['account_id']=$accountId;$data['verification_type']=$type;$this->db->insert('trading_account_verifications',$data);}
    }
    private function upsertStats(string $table,array $where,array $data):void{$old=$this->safeFindOne($table,$where);if($old){$this->db->update($table,$data,['id'=>(int)$old['id']]);}else{$this->db->insert($table,array_merge($where,$data));}}
    private function createAlert(int $accountId,string $level,string $title,string $message):void{if($this->safeFindOne('trading_alerts',['account_id'=>$accountId,'status'=>'open','title'=>$title]))return;$this->db->insert('trading_alerts',['account_id'=>$accountId,'level'=>$level,'status'=>'open','title'=>$title,'message'=>$message,'created_at'=>date('Y-m-d H:i:s')]);}
    private function pruneNonces():void{foreach($this->safeFindAll('trading_publisher_nonces') as $r){if((strtotime((string)($r['expires_at']??''))?:0)<time()){$this->db->delete('trading_publisher_nonces',['id'=>(int)($r['id']??0)]);}}}
    private function requireAccount(int $id):array{$row=$this->safeFindOne('trading_accounts',['id'=>$id]);if(!$row)throw new RuntimeException('Торговый счёт не найден.');return $row;}
    private function decorateToken(array $row):array{unset($row['token_hash'],$row['secret_cipher']);$row['token_display']=(string)($row['token_prefix']??'').'…';return $row;}
    private function safeFindAll(string $t,array $c=[],array $o=[]):array{try{return $this->db->findAll($t,$c,$o);}catch(Throwable $e){return [];}}
    private function safeFindOne(string $t,array $c=[]):?array{try{return $this->db->findOne($t,$c);}catch(Throwable $e){return null;}}
    private function base64Url(string $v):string{return rtrim(strtr(base64_encode($v),'+/','-_'),'=');}
    private function clean(string $v,int $len):string{return substr(trim(preg_replace('/[\x00-\x1F\x7F]/u','',$v)??''),0,$len);}
    private function ticket(mixed $v):string{return substr(preg_replace('/[^A-Za-z0-9_.:-]/','',(string)$v)??'',0,191);}
    private function symbol(mixed $v):string{return substr(preg_replace('/[^A-Za-z0-9_.#-]/','',(string)$v)??'',0,64);}
    private function side(mixed $v):string{return in_array(strtolower((string)$v),['buy','sell'],true)?strtolower((string)$v):'unknown';}
    private function num(mixed $v):float{return is_numeric($v)?round((float)$v,8):0.0;}
    private function currency(string $v):string{$v=strtoupper(substr(preg_replace('/[^A-Za-z]/','',$v)??'',0,8));return $v!==''?$v:'USD';}
    private function dateTime(string $v,string $fallback):string{$ts=strtotime($v);return $ts?date('Y-m-d H:i:s',$ts):$fallback;}
    private function nullableDate(mixed $v):?string{if($v===null||$v==='')return null;$ts=strtotime((string)$v);return $ts?date('Y-m-d H:i:s',$ts):null;}
}
