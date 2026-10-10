<?php
namespace Enix\Services\Trading;

use Enix\Database\DatabaseInterface;
use RuntimeException;
use Throwable;

/**
 * 2.1.0 operational health layer for the curated MT4/MT5 broker registry.
 *
 * A TCP probe is deliberately weaker than an operator verification: a reachable
 * socket does not prove broker ownership or that a particular account can log in.
 * Probes never mark a server as trusted automatically.
 */
final class TradingBrokerRegistryHealthService
{
    private DatabaseInterface $db;

    public function __construct(DatabaseInterface $db)
    {
        $this->db = $db;
    }

    /** @return array<string,mixed> */
    public function dashboard(): array
    {
        return [
            'broker_health_stats' => [
                'healthy' => $this->safeCount('trading_broker_servers', ['health_status'=>'healthy']),
                'unreachable' => $this->safeCount('trading_broker_servers', ['health_status'=>'unreachable']),
                'blocked' => $this->safeCount('trading_broker_servers', ['health_status'=>'blocked']),
                'unconfigured' => $this->safeCount('trading_broker_servers', ['health_status'=>'unconfigured']),
                'verified' => count(array_filter($this->safeFindAll('trading_broker_servers'), static fn(array $row): bool => !empty($row['verified_at']))),
            ],
            'broker_probe_audit' => $this->safeFindAll('trading_broker_registry_probe_audit', [], ['order'=>'id DESC','limit'=>50]),
        ];
    }

    /** Probe a bounded set of due active MT4/MT5 server rows. */
    public function probeDueServers(int $limit = 20, int $timeoutSeconds = 2, bool $force = false): array
    {
        $limit = min(100, max(1, $limit));
        $out = ['checked'=>0,'healthy'=>0,'unreachable'=>0,'blocked'=>0,'unconfigured'=>0];
        foreach ($this->safeFindAll('trading_broker_servers', ['status'=>'active'], ['order'=>'id ASC']) as $row) {
            if ($out['checked'] >= $limit) { break; }
            if (!in_array(strtolower((string)($row['platform'] ?? '')), ['mt4','mt5'], true)) { continue; }
            $next = strtotime((string)($row['health_next_probe_at'] ?? '')) ?: 0;
            if (!$force && $next > time()) { continue; }
            $result = $this->probeServer((int)($row['id'] ?? 0), $timeoutSeconds);
            $status = (string)($result['health_status'] ?? 'unreachable');
            $out['checked']++;
            if (array_key_exists($status, $out)) { $out[$status]++; }
        }
        return $out;
    }

    /** @return array<string,mixed> */
    public function probeServer(int $serverId, int $timeoutSeconds = 2): array
    {
        if ($serverId <= 0) { throw new RuntimeException('Торговый сервер не найден.'); }
        $row = $this->safeFindOne('trading_broker_servers', ['id'=>$serverId]);
        if (!$row) { throw new RuntimeException('Торговый сервер не найден.'); }
        $timeoutSeconds = min(10, max(1, $timeoutSeconds));
        [$host,$port] = $this->endpoint($row);
        $started = microtime(true);
        $status = 'unconfigured'; $error = ''; $checkedIp = '';
        if ($host === '' || $port <= 0) {
            $error = 'Для health-check укажите публичный host и port торгового сервера.';
        } else {
            try {
                $checkedIp = $this->resolvePublicIp($host);
                $errno = 0; $errstr = '';
                $socket = @fsockopen($checkedIp, $port, $errno, $errstr, $timeoutSeconds);
                if (is_resource($socket)) {
                    fclose($socket);
                    $status = 'healthy';
                } else {
                    $status = 'unreachable';
                    $error = trim(($errstr !== '' ? $errstr : 'TCP connection failed') . ($errno ? ' (#'.$errno.')' : ''));
                }
            } catch (RuntimeException $e) {
                $status = 'blocked';
                $error = $e->getMessage();
            }
        }
        $latency = max(0, (int)round((microtime(true) - $started) * 1000));
        $now = date('Y-m-d H:i:s');
        $successes = (int)($row['health_success_count'] ?? 0) + ($status === 'healthy' ? 1 : 0);
        $failures = (int)($row['health_failure_count'] ?? 0) + ($status === 'healthy' ? 0 : 1);
        $minutes = $status === 'healthy' ? 60 : ($status === 'unconfigured' ? 360 : 15);
        $data = [
            'health_status'=>$status,
            'last_probe_at'=>$now,
            'health_checked_ip'=>substr($checkedIp, 0, 64),
            'health_latency_ms'=>$latency,
            'health_error'=>substr($error, 0, 1000),
            'health_success_count'=>$successes,
            'health_failure_count'=>$failures,
            'health_next_probe_at'=>date('Y-m-d H:i:s', time()+$minutes*60),
            'updated_at'=>$now,
        ];
        $this->db->update('trading_broker_servers', $data, ['id'=>$serverId]);
        $this->audit($serverId, $host, $port, $status, $latency, $error, $checkedIp);
        return array_merge(['server_id'=>$serverId,'host'=>$host,'port'=>$port], $data);
    }

    public function verifyServer(int $serverId, bool $verified, string $operator, string $note = ''): void
    {
        $operator = $this->required($operator, 'Оператор');
        $server = $this->safeFindOne('trading_broker_servers', ['id'=>$serverId]);
        if (!$server) { throw new RuntimeException('Торговый сервер не найден.'); }
        $this->db->update('trading_broker_servers', [
            'verified_at'=>$verified ? date('Y-m-d H:i:s') : null,
            'verified_by'=>substr($operator, 0, 191),
            'verification_note'=>substr(trim($note), 0, 1000),
            'updated_at'=>date('Y-m-d H:i:s'),
        ], ['id'=>$serverId]);
    }

    public function verifyBroker(int $brokerId, bool $verified): void
    {
        if (!$this->safeFindOne('trading_brokers', ['id'=>$brokerId])) { throw new RuntimeException('Брокер не найден.'); }
        $this->db->update('trading_brokers', ['verified_at'=>$verified ? date('Y-m-d H:i:s') : null,'updated_at'=>date('Y-m-d H:i:s')], ['id'=>$brokerId]);
    }

    /** @return array{0:string,1:int} */
    private function endpoint(array $row): array
    {
        $host = trim((string)($row['host'] ?? ''));
        $port = max(0, min(65535, (int)($row['port'] ?? 0)));
        if ($host !== '') { return [$host,$port]; }
        $hint = trim((string)($row['endpoint_hint'] ?? ''));
        if ($hint === '') { return ['',0]; }
        if (str_contains($hint, '://')) {
            $parts = parse_url($hint);
            if (is_array($parts)) { return [trim((string)($parts['host'] ?? '')), max(0, min(65535, (int)($parts['port'] ?? 0)))]; }
        }
        if (preg_match('/^([A-Za-z0-9.-]+):(\d{1,5})$/', $hint, $m)) { return [$m[1], max(0, min(65535, (int)$m[2]))]; }
        return [$hint,$port];
    }

    private function resolvePublicIp(string $host): string
    {
        $host = trim($host);
        if ($host === '' || strlen($host) > 253 || !preg_match('/^[A-Za-z0-9.-]+$/', $host)) {
            throw new RuntimeException('Health-check заблокирован: некорректный host.');
        }
        $ips = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : (gethostbynamel($host) ?: []);
        if (!$ips) { throw new RuntimeException('Health-check заблокирован: DNS не вернул IPv4-адрес.'); }
        foreach ($ips as $ip) {
            if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) { return $ip; }
        }
        throw new RuntimeException('Health-check заблокирован: разрешены только публичные адреса брокерских серверов.');
    }

    private function audit(int $serverId, string $host, int $port, string $status, int $latency, string $error, string $ip): void
    {
        try {
            $this->db->insert('trading_broker_registry_probe_audit', [
                'broker_server_id'=>$serverId,'host'=>substr($host,0,255),'port'=>$port,
                'resolved_ip'=>substr($ip,0,64),'health_status'=>$status,'latency_ms'=>$latency,
                'error_message'=>substr($error,0,1000),'created_at'=>date('Y-m-d H:i:s'),
            ]);
        } catch (Throwable $e) { /* migration 039 may not be applied yet */ }
    }

    private function required(mixed $value, string $label): string { $value=trim((string)$value); if($value===''){throw new RuntimeException('Заполните поле: '.$label);} return $value; }
    private function safeFindAll(string $table,array $conditions=[],array $options=[]):array{try{return $this->db->findAll($table,$conditions,$options);}catch(Throwable $e){return [];}}
    private function safeFindOne(string $table,array $conditions=[]):?array{try{return $this->db->findOne($table,$conditions);}catch(Throwable $e){return null;}}
    private function safeCount(string $table,array $conditions=[]):int{try{return $this->db->count($table,$conditions);}catch(Throwable $e){return 0;}}
}
