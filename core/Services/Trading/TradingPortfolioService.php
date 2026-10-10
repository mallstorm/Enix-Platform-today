<?php
namespace Enix\Services\Trading;

use Enix\Database\DatabaseInterface;
use RuntimeException;

/**
 * 2.1.0 foundation: read-only trading portfolio storage.
 * External broker collectors arrive in later releases; this layer never sends trade commands.
 */
final class TradingPortfolioService
{
    private DatabaseInterface $db;
    private string $rootDir;

    public function __construct(DatabaseInterface $db, string $rootDir)
    {
        $this->db = $db;
        $this->rootDir = rtrim($rootDir, '/\\');
    }

    public function dashboard(): array
    {
        return [
            'portfolios' => $this->safeFindAll('trading_portfolios', [], ['order' => 'id DESC']),
            'robots' => $this->safeFindAll('trading_robots', [], ['order' => 'id DESC']),
            'accounts' => array_map(fn(array $row): array => $this->decorateAccount($row), $this->safeFindAll('trading_accounts', [], ['order' => 'id DESC'])),
            'brokers' => $this->safeFindAll('trading_brokers', [], ['order' => 'name ASC, id ASC']),
            'servers' => $this->safeFindAll('trading_broker_servers', [], ['order' => 'broker_id ASC, name ASC']),
            'alerts' => $this->safeFindAll('trading_alerts', ['status' => 'open'], ['order' => 'id DESC', 'limit' => 30]),
            'sync_runs' => $this->safeFindAll('trading_sync_runs', [], ['order' => 'id DESC', 'limit' => 30]),
            'read_only_modes' => self::connectionModes(),
            'refresh_options' => [5, 10, 15, 30, 60],
        ];
    }

    public static function connectionModes(): array
    {
        return [
            'live_update' => 'Live Update — серверный read-only gateway',
            'auto_update' => 'Auto Update — серверный read-only gateway',
            'ea_publisher' => 'EA Publisher — отправка снимков из терминала',
        ];
    }

    public function createPortfolio(array $input): int
    {
        return $this->db->insert('trading_portfolios', [
            'user_id' => max(0, (int)($input['user_id'] ?? 0)),
            'title' => $this->required($input['title'] ?? '', 'Название портфолио'),
            'slug' => $this->slug((string)($input['slug'] ?? $input['title'] ?? 'portfolio')),
            'description' => trim((string)($input['description'] ?? '')),
            'visibility' => $this->enum((string)($input['visibility'] ?? 'public'), ['public','private','unlisted'], 'public'),
            'base_currency' => strtoupper(substr(preg_replace('/[^A-Za-z]/', '', (string)($input['base_currency'] ?? 'USD')), 0, 8)) ?: 'USD',
            'ranking_enabled' => !array_key_exists('ranking_enabled', $input) || !empty($input['ranking_enabled']) ? 1 : 0,
            'is_active' => 1,
            'created_at' => date('Y-m-d H:i:s'),
            'updated_at' => date('Y-m-d H:i:s'),
        ]);
    }

    public function createRobot(array $input): int
    {
        return $this->db->insert('trading_robots', [
            'title' => $this->required($input['title'] ?? '', 'Название робота'),
            'slug' => $this->slug((string)($input['slug'] ?? $input['title'] ?? 'robot')),
            'description' => trim((string)($input['description'] ?? '')),
            'market_type' => $this->enum((string)($input['market_type'] ?? 'forex'), ['forex','stocks','crypto','mixed'], 'forex'),
            'platform' => $this->enum((string)($input['platform'] ?? 'mt5'), ['mt4','mt5','ctrader','ibkr','alpaca','custom'], 'mt5'),
            'version' => trim((string)($input['version'] ?? '')),
            'is_active' => 1,
            'created_at' => date('Y-m-d H:i:s'),
            'updated_at' => date('Y-m-d H:i:s'),
        ]);
    }

    public function createBroker(array $input): int
    {
        return $this->db->insert('trading_brokers', [
            'name' => $this->required($input['name'] ?? '', 'Название брокера'),
            'slug' => $this->slug((string)($input['slug'] ?? $input['name'] ?? 'broker')),
            'website' => trim((string)($input['website'] ?? '')),
            'logo_path' => trim((string)($input['logo_path'] ?? '')),
            'aliases_json' => trim((string)($input['aliases_json'] ?? '')),
            'source' => trim((string)($input['source'] ?? 'admin_manual')) ?: 'admin_manual',
            'verified_at' => !empty($input['verified']) ? date('Y-m-d H:i:s') : null,
            'status' => 'active',
            'created_at' => date('Y-m-d H:i:s'),
            'updated_at' => date('Y-m-d H:i:s'),
        ]);
    }

    public function createBrokerServer(array $input): int
    {
        return $this->db->insert('trading_broker_servers', [
            'broker_id' => max(0, (int)($input['broker_id'] ?? 0)),
            'name' => $this->required($input['name'] ?? '', 'Название торгового сервера'),
            'platform' => $this->enum((string)($input['platform'] ?? 'mt5'), ['mt4','mt5','ctrader','other'], 'mt5'),
            'endpoint_hint' => trim((string)($input['endpoint_hint'] ?? '')),
            'host' => trim((string)($input['host'] ?? '')),
            'port' => max(0, min(65535, (int)($input['port'] ?? 0))),
            'environment' => $this->enum((string)($input['environment'] ?? 'unknown'), ['live','demo','contest','unknown'], 'unknown'),
            'source' => trim((string)($input['source'] ?? 'admin_manual')) ?: 'admin_manual',
            'health_status' => 'unknown',
            'last_probe_at' => null,
            'health_checked_ip' => '',
            'health_latency_ms' => 0,
            'health_error' => '',
            'health_success_count' => 0,
            'health_failure_count' => 0,
            'health_next_probe_at' => null,
            'verified_at' => !empty($input['verified']) ? date('Y-m-d H:i:s') : null,
            'verified_by' => trim((string)($input['verified_by'] ?? '')),
            'verification_note' => trim((string)($input['verification_note'] ?? '')),
            'status' => 'active',
            'created_at' => date('Y-m-d H:i:s'),
            'updated_at' => date('Y-m-d H:i:s'),
        ]);
    }

    public function createAccount(array $input): int
    {
        $mode = $this->enum((string)($input['connection_mode'] ?? 'auto_update'), array_keys(self::connectionModes()), 'auto_update');
        $refresh = (int)($input['refresh_minutes'] ?? 15);
        if (!in_array($refresh, [5,10,15,30,60], true)) { $refresh = 15; }
        $login = preg_replace('/[^A-Za-z0-9_.@-]/', '', trim((string)($input['account_login'] ?? '')));
        if ($login === '') { throw new RuntimeException('Укажите номер торгового счёта.'); }
        $investor = trim((string)($input['investor_password'] ?? ''));
        if ($investor === '') { throw new RuntimeException('Укажите investor password только для чтения.'); }
        $portfolioId = max(0, (int)($input['portfolio_id'] ?? 0));
        $robotId = max(0, (int)($input['robot_id'] ?? 0));
        $brokerId = max(0, (int)($input['broker_id'] ?? 0));
        $brokerServerId = max(0, (int)($input['broker_server_id'] ?? 0));
        $platform = $this->enum((string)($input['platform'] ?? 'mt5'), ['mt4','mt5','ctrader','ibkr','alpaca','custom'], 'mt5');
        if ($brokerId <= 0 || !$this->safeFindOne('trading_brokers', ['id' => $brokerId, 'status' => 'active'])) {
            throw new RuntimeException('Выберите активного брокера.');
        }
        $server = $brokerServerId > 0 ? $this->safeFindOne('trading_broker_servers', ['id' => $brokerServerId, 'broker_id' => $brokerId, 'status' => 'active']) : null;
        if ($server && in_array($platform, ['mt4','mt5'], true) && (string)($server['platform'] ?? '') !== $platform) { $server = null; }
        if (!$server) { throw new RuntimeException('Выберите торговый сервер указанного брокера.'); }
        $this->db->beginTransaction();
        try {
        $accountId = $this->db->insert('trading_accounts', [
            'user_id' => max(0, (int)($input['user_id'] ?? 0)),
            'portfolio_id' => $portfolioId,
            'robot_id' => $robotId,
            'broker_id' => $brokerId,
            'broker_server_id' => $brokerServerId,
            'title' => $this->required($input['title'] ?? '', 'Название счёта'),
            'platform' => $platform,
            'account_login_masked' => $this->maskLogin($login),
            'account_type' => 'real',
            'currency' => strtoupper(substr(preg_replace('/[^A-Za-z]/', '', (string)($input['currency'] ?? 'USD')), 0, 8)) ?: 'USD',
            'leverage' => trim((string)($input['leverage'] ?? '')),
            'visibility' => $this->enum((string)($input['visibility'] ?? 'public'), ['public','private','unlisted'], 'public'),
            'verification_status' => 'pending',
            'sync_status' => 'awaiting_connector',
            'sync_step' => 'queued',
            'readonly_verified' => 0,
            'ownership_verified' => 0,
            'ownership_verified_at' => null,
            'last_error_code' => '',
            'last_error_message' => '',
            'started_at' => date('Y-m-d H:i:s'),
            'last_sync_at' => null,
            'created_at' => date('Y-m-d H:i:s'),
            'updated_at' => date('Y-m-d H:i:s'),
        ]);
        $this->db->insert('trading_account_connections', [
            'account_id' => $accountId,
            'connection_mode' => $mode,
            'refresh_minutes' => $mode === 'live_update' ? 0 : $refresh,
            'account_login_cipher' => $this->encryptSecret($login, 'login'),
            'investor_password_cipher' => $this->encryptSecret($investor, 'investor-password'),
            'secret_mask' => str_repeat('•', min(12, max(6, strlen($investor)))),
            'connector_status' => $mode === 'ea_publisher' ? 'awaiting_ea_publisher' : 'connector_required',
            'connector_message' => $mode === 'live_update'
                ? 'Live Update зарегистрирован. Создайте worker-токен и подключите внешний read-only collector.'
                : ($mode === 'auto_update' ? 'Auto Update зарегистрирован. Создайте worker-токен и подключите внешний read-only collector.' : 'Установите EA Publisher MT4/MT5 и отправляйте подписанные снимки.'),
            'created_at' => date('Y-m-d H:i:s'),
            'updated_at' => date('Y-m-d H:i:s'),
        ]);
        if ($robotId > 0) {
            $this->db->insert('trading_robot_accounts', ['robot_id' => $robotId, 'account_id' => $accountId, 'created_at' => date('Y-m-d H:i:s')]);
        }
        if ($portfolioId > 0) {
            $this->db->insert('trading_portfolio_accounts', ['portfolio_id'=>$portfolioId,'account_id'=>$accountId,'weight'=>1.0,'is_active'=>1,'created_at'=>date('Y-m-d H:i:s'),'updated_at'=>date('Y-m-d H:i:s')]);
        }
        $this->db->insert('trading_account_permissions', [
            'account_id' => $accountId,
            'permissions_json' => json_encode(self::defaultPublicPermissions(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'created_at' => date('Y-m-d H:i:s'),
        ]);
        foreach (['connection', 'history', 'ownership', 'real_account'] as $verificationType) {
            $this->db->insert('trading_account_verifications', [
                'account_id' => $accountId,
                'verification_type' => $verificationType,
                'status' => 'pending',
                'details_json' => '{}',
                'created_at' => date('Y-m-d H:i:s'),
            ]);
        }
        $this->db->commit();
        return $accountId;
        } catch (\Throwable $e) {
            $this->db->rollback();
            throw $e;
        }
    }

    public static function defaultPublicPermissions(): array
    {
        return [
            'show_balance' => true,
            'show_equity' => true,
            'show_gain' => true,
            'show_drawdown' => true,
            'show_broker' => true,
            'show_server' => false,
            'show_open_positions' => false,
            'show_deal_history' => true,
            'show_lot_sizes' => false,
            'show_magic_numbers' => false,
            'show_cash_flows' => false,
        ];
    }

    public function deleteAccount(int $id): void
    {
        foreach (['trading_robot_accounts','trading_portfolio_accounts','trading_account_connections','trading_account_permissions','trading_account_verifications','trading_snapshots','trading_positions','trading_orders','trading_deals','trading_cash_flows','trading_cash_flow_keys','trading_daily_stats','trading_monthly_stats','trading_symbol_stats','trading_account_analytics','trading_alerts','trading_sync_runs','trading_api_tokens','trading_publisher_tokens','trading_publisher_nonces','trading_connector_jobs','trading_asset_allocations','trading_account_onboarding_audit','trading_account_ownership_challenges'] as $table) {
            $this->db->delete($table, ['account_id' => $id]);
        }
        $this->db->delete('trading_strategy_rankings', ['entity_type'=>'account','entity_id'=>$id]);
        try { $this->db->update('trading_ctrader_accounts', ['linked_trading_account_id'=>0,'is_selected'=>0,'status'=>'discovered','updated_at'=>date('Y-m-d H:i:s')], ['linked_trading_account_id'=>$id]); } catch (\Throwable $e) { /* 2.1.0 databases remain compatible before migration 020 */ }
        try { $this->db->update('trading_external_api_connections', ['linked_trading_account_id'=>0,'status'=>'detached','updated_at'=>date('Y-m-d H:i:s')], ['linked_trading_account_id'=>$id]); } catch (\Throwable $e) { /* 2.1.0 databases remain compatible before migration 021 */ }
        $this->db->delete('trading_accounts', ['id' => $id]);
    }

    /** @return array<int,array<string,mixed>> */
    public function accountsForOwner(int $userId): array
    {
        if ($userId <= 0) { return []; }
        $rows=$this->safeFindAll('trading_accounts',['user_id'=>$userId],['order'=>'id DESC']);
        return array_map(fn(array $row): array => $this->decorateOwnerAccount($row), $rows);
    }

    public function accountForOwner(int $accountId, int $userId): ?array
    {
        if ($accountId <= 0 || $userId <= 0) { return null; }
        $row=$this->safeFindOne('trading_accounts',['id'=>$accountId,'user_id'=>$userId]);
        return $row ? $this->decorateOwnerAccount($row, true) : null;
    }

    private function decorateOwnerAccount(array $row, bool $full=false): array
    {
        $row=$this->decorateAccount($row,$full,false);
        $accountId=(int)($row['id']??0);
        $connection=$this->safeFindOne('trading_account_connections',['account_id'=>$accountId])??[];
        unset($connection['account_login_cipher'],$connection['investor_password_cipher']);
        $row['connection']=$connection;
        $row['verifications']=$this->safeFindAll('trading_account_verifications',['account_id'=>$accountId],['order'=>'id ASC']);
        $jobs=$this->safeFindAll('trading_connector_jobs',['account_id'=>$accountId],['order'=>'id DESC','limit'=>10]);
        $row['connector_jobs']=$jobs;
        return $row;
    }

    public function publicAccounts(): array
    {
        $rows=$this->safeFindAll('trading_accounts',['visibility'=>'public'],['order'=>'id DESC']);
        return array_map(fn(array $row): array => $this->decorateAccount($row, false, true), $rows);
    }

    public function publicAccount(int $id): ?array
    {
        $row=$this->safeFindOne('trading_accounts',['id'=>$id,'visibility'=>'public']);
        return $row ? $this->decorateAccount($row, true, true) : null;
    }

    private function decorateAccount(array $row, bool $full=false, bool $public=false): array
    {
        $id=(int)($row['id']??0);
        $permissionRow=$this->safeFindOne('trading_account_permissions',['account_id'=>$id]);
        $permissions=json_decode((string)($permissionRow['permissions_json']??''),true);
        $permissions=is_array($permissions)?$permissions:self::defaultPublicPermissions();
        $analytics=(new TradingAnalyticsService($this->db))->cachedForAccount($id);
        $summary=(array)($analytics['summary']??[]);
        // Backward-compatible aliases for cards created in этапы разработки.
        $summary['drawdown']=$summary['current_drawdown']??0.0;
        $row['stats']=$summary;
        $row['analytics']=$analytics;
        $row['snapshots']=$this->safeFindAll('trading_snapshots',['account_id'=>$id],['order'=>'captured_at ASC, id ASC']);
        $row['deals']=$this->safeFindAll('trading_deals',['account_id'=>$id],['order'=>'closed_at DESC, id DESC','limit'=>$full?500:50]);
        $row['positions']=$this->safeFindAll('trading_positions',['account_id'=>$id,'status'=>'open'],['order'=>'opened_at DESC, id DESC']);
        $row['orders']=$this->safeFindAll('trading_orders',['account_id'=>$id],['order'=>'id DESC']);
        $row['assets']=$this->safeFindAll('trading_asset_allocations',['account_id'=>$id],['order'=>'allocation_percent DESC, id ASC']);
        $row['broker']=$this->safeFindOne('trading_brokers',['id'=>(int)($row['broker_id']??0)])??[];
        $row['broker_server']=$this->safeFindOne('trading_broker_servers',['id'=>(int)($row['broker_server_id']??0)])??[];
        $row['permissions']=$permissions;
        $row['robots']=$this->accountRobots($id, (int)($row['robot_id']??0));
        $row['robot']=$row['robots'][0]??[];
        return $public ? $this->sanitizePublicAccount($row) : $row;
    }

    /** @return array<int,array<string,mixed>> */
    private function accountRobots(int $accountId, int $primaryRobotId): array
    {
        $ids=[];
        if($primaryRobotId>0){$ids[$primaryRobotId]=true;}
        foreach($this->safeFindAll('trading_robot_accounts',['account_id'=>$accountId],['order'=>'id ASC']) as $link){$robotId=(int)($link['robot_id']??0);if($robotId>0){$ids[$robotId]=true;}}
        $robots=[];
        foreach(array_keys($ids) as $robotId){$robot=$this->safeFindOne('trading_robots',['id'=>$robotId]);if($robot){$robots[]=$robot;}}
        return $robots;
    }

    /** @param array<string,mixed> $row @return array<string,mixed> */
    private function sanitizePublicAccount(array $row): array
    {
        $permissions=(array)($row['permissions']??[]);
        $show=static fn(string $key,bool $default=true):bool=>array_key_exists($key,$permissions)?(bool)$permissions[$key]:$default;
        $analytics=(array)($row['analytics']??[]);
        $summary=(array)($analytics['summary']??[]);
        $stats=(array)($row['stats']??[]);

        // Raw snapshots and daily points are never exposed to the public endpoint.
        // Public graphs are built only from the explicitly redacted chart series below.
        $row['snapshots']=[];
        $analytics['daily']=[];

        if(!$show('show_broker',true)){$row['broker']=[];}
        if(!$show('show_server',false)){$row['broker_server']=[];}
        if(!$show('show_open_positions',false)){
            $row['positions']=[];
            $row['orders']=[];
            $row['assets']=[];
            foreach(['exposure','currency_exposure','risk_distribution'] as $key){$analytics[$key]=[];}
            foreach(['exposed_symbols','exposed_currencies','exposure_concentration_score','top_symbol_exposure_percent'] as $key){unset($summary[$key],$stats[$key]);}
        }
        if(!$show('show_deal_history',true)){$row['deals']=[];$analytics['symbols']=[];}
        if(!$show('show_magic_numbers',false)){
            foreach(['positions','orders','deals'] as $key){
                $items=(array)($row[$key]??[]);
                foreach($items as &$item){if(is_array($item)){unset($item['magic_number'],$item['magic']);}}
                unset($item);
                $row[$key]=$items;
            }
        }
        if(!$show('show_lot_sizes',false)){
            foreach(['positions','orders','deals'] as $key){
                $items=(array)($row[$key]??[]);
                foreach($items as &$item){if(is_array($item)&&array_key_exists('volume',$item)){$item['volume']=null;}}
                unset($item);
                $row[$key]=$items;
            }
            foreach(['exposure','symbols','currency_exposure','risk_distribution'] as $key){
                $items=(array)($analytics[$key]??[]);
                foreach($items as &$item){
                    if(!is_array($item)){continue;}
                    foreach(['volume','buy_volume','sell_volume','net_volume','gross_volume','lots','open_volume'] as $field){if(array_key_exists($field,$item)){$item[$field]=null;}}
                }
                unset($item);
                $analytics[$key]=$items;
            }
            unset($summary['total_lots'],$stats['total_lots']);
            $items=(array)($row['assets']??[]);foreach($items as &$item){if(is_array($item)){foreach(['quantity','market_value'] as $field){if(array_key_exists($field,$item)){$item[$field]=null;}}}}unset($item);$row['assets']=$items;
        }
        if(!$show('show_balance',true)){ $items=(array)($row['assets']??[]);foreach($items as &$item){if(is_array($item)&&array_key_exists('market_value',$item)){$item['market_value']=null;}}unset($item);$row['assets']=$items; }
        if(!$show('show_balance',true)){unset($summary['balance'],$stats['balance']);}
        if(!$show('show_equity',true)){unset($summary['equity'],$stats['equity']);}
        if(!$show('show_gain',true)){unset($summary['gain'],$summary['absolute_gain'],$stats['gain'],$stats['absolute_gain']);}
        if(!$show('show_drawdown',true)){
            foreach(['current_drawdown','max_drawdown','max_drawdown_amount','drawdown'] as $key){unset($summary[$key],$stats[$key]);}
        }

        // The public chart contains both balance and equity. If either is hidden,
        // suppress the series rather than leaking one of the protected values.
        if(!$show('show_balance',true)||!$show('show_equity',true)){
            $analytics['chart_series']=[];
        }else{
            $series=(array)($analytics['chart_series']??[]);
            if(!$show('show_drawdown',true)){
                foreach($series as &$point){if(is_array($point)){unset($point['drawdown']);}}
                unset($point);
            }
            $analytics['chart_series']=$series;
        }

        // Keep allocation data aligned with the already-redacted public row.
        // Never expose the raw cached allocation array from analytics.
        $analytics['asset_allocations']=(array)($row['assets']??[]);
        $analytics['summary']=$summary;
        $row['analytics']=$analytics;
        $row['stats']=$stats;
        return $row;
    }

    private function encryptSecret(string $plain, string $context): string
    {
        return (new TradingSecretVault($this->rootDir))->encrypt($plain, $context);
    }

    private function safeFindAll(string $table,array $conditions=[],array $options=[]): array { try{return $this->db->findAll($table,$conditions,$options);}catch(\Throwable $e){return [];} }
    private function safeFindOne(string $table,array $conditions=[]): ?array { try{return $this->db->findOne($table,$conditions);}catch(\Throwable $e){return null;} }
    private function required(mixed $v,string $label): string { $v=trim((string)$v); if($v===''){throw new RuntimeException('Заполните поле: '.$label);} return $v; }
    private function enum(string $v,array $allowed,string $default): string { return in_array($v,$allowed,true)?$v:$default; }
    private function slug(string $v): string { $v=strtolower(trim($v)); $v=preg_replace('/[^a-z0-9_-]+/','-',$v); return trim($v,'-')?:'item-'.date('YmdHis'); }
    private function maskLogin(string $v): string { return strlen($v)<=4?str_repeat('*',strlen($v)):str_repeat('*',max(2,strlen($v)-4)).substr($v,-4); }
}
