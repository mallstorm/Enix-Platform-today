<?php
/** ENIX PLATFORM 2.3.46n16 — Cinema source link checker with typed source validation. */

use Enix\Core\ConfigVault;
use Enix\Database\DatabaseFactory;
use Enix\Database\DatabaseInterface;

final class CinemaCatalogSourceCheckService
{
    private DatabaseInterface $db;
    private string $rootDir;

    /** @param DatabaseInterface|string|null $dbOrRoot */
    public function __construct($dbOrRoot = null, array $config = [])
    {
        $this->rootDir = defined('ROOT_DIR') ? (string)ROOT_DIR : dirname(__DIR__, 2);
        if ($dbOrRoot instanceof DatabaseInterface) {
            $this->db = $dbOrRoot;
            return;
        }
        if (is_string($dbOrRoot) && $dbOrRoot !== '') {
            $this->rootDir = rtrim($dbOrRoot, '/\\');
        }
        if (!$config) { $config = is_array($GLOBALS['config'] ?? null) ? (array)$GLOBALS['config'] : []; }
        if (!$config && defined('DATA_DIR') && is_file(DATA_DIR . '/config.php')) {
            $configVault = $this->rootDir . '/core/Core/ConfigVault.php';
            if (is_file($configVault)) { require_once $configVault; $config = ConfigVault::load(DATA_DIR); }
        }
        $this->db = \Enix\Database\ActiveDatabaseRegistry::has()
            ? \Enix\Database\ActiveDatabaseRegistry::get()
            : DatabaseFactory::create((array)($config['database'] ?? []));
    }

    /** @return array<string,mixed> */
    public function checkById(int $sourceId): array
    {
        $source = $this->safeFindOne('cinema_sources', ['id' => $sourceId]);
        if (!$source) { throw new RuntimeException('Источник не найден.'); }
        $result = $this->checkSource($source);
        $this->storeCheck($sourceId, $result);
        $this->updateSourceLastCheck($sourceId, $result);
        return $result + ['source_id' => $sourceId];
    }

    /** @param array<string,mixed> $source @return array<string,mixed> */
    public function checkSource(array $source): array
    {
        $url = trim((string)($source['src'] ?? $source['embed_url'] ?? ''));
        $type = $this->normalizeType((string)($source['source_type'] ?? $source['type'] ?? ''), $url);
        if ($type === 'embed') { $url = $this->extractIframeSrc($url); }
        if ($url === '') { return ['ok' => false, 'status_code' => 0, 'message' => 'Пустая ссылка источника.', 'response_time_ms' => 0, 'source_type' => $type]; }
        if ($type === 'local_file' && !preg_match('~^https?://~i', $url)) {
            $path = $this->rootDir . '/' . ltrim($url, '/');
            return ['ok' => is_file($path), 'status_code' => 0, 'message' => is_file($path) ? 'Локальный файл найден.' : 'Локальный файл не найден.', 'response_time_ms' => 0, 'source_type' => $type];
        }
        if (!preg_match('~^https?://~i', $url)) {
            return ['ok' => true, 'status_code' => 0, 'message' => 'Нестандартный источник сохранён. HTTP-проверка не требуется.', 'response_time_ms' => 0, 'source_type' => $type];
        }
        try {
            $url = $this->assertPublicHttpUrl($url);
        } catch (Throwable $e) {
            return [
                'ok' => false,
                'status_code' => 0,
                'message' => $e->getMessage(),
                'response_time_ms' => 0,
                'source_type' => $type,
            ];
        }

        return match ($type) {
            'hls', 'm3u8' => $this->checkHls($url),
            'dash' => $this->checkDash($url),
            'mp4', 'webm', 'trailer' => $this->checkVideoFile($url),
            'iframe', 'embed', 'provider', 'cdn', 'external' => $this->checkEmbed($url, $type),
            default => $this->checkHttp($url, 'GET'),
        } + ['source_type' => $type];
    }

    /** @return array<string,mixed> */
    public function checkUrl(string $url): array
    {
        return $this->checkSource(['src' => $url, 'source_type' => $this->normalizeType('', $url)]);
    }

    /** @return array<string,mixed> */
    public function checkBatch(int $limit = 30): array
    {
        $limit = max(1, min(100, $limit));
        $sources = $this->safeFindAll('cinema_sources', ['status' => 'active'], ['order' => 'updated_at DESC, id DESC', 'limit' => $limit]);
        $ok = 0; $bad = 0; $rows = [];
        foreach ($sources as $source) {
            try {
                $result = $this->checkById((int)($source['id'] ?? 0));
                if (!empty($result['ok'])) { $ok++; } else { $bad++; }
                $rows[] = $result + ['title' => (string)($source['title'] ?? $source['src'] ?? '')];
            } catch (Throwable $e) {
                $bad++;
                $rows[] = ['ok' => false, 'message' => $e->getMessage(), 'source_id' => (int)($source['id'] ?? 0)];
            }
        }
        return ['checked' => count($rows), 'ok' => $ok, 'bad' => $bad, 'rows' => $rows];
    }

    /** @return array<string,mixed> */
    private function checkHls(string $url): array
    {
        $response = $this->httpRequest($url, 'GET', 500000);
        $body = (string)($response['body'] ?? '');
        $ok = !empty($response['ok']) && str_contains($body, '#EXTM3U');
        return ['ok' => $ok, 'status_code' => (int)$response['status_code'], 'message' => $ok ? 'HLS playlist доступен и содержит #EXTM3U.' : 'HLS playlist не найден или недоступен.', 'response_time_ms' => (int)$response['response_time_ms']];
    }

    /** @return array<string,mixed> */
    private function checkDash(string $url): array
    {
        $response = $this->httpRequest($url, 'GET', 500000);
        $body = (string)($response['body'] ?? '');
        $ok = !empty($response['ok']) && (str_contains($body, '<MPD') || str_contains($body, 'urn:mpeg:dash'));
        return ['ok' => $ok, 'status_code' => (int)$response['status_code'], 'message' => $ok ? 'DASH manifest доступен.' : 'DASH manifest не найден или недоступен.', 'response_time_ms' => (int)$response['response_time_ms']];
    }

    /** @return array<string,mixed> */
    private function checkVideoFile(string $url): array
    {
        $response = $this->httpRequest($url, 'HEAD', 0, true);
        if ((int)$response['status_code'] === 405 || (int)$response['status_code'] === 403 || (int)$response['status_code'] === 0) {
            $response = $this->httpRequest($url, 'GET', 256, true);
        }
        $ok = (int)$response['status_code'] >= 200 && (int)$response['status_code'] < 400;
        return ['ok' => $ok, 'status_code' => (int)$response['status_code'], 'message' => $ok ? 'Видео URL отвечает. Для MP4/WebM желательно HTTP 200/206 и Accept-Ranges.' : 'Видео URL недоступен.', 'response_time_ms' => (int)$response['response_time_ms']];
    }

    /** @return array<string,mixed> */
    private function checkEmbed(string $url, string $type): array
    {
        $response = $this->httpRequest($url, 'GET', 1024, false);
        $ok = (int)$response['status_code'] >= 200 && (int)$response['status_code'] < 400;
        $headers = implode("\n", (array)($response['headers'] ?? []));
        $frameWarning = '';
        if (preg_match('~x-frame-options:\s*(deny|sameorigin)~i', $headers, $m)) {
            $frameWarning = ' Возможна блокировка iframe: X-Frame-Options=' . strtoupper((string)$m[1]) . '.';
        }
        return ['ok' => $ok, 'status_code' => (int)$response['status_code'], 'message' => ($ok ? ucfirst($type) . ' URL отвечает.' : ucfirst($type) . ' URL недоступен.') . $frameWarning, 'response_time_ms' => (int)$response['response_time_ms']];
    }

    /** @return array<string,mixed> */
    private function checkHttp(string $url, string $method = 'HEAD'): array
    {
        $response = $this->httpRequest($url, $method, 0, true);
        $ok = (int)$response['status_code'] >= 200 && (int)$response['status_code'] < 400;
        return ['ok' => $ok, 'status_code' => (int)$response['status_code'], 'message' => $ok ? 'Источник отвечает: HTTP ' . (int)$response['status_code'] : 'Источник вернул HTTP ' . (int)$response['status_code'], 'response_time_ms' => (int)$response['response_time_ms']];
    }

    /** @return array<string,mixed> */
    private function httpRequest(string $url, string $method, int $maxBytes = 0, bool $range = false): array
    {
        $started = microtime(true);
        $headers = $range ? "Range: bytes=0-0\r\n" : '';
        $ctx = stream_context_create(['http' => [
            'method' => $method,
            'timeout' => 7,
            'ignore_errors' => true,
            'follow_location' => 0,
            'max_redirects' => 0,
            'header' => $headers,
            'user_agent' => 'Enix Platform CinemaSourceCheck/2.3.46n16',
        ]]);
        $body = '';
        if ($method === 'GET') {
            $body = (string)@file_get_contents($url, false, $ctx, 0, $maxBytes > 0 ? $maxBytes : 1024);
        } else {
            $handle = @fopen($url, 'rb', false, $ctx);
            if ($handle) { @fclose($handle); }
        }
        $responseHeaders = is_array($http_response_header ?? null) ? $http_response_header : [];
        $status = 0;
        if ($responseHeaders && preg_match('~\s(\d{3})\s~', (string)$responseHeaders[0], $m)) { $status = (int)$m[1]; }
        return ['ok' => $status >= 200 && $status < 400, 'status_code' => $status, 'headers' => $responseHeaders, 'body' => $body, 'response_time_ms' => (int)round((microtime(true) - $started) * 1000)];
    }

    private function assertPublicHttpUrl(string $url): string
    {
        $url = trim($url);
        if ($url === '' || strlen($url) > 2000 || filter_var($url, FILTER_VALIDATE_URL) === false) {
            throw new RuntimeException('Источник содержит некорректный URL.');
        }
        $parts = parse_url($url);
        $scheme = strtolower((string)($parts['scheme'] ?? ''));
        if (!is_array($parts) || !in_array($scheme, ['http', 'https'], true)) {
            throw new RuntimeException('Для проверки источника разрешены только HTTP и HTTPS.');
        }
        if (!empty($parts['user']) || !empty($parts['pass'])) {
            throw new RuntimeException('URL источника с логином или паролем запрещён.');
        }
        $host = trim((string)($parts['host'] ?? ''), '[]');
        $lower = strtolower($host);
        if ($host === '' || $lower === 'localhost' || str_ends_with($lower, '.localhost') || str_ends_with($lower, '.local')) {
            throw new RuntimeException('Локальные адреса источников запрещены.');
        }
        $ips = [];
        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            $ips[] = $host;
        } else {
            foreach ((array)@gethostbynamel($host) as $ip) {
                if (is_string($ip) && $ip !== '') { $ips[] = $ip; }
            }
            if (function_exists('dns_get_record') && defined('DNS_AAAA')) {
                foreach ((array)@dns_get_record($host, DNS_AAAA) as $record) {
                    if (!empty($record['ipv6'])) { $ips[] = (string)$record['ipv6']; }
                }
            }
        }
        if ($ips === []) {
            throw new RuntimeException('Домен источника не разрешается в IP-адрес.');
        }
        foreach (array_unique($ips) as $ip) {
            if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
                throw new RuntimeException('Локальные, служебные и зарезервированные IP-адреса запрещены.');
            }
        }
        return $url;
    }

    /** @param array<string,mixed> $result */
    private function storeCheck(int $sourceId, array $result): void
    {
        try {
            $this->db->insert('cinema_source_checks', [
                'source_id' => $sourceId,
                'status_code' => (int)($result['status_code'] ?? 0),
                'ok' => !empty($result['ok']) ? 1 : 0,
                'message' => (string)($result['message'] ?? ''),
                'response_time_ms' => (int)($result['response_time_ms'] ?? 0),
                'checked_at' => date('Y-m-d H:i:s'),
            ]);
        } catch (Throwable $e) {}
    }

    /** @param array<string,mixed> $result */
    private function updateSourceLastCheck(int $sourceId, array $result): void
    {
        try {
            $this->db->update('cinema_sources', [
                'last_check_status' => !empty($result['ok']) ? 'ok' : 'failed',
                'last_check_code' => (int)($result['status_code'] ?? 0),
                'last_check_message' => (string)($result['message'] ?? ''),
                'last_check_at' => date('Y-m-d H:i:s'),
            ], ['id' => $sourceId]);
        } catch (Throwable $e) {}
    }

    private function normalizeType(string $type, string $url): string
    {
        $type = strtolower(trim($type));
        $urlLower = strtolower($url);
        if ($type === 'm3u8') { return 'hls'; }
        if ($type !== '') { return $type; }
        if (str_contains($urlLower, '.m3u8')) { return 'hls'; }
        if (str_contains($urlLower, '.mpd')) { return 'dash'; }
        if (str_contains($urlLower, '.webm')) { return 'webm'; }
        if (str_contains($urlLower, '.mp4')) { return 'mp4'; }
        if (str_contains($urlLower, '<iframe')) { return 'embed'; }
        return 'iframe';
    }

    private function extractIframeSrc(string $value): string
    {
        if (preg_match("~<iframe[^>]+src=[\"']([^\"']+)[\"']~i", $value, $m)) {
            return html_entity_decode((string)$m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }
        return trim($value);
    }

    /** @return array<string,mixed>|null */
    private function safeFindOne(string $table, array $where = []): ?array
    {
        try { return $this->db->findOne($table, $where); } catch (Throwable $e) { return null; }
    }

    /** @return array<int,array<string,mixed>> */
    private function safeFindAll(string $table, array $where = [], array $options = []): array
    {
        try { return $this->db->findAll($table, $where, $options); } catch (Throwable $e) { return []; }
    }
}
