<?php
/**
 * ENIX Uptime Monitor compatibility hook.
 * Delegates old soft-policy functions to the kernel-level ENIX Uptime Gate.
 */

declare(strict_types=1);

$__enixUptimeGateFile = __DIR__ . '/UptimeGate/UptimeGate.php';
if (is_file($__enixUptimeGateFile)) {
    require_once $__enixUptimeGateFile;
}

use Enix\UptimeGate\UptimeGate;

if (!function_exists('enix_uptime_policy_root_dir')) {
    function enix_uptime_policy_root_dir(): string
    {
        return class_exists(UptimeGate::class)
            ? UptimeGate::rootDir(defined('ROOT_DIR') ? (string)ROOT_DIR : null)
            : rtrim(str_replace('\\', '/', dirname(__DIR__)), '/');
    }
}

if (!function_exists('enix_uptime_policy_data_dir')) {
    function enix_uptime_policy_data_dir(): string
    {
        return class_exists(UptimeGate::class)
            ? UptimeGate::dataDir(enix_uptime_policy_root_dir())
            : enix_uptime_policy_root_dir() . '/data';
    }
}

if (!function_exists('enix_uptime_policy_dir')) {
    function enix_uptime_policy_dir(): string
    {
        return enix_uptime_policy_data_dir() . '/system/uptime_gate_monitor';
    }
}

if (!function_exists('enix_uptime_policy_read_json_file')) {
    function enix_uptime_policy_read_json_file(string $file): array
    {
        if (!is_file($file) || !is_readable($file)) { return []; }
        $json = json_decode((string)@file_get_contents($file), true);
        return is_array($json) ? $json : [];
    }
}

if (!function_exists('enix_uptime_policy_match_rule')) {
    function enix_uptime_policy_match_rule(string $value, array $rules): ?array
    {
        $value = mb_strtolower(trim($value), 'UTF-8');
        if ($value === '') { return null; }
        foreach ($rules as $rule) {
            if (!is_array($rule)) { continue; }
            $pattern = mb_strtolower(trim((string)($rule['pattern'] ?? '')), 'UTF-8');
            if ($pattern !== '' && mb_strlen($pattern, 'UTF-8') >= 3 && mb_strpos($value, $pattern, 0, 'UTF-8') !== false) {
                return $rule;
            }
        }
        return null;
    }
}

if (!function_exists('enix_uptime_policy_rules')) {
    function enix_uptime_policy_rules(string $name): array
    {
        $data = enix_uptime_policy_read_json_file(enix_uptime_policy_dir() . '/' . $name);
        return is_array($data['rules'] ?? null) ? (array)$data['rules'] : [];
    }
}

if (!function_exists('enix_uptime_policy_admin_protected_pages')) {
    function enix_uptime_policy_admin_protected_pages(): array
    {
        return ['dashboard','profile','settings','users','updates','logs','diagnostics','extensions','uptime_gate','error'];
    }
}

if (!function_exists('enix_uptime_policy_admin_protected_item')) {
    function enix_uptime_policy_admin_protected_item(array $item): bool
    {
        $page = (string)($item['page'] ?? '');
        $url = (string)($item['url'] ?? '');
        if ($page === '' && $url !== '') {
            $query = parse_url($url, PHP_URL_QUERY);
            if (is_string($query) && $query !== '') { $q = []; parse_str($query, $q); $page = (string)($q['page'] ?? ''); }
        }
        if (in_array($page, ['dashboard','profile','settings','users','updates','logs','diagnostics','extensions','uptime_gate','error'], true)) { return true; }
        $text = mb_strtolower((string)($item['key'] ?? '') . ' ' . (string)($item['title'] ?? '') . ' ' . $url, 'UTF-8');
        foreach (['uptime monitor','uptime gate','центр расширений','центр обновлений','журналы','dashboard','панель управления'] as $needle) {
            if (mb_strpos($text, $needle, 0, 'UTF-8') !== false) { return true; }
        }
        return false;
    }
}

if (!function_exists('enix_uptime_policy_admin_item_values')) {
    function enix_uptime_policy_admin_item_values(array $item): array
    {
        $values = [];
        foreach (['key','title','url','page','action','section','extension','extension_page','badge'] as $k) {
            if (isset($item[$k]) && is_scalar($item[$k])) { $values[] = (string)$item[$k]; }
        }
        return $values;
    }
}

if (!function_exists('enix_uptime_policy_filter_admin_menu')) {
    function enix_uptime_policy_filter_admin_menu(array $items): array
    {
        $rules = enix_uptime_policy_rules('menu_suppression.json');
        if (!$rules) { return $items; }
        $filtered = [];
        foreach ($items as $item) {
            if (!is_array($item)) { continue; }
            if (!empty($item['children']) && is_array($item['children'])) {
                $children = [];
                foreach ($item['children'] as $child) {
                    if (!is_array($child)) { continue; }
                    if (enix_uptime_policy_admin_protected_item($child)) { $children[] = $child; continue; }
                    $match = null;
                    foreach (enix_uptime_policy_admin_item_values($child) as $value) {
                        $match = enix_uptime_policy_match_rule($value, $rules);
                        if ($match !== null) { break; }
                    }
                    if ($match === null) { $children[] = $child; }
                }
                $item['children'] = array_values($children);
                if (!empty($item['children'])) { $filtered[] = $item; continue; }
            }
            if (enix_uptime_policy_admin_protected_item($item)) { $filtered[] = $item; continue; }
            $match = null;
            foreach (enix_uptime_policy_admin_item_values($item) as $value) {
                $match = enix_uptime_policy_match_rule($value, $rules);
                if ($match !== null) { break; }
            }
            if ($match === null) { $filtered[] = $item; }
        }
        return array_values($filtered);
    }
}

if (!function_exists('enix_uptime_policy_admin_route_block_reason')) {
    function enix_uptime_policy_admin_route_block_reason(string $page, string $action = 'index', array $query = []): ?string
    {
        return class_exists(UptimeGate::class) ? UptimeGate::adminRouteBlockReason($page, $action, $query) : null;
    }
}

if (!function_exists('enix_uptime_policy_public_protected')) {
    function enix_uptime_policy_public_protected(string $path): bool
    {
        return in_array(ltrim($path, '/'), ['login','logout','robots.txt','sitemap.xml','uptime-monitor-run.php','health-cron.php','cron-center-run.php'], true);
    }
}

if (!function_exists('enix_uptime_policy_public_block_reason')) {
    function enix_uptime_policy_public_block_reason(string $requestUri, array $query = []): ?string
    {
        return class_exists(UptimeGate::class) ? UptimeGate::publicRouteBlockReason($requestUri, $query) : null;
    }
}

if (!function_exists('enix_uptime_policy_cron_allowed')) {
    function enix_uptime_policy_cron_allowed(string $taskIdOrUrl): bool
    {
        return class_exists(UptimeGate::class) ? UptimeGate::isCronAllowed($taskIdOrUrl) : true;
    }
}

if (!function_exists('enix_uptime_policy_cron_block_reason')) {
    function enix_uptime_policy_cron_block_reason(array $task): ?string
    {
        return class_exists(UptimeGate::class) ? UptimeGate::cronBlockReason($task) : null;
    }
}

if (!function_exists('enix_uptime_policy_selftest')) {
    function enix_uptime_policy_selftest(): array
    {
        return class_exists(UptimeGate::class) ? UptimeGate::selfTest() : ['status' => 'critical', 'message' => 'UptimeGate class not loaded'];
    }
}
