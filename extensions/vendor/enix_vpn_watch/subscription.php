<?php
/**
 * ENIX VPN Watch public subscription endpoint.
 * Returns checked profiles filtered by latency/limit/token for clients such as v2rayNG.
 */
declare(strict_types=1);

$root = dirname(__DIR__, 3);
$dataDir = $root . '/data/extensions/enix_vpn_watch';
$settingsFile = $dataDir . '/settings.json';
$profilesFile = $dataDir . '/profiles.json';

function vpnw_json_file(string $file, array $fallback = []): array
{
    if (!is_file($file)) { return $fallback; }
    $data = json_decode((string)@file_get_contents($file), true);
    return is_array($data) ? $data : $fallback;
}

function vpnw_fail(int $code, string $message): void
{
    http_response_code($code);
    header('Content-Type: text/plain; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    echo $message;
    exit;
}

function vpnw_extension_enabled(string $root): bool
{
    $stateFile = rtrim($root, '/\\') . '/data/extensions/extensions.php';
    try { $state = is_file($stateFile) ? require $stateFile : []; }
    catch (Throwable $e) { return false; }
    return is_array($state) && !empty($state['installed']['enix_vpn_watch']['enabled']);
}

if (!vpnw_extension_enabled($root)) { vpnw_fail(404, 'extension disabled'); }

$defaults = [
    'subscription_enabled' => true,
    'subscription_token' => '',
    'subscription_max_latency' => 90,
    'subscription_limit' => 10,
    'subscription_fallback_best' => true,
    'subscription_types' => ['vless'],
    'subscription_format' => 'base64',
    'subscription_label_enabled' => true,
    'subscription_vpn_label' => 'EnixVPN',
    'subscription_proxy_label' => 'Enix Proxy',
    'excluded_countries' => '',
];
$settings = array_merge($defaults, vpnw_json_file($settingsFile, []));
$token = (string)($_GET['token'] ?? '');
$expected = (string)($settings['subscription_token'] ?? '');

if (empty($settings['subscription_enabled'])) { vpnw_fail(404, 'subscription disabled'); }
if ($expected === '' || $token === '' || !hash_equals($expected, $token)) { vpnw_fail(403, 'forbidden'); }

function vpnw_utf8_chr(int $code): string
{
    if ($code <= 0x7F) { return chr($code); }
    if ($code <= 0x7FF) { return chr(0xC0 | ($code >> 6)) . chr(0x80 | ($code & 0x3F)); }
    if ($code <= 0xFFFF) { return chr(0xE0 | ($code >> 12)) . chr(0x80 | (($code >> 6) & 0x3F)) . chr(0x80 | ($code & 0x3F)); }
    return chr(0xF0 | ($code >> 18)) . chr(0x80 | (($code >> 12) & 0x3F)) . chr(0x80 | (($code >> 6) & 0x3F)) . chr(0x80 | ($code & 0x3F));
}

function vpnw_country_flag(string $code): string
{
    $code = strtoupper(preg_replace('/[^A-Z]/', '', $code) ?: '');
    if (strlen($code) !== 2) { return ''; }
    return vpnw_utf8_chr(0x1F1E6 + (ord($code[0]) - 65)) . vpnw_utf8_chr(0x1F1E6 + (ord($code[1]) - 65));
}

function vpnw_label_for_type(string $type, array $settings): string
{
    $type = strtolower($type);
    $proxyTypes = ['socks','socks4','socks4a','socks5','socks5h','http','https'];
    if (in_array($type, $proxyTypes, true)) {
        $label = trim((string)($settings['subscription_proxy_label'] ?? 'Enix Proxy'));
        return $label !== '' ? $label : 'Enix Proxy';
    }
    $label = trim((string)($settings['subscription_vpn_label'] ?? 'EnixVPN'));
    return $label !== '' ? $label : 'EnixVPN';
}

function vpnw_profile_name(array $p, array $settings): string
{
    if (empty($settings['subscription_label_enabled'])) { return (string)($p['name'] ?? 'profile'); }
    $country = trim((string)($p['last_country'] ?? ''));
    $code = strtoupper(trim((string)($p['last_country_code'] ?? '')));
    $flag = vpnw_country_flag($code);
    $countryPart = trim(($flag !== '' ? $flag . ' ' : '') . ($country !== '' ? $country : ($code !== '' ? $code : 'Unknown')));
    $lat = $p['last_latency_ms'] !== null ? (string)((int)$p['last_latency_ms']) . 'ms' : '-';
    return trim($countryPart . ' · ' . $lat . ' · ' . vpnw_label_for_type((string)($p['type'] ?? ''), $settings));
}

function vpnw_norm_country_token(string $value): string
{
    $value = trim($value);
    if ($value === '') { return ''; }
    $value = function_exists('mb_strtolower') ? mb_strtolower($value, 'UTF-8') : strtolower($value);
    $value = preg_replace('~[^\p{L}\p{N}]+~u', ' ', $value) ?: '';
    return trim(preg_replace('~\s+~u', ' ', $value) ?: '');
}

function vpnw_norm_country_code(string $value): string
{
    $value = strtoupper(preg_replace('~[^A-Za-z]~', '', $value) ?: '');
    return strlen($value) === 2 ? strtolower($value) : '';
}

function vpnw_country_alias_code(string $token): string
{
    $aliases = [
        'россия' => 'ru', 'рф' => 'ru', 'russia' => 'ru', 'russian federation' => 'ru',
        'сша' => 'us', 'usa' => 'us', 'united states' => 'us', 'united states of america' => 'us',
        'германия' => 'de', 'germany' => 'de',
        'нидерланды' => 'nl', 'netherlands' => 'nl', 'holland' => 'nl', 'голландия' => 'nl',
        'франция' => 'fr', 'france' => 'fr', 'польша' => 'pl', 'poland' => 'pl',
        'финляндия' => 'fi', 'finland' => 'fi', 'турция' => 'tr', 'turkey' => 'tr',
        'украина' => 'ua', 'ukraine' => 'ua', 'беларусь' => 'by', 'belarus' => 'by',
        'иран' => 'ir', 'iran' => 'ir', 'китай' => 'cn', 'china' => 'cn',
        'япония' => 'jp', 'japan' => 'jp', 'канада' => 'ca', 'canada' => 'ca',
        'великобритания' => 'gb', 'британия' => 'gb', 'united kingdom' => 'gb', 'uk' => 'gb',
    ];
    if (isset($aliases[$token])) { return $aliases[$token]; }
    return vpnw_norm_country_code($token);
}

function vpnw_country_exclusion_tokens(array $settings): array
{
    $raw = (string)($settings['excluded_countries'] ?? '');
    if (trim($raw) === '') { return []; }
    $parts = preg_split('~[\r\n,;]+~u', $raw) ?: [];
    $tokens = [];
    foreach ($parts as $part) {
        $token = vpnw_norm_country_token((string)$part);
        if ($token === '') { continue; }
        $alias = vpnw_country_alias_code($token);
        $tokens[] = $alias !== '' ? $alias : $token;
    }
    return array_values(array_unique($tokens));
}

function vpnw_profile_country_excluded(array $p, array $tokens): bool
{
    if (!$tokens) { return false; }
    $country = vpnw_norm_country_token((string)($p['last_country'] ?? ''));
    $code = vpnw_norm_country_code((string)($p['last_country_code'] ?? ''));
    foreach ($tokens as $token) {
        $tokenCode = vpnw_norm_country_code($token);
        if ($tokenCode !== '' && $code !== '' && $tokenCode === $code) { return true; }
        if ($country !== '' && ($token === $country || str_contains($country, $token) || str_contains($token, $country))) { return true; }
    }
    return false;
}

function vpnw_country_is_unknown(string $country, string $code): bool
{
    if ($code !== '') { return false; }
    if ($country === '') { return true; }
    return in_array($country, ['unknown','неизвестно','неизвестная страна','не определено','не определена','без страны','пусто','none','null','n a','na'], true);
}

function vpnw_base64url_decode(string $value): string
{
    $value = trim($value);
    $value = strtr($value, '-_', '+/');
    $pad = strlen($value) % 4;
    if ($pad) { $value .= str_repeat('=', 4 - $pad); }
    $decoded = base64_decode($value, true);
    return is_string($decoded) ? $decoded : '';
}

function vpnw_with_profile_name(string $raw, string $type, string $name): string
{
    $raw = trim($raw);
    if ($raw === '' || $name === '') { return $raw; }
    $type = strtolower($type);
    if ($type === 'vmess' && str_starts_with(strtolower($raw), 'vmess://')) {
        $payload = substr($raw, strlen('vmess://'));
        $json = vpnw_base64url_decode($payload);
        $data = json_decode($json, true);
        if (is_array($data)) {
            $data['ps'] = $name;
            return 'vmess://' . base64_encode(json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        }
    }
    if ($type === 'ssr') { return $raw; }
    $base = preg_replace('~#.*$~s', '', $raw) ?: $raw;
    return $base . '#' . rawurlencode($name);
}

$profiles = vpnw_json_file($profilesFile, []);
if (!$profiles) {
    header('Content-Type: text/plain; charset=utf-8');
    echo '';
    exit;
}

$types = $settings['subscription_types'];
if (!is_array($types) || !$types) { $types = ['vless']; }
$maxLatency = max(1, (int)($settings['subscription_max_latency'] ?? 90));
$limit = max(1, min(500, (int)($settings['subscription_limit'] ?? 10)));

$checked = [];
$strict = [];
$nearestLatency = null;
$excludedTokens = vpnw_country_exclusion_tokens($settings);
$excludedSkipped = 0;
foreach ($profiles as $p) {
    if (!is_array($p)) { continue; }
    if (empty($p['enabled'])) { continue; }
    $countryNorm = vpnw_norm_country_token((string)($p['last_country'] ?? ''));
    $codeNorm = vpnw_norm_country_code((string)($p['last_country_code'] ?? ''));
    if (vpnw_country_is_unknown($countryNorm, $codeNorm)) { $excludedSkipped++; continue; }
    if (vpnw_profile_country_excluded($p, $excludedTokens)) { $excludedSkipped++; continue; }
    if ((string)($p['last_status'] ?? '') !== 'ok') { continue; }
    $lat = $p['last_latency_ms'] ?? null;
    if ($lat === null) { continue; }
    $type = (string)($p['type'] ?? '');
    if (!in_array($type, $types, true)) { continue; }
    $raw = trim((string)($p['raw'] ?? ''));
    if ($raw === '') { continue; }
    $checked[] = $p;
    $latInt = (int)$lat;
    if ($nearestLatency === null || $latInt < $nearestLatency) { $nearestLatency = $latInt; }
    if ($latInt <= $maxLatency) { $strict[] = $p; }
}

$sorter = static function (array $a, array $b): int {
    $la = (int)($a['last_latency_ms'] ?? 999999);
    $lb = (int)($b['last_latency_ms'] ?? 999999);
    if ($la !== $lb) { return $la <=> $lb; }
    $sa = (int)($a['liveness_score'] ?? 0);
    $sb = (int)($b['liveness_score'] ?? 0);
    if ($sa !== $sb) { return $sb <=> $sa; }
    return strcmp((string)($b['checked_at'] ?? ''), (string)($a['checked_at'] ?? ''));
};
usort($strict, $sorter);
usort($checked, $sorter);
$fallbackBest = !empty($settings['subscription_fallback_best']);
$mode = 'empty';
if ($strict) {
    $items = $strict;
    $mode = 'strict';
} elseif ($fallbackBest && $checked) {
    $items = $checked;
    $mode = 'fallback';
} else {
    $items = [];
}

if (isset($_GET['debug'])) {
    header('Content-Type: text/plain; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    echo "ENIX VPN Watch subscription diagnostic\n";
    echo "enabled: " . (!empty($settings['subscription_enabled']) ? 'yes' : 'no') . "\n";
    echo "mode: {$mode}\n";
    echo "max_latency_ms: {$maxLatency}\n";
    echo "limit: {$limit}\n";
    echo "types: " . implode(',', $types) . "\n";
    echo "excluded_countries: " . str_replace(["\r", "\n"], ["", ","], (string)($settings['excluded_countries'] ?? '')) . "\n";
    echo "excluded_skipped: " . (string)$excludedSkipped . "\n";
    echo "checked_matching_types: " . count($checked) . "\n";
    echo "strict_count: " . count($strict) . "\n";
    echo "nearest_latency_ms: " . ($nearestLatency === null ? '-' : (string)$nearestLatency) . "\n";
    echo "will_return: " . min(count($items), $limit) . "\n";
    exit;
}

$items = array_slice($items, 0, $limit);
$lines = [];
foreach ($items as $p) {
    $raw = trim((string)$p['raw']);
    if ($raw !== '') {
        $name = vpnw_profile_name($p, $settings);
        $lines[] = vpnw_with_profile_name($raw, (string)($p['type'] ?? ''), $name);
    }
}
$bodyPlain = implode("\n", $lines);
if ($bodyPlain !== '') { $bodyPlain .= "\n"; }
$format = (string)($_GET['format'] ?? ($settings['subscription_format'] ?? 'base64'));
if (!in_array($format, ['base64', 'plain'], true)) { $format = 'base64'; }
$body = $format === 'plain' ? $bodyPlain : base64_encode($bodyPlain);

header('Content-Type: text/plain; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Profile-Update-Interval: 1');
header('Subscription-Userinfo: upload=0; download=0; total=' . strlen($bodyPlain) . '; expire=0');
echo $body;
