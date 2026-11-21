<?php
namespace Enix\Security;

/**
 * Resolves the canonical client IP without trusting spoofable forwarding
 * headers from arbitrary clients. Forwarded headers are considered only when
 * REMOTE_ADDR belongs to a configured trusted proxy CIDR.
 */
final class ClientIpResolver
{
    /** @var list<string> */
    private array $trustedProxies;
    private string $headerMode;

    public function __construct(array $config = [])
    {
        $raw = $config['trusted_proxies'] ?? $config['security_trusted_proxies'] ?? [];
        if (is_string($raw)) {
            $raw = preg_split('/[\r\n,;\s]+/', $raw) ?: [];
        }
        $this->trustedProxies = array_values(array_filter(array_map('trim', (array)$raw), static fn(string $v): bool => $v !== ''));
        $this->headerMode = strtolower(trim((string)($config['security_ip_header'] ?? 'auto')));
    }

    public function resolve(array $server): string
    {
        $remote = $this->validIp((string)($server['REMOTE_ADDR'] ?? '')) ?: '0.0.0.0';
        if (!$this->isTrustedProxy($remote)) {
            return $remote;
        }

        $candidates = [];
        if ($this->headerMode === 'auto' || $this->headerMode === 'cf-connecting-ip') {
            $candidates[] = (string)($server['HTTP_CF_CONNECTING_IP'] ?? '');
        }
        if ($this->headerMode === 'auto' || $this->headerMode === 'x-real-ip') {
            $candidates[] = (string)($server['HTTP_X_REAL_IP'] ?? '');
        }
        if ($this->headerMode === 'auto' || $this->headerMode === 'x-forwarded-for') {
            $chain = array_map('trim', explode(',', (string)($server['HTTP_X_FORWARDED_FOR'] ?? '')));
            // Walk from client side to proxy side and accept the first valid,
            // non-proxy hop. If every hop is trusted, retain the first valid.
            $firstValid = null;
            foreach ($chain as $hop) {
                $ip = $this->validIp($hop);
                if ($ip === null) {
                    continue;
                }
                $firstValid ??= $ip;
                if (!$this->isTrustedProxy($ip)) {
                    $candidates[] = $ip;
                    break;
                }
            }
            if ($firstValid !== null) {
                $candidates[] = $firstValid;
            }
        }

        foreach ($candidates as $candidate) {
            $ip = $this->validIp(trim($candidate));
            if ($ip !== null) {
                return $ip;
            }
        }
        return $remote;
    }

    /**
     * HTTPS detection that honours forwarded-proto headers only when the
     * immediate peer is a configured trusted proxy.
     */
    public function isHttps(array $server): bool
    {
        $https = strtolower((string)($server['HTTPS'] ?? ''));
        if ($https !== '' && $https !== 'off' && $https !== '0') {
            return true;
        }
        if ((int)($server['SERVER_PORT'] ?? 0) === 443) {
            return true;
        }
        $remote = $this->validIp((string)($server['REMOTE_ADDR'] ?? '')) ?: '';
        if ($remote === '' || !$this->isTrustedProxy($remote)) {
            return false;
        }
        if (strtolower(trim(explode(',', (string)($server['HTTP_X_FORWARDED_PROTO'] ?? ''))[0])) === 'https') {
            return true;
        }
        $cf = (string)($server['HTTP_CF_VISITOR'] ?? '');
        return $cf !== '' && stripos($cf, '"scheme":"https"') !== false;
    }

    private function validIp(string $value): ?string
    {
        return filter_var($value, FILTER_VALIDATE_IP) ? $value : null;
    }

    private function isTrustedProxy(string $ip): bool
    {
        foreach ($this->trustedProxies as $network) {
            if ($this->ipInCidr($ip, $network)) {
                return true;
            }
        }
        return false;
    }

    private function ipInCidr(string $ip, string $cidr): bool
    {
        if (!str_contains($cidr, '/')) {
            return hash_equals($cidr, $ip);
        }
        [$network, $prefix] = array_pad(explode('/', $cidr, 2), 2, '');
        $ipBin = @inet_pton($ip);
        $netBin = @inet_pton($network);
        if ($ipBin === false || $netBin === false || strlen($ipBin) !== strlen($netBin)) {
            return false;
        }
        $bits = strlen($ipBin) * 8;
        $prefixInt = filter_var($prefix, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => $bits]]);
        if ($prefixInt === false) {
            return false;
        }
        $bytes = intdiv((int)$prefixInt, 8);
        $remainder = (int)$prefixInt % 8;
        if ($bytes > 0 && substr($ipBin, 0, $bytes) !== substr($netBin, 0, $bytes)) {
            return false;
        }
        if ($remainder === 0) {
            return true;
        }
        $mask = (0xFF << (8 - $remainder)) & 0xFF;
        return (ord($ipBin[$bytes]) & $mask) === (ord($netBin[$bytes]) & $mask);
    }
}
