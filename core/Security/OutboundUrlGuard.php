<?php

declare(strict_types=1);

namespace Enix\Security;

use RuntimeException;

/**
 * Single SSRF gate for every server-side HTTP fetch of a user/admin supplied URL.
 *
 *  - only http/https, no credentials in the URL, only ports 80/443/8080/8443 by default;
 *  - every A/AAAA record of the host must be public (private, loopback, link-local, reserved
 *    and cloud-metadata ranges are rejected, IPv4-mapped IPv6 included);
 *  - redirects are followed manually and every hop is validated again;
 *  - the connection is pinned to the validated IP (CURLOPT_RESOLVE) so DNS rebinding between
 *    the check and the request is impossible;
 *  - response size is capped while streaming.
 */
final class OutboundUrlGuard
{
    private const ALLOWED_PORTS = [80, 443, 8080, 8443];

    /**
     * @return array{url:string,host:string,port:int,ips:list<string>}
     */
    public static function validate(string $url, bool $allowPrivate = false): array
    {
        $url = trim($url);
        $parts = parse_url($url);
        if ($parts === false || !isset($parts['scheme'], $parts['host'])) {
            throw new RuntimeException('Некорректный URL.');
        }
        $scheme = strtolower((string)$parts['scheme']);
        if (!in_array($scheme, ['http', 'https'], true)) {
            throw new RuntimeException('Разрешены только http/https URL.');
        }
        if (isset($parts['user']) || isset($parts['pass'])) {
            throw new RuntimeException('URL с учётными данными запрещён.');
        }
        $host = strtolower(trim((string)$parts['host'], '[]'));
        if ($host === '' || preg_match('/[\x00-\x20\x7f]/', $host)) {
            throw new RuntimeException('Некорректный хост URL.');
        }
        $port = (int)($parts['port'] ?? ($scheme === 'https' ? 443 : 80));
        if (!$allowPrivate && !in_array($port, self::ALLOWED_PORTS, true)) {
            throw new RuntimeException('Порт URL не разрешён.');
        }

        $ips = self::resolve($host);
        if ($ips === []) {
            throw new RuntimeException('Не удалось разрешить хост: ' . $host);
        }
        if (!$allowPrivate) {
            foreach ($ips as $ip) {
                if (!self::isPublicIp($ip)) {
                    throw new RuntimeException('Адрес источника запрещён (private/reserved): ' . $host);
                }
            }
            if ($host === 'localhost' || str_ends_with($host, '.localhost') || str_ends_with($host, '.internal') || str_ends_with($host, '.local')) {
                throw new RuntimeException('Локальные хосты запрещены.');
            }
        }

        return ['url' => $url, 'host' => $host, 'port' => $port, 'ips' => $ips];
    }

    public static function isPublicIp(string $ip): bool
    {
        if (filter_var($ip, FILTER_VALIDATE_IP) === false) {
            return false;
        }
        if (str_contains($ip, ':')) {
            $packed = @inet_pton($ip);
            if ($packed !== false && strlen($packed) === 16) {
                // IPv4-mapped (::ffff:a.b.c.d) and IPv4-compatible forms: judge the embedded IPv4.
                if (substr($packed, 0, 12) === "\0\0\0\0\0\0\0\0\0\0\xff\xff") {
                    return self::isPublicIp((string)inet_ntop(substr($packed, 12)));
                }
                // NAT64 64:ff9b::/96 embeds IPv4 as well.
                if (substr($packed, 0, 12) === "\x00\x64\xff\x9b\0\0\0\0\0\0\0\0") {
                    return self::isPublicIp((string)inet_ntop(substr($packed, 12)));
                }
                $first = ord($packed[0]);
                if (($first & 0xfe) === 0xfc || ($first === 0xfe && (ord($packed[1]) & 0xc0) === 0x80) || $first === 0xff) {
                    return false; // ULA fc00::/7, link-local fe80::/10, multicast
                }
            }
        } else {
            $long = ip2long($ip);
            if ($long === false) {
                return false;
            }
            foreach (['100.64.0.0/10', '192.0.0.0/24', '198.18.0.0/15', '169.254.0.0/16'] as $cidr) {
                [$net, $bits] = explode('/', $cidr);
                $mask = -1 << (32 - (int)$bits);
                if ((($long & $mask) === (ip2long($net) & $mask))) {
                    return false;
                }
            }
        }

        return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false;
    }

    /**
     * @return list<string>
     */
    private static function resolve(string $host): array
    {
        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return [$host];
        }
        $ips = [];
        $records = @dns_get_record($host, DNS_A | DNS_AAAA);
        if (is_array($records)) {
            foreach ($records as $r) {
                if (!empty($r['ip'])) {
                    $ips[] = (string)$r['ip'];
                } elseif (!empty($r['ipv6'])) {
                    $ips[] = (string)$r['ipv6'];
                }
            }
        }
        if ($ips === []) {
            $v4 = @gethostbynamel($host);
            if (is_array($v4)) {
                $ips = $v4;
            }
        }

        return array_values(array_unique($ips));
    }

    /**
     * Safe GET with manual redirect handling, IP pinning and a streaming size cap.
     *
     * @param list<string> $headers
     * @return array{status:int,body:string,final_url:string,error:string}
     */
    public static function fetch(
        string $url,
        array $headers = [],
        int $timeout = 12,
        int $maxBytes = 2097152,
        int $maxRedirects = 4,
        bool $allowPrivate = false,
        string $method = 'GET',
        ?string $body = null
    ): array {
        if (!function_exists('curl_init')) {
            throw new RuntimeException('Для безопасных исходящих запросов требуется расширение cURL.');
        }
        $method = strtoupper($method);
        $current = $url;
        for ($hop = 0; $hop <= $maxRedirects; $hop++) {
            $info = self::validate($current, $allowPrivate);
            $ch = curl_init($info['url']);
            if ($ch === false) {
                throw new RuntimeException('Не удалось инициализировать cURL.');
            }
            $buffer = '';
            $tooLarge = false;
            $location = '';
            $opts = [
                CURLOPT_RETURNTRANSFER => false,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_TIMEOUT => $timeout,
                CURLOPT_CONNECTTIMEOUT => min(8, $timeout),
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_CUSTOMREQUEST => $method,
                CURLOPT_HTTPHEADER => $headers,
                CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
                CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
                CURLOPT_ENCODING => '',
                CURLOPT_HEADERFUNCTION => static function ($c, string $line) use (&$location): int {
                    if (stripos($line, 'location:') === 0) {
                        $location = trim(substr($line, 9));
                    }
                    return strlen($line);
                },
                CURLOPT_WRITEFUNCTION => static function ($c, string $chunk) use (&$buffer, &$tooLarge, $maxBytes): int {
                    $buffer .= $chunk;
                    if (strlen($buffer) > $maxBytes) {
                        $tooLarge = true;
                        return 0;
                    }
                    return strlen($chunk);
                },
            ];
            if (!$allowPrivate && filter_var($info['host'], FILTER_VALIDATE_IP) === false) {
                // Pin the connection to the address that was just validated (anti DNS rebinding).
                $opts[CURLOPT_RESOLVE] = [$info['host'] . ':' . $info['port'] . ':' . $info['ips'][0]];
            }
            if ($body !== null && $body !== '' && $hop === 0) {
                $opts[CURLOPT_POSTFIELDS] = $body;
            }
            curl_setopt_array($ch, $opts);
            $ok = curl_exec($ch);
            $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            $err = curl_error($ch);
            curl_close($ch);

            if ($tooLarge) {
                throw new RuntimeException('Ответ источника превышает лимит размера.');
            }
            if ($status >= 300 && $status < 400 && $location !== '') {
                $current = self::absolutize($current, $location);
                if ($status === 303 || (($status === 301 || $status === 302) && $method === 'POST')) {
                    $method = 'GET';
                    $body = null;
                }
                continue;
            }
            if ($ok === false) {
                return ['status' => $status, 'body' => '', 'final_url' => $current, 'error' => $err !== '' ? $err : 'Ошибка запроса'];
            }

            return ['status' => $status, 'body' => $buffer, 'final_url' => $current, 'error' => ''];
        }

        throw new RuntimeException('Слишком много перенаправлений.');
    }

    private static function absolutize(string $base, string $location): string
    {
        if (preg_match('#^https?://#i', $location)) {
            return $location;
        }
        $b = parse_url($base);
        $origin = ($b['scheme'] ?? 'https') . '://' . ($b['host'] ?? '') . (isset($b['port']) ? ':' . $b['port'] : '');
        if (str_starts_with($location, '//')) {
            return ($b['scheme'] ?? 'https') . ':' . $location;
        }
        if (str_starts_with($location, '/')) {
            return $origin . $location;
        }
        $dir = preg_replace('#/[^/]*$#', '/', (string)($b['path'] ?? '/'));

        return $origin . $dir . $location;
    }
}
