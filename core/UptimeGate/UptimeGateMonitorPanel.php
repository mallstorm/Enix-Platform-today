<?php
namespace Enix\UptimeGate;

use Throwable;

/* PHP 7.4 compatibility for hosts where the CMS runtime is older than the
 * package builder. Unqualified calls in this namespace resolve here first. */
if (!function_exists(__NAMESPACE__ . '\\str_starts_with')) {
    function str_starts_with(string $haystack, string $needle): bool
    {
        return $needle === '' || strncmp($haystack, $needle, strlen($needle)) === 0;
    }
}
if (!function_exists(__NAMESPACE__ . '\\str_contains')) {
    function str_contains(string $haystack, string $needle): bool
    {
        return $needle === '' || strpos($haystack, $needle) !== false;
    }
}

final class UptimeGateMonitorPanel
{
    private array $manifest;
    private array $config;
    private string $rootDir;
    private string $dataDir;
    private string $settingsFile;
    private string $historyFile;
    private string $lastReportFile;
    private string $blocksFile;
    private string $inventoryFile;
    private string $policyFile;
    private string $menuPolicyFile;
    private string $cronPolicyFile;
    private string $publicPolicyFile;
    private string $runtimeHelperFile;
    private string $logFile;
    private string $message = '';
    private string $error = '';

    public function __construct(array $manifest = [], array $config = [], string $rootDir = '')
    {
        $this->manifest = $manifest;
        $this->config = $config;
        $this->rootDir = rtrim(str_replace('\\', '/', $rootDir !== '' ? $rootDir : dirname(__DIR__, 5)), '/');
        $this->dataDir = $this->rootDir . '/data/system/uptime_gate_monitor';
        $this->settingsFile = $this->dataDir . '/settings.json';
        $this->historyFile = $this->dataDir . '/history.jsonl';
        $this->lastReportFile = $this->dataDir . '/last_report.json';
        $this->blocksFile = $this->dataDir . '/block_switches.json';
        $this->inventoryFile = $this->dataDir . '/block_inventory.json';
        $this->policyFile = $this->dataDir . '/block_runtime_policy.json';
        $this->menuPolicyFile = $this->dataDir . '/menu_suppression.json';
        $this->cronPolicyFile = $this->dataDir . '/cron_denylist.json';
        $this->publicPolicyFile = $this->dataDir . '/public_guard.json';
        $this->runtimeHelperFile = $this->dataDir . '/module_state.php';
        $this->logFile = $this->dataDir . '/uptime_monitor.log';
        $this->ensureRuntimeDirs();
    }

    public function id(): string { return 'uptime_gate'; }
    public function title(): string { return 'ENIX Uptime Gate Monitor'; }

    public function renderPage(array $context = []): string
    {
        $this->handleRequest();
        $bridge = $this->ensurePublicBridges();
        $settings = $this->settings();
        $report = $this->lastReport();
        $blocks = $this->blockInventory();
        $tab = (string)($_GET['uptime_tab'] ?? 'overview');
        if (!in_array($tab, ['overview','pages','slow','blocks','policies','selftest','report','database','extensions','files','assets','history','settings'], true)) { $tab = 'overview'; }

        ob_start();
        ?>
        <div class="upm" data-enix-uptime-monitor="1">
            <style><?= $this->css(); ?></style>
            <script><?= $this->js(); ?></script>

            <section class="upm-hero">
                <div>
                    <span class="upm-kicker">Системный Uptime Gate · ядро CMS</span>
                    <h2>ENIX Uptime Gate Monitor</h2>
                    <p>Системный монитор и runtime-gate уровня ядра: отключённый блок не просто скрывается, а останавливает admin/public routes, EX bootstrap, cron-entrypoints и тяжёлые runtime-ветки. Дизайн панели сохранён, смысл кнопки «Отключить» усилен до физической остановки исполнения без удаления данных.</p>
                </div>
                <div class="upm-actions">
                    <form method="post" action="<?= $this->actionUrl($tab); ?>"><?= $this->actionFields('run_now', $tab); ?><button class="upm-btn upm-primary">Проверить сейчас</button></form>
                    <form method="post" action="<?= $this->actionUrl('blocks'); ?>"><?= $this->actionFields('discover_blocks', 'blocks'); ?><button class="upm-btn">Пересчитать блоки</button></form>
                    <form method="post" action="<?= $this->actionUrl('selftest'); ?>"><?= $this->actionFields('run_self_test', 'selftest'); ?><button class="upm-btn">Self-test</button></form>
                    <form method="post" action="<?= $this->actionUrl($tab); ?>" onsubmit="return confirm('Очистить историю ENIX Uptime Gate Monitor?')"><?= $this->actionFields('clear_history', $tab); ?><button class="upm-btn upm-small">Очистить историю</button></form>
                </div>
            </section>

            <?php if ($this->error !== ''): ?><div class="upm-alert upm-error"><?= $this->h($this->error); ?></div><?php endif; ?>
            <?php if ($this->message !== ''): ?><div class="upm-alert upm-ok"><?= $this->h($this->message); ?></div><?php endif; ?>

            <nav class="upm-tabs">
                <?= $this->tabLink('overview','Обзор',$tab); ?>
                <?= $this->tabLink('pages','Страницы',$tab); ?>
                <?= $this->tabLink('slow','Виновники',$tab); ?>
                <?= $this->tabLink('blocks','Блоки CMS',$tab); ?>
                <?= $this->tabLink('policies','Политики',$tab); ?>
                <?= $this->tabLink('selftest','Self-test',$tab); ?>
                <?= $this->tabLink('report','Отчёт',$tab); ?>
                <?= $this->tabLink('database','База',$tab); ?>
                <?= $this->tabLink('extensions','EX/Cron',$tab); ?>
                <?= $this->tabLink('files','Файлы',$tab); ?>
                <?= $this->tabLink('assets','Ассеты',$tab); ?>
                <?= $this->tabLink('history','История',$tab); ?>
                <?= $this->tabLink('settings','Настройки',$tab); ?>
            </nav>

            <?php
            if ($tab === 'overview') { echo $this->renderOverview($report, $bridge, $settings, $blocks); }
            elseif ($tab === 'pages') { echo $this->renderPages($report); }
            elseif ($tab === 'slow') { echo $this->renderSlow($report); }
            elseif ($tab === 'blocks') { echo $this->renderBlocks($blocks); }
            elseif ($tab === 'policies') { echo $this->renderPolicyApplication(); }
            elseif ($tab === 'selftest') { echo $this->renderSelfTest($bridge); }
            elseif ($tab === 'report') { echo $this->renderAdminReport($report, $bridge, $blocks); }
            elseif ($tab === 'database') { echo $this->renderDatabase($report); }
            elseif ($tab === 'extensions') { echo $this->renderExtensions($report); }
            elseif ($tab === 'files') { echo $this->renderFiles($report); }
            elseif ($tab === 'assets') { echo $this->renderAssets($report); }
            elseif ($tab === 'history') { echo $this->renderHistory(); }
            else { echo $this->renderSettings($settings, $bridge); }
            ?>
        </div>
        <?php
        return (string)ob_get_clean();
    }

    public function runPublicCheck(string $token = '', string $source = 'web_cron'): array
    {
        $settings = $this->settings();
        if ((string)$settings['public_token'] === '' || !hash_equals((string)$settings['public_token'], (string)$token)) {
            throw new \RuntimeException('Неверный token ENIX Uptime Gate Monitor.');
        }
        if (empty($settings['enabled'])) {
            $report = ['id'=>date('Ymd_His'),'source'=>$source,'started_at'=>$this->now(),'duration_ms'=>0,'ok'=>true,'summary'=>['critical'=>0,'warnings'=>0,'issues'=>0],'slow_spots'=>[['level'=>'notice','place'=>'ENIX Uptime Gate Monitor','type'=>'monitoring','culprit'=>'мониторинг выключен администратором','time_ms'=>0,'reason'=>'Флаг «Включить мониторинг» снят. Cron/web checks не выполняются, Uptime Gate runtime-политики при этом остаются активными.','evidence'=>['settings.enabled=false'],'advice'=>'Включить мониторинг в настройках, если нужен регулярный сбор метрик.']]];
            $this->saveLastReport($report);
            $this->recordHistory($report);
            return $report;
        }
        return $this->runFullCheck($source);
    }

    private function handleRequest(): void
    {
        if (isset($_GET['uptime_action'])) {
            http_response_code(405);
            $this->error = 'Действия Uptime Gate выполняются только защищённым POST-запросом.';
            return;
        }

        $action = (string)($_POST['uptime_action'] ?? '');
        if ($action === '') { return; }
        if (strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'POST') {
            http_response_code(405);
            $this->error = 'Для изменения состояния Uptime Gate требуется POST.';
            return;
        }
        try {
            $this->checkActionToken();
            if ($action === 'run_now') {
                $r = $this->runFullCheck('admin_manual');
                $this->message = !empty($r['ok']) ? 'Проверка завершена. Критичных проблем нет.' : 'Проверка завершена. Найдены проблемы: ' . (int)($r['summary']['issues'] ?? 0) . '.';
            } elseif ($action === 'clear_history') {
                @file_put_contents($this->historyFile, '', LOCK_EX);
                @file_put_contents($this->logFile, '', LOCK_EX);
                $this->message = 'История Uptime Monitor очищена.';
            } elseif ($action === 'rotate_token') {
                $s = $this->settings();
                $s['public_token'] = $this->randomToken(24);
                $this->saveSettings($s);
                $this->message = 'Публичный token обновлён. Старые cron-ссылки перестанут работать.';
            } elseif ($action === 'save_settings') {
                $s = $this->settings();
                $s['enabled'] = !empty($_POST['enabled']);
                $s['slow_ms'] = max(100, (int)($_POST['slow_ms'] ?? 1500));
                $s['critical_ms'] = max($s['slow_ms'] + 100, (int)($_POST['critical_ms'] ?? 3000));
                $s['asset_limit'] = max(3, min(80, (int)($_POST['asset_limit'] ?? 25)));
                $s['history_limit'] = max(20, min(1000, (int)($_POST['history_limit'] ?? 200)));
                $s['extra_urls'] = $this->normalizeLines((string)($_POST['extra_urls'] ?? ''));
                $s['check_assets'] = !empty($_POST['check_assets']);
                $s['check_files'] = !empty($_POST['check_files']);
                $s['check_blocks'] = !empty($_POST['check_blocks']);
                $s['check_database'] = !empty($_POST['check_database']);
                $s['check_extensions'] = !empty($_POST['check_extensions']);
                $this->saveSettings($s);
                $this->message = 'Настройки сохранены.';
            } elseif ($action === 'toggle_block') {
                $key = (string)($_POST['block_key'] ?? '');
                $blocks = $this->blockSwitches();
                $inventory = $this->blockInventory();
                if (!isset($inventory[$key])) { throw new \RuntimeException('Блок CMS не найден.'); }
                if (!empty($inventory[$key]['protected'])) { throw new \RuntimeException('Этот блок защищён ядром и не отключается.'); }
                $enabled = empty($blocks[$key]['enabled']);
                $blocks[$key] = [
                    'enabled' => $enabled,
                    'updated_at' => $this->now(),
                    'title' => (string)($inventory[$key]['title'] ?? $key),
                    'disable_mode' => (string)($inventory[$key]['disable_mode'] ?? 'safe_flag'),
                    'affects_menu' => !empty($inventory[$key]['affects_menu']),
                    'affects_public' => !empty($inventory[$key]['affects_public']),
                    'affects_cron' => !empty($inventory[$key]['affects_cron']),
                ];
                $this->saveBlockSwitches($blocks);
                $this->syncRuntimePolicies($this->blockInventory(true));
                $this->message = $enabled ? 'Блок включён: Uptime Gate пересобрал runtime-карту, EX/admin/public/cron снова доступны после safe-check.' : 'Блок отключён: Uptime Gate пересобрал runtime-карту, admin/public/cron/EX ветки физически остановлены, данные не удалялись.';
            } elseif ($action === 'sync_block_policies') {
                $this->syncRuntimePolicies($this->blockInventory(true));
                $this->message = 'Runtime-политики пересобраны: legacy-файлы, системный state.json и быстрый policy_cache.php для ядрового Uptime Gate.';
            } elseif ($action === 'reset_block_switches') {
                $this->emergencyResetAll('admin_reset_button');
                $this->message = 'Все блоки возвращены во включённое состояние. Runtime-политики очищены.';
            } elseif ($action === 'emergency_reset_all') {
                $this->emergencyResetAll('admin_emergency_reset');
                $this->message = 'Аварийный откат выполнен: все блоки включены, политики меню/cron/public очищены, helper пересобран.';
            } elseif ($action === 'run_self_test') {
                $test = $this->selfTest($this->ensurePublicBridges());
                $last = $this->lastReport();
                $last['self_test'] = $test;
                $last['self_test_updated_at'] = $this->now();
                $this->saveLastReport($last);
                $this->message = 'Self-test завершён: ' . strtoupper((string)($test['status'] ?? 'unknown')) . '. Проверок: ' . count((array)($test['checks'] ?? [])) . '.';
            } elseif ($action === 'discover_blocks') {
                $fresh = $this->blockInventory(true);
                $this->saveLastReport(array_merge($this->lastReport(), ['blocks_snapshot' => $fresh, 'blocks_updated_at' => $this->now()]));
                $this->syncRuntimePolicies($fresh);
                $this->message = 'Карта функциональных блоков пересчитана, runtime-политики синхронизированы.';
            }
        } catch (Throwable $e) {
            $this->error = $e->getMessage();
            $this->log('request_error', ['action' => $action, 'error' => $e->getMessage()]);
        }
    }

    private function runFullCheck(string $source): array
    {
        $started = microtime(true);
        $settings = $this->settings();
        if (empty($settings['enabled']) && $source !== 'admin_manual') {
            $report = ['id'=>date('Ymd_His'),'source'=>$source,'started_at'=>$this->now(),'duration_ms'=>0,'ok'=>true,'summary'=>['critical'=>0,'warnings'=>0,'issues'=>0],'pages'=>[],'assets'=>[],'files'=>[],'database'=>[],'blocks'=>[],'slow_spots'=>[['level'=>'notice','place'=>'ENIX Uptime Gate Monitor','type'=>'monitoring','culprit'=>'мониторинг выключен администратором','time_ms'=>0,'reason'=>'Регулярный мониторинг выключен настройкой enabled=false. Runtime Gate продолжает применять уже заданные политики.','evidence'=>['source='.$source,'settings.enabled=false'],'advice'=>'Включить мониторинг в настройках или запустить ручную проверку из админки.']]];
            $this->saveLastReport($report);
            $this->recordHistory($report);
            return $report;
        }
        $report = [
            'id' => date('Ymd_His'),
            'source' => $source,
            'started_at' => $this->now(),
            'duration_ms' => 0,
            'ok' => true,
            'summary' => [],
            'pages' => [],
            'assets' => [],
            'files' => [],
            'database' => [],
            'blocks' => [],
            'slow_spots' => [],
            'bridges' => [],
            'extensions' => [],
            'cron_center' => [],
        ];
        try {
            $report['bridges'] = $this->ensurePublicBridges();
            $report['pages'] = $this->checkPages($settings);
            if (!empty($settings['check_assets'])) { $report['assets'] = $this->checkAssets($report['pages'], $settings); }
            if (!empty($settings['check_files'])) { $report['files'] = $this->checkFiles(); }
            if (!empty($settings['check_database'])) { $report['database'] = $this->checkDatabase(); }
            if (!empty($settings['check_extensions'])) { $report['extensions'] = $this->checkExtensions(); $report['cron_center'] = $this->checkCronCenter(); }
            if (!empty($settings['check_blocks'])) { $report['blocks'] = $this->blockInventory(true); }
            $report['slow_spots'] = $this->detectSlowSpots($report, $settings);
            $report['self_test'] = $this->selfTest((array)($report['bridges'] ?? []));
            $report['summary'] = $this->summarizeReport($report);
            $report['final_admin_report'] = $this->buildFinalAdminReport($report);
            $report['ok'] = ((int)$report['summary']['critical'] === 0 && (string)($report['self_test']['status'] ?? 'ok') !== 'critical');
        } catch (Throwable $e) {
            $report['ok'] = false;
            $report['error'] = $e->getMessage();
            $report['slow_spots'][] = ['level' => 'critical', 'place' => 'Uptime Monitor', 'type' => 'runtime', 'reason' => $e->getMessage(), 'advice' => 'Проверить логи системного Uptime Gate и права data/system/uptime_gate_monitor.'];
        }
        $report['duration_ms'] = (int)round((microtime(true) - $started) * 1000);
        $this->saveLastReport($report);
        $this->recordHistory($report);
        return $report;
    }

    private function checkPages(array $settings): array
    {
        $base = $this->siteBaseUrl();
        $paths = ['/' => 'Главная страница', '/login' => 'Страница входа', '/admin/' => 'Админка', '/robots.txt' => 'robots.txt', '/sitemap.xml' => 'sitemap.xml'];
        foreach ((array)($settings['extra_urls'] ?? []) as $url) {
            $url = trim((string)$url);
            if ($url === '') { continue; }
            $paths[$url] = 'Дополнительная страница';
        }
        $rows = [];
        foreach ($paths as $path => $title) {
            $url = preg_match('~^https?://~i', (string)$path) ? (string)$path : $base . $path;
            $r = $this->httpProbe($url, 20);
            $r['title'] = $title;
            $r['url'] = $url;
            $r['status'] = $this->pageStatus($r, $settings);
            $rows[] = $r;
        }
        return $rows;
    }

    private function httpProbe(string $url, int $timeout = 20): array
    {
        $out = [
            'url' => $url,
            'ok' => false,
            'http_code' => 0,
            'first_http_code' => 0,
            'total_ms' => 0,
            'ttfb_ms' => 0,
            'size' => 0,
            'redirects' => 0,
            'content_type' => '',
            'effective_url' => '',
            'probe_mode' => 'server_browser',
            'diagnostic_note' => '',
            'error' => '',
            'body_sample' => '',
        ];

        if (function_exists('curl_init')) {
            $primary = $this->curlProbe($url, $timeout, 'browser');
            $out = array_merge($out, $primary);
            $out['first_http_code'] = (int)($primary['http_code'] ?? 0);

            // На некоторых хостингах главная может отвечать 403/429/503 именно на server-to-server запрос
            // из-за WAF/anti-bot/rate-limit/User-Agent. Повторяем более мягкой проверкой и не делаем
            // ложный вывод, что страница сломана для посетителей.
            if (in_array((int)$out['http_code'], [403, 429, 503], true) || ((int)$out['http_code'] === 0 && (string)$out['error'] !== '')) {
                $retry = $this->curlProbe($url, $timeout, 'minimal');
                if (!empty($retry['ok'])) {
                    $retry['first_http_code'] = (int)$out['first_http_code'];
                    $retry['probe_mode'] = 'server_retry_ok';
                    $retry['diagnostic_note'] = 'Первичный server-probe получил HTTP ' . (int)$out['first_http_code'] . ', повторная браузерная проверка получила HTTP ' . (int)$retry['http_code'] . '. Вероятно, сработал WAF/anti-bot/лимит на самозапрос, а не реальная поломка страницы.';
                    $out = array_merge($out, $retry);
                } else {
                    $out['probe_mode'] = 'server_self_check';
                    $out['diagnostic_note'] = 'Это ответ, который получил сам сервер CMS при внутренней HTTP-проверке. Если страница открывается в обычном браузере, виновник может быть WAF/anti-bot/Cloudflare/лимит на loopback-запрос, а не сама главная страница.';
                }
            }
            return $out;
        }

        $started = microtime(true);
        $headers = [
            'User-Agent: ' . $this->browserUserAgent(),
            'Accept: text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
            'Accept-Language: ru-RU,ru;q=0.9,en-US;q=0.6,en;q=0.5',
            'Cache-Control: no-cache',
            'Pragma: no-cache',
        ];
        $ctx = stream_context_create([
            'http' => ['timeout' => $timeout, 'ignore_errors' => true, 'header' => implode("\r\n", $headers) . "\r\n"],
            'ssl' => ['verify_peer' => true, 'verify_peer_name' => true],
        ]);
        $body = @file_get_contents($url, false, $ctx);
        $respHeaders = $http_response_header ?? [];
        foreach ($respHeaders as $h) {
            if (preg_match('~^HTTP/\S+\s+(\d+)~', $h, $m)) { $out['http_code'] = (int)$m[1]; }
            if (stripos($h, 'content-type:') === 0) { $out['content_type'] = trim(substr($h, 13)); }
        }
        $out['first_http_code'] = (int)$out['http_code'];
        $out['total_ms'] = (int)round((microtime(true) - $started) * 1000);
        $out['ttfb_ms'] = $out['total_ms'];
        if (is_string($body)) { $out['size'] = strlen($body); $out['body_sample'] = substr($body, 0, 300000); }
        else { $out['error'] = 'file_get_contents failed'; }
        $out['ok'] = is_string($body) && $out['http_code'] >= 200 && $out['http_code'] < 400;
        if (in_array((int)$out['http_code'], [403, 429, 503], true)) {
            $out['diagnostic_note'] = 'Server-side проверка получила HTTP ' . (int)$out['http_code'] . '. Если в браузере страница открывается, это похоже на WAF/anti-bot/loopback-ограничение.';
        }
        return $out;
    }

    private function curlProbe(string $url, int $timeout, string $mode): array
    {
        $out = ['ok' => false, 'http_code' => 0, 'total_ms' => 0, 'ttfb_ms' => 0, 'size' => 0, 'redirects' => 0, 'content_type' => '', 'effective_url' => '', 'probe_mode' => $mode, 'diagnostic_note' => '', 'error' => '', 'body_sample' => '', 'cache_control' => '', 'content_length' => 0, 'content_encoding' => '', 'server' => ''];
        $ch = curl_init($url);
        $responseHeaders = [];
        $headers = $mode === 'minimal' ? [
            'Accept: */*',
            'Cache-Control: no-cache',
            'Pragma: no-cache',
        ] : [
            'Accept: text/html,application/xhtml+xml,application/xml;q=0.9,image/avif,image/webp,*/*;q=0.8',
            'Accept-Language: ru-RU,ru;q=0.9,en-US;q=0.6,en;q=0.5',
            'Cache-Control: no-cache',
            'Pragma: no-cache',
            'Upgrade-Insecure-Requests: 1',
        ];
        $opts = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 5,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_USERAGENT => $mode === 'minimal' ? 'Mozilla/5.0' : $this->browserUserAgent(),
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_HEADER => false,
            CURLOPT_HEADERFUNCTION => static function ($ch, string $header) use (&$responseHeaders): int {
                $len = strlen($header);
                $line = trim($header);
                if ($line !== '') { $responseHeaders[] = $line; }
                return $len;
            },
        ];
        if (defined('CURLOPT_ENCODING')) { $opts[CURLOPT_ENCODING] = ''; }
        if (defined('CURL_IPRESOLVE_V4')) { $opts[CURLOPT_IPRESOLVE] = CURL_IPRESOLVE_V4; }
        curl_setopt_array($ch, $opts);
        $body = curl_exec($ch);
        $out['error'] = curl_error($ch);
        $out['http_code'] = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $out['total_ms'] = (int)round(((float)curl_getinfo($ch, CURLINFO_TOTAL_TIME)) * 1000);
        $out['ttfb_ms'] = (int)round(((float)curl_getinfo($ch, CURLINFO_STARTTRANSFER_TIME)) * 1000);
        $out['redirects'] = (int)curl_getinfo($ch, CURLINFO_REDIRECT_COUNT);
        $out['content_type'] = (string)curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
        $out['effective_url'] = (string)curl_getinfo($ch, CURLINFO_EFFECTIVE_URL);
        curl_close($ch);
        $parsedHeaders = $this->parseHeaders($responseHeaders);
        $out['cache_control'] = (string)($parsedHeaders['cache-control'] ?? '');
        $out['content_encoding'] = (string)($parsedHeaders['content-encoding'] ?? '');
        $out['server'] = (string)($parsedHeaders['server'] ?? '');
        $out['content_length'] = isset($parsedHeaders['content-length']) ? (int)$parsedHeaders['content-length'] : 0;
        if (is_string($body)) {
            $out['size'] = strlen($body);
            $out['body_sample'] = substr($body, 0, 300000);
        }
        $out['ok'] = $out['http_code'] >= 200 && $out['http_code'] < 400;
        return $out;
    }


    private function pageStatus(array $r, array $settings): string
    {
        if (!empty($r['ok'])) {
            $total = (int)($r['total_ms'] ?? 0);
            if ($total >= (int)$settings['critical_ms']) { return 'critical'; }
            if ($total >= (int)$settings['slow_ms']) { return 'warning'; }
            return 'ok';
        }
        // 403/429/503 на server-to-server проверке часто означает не падение страницы,
        // а блокировку самозапроса хостингом/WAF/anti-bot. Показываем предупреждение, а не
        // окончательный приговор, пока нет внешнего наблюдателя.
        if (in_array((int)($r['http_code'] ?? 0), [403, 429, 503], true) && !empty($r['diagnostic_note'])) {
            return 'warning';
        }
        return 'critical';
    }


    private function checkAssets(array $pages, array $settings): array
    {
        $home = null;
        foreach ($pages as $p) { if (($p['title'] ?? '') === 'Главная страница') { $home = $p; break; } }
        if (!$home || empty($home['body_sample'])) { return []; }
        $html = (string)$home['body_sample'];
        $assets = [];
        preg_match_all('~<link\b([^>]*?)href=["\']([^"\']+)["\']([^>]*)>~i', $html, $m1, PREG_SET_ORDER);
        preg_match_all('~<script\b([^>]*?)src=["\']([^"\']+)["\']([^>]*)>~i', $html, $m2, PREG_SET_ORDER);
        preg_match_all('~<img\b([^>]*?)src=["\']([^"\']+)["\']([^>]*)>~i', $html, $m3, PREG_SET_ORDER);
        foreach ($m1 as $m) {
            $tag = trim(($m[1] ?? '') . ' ' . ($m[3] ?? ''));
            $rel = $this->attrValue($tag, 'rel');
            $media = $this->attrValue($tag, 'media');
            $as = $this->attrValue($tag, 'as');
            $type = (stripos($rel, 'stylesheet') !== false || preg_match('~\.css(\?|$)~i', (string)$m[2])) ? 'css' : 'link';
            $renderBlocking = $type === 'css' && stripos($rel, 'stylesheet') !== false && $media !== 'print' && stripos($tag, 'disabled') === false;
            $assets[] = ['type' => $type, 'url' => (string)$m[2], 'tag_hint' => trim('rel=' . $rel . ' as=' . $as . ' media=' . $media), 'render_blocking' => $renderBlocking];
        }
        foreach ($m2 as $m) {
            $tag = trim(($m[1] ?? '') . ' ' . ($m[3] ?? ''));
            $assets[] = ['type' => 'js', 'url' => (string)$m[2], 'tag_hint' => trim((stripos($tag, 'defer') !== false ? 'defer ' : '') . (stripos($tag, 'async') !== false ? 'async' : '')), 'render_blocking' => stripos($tag, 'defer') === false && stripos($tag, 'async') === false];
        }
        foreach ($m3 as $m) {
            $tag = trim(($m[1] ?? '') . ' ' . ($m[3] ?? ''));
            $assets[] = ['type' => 'image', 'url' => (string)$m[2], 'tag_hint' => trim('loading=' . $this->attrValue($tag, 'loading')), 'render_blocking' => false];
        }
        $assets = array_slice($assets, 0, (int)$settings['asset_limit']);
        $base = $this->siteBaseUrl();
        $homeUrl = (string)$home['url'];
        foreach ($assets as &$a) {
            $a['url'] = $this->absoluteUrl((string)$a['url'], $base, $homeUrl);
            $probe = $this->httpProbe((string)$a['url'], 12);
            unset($probe['body_sample']);
            $a = array_merge($a, $probe);
            $a['risk'] = $this->assetRisks($a);
            $a['cache_hint'] = $this->assetCacheHint($a);
            $a['status'] = empty($a['ok']) ? 'critical' : (!empty($a['risk']) ? 'warning' : 'ok');
        }
        unset($a);
        return $assets;
    }

    private function checkFiles(): array
    {
        $paths = [
            'data' => $this->rootDir . '/data',
            'data/cache' => $this->rootDir . '/data/cache',
            'data/logs' => $this->rootDir . '/data/logs',
            'data/extensions' => $this->rootDir . '/data/extensions',
            'uploads' => $this->rootDir . '/uploads',
            'extensions/vendor' => $this->rootDir . '/extensions/vendor',
        ];
        $rows = [];
        foreach ($paths as $name => $path) {
            $exists = is_dir($path) || is_file($path);
            $rows[] = [
                'name' => $name,
                'path' => $path,
                'exists' => $exists,
                'readable' => $exists ? is_readable($path) : false,
                'writable' => $exists ? is_writable($path) : false,
                'size' => $exists ? $this->dirSizeSafe($path, 2500) : 0,
                'status' => !$exists ? 'critical' : ((!is_readable($path) || (str_starts_with($name, 'data') && !is_writable($path))) ? 'warning' : 'ok'),
            ];
        }
        return $rows;
    }

    private function checkDatabase(): array
    {
        $startedAt = microtime(true);
        $out = [
            'status' => 'unknown',
            'driver' => '',
            'source' => '',
            'message' => 'Прямое подключение к базе пока не проверялось.',
            'config_files' => [],
            'sqlite_files' => [],
            'failover_files' => [],
            'failover_state' => [],
            'migrations' => 0,
            'tables_checked' => 0,
            'tables_found' => [],
            'tables_missing' => [],
            'checks' => [],
            'timings' => [],
            'metrics' => [],
            'top_tables' => [],
            'slow_queries' => [],
            'latency_ms' => null,
            'connect_ms' => null,
            'select1_ms' => null,
            'total_ms' => 0,
            'database_name' => '',
            'table_prefix' => '',
            'server_version' => '',
            'server_comment' => '',
            'error' => '',
        ];

        foreach (['/data/config.php','/data/config.inc.php','/data/config.enc','/config.php','/config/database.php'] as $rel) {
            $path = $this->rootDir . $rel;
            if (is_file($path)) {
                $out['config_files'][] = ['path' => ltrim($rel, '/'), 'size' => (int)@filesize($path), 'readable' => is_readable($path), 'writable' => is_writable($path)];
            }
        }

        foreach (['/data/failover.sqlite','/data/failover.db','/data/database.sqlite','/data/db.sqlite','/data/enix.sqlite'] as $rel) {
            $path = $this->rootDir . $rel;
            if (is_file($path)) {
                $out['sqlite_files'][] = ['path' => ltrim($rel, '/'), 'size' => (int)@filesize($path), 'writable' => is_writable($path)];
            }
        }
        foreach (['/data/failover','/data/sqlite','/data/db','/data/databases'] as $relDir) {
            $dir = $this->rootDir . $relDir;
            if (!is_dir($dir)) { continue; }
            foreach (glob($dir . '/*.{sqlite,sqlite3,db}', GLOB_BRACE) ?: [] as $file) {
                $out['failover_files'][] = ['path' => $this->relativePath($file), 'size' => (int)@filesize($file), 'writable' => is_writable($file)];
            }
        }
        $out['failover_state'] = $this->readFailoverStateSummary();

        $migrationFiles = [];
        foreach (['/database/migrations','/migrations','/data/migrations','/install/migrations','/core/migrations'] as $relDir) {
            $dir = $this->rootDir . $relDir;
            if (is_dir($dir)) { $migrationFiles = array_merge($migrationFiles, glob($dir . '/*.php') ?: [], glob($dir . '/*.sql') ?: []); }
        }
        $out['migrations'] = count(array_unique($migrationFiles));

        $pdoInfo = $this->resolveDiagnosticPdo();
        if (($pdoInfo['pdo'] ?? null) instanceof \PDO) {
            try {
                /** @var \PDO $pdo */
                $pdo = $pdoInfo['pdo'];
                $driver = (string)$pdo->getAttribute(\PDO::ATTR_DRIVER_NAME);
                $out['driver'] = $driver;
                $out['source'] = (string)($pdoInfo['source'] ?? 'PDO');
                $out['connect_ms'] = $pdoInfo['connect_ms'];
                if ($out['connect_ms'] !== null) {
                    $out['timings'][] = $this->dbTimingRow('Подключение', (int)$out['connect_ms'], 300, 900, $out['source']);
                }
                $dbConfig = (array)($pdoInfo['config'] ?? []);
                $out['table_prefix'] = (string)($dbConfig['prefix'] ?? '');

                $select1 = $this->timedPdoQuery($pdo, 'SELECT 1', 'scalar');
                $out['select1_ms'] = (int)$select1['ms'];
                $out['latency_ms'] = (int)$select1['ms'];
                $out['checks'][] = ['name' => 'Отклик SELECT 1', 'value' => $select1['ms'] . ' ms', 'status' => $this->dbTimingStatus((int)$select1['ms'], 100, 500)];
                $out['timings'][] = $this->dbTimingRow('SELECT 1 / ping', (int)$select1['ms'], 100, 500, 'Минимальная проверка отклика SQL.');

                if ($driver === 'mysql') {
                    $this->fillMysqlDiagnostics($pdo, $out);
                } elseif ($driver === 'sqlite') {
                    $this->fillSqliteDiagnostics($pdo, $out);
                } else {
                    $this->fillGenericPdoDiagnostics($pdo, $out, $driver);
                }

                $tables = $this->listDatabaseTables($pdo, $driver);
                $out['tables_checked'] = count($tables);
                $important = ['users','settings','options','pages','posts','articles','categories','extensions','media','files'];
                foreach ($important as $needle) {
                    $hit = false;
                    foreach ($tables as $table) { if (stripos((string)$table, $needle) !== false) { $hit = true; $out['tables_found'][] = $table; break; } }
                    if (!$hit) { $out['tables_missing'][] = $needle; }
                }
                $out['tables_found'] = array_values(array_unique($out['tables_found']));

                $out['total_ms'] = (int)round((microtime(true) - $startedAt) * 1000);
                $out['timings'][] = $this->dbTimingRow('Полная DB-диагностика', (int)$out['total_ms'], 700, 1500, 'Сумма лёгких диагностических запросов без раскрытия паролей.');

                $maxMs = 0;
                foreach ((array)$out['timings'] as $row) { $maxMs = max($maxMs, (int)($row['ms'] ?? 0)); }
                $out['status'] = $this->dbOverallStatus($out, $maxMs);
                $out['message'] = $this->dbSummaryMessage($out);
                if (count($out['tables_missing']) >= 7 && count($tables) > 0) { $out['status'] = $out['status'] === 'ok' ? 'warning' : $out['status']; $out['message'] .= ' Часть типовых таблиц не распознана по имени.'; }
                return $out;
            } catch (Throwable $e) {
                $out['status'] = 'critical';
                $out['message'] = 'Ошибка DB-диагностики: ' . $e->getMessage();
                $out['error'] = $e->getMessage();
                $out['total_ms'] = (int)round((microtime(true) - $startedAt) * 1000);
                return $out;
            }
        }

        $out['total_ms'] = (int)round((microtime(true) - $startedAt) * 1000);
        if (!empty($pdoInfo['error'])) {
            $out['status'] = 'critical';
            $out['message'] = 'Не удалось выполнить live-проверку БД: ' . (string)$pdoInfo['error'];
            $out['error'] = (string)$pdoInfo['error'];
        } elseif ($out['config_files']) {
            $out['status'] = 'notice';
            $out['message'] = 'Конфиг базы найден, но live PDO-подключение недоступно. Проверены файлы/миграции/failover.';
        } else {
            $out['status'] = 'warning';
            $out['message'] = 'Конфиг базы не найден стандартными путями. Возможно, CMS использует другой загрузчик.';
        }
        if ($out['sqlite_files'] || $out['failover_files']) {
            $out['checks'][] = ['name' => 'SQLite/failover файлы', 'value' => (string)(count($out['sqlite_files']) + count($out['failover_files'])), 'status' => 'notice'];
        }
        if ($out['migrations'] > 0) {
            $out['checks'][] = ['name' => 'Миграции', 'value' => (string)$out['migrations'], 'status' => 'ok'];
        }
        return $out;
    }

    private function resolveDiagnosticPdo(): array
    {
        foreach (['pdo','dbh'] as $key) {
            if (isset($GLOBALS[$key]) && $GLOBALS[$key] instanceof \PDO) {
                try {
                    return ['pdo' => $GLOBALS[$key], 'source' => '$GLOBALS[' . $key . ']', 'connect_ms' => 0, 'config' => []];
                } catch (Throwable $e) {}
            }
        }

        $config = $this->config;
        $configSource = 'context';
        if (!$config) {
            $vaultFile = $this->rootDir . '/core/Core/ConfigVault.php';
            if (is_file($vaultFile)) { require_once $vaultFile; }
            if (class_exists('\\Enix\\Core\\ConfigVault')) {
                try {
                    $config = \Enix\Core\ConfigVault::load($this->rootDir . '/data');
                    $configSource = 'data/config.enc';
                } catch (Throwable $e) {
                    return ['pdo' => null, 'source' => 'config', 'connect_ms' => null, 'config' => [], 'error' => $e->getMessage()];
                }
            }
        }

        $db = $this->normalizeDatabaseConfig($config);
        $driver = strtolower((string)($db['driver'] ?? $db['type'] ?? 'mysql'));
        if ($driver === 'mysqli') { $driver = 'mysql'; }
        if (!class_exists('\\PDO')) {
            return ['pdo' => null, 'source' => $configSource, 'connect_ms' => null, 'config' => $db, 'error' => 'PHP PDO недоступен.'];
        }

        try {
            $options = [
                \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
                \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
                \PDO::ATTR_TIMEOUT => 2,
            ];
            if ($driver === 'mysql') {
                if (!in_array('mysql', \PDO::getAvailableDrivers(), true)) {
                    return ['pdo' => null, 'source' => $configSource, 'connect_ms' => null, 'config' => $db, 'error' => 'PDO mysql driver не установлен.'];
                }
                $host = (string)($db['host'] ?? 'localhost');
                $port = (int)($db['port'] ?? 3306);
                $dbname = (string)($db['database'] ?? $db['dbname'] ?? '');
                $charset = (string)($db['charset'] ?? 'utf8mb4');
                $dsn = 'mysql:host=' . $host . ';port=' . $port . ';dbname=' . $dbname . ';charset=' . $charset;
                $t0 = microtime(true);
                $pdo = new \PDO($dsn, (string)($db['username'] ?? $db['user'] ?? ''), (string)($db['password'] ?? $db['pass'] ?? ''), $options);
                $connectMs = (int)round((microtime(true) - $t0) * 1000);
                return ['pdo' => $pdo, 'source' => $configSource . ' / PDO mysql', 'connect_ms' => $connectMs, 'config' => $db];
            }
            if ($driver === 'sqlite') {
                if (!in_array('sqlite', \PDO::getAvailableDrivers(), true)) {
                    return ['pdo' => null, 'source' => $configSource, 'connect_ms' => null, 'config' => $db, 'error' => 'PDO sqlite driver не установлен.'];
                }
                $path = (string)($db['path'] ?? $db['database'] ?? $db['sqlite_path'] ?? $this->rootDir . '/data/failover/emergency.sqlite');
                $t0 = microtime(true);
                $pdo = new \PDO('sqlite:' . $path, null, null, $options);
                $connectMs = (int)round((microtime(true) - $t0) * 1000);
                return ['pdo' => $pdo, 'source' => $configSource . ' / PDO sqlite', 'connect_ms' => $connectMs, 'config' => $db];
            }
            return ['pdo' => null, 'source' => $configSource, 'connect_ms' => null, 'config' => $db, 'error' => 'Неподдерживаемый driver для live DB-диагностики: ' . $driver];
        } catch (Throwable $e) {
            return ['pdo' => null, 'source' => $configSource, 'connect_ms' => null, 'config' => $db, 'error' => $e->getMessage()];
        }
    }

    private function normalizeDatabaseConfig(array $config): array
    {
        if (isset($config['database']) && is_array($config['database'])) {
            $db = $config['database'];
            $db['driver'] = $db['driver'] ?? $db['type'] ?? ($config['db_driver'] ?? 'mysql');
            $db['prefix'] = $db['prefix'] ?? ($config['db_prefix'] ?? 'enix_');
            return $db;
        }
        return [
            'driver' => (string)($config['db_driver'] ?? $config['driver'] ?? $config['type'] ?? 'mysql'),
            'host' => (string)($config['db_host'] ?? 'localhost'),
            'port' => (int)($config['db_port'] ?? 3306),
            'database' => (string)($config['db_name'] ?? $config['dbname'] ?? ''),
            'username' => (string)($config['db_user'] ?? $config['username'] ?? 'root'),
            'password' => (string)($config['db_pass'] ?? $config['password'] ?? ''),
            'prefix' => (string)($config['db_prefix'] ?? 'enix_'),
            'charset' => (string)($config['charset'] ?? 'utf8mb4'),
            'path' => (string)($config['sqlite_path'] ?? ''),
        ];
    }

    private function timedPdoQuery(\PDO $pdo, string $sql, string $mode = 'all'): array
    {
        $t0 = microtime(true);
        $stmt = $pdo->query($sql);
        $ms = (int)round((microtime(true) - $t0) * 1000);
        if (!$stmt) { return ['ms' => $ms, 'data' => null]; }
        if ($mode === 'scalar') { return ['ms' => $ms, 'data' => $stmt->fetchColumn()]; }
        if ($mode === 'row') { return ['ms' => $ms, 'data' => $stmt->fetch(\PDO::FETCH_ASSOC) ?: []]; }
        return ['ms' => $ms, 'data' => $stmt->fetchAll(\PDO::FETCH_ASSOC) ?: []];
    }

    private function fillMysqlDiagnostics(\PDO $pdo, array &$out): void
    {
        $db = $this->timedPdoQuery($pdo, 'SELECT DATABASE()', 'scalar');
        $out['database_name'] = (string)$db['data'];
        $out['timings'][] = $this->dbTimingRow('SELECT DATABASE()', (int)$db['ms'], 100, 500, 'Определение текущей базы.');

        $ver = $this->timedPdoQuery($pdo, 'SELECT VERSION()', 'scalar');
        $out['server_version'] = (string)$ver['data'];
        $out['timings'][] = $this->dbTimingRow('SELECT VERSION()', (int)$ver['ms'], 100, 500, 'Версия MySQL/MariaDB.');

        $tables = $this->timedPdoQuery($pdo, "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE()", 'scalar');
        $out['metrics']['tables_total'] = (int)$tables['data'];
        $out['timings'][] = $this->dbTimingRow('information_schema tables count', (int)$tables['ms'], 250, 800, 'Подсчёт таблиц текущей базы.');

        $size = $this->timedPdoQuery($pdo, "SELECT COALESCE(SUM(data_length + index_length), 0) FROM information_schema.tables WHERE table_schema = DATABASE()", 'scalar');
        $out['metrics']['database_size_bytes'] = (int)$size['data'];
        $out['timings'][] = $this->dbTimingRow('Размер базы', (int)$size['ms'], 250, 900, 'Сумма data_length + index_length.');

        $top = $this->timedPdoQuery($pdo, "SELECT table_name, table_rows, data_length, index_length, (data_length + index_length) AS total_bytes FROM information_schema.tables WHERE table_schema = DATABASE() ORDER BY total_bytes DESC LIMIT 10", 'all');
        foreach ((array)$top['data'] as $row) {
            $out['top_tables'][] = [
                'name' => (string)($row['table_name'] ?? ''),
                'rows' => (int)($row['table_rows'] ?? 0),
                'data_bytes' => (int)($row['data_length'] ?? 0),
                'index_bytes' => (int)($row['index_length'] ?? 0),
                'total_bytes' => (int)($row['total_bytes'] ?? 0),
            ];
        }
        $out['timings'][] = $this->dbTimingRow('Топ таблиц по размеру', (int)$top['ms'], 300, 1000, 'Лёгкая сводка самых крупных таблиц.');

        try {
            $vars = $this->timedPdoQuery($pdo, "SHOW VARIABLES WHERE Variable_name IN ('max_connections','wait_timeout','innodb_buffer_pool_size','version_comment','character_set_server','collation_server')", 'all');
            foreach ((array)$vars['data'] as $row) { $out['metrics'][(string)$row['Variable_name']] = (string)$row['Value']; }
            if (!empty($out['metrics']['version_comment'])) { $out['server_comment'] = (string)$out['metrics']['version_comment']; }
            $out['timings'][] = $this->dbTimingRow('SHOW VARIABLES', (int)$vars['ms'], 250, 800, 'Базовые параметры сервера.');
        } catch (Throwable $e) {
            $out['checks'][] = ['name' => 'SHOW VARIABLES', 'value' => 'недоступно: ' . $e->getMessage(), 'status' => 'notice'];
        }

        try {
            $status = $this->timedPdoQuery($pdo, "SHOW STATUS WHERE Variable_name IN ('Threads_connected','Threads_running','Questions','Slow_queries','Uptime')", 'all');
            foreach ((array)$status['data'] as $row) { $out['metrics'][(string)$row['Variable_name']] = (string)$row['Value']; }
            $out['timings'][] = $this->dbTimingRow('SHOW STATUS', (int)$status['ms'], 250, 800, 'Текущее состояние MySQL.');
        } catch (Throwable $e) {
            $out['checks'][] = ['name' => 'SHOW STATUS', 'value' => 'недоступно: ' . $e->getMessage(), 'status' => 'notice'];
        }
    }

    private function fillSqliteDiagnostics(\PDO $pdo, array &$out): void
    {
        $ver = $this->timedPdoQuery($pdo, 'SELECT sqlite_version()', 'scalar');
        $out['server_version'] = (string)$ver['data'];
        $out['timings'][] = $this->dbTimingRow('sqlite_version()', (int)$ver['ms'], 100, 500, 'Версия SQLite.');
        $tables = $this->timedPdoQuery($pdo, "SELECT COUNT(*) FROM sqlite_master WHERE type='table'", 'scalar');
        $out['metrics']['tables_total'] = (int)$tables['data'];
        $out['timings'][] = $this->dbTimingRow('sqlite_master tables count', (int)$tables['ms'], 150, 600, 'Подсчёт таблиц SQLite.');
        try {
            $pageCount = $this->timedPdoQuery($pdo, 'PRAGMA page_count', 'scalar');
            $pageSize = $this->timedPdoQuery($pdo, 'PRAGMA page_size', 'scalar');
            $out['metrics']['database_size_bytes'] = (int)$pageCount['data'] * (int)$pageSize['data'];
            $out['timings'][] = $this->dbTimingRow('PRAGMA size', (int)$pageCount['ms'] + (int)$pageSize['ms'], 150, 600, 'Размер SQLite по page_count * page_size.');
        } catch (Throwable $e) {}
    }

    private function fillGenericPdoDiagnostics(\PDO $pdo, array &$out, string $driver): void
    {
        $out['checks'][] = ['name' => 'PDO driver', 'value' => $driver, 'status' => 'notice'];
        try {
            $tables = $this->timedPdoQuery($pdo, "SELECT COUNT(*) FROM information_schema.tables", 'scalar');
            $out['metrics']['tables_total'] = (int)$tables['data'];
            $out['timings'][] = $this->dbTimingRow('information_schema tables count', (int)$tables['ms'], 250, 800, 'Универсальная проверка information_schema.');
        } catch (Throwable $e) {}
    }

    private function readFailoverStateSummary(): array
    {
        $statePath = $this->rootDir . '/data/failover/state.json';
        $summary = ['state_file' => is_file($statePath), 'mode' => '', 'mirror_initialized_at' => '', 'pending_events' => null, 'conflicts' => null, 'last_error' => ''];
        if (!is_file($statePath)) { return $summary; }
        try {
            $raw = (string)@file_get_contents($statePath);
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) {
                $summary['mode'] = (string)($decoded['mode'] ?? '');
                $summary['mirror_initialized_at'] = (string)($decoded['mirror_initialized_at'] ?? '');
                $summary['pending_events'] = isset($decoded['pending_events']) ? (int)$decoded['pending_events'] : null;
                $summary['conflicts'] = isset($decoded['conflicts']) ? (int)$decoded['conflicts'] : null;
                $summary['last_error'] = (string)($decoded['last_error'] ?? '');
            }
        } catch (Throwable $e) {}
        return $summary;
    }

    private function dbTimingRow(string $name, int $ms, int $warningMs, int $criticalMs, string $note = ''): array
    {
        return ['name' => $name, 'ms' => $ms, 'status' => $this->dbTimingStatus($ms, $warningMs, $criticalMs), 'note' => $note];
    }

    private function dbTimingStatus(int $ms, int $warningMs, int $criticalMs): string
    {
        if ($ms >= $criticalMs) { return 'critical'; }
        if ($ms >= $warningMs) { return 'warning'; }
        return 'ok';
    }

    private function dbOverallStatus(array $out, int $maxMs): string
    {
        if (!empty($out['error'])) { return 'critical'; }
        if ($maxMs >= 1500 || (int)($out['select1_ms'] ?? 0) >= 700 || (int)($out['connect_ms'] ?? 0) >= 1200) { return 'critical'; }
        if ($maxMs >= 700 || (int)($out['select1_ms'] ?? 0) >= 150 || (int)($out['connect_ms'] ?? 0) >= 500) { return 'warning'; }
        return 'ok';
    }

    private function dbSummaryMessage(array $out): string
    {
        $driver = (string)($out['driver'] ?? '');
        $source = (string)($out['source'] ?? '');
        $ping = $out['select1_ms'];
        $connect = $out['connect_ms'];
        $size = isset($out['metrics']['database_size_bytes']) ? $this->formatBytes((int)$out['metrics']['database_size_bytes']) : 'н/д';
        $tables = (int)($out['metrics']['tables_total'] ?? $out['tables_checked'] ?? 0);
        $parts = [];
        $parts[] = 'Live DB-отклик: SELECT 1 = ' . (is_numeric($ping) ? ((int)$ping . ' ms') : 'н/д');
        if ($connect !== null) { $parts[] = 'подключение = ' . (int)$connect . ' ms'; }
        if ($driver !== '') { $parts[] = 'driver=' . $driver; }
        if ($source !== '') { $parts[] = 'источник=' . $source; }
        $parts[] = 'таблиц=' . $tables;
        $parts[] = 'размер=' . $size;
        return implode('; ', $parts) . '.';
    }

    private function listDatabaseTables(\PDO $pdo, string $driver): array
    {
        $tables = [];
        try {
            if ($driver === 'mysql') {
                $stmt = $pdo->query('SHOW TABLES');
                if ($stmt) { $tables = $stmt->fetchAll(\PDO::FETCH_COLUMN, 0) ?: []; }
            } elseif ($driver === 'sqlite') {
                $stmt = $pdo->query("SELECT name FROM sqlite_master WHERE type='table' ORDER BY name");
                if ($stmt) { $tables = $stmt->fetchAll(\PDO::FETCH_COLUMN, 0) ?: []; }
            } else {
                $stmt = $pdo->query("SELECT table_name FROM information_schema.tables WHERE table_schema NOT IN ('information_schema','pg_catalog')");
                if ($stmt) { $tables = $stmt->fetchAll(\PDO::FETCH_COLUMN, 0) ?: []; }
            }
        } catch (Throwable $e) {}
        return array_values(array_unique(array_map('strval', $tables)));
    }

    private function checkExtensions(): array
    {
        $rows = [];
        $base = $this->rootDir . '/extensions/vendor';
        if (!is_dir($base)) {
            return [['id' => 'extensions/vendor', 'title' => 'Каталог расширений', 'version' => '', 'status' => 'warning', 'message' => 'Каталог extensions/vendor не найден.', 'entry_ok' => false, 'data_ok' => false, 'cron' => [], 'admin_pages' => 0]];
        }
        foreach (glob($base . '/*', GLOB_ONLYDIR) ?: [] as $dir) {
            $manifestFile = $dir . '/enix-extension.json';
            $id = basename($dir);
            $row = ['id' => $id, 'title' => $id, 'version' => '', 'status' => 'notice', 'message' => 'Manifest не найден.', 'entry_ok' => false, 'data_ok' => false, 'cron' => [], 'admin_pages' => 0, 'endpoint_warnings' => []];
            if (is_file($manifestFile)) {
                $m = json_decode((string)@file_get_contents($manifestFile), true);
                if (is_array($m)) {
                    $id = (string)($m['id'] ?? $id);
                    $entry = (string)($m['entry'] ?? '');
                    $entryPath = $entry !== '' ? $dir . '/' . ltrim($entry, '/') : '';
                    $code = $entryPath !== '' && is_file($entryPath) ? (string)@file_get_contents($entryPath) : '';
                    $cron = [];
                    foreach ((array)($m['hooks'] ?? []) as $h) {
                        if (($h['type'] ?? '') === 'cron_discovery' || isset($h['endpoint'])) { $cron[] = (string)($h['endpoint'] ?? ''); }
                    }
                    foreach ($cron as $endpoint) {
                        if ($endpoint !== '' && str_starts_with($endpoint, '/') && !is_file($this->rootDir . $endpoint)) {
                            $row['endpoint_warnings'][] = 'Не найден endpoint ' . $endpoint;
                        }
                    }
                    $dataDir = $this->rootDir . '/data/extensions/' . $id;
                    $row = [
                        'id' => $id,
                        'title' => (string)($m['title'] ?? $id),
                        'version' => (string)($m['version'] ?? ''),
                        'status' => 'ok',
                        'message' => 'Расширение распознано.',
                        'entry_ok' => $entryPath !== '' && is_file($entryPath),
                        'data_ok' => is_dir($dataDir) ? is_writable($dataDir) : is_writable(dirname($dataDir)),
                        'cron' => $cron,
                        'admin_pages' => $code !== '' ? substr_count($code, 'addAdminPage') : 0,
                        'endpoint_warnings' => $row['endpoint_warnings'],
                    ];
                    if (!$row['entry_ok']) { $row['status'] = 'critical'; $row['message'] = 'Entry-файл расширения не найден: ' . $entry; }
                    elseif (!$row['data_ok']) { $row['status'] = 'warning'; $row['message'] = 'data/extensions для расширения недоступен для записи.'; }
                    elseif (!empty($row['endpoint_warnings'])) { $row['status'] = 'warning'; $row['message'] = implode('; ', $row['endpoint_warnings']); }
                } else {
                    $row['status'] = 'critical';
                    $row['message'] = 'Manifest повреждён или не JSON.';
                }
            }
            $rows[] = $row;
        }
        usort($rows, static function(array $a, array $b): int { return strcmp((string)$a['id'], (string)$b['id']); });
        return $rows;
    }

    private function checkCronCenter(): array
    {
        $out = ['installed' => false, 'status' => 'notice', 'message' => 'Cron Center не найден.', 'version' => '', 'bridge_ok' => false, 'task_all' => false, 'last_runs' => 0, 'links' => []];
        $manifest = $this->rootDir . '/extensions/vendor/enix_cron_center/enix-extension.json';
        if (is_file($manifest)) {
            $m = json_decode((string)@file_get_contents($manifest), true);
            $out['installed'] = true;
            $out['version'] = is_array($m) ? (string)($m['version'] ?? '') : '';
            $out['bridge_ok'] = is_file($this->rootDir . '/cron-center-run.php');
            $entry = $this->rootDir . '/extensions/vendor/enix_cron_center/src/EnixCronCenterExtension.php';
            $code = is_file($entry) ? (string)@file_get_contents($entry) : '';
            $out['task_all'] = $code !== '' && (str_contains($code, 'task=all') || str_contains($code, "'all'") || str_contains($code, 'runAll'));
            $runs = $this->rootDir . '/data/extensions/enix_cron_center/runs.jsonl';
            if (is_file($runs)) { $out['last_runs'] = count(file($runs, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: []); }
            $out['links']['dashboard'] = 'index.php?' . http_build_query(['page'=>'extensions','section'=>'runtime_page','extension'=>'enix_cron_center','extension_page'=>'dashboard']);
            if (!$out['bridge_ok']) { $out['status'] = 'warning'; $out['message'] = 'Cron Center установлен, но /cron-center-run.php не найден.'; }
            elseif (!$out['task_all']) { $out['status'] = 'warning'; $out['message'] = 'Cron Center найден, но общий task=all не подтверждён по коду.'; }
            else { $out['status'] = 'ok'; $out['message'] = 'Cron Center установлен, общий запуск доступен.'; }
        }
        return $out;
    }

    private function blockInventory(bool $fresh = false): array
    {
        $switches = $this->blockSwitches();

        // Opening the page must never recursively scan the entire installation.
        // A full scan is performed only by “Пересчитать блоки” or a monitor run.
        if (!$fresh) {
            $cached = $this->readJsonFileSafe($this->inventoryFile);
            if ($cached) {
                return $this->applyBlockSwitches($cached, $switches);
            }
            return $this->lightweightBlockInventory($switches);
        }

        $defs = $this->cmsBlockDefinitions();
        $out = [];
        foreach ($defs as $key => $def) {
            $scan = $this->scanCmsBlock($key, $def);
            $protected = !empty($def['protected']);
            $count = (int)$scan['count'];
            $out[$key] = [
                'key' => $key,
                'title' => (string)$def['title'],
                'description' => (string)($def['description'] ?? ''),
                'group' => (string)($def['group'] ?? $this->blockGroup((string)$key)),
                'protected' => $protected,
                'disable_mode' => (string)($def['disable_mode'] ?? ($protected ? 'protected' : 'safe_flag')),
                'disable_note' => (string)($def['disable_note'] ?? ''),
                'enabled' => !isset($switches[$key]) ? true : !empty($switches[$key]['enabled']),
                'count' => $count,
                'items' => array_slice((array)$scan['items'], 0, 140),
                'stats' => (array)$scan['stats'],
                'paths' => (array)($def['paths'] ?? []),
                'affects_menu' => !empty($def['affects_menu']),
                'affects_public' => !empty($def['affects_public']),
                'affects_cron' => !empty($def['affects_cron']) || (int)($scan['stats']['cron_endpoints'] ?? 0) > 0,
                'status' => $count > 0 ? 'ok' : (!empty($def['optional']) ? 'notice' : 'warning'),
                'updated_at' => $this->now(),
            ];
        }
        $out = $this->appendDynamicExtensionBlocks($out, $switches);
        $out = $this->sortBlockInventory($out);
        $this->writeJsonFileAtomic($this->inventoryFile, $out);
        return $out;
    }

    private function lightweightBlockInventory(array $switches): array
    {
        $out = [];
        foreach ($this->cmsBlockDefinitions() as $key => $def) {
            $items = [];
            foreach ((array)($def['paths'] ?? []) as $rel) {
                $rel = trim(str_replace('\\', '/', (string)$rel), '/');
                $path = $this->rootDir . ($rel === '' || $rel === '.' ? '' : '/' . $rel);
                if (file_exists($path)) { $items[] = $rel === '' ? '.' : $rel; }
            }
            foreach ((array)($def['patterns'] ?? []) as $pattern) {
                $matches = glob($this->rootDir . '/' . ltrim((string)$pattern, '/'), GLOB_BRACE) ?: [];
                if ($matches) { $items[] = $this->relativePath((string)reset($matches)); }
            }
            $items = array_values(array_unique(array_filter($items, static fn($v) => $v !== '')));
            $protected = !empty($def['protected']);
            $out[$key] = [
                'key' => $key,
                'title' => (string)$def['title'],
                'description' => (string)($def['description'] ?? ''),
                'group' => (string)($def['group'] ?? $this->blockGroup((string)$key)),
                'protected' => $protected,
                'disable_mode' => (string)($def['disable_mode'] ?? ($protected ? 'protected' : 'safe_flag')),
                'disable_note' => (string)($def['disable_note'] ?? ''),
                'enabled' => !isset($switches[$key]) ? true : !empty($switches[$key]['enabled']),
                'count' => count($items),
                'items' => $items,
                'stats' => [],
                'paths' => (array)($def['paths'] ?? []),
                'affects_menu' => !empty($def['affects_menu']),
                'affects_public' => !empty($def['affects_public']),
                'affects_cron' => !empty($def['affects_cron']),
                'status' => $items ? 'ok' : (!empty($def['optional']) ? 'notice' : 'warning'),
                'updated_at' => $this->now(),
                'inventory_mode' => 'lightweight',
            ];
        }
        // Extension cards are discovered from manifests only; no recursive scan.
        foreach (glob($this->rootDir . '/extensions/vendor/*/enix-extension.json') ?: [] as $manifestFile) {
            $id = basename(dirname((string)$manifestFile));
            if ($id === '' || $id === 'uptime_gate') { continue; }
            $json = json_decode((string)@file_get_contents((string)$manifestFile), true);
            $key = 'extension_' . preg_replace('~[^a-z0-9_]+~i', '_', strtolower($id));
            $out[$key] = [
                'key' => $key,
                'title' => 'EX: ' . (string)(is_array($json) ? ($json['title'] ?? $id) : $id),
                'description' => 'Установленное расширение. Полная карта файлов строится по кнопке «Пересчитать блоки».',
                'group' => 'Интеграции и EX-модули',
                'protected' => false,
                'disable_mode' => 'runtime_extension_gate',
                'disable_note' => 'Останавливает bootstrap/register расширения без удаления данных.',
                'enabled' => !isset($switches[$key]) ? true : !empty($switches[$key]['enabled']),
                'count' => 1,
                'items' => [$this->relativePath((string)$manifestFile)],
                'stats' => [],
                'paths' => ['extensions/vendor/' . $id, 'data/extensions/' . $id],
                'affects_menu' => true,
                'affects_public' => false,
                'affects_cron' => false,
                'status' => 'ok',
                'updated_at' => $this->now(),
                'inventory_mode' => 'lightweight',
            ];
        }
        return $this->sortBlockInventory($out);
    }

    private function applyBlockSwitches(array $inventory, array $switches): array
    {
        foreach ($inventory as $key => &$block) {
            if (!is_array($block)) { continue; }
            $block['enabled'] = !isset($switches[$key]) ? true : !empty($switches[$key]['enabled']);
        }
        unset($block);
        return $this->sortBlockInventory($inventory);
    }

    private function sortBlockInventory(array $out): array
    {
        uasort($out, static function(array $a, array $b): int {
            $rank = ['core'=>0,'admin'=>1,'content'=>2,'media'=>3,'templates'=>4,'verticals'=>5,'business_verticals'=>6,'forum'=>7,'communications'=>8,'integrations'=>9,'extensions'=>10,'workers_agents'=>11,'maintenance'=>12,'database_migrations'=>13,'public_endpoints'=>14];
            return ($rank[$a['key']] ?? 50) <=> ($rank[$b['key']] ?? 50) ?: strcmp((string)$a['title'], (string)$b['title']);
        });
        return $out;
    }


    private function cmsBlockDefinitions(): array
    {
        return [
            'core' => [
                'title' => 'Ядро CMS',
                'description' => 'Маршрутизация, bootstrap, базовые сервисы, конфигурация и системные классы.',
                'protected' => true,
                'disable_mode' => 'protected',
                'disable_note' => 'Нельзя отключать: без ядра админка и публичная часть не загрузятся.',
                'affects_menu' => true,
                'affects_public' => true,
                'affects_cron' => true,
                'patterns' => ['index.php','bootstrap.php','init.php','config.php','core/*.php','core/*/*.php','core/*/*/*.php','includes/*.php','includes/*/*.php','admin/index.php'],
                'paths' => ['core','includes','admin/index.php'],
                'types' => ['core'],
            ],
            'admin' => [
                'title' => 'Админ-панель и контроллеры',
                'description' => 'Контроллеры, страницы, view-слой и маршруты панели управления.',
                'protected' => true,
                'disable_mode' => 'protected',
                'disable_note' => 'Можно скрывать отдельные пункты, но общий административный слой защищён.',
                'affects_menu' => true,
                'affects_public' => false,
                'affects_cron' => false,
                'patterns' => ['admin/controllers/*.php','admin/controllers/*/*.php','admin/views/*.php','admin/views/*/*.php','admin/pages/*.php','admin/pages/*/*.php','admin/templates/*.php','admin/assets/*','admin/menu*.php','admin/includes/*.php'],
                'paths' => ['admin/controllers','admin/views','admin/pages','admin/assets'],
                'types' => ['admin_controllers','admin_views'],
            ],
            'content' => [
                'title' => 'Контент, страницы и SEO',
                'description' => 'Публикации, категории, статические страницы, комментарии, SEO, редиректы и теги.',
                'protected' => false,
                'disable_mode' => 'menu_public_cron',
                'disable_note' => 'Отключение должно скрывать меню/публичные виджеты и не удалять материалы.',
                'affects_menu' => true,
                'affects_public' => true,
                'affects_cron' => false,
                'patterns' => ['modules/content/*','modules/pages/*','modules/articles/*','modules/blog/*','modules/comments/*','modules/seo/*','admin/controllers/*Content*.php','admin/controllers/*Page*.php','admin/controllers/*Article*.php','admin/controllers/*Seo*.php','admin/views/*content*/*','admin/views/*page*/*','admin/views/*article*/*','templates/*/views/content*','templates/*/views/page*'],
                'paths' => ['modules/content','modules/pages','modules/articles','modules/comments'],
                'keywords' => ['article','articles','content','page','pages','category','categories','comment','seo','redirect','tag'],
            ],
            'media' => [
                'title' => 'Медиа, загрузки и галереи',
                'description' => 'Media Center, загрузки, изображения, видео, галереи и медиаплееры.',
                'protected' => false,
                'disable_mode' => 'menu_public_cron',
                'disable_note' => 'Отключать только функционал, файлы uploads и записи не удалять.',
                'affects_menu' => true,
                'affects_public' => true,
                'affects_cron' => false,
                'patterns' => ['uploads','uploads/*','data/media','data/media/*','modules/media/*','modules/gallery/*','modules/video/*','admin/controllers/*Media*.php','admin/controllers/*Upload*.php','admin/views/*media*/*','extensions/vendor/*media*/enix-extension.json'],
                'paths' => ['uploads','data/media','modules/media'],
                'keywords' => ['media','upload','uploads','image','images','gallery','video','m3u','player','banner'],
            ],
            'templates' => [
                'title' => 'Шаблоны и визуальный слой',
                'description' => 'Активные шаблоны, конструктор, email-шаблоны, ассеты и вертикальный дизайн.',
                'protected' => false,
                'disable_mode' => 'menu_only',
                'disable_note' => 'Обычно скрывается управление шаблонами, а активный шаблон продолжает работать.',
                'affects_menu' => true,
                'affects_public' => true,
                'affects_cron' => false,
                'patterns' => ['templates/*','templates/*/*','themes/*','themes/*/*','admin/controllers/*Template*.php','admin/views/*template*/*','data/templates/*','assets/*','public/assets/*'],
                'paths' => ['templates','themes','assets','public/assets'],
                'keywords' => ['template','templates','theme','themes','layout','design','asset','css','js'],
            ],
            'verticals' => [
                'title' => 'Центр вертикалей',
                'description' => 'Системное управление вертикалями: монитор, операции, аудит, уведомления и справка.',
                'protected' => false,
                'disable_mode' => 'menu_public_cron',
                'disable_note' => 'Большой выключатель вертикалей: скрывает управление и исключает проверки/cron, данные не удаляет.',
                'affects_menu' => true,
                'affects_public' => true,
                'affects_cron' => true,
                'patterns' => ['verticals/*','verticals/*/*','data/verticals/*','admin/controllers/*Vertical*.php','admin/views/*vertical*/*','modules/verticals/*'],
                'paths' => ['verticals','data/verticals','modules/verticals'],
                'keywords' => ['vertical','verticals'],
            ],
            'business_verticals' => [
                'title' => 'Бизнес-вертикали',
                'description' => 'КиноКаталог, недвижимость, вакансии, клиника, ресторан, отель, портфолио и другие прикладные разделы.',
                'protected' => false,
                'disable_mode' => 'menu_public_cron',
                'disable_note' => 'Каждая вертикаль должна отключаться без удаления таблиц и файлов.',
                'affects_menu' => true,
                'affects_public' => true,
                'affects_cron' => true,
                'patterns' => ['modules/cinema/*','modules/realty/*','modules/portfolio/*','modules/school/*','modules/medical/*','modules/hotel/*','modules/restaurant/*','modules/auto*/*','modules/jobs/*','modules/company*/*','modules/knowledge*/*','modules/charity/*','modules/sport*/*','modules/crypto*/*','modules/status*/*','admin/controllers/*Cinema*.php','admin/controllers/*Realty*.php','admin/controllers/*Portfolio*.php','admin/controllers/*Job*.php','admin/views/*cinema*/*','admin/views/*realty*/*','templates/*/*cinema*','templates/*/*realty*'],
                'paths' => ['modules/cinema','modules/realty','modules/portfolio','modules/jobs'],
                'keywords' => ['cinema','movie','realty','estate','portfolio','school','medical','hotel','restaurant','auto','jobs','vacancy','company','knowledge','charity','sport','crypto','status','m3u'],
                'optional' => true,
            ],
            'forum' => [
                'title' => 'Форум',
                'description' => 'Разделы, темы, сообщения, модерация, жалобы, вложения, опросы, ранги и настройки форума.',
                'protected' => false,
                'disable_mode' => 'menu_public_cron',
                'disable_note' => 'Отключение форума скрывает меню/публичные маршруты и maintenance, данные не удаляет.',
                'affects_menu' => true,
                'affects_public' => true,
                'affects_cron' => true,
                'patterns' => ['forum/*','forum/*/*','modules/forum/*','modules/forum/*/*','admin/controllers/*Forum*.php','admin/views/*forum*/*','templates/*/*forum*'],
                'paths' => ['forum','modules/forum'],
                'keywords' => ['forum','topic','topics','thread','threads','post','posts','moderation','poll','rank','ban','warning'],
                'optional' => true,
            ],
            'communications' => [
                'title' => 'Коммуникации',
                'description' => 'Email-центр, рассылки, сообщения, уведомления, Telegram и поддержка.',
                'protected' => false,
                'disable_mode' => 'menu_cron',
                'disable_note' => 'Отключение должно убирать меню и задачи отправки/импорта, не трогая очереди и историю.',
                'affects_menu' => true,
                'affects_public' => false,
                'affects_cron' => true,
                'patterns' => ['modules/email*/*','modules/mail*/*','modules/newsletter*/*','modules/messages/*','modules/telegram*/*','modules/support/*','admin/controllers/*Email*.php','admin/controllers/*Mail*.php','admin/controllers/*Newsletter*.php','admin/controllers/*Message*.php','admin/views/*email*/*','admin/views/*mail*/*','admin/views/*newsletter*/*'],
                'paths' => ['modules/email','modules/newsletter','modules/messages','modules/support'],
                'keywords' => ['email','mail','newsletter','message','messages','telegram','notification','support'],
                'optional' => true,
            ],
            'integrations' => [
                'title' => 'Интеграции и внешние сервисы',
                'description' => 'Cloud Sync, Cloudflare, RSS, OAuth, внешние API и импортёры.',
                'protected' => false,
                'disable_mode' => 'menu_cron',
                'disable_note' => 'Если интеграция выключена, её cron-задачи должны исключаться из общего запуска.',
                'affects_menu' => true,
                'affects_public' => false,
                'affects_cron' => true,
                'patterns' => ['integrations/*','integrations/*/*','modules/rss*/*','modules/oauth*/*','modules/cloud*/*','admin/controllers/*Integration*.php','admin/controllers/*Cloud*.php','admin/controllers/*Rss*.php','admin/views/*integration*/*','admin/views/*cloud*/*','admin/views/*rss*/*'],
                'paths' => ['integrations','modules/rss','modules/cloud'],
                'keywords' => ['integration','cloud','cloudflare','rss','oauth','api','sync','backup','import'],
            ],
            'extensions' => [
                'title' => 'Центр расширений и EX-модули',
                'description' => 'Центр расширений, установленные EX, manifest, runtime-страницы и endpoint-ы расширений.',
                'protected' => true,
                'disable_mode' => 'protected',
                'disable_note' => 'Центр расширений защищён. Отдельные EX можно отключать их штатным механизмом.',
                'affects_menu' => true,
                'affects_public' => false,
                'affects_cron' => true,
                'patterns' => ['extensions/vendor/*/enix-extension.json','extensions/vendor/*/src/*.php','extensions/vendor/*/cron/*.php','extensions/vendor/*/assets/*','data/extensions/*'],
                'paths' => ['extensions/vendor','data/extensions'],
                'keywords' => ['extension','extensions','enix-extension'],
            ],
            'workers_agents' => [
                'title' => 'Workers и агенты',
                'description' => 'Фоновые обработчики, агенты, очереди, системные задания и служебные скрипты.',
                'protected' => false,
                'disable_mode' => 'cron_only',
                'disable_note' => 'Отключение должно исключать фоновые задачи, не ломая ручные страницы админки.',
                'affects_menu' => false,
                'affects_public' => false,
                'affects_cron' => true,
                'patterns' => ['workers/*','workers/*/*','agents/*','agents/*/*','cron/*','cron/*/*','jobs/*','jobs/*/*','queue/*','queue/*/*','bin/*','scripts/*'],
                'paths' => ['workers','agents','cron','jobs','queue','bin','scripts'],
                'keywords' => ['worker','workers','agent','agents','cron','job','jobs','queue'],
                'optional' => true,
            ],
            'maintenance' => [
                'title' => 'Обслуживание и безопасность',
                'description' => 'Обновления, резервные копии, журналы, диагностика, восстановление, failover и reset.',
                'protected' => false,
                'disable_mode' => 'menu_only',
                'disable_note' => 'Опасные инструменты лучше скрывать из меню, но не удалять и не отключать логи полностью.',
                'affects_menu' => true,
                'affects_public' => false,
                'affects_cron' => true,
                'patterns' => ['admin/controllers/*Util*.php','admin/controllers/*Maintenance*.php','admin/controllers/*Update*.php','admin/controllers/*Backup*.php','admin/controllers/*Security*.php','admin/controllers/*Log*.php','admin/views/*util*/*','admin/views/*maintenance*/*','admin/views/*update*/*','admin/views/*backup*/*','data/logs','data/backups','data/cache','data/failover*'],
                'paths' => ['data/logs','data/backups','data/cache'],
                'keywords' => ['utility','utilities','maintenance','backup','update','security','log','logs','failover','reset','restore','diagnostic'],
            ],
            'database_migrations' => [
                'title' => 'База данных и миграции',
                'description' => 'Миграционные файлы, схемы, Operational SQLite failover, SQL-скрипты и обслуживание БД.',
                'protected' => true,
                'disable_mode' => 'protected',
                'disable_note' => 'Миграции и DB-слой нельзя отключать ползунком.',
                'affects_menu' => false,
                'affects_public' => true,
                'affects_cron' => true,
                'patterns' => ['migrations/*.php','migrations/*.sql','migrations/*/*.php','database/*.php','database/*.sql','db/*.php','db/*.sql','sql/*.sql','data/*.sqlite','data/*.db','data/failover*'],
                'paths' => ['migrations','database','db','sql','data'],
                'keywords' => ['migration','migrations','database','db','sql','sqlite','mysql','pdo'],
                'optional' => true,
            ],
            'public_endpoints' => [
                'title' => 'Публичные endpoint-ы',
                'description' => 'Корневые PHP endpoint-ы, XML/robots/sitemap и служебные публичные мосты.',
                'protected' => false,
                'disable_mode' => 'endpoint_guard',
                'disable_note' => 'Отключение должно быть точечным: нельзя закрывать index.php и системные мосты без проверки.',
                'affects_menu' => false,
                'affects_public' => true,
                'affects_cron' => true,
                'patterns' => ['*.php','*.xml','robots.txt','sitemap.xml'],
                'paths' => ['.'],
                'keywords' => ['endpoint','public'],
            ],
        ];
    }

    private function scanCmsBlock(string $key, array $def): array
    {
        $items = [];
        $stats = ['files' => 0, 'dirs' => 0, 'php' => 0, 'controllers' => 0, 'views' => 0, 'templates' => 0, 'extensions' => 0, 'workers' => 0, 'agents' => 0, 'migrations' => 0, 'cron_endpoints' => 0, 'public_endpoints' => 0, 'assets' => 0, 'data_dirs' => 0];

        foreach ((array)($def['patterns'] ?? []) as $pattern) {
            foreach ($this->globRelative((string)$pattern) as $rel) {
                $this->addCmsBlockItem($items, $stats, $rel);
            }
        }

        foreach ((array)($def['paths'] ?? []) as $relDir) {
            foreach ($this->scanPathRelative((string)$relDir, (array)($def['keywords'] ?? []), 160) as $rel) {
                $this->addCmsBlockItem($items, $stats, $rel);
            }
        }

        if ($key === 'extensions') {
            foreach ($this->discoverExtensionItems() as $rel) { $this->addCmsBlockItem($items, $stats, $rel); }
        }
        if ($key === 'public_endpoints') {
            foreach ($this->discoverPublicEndpointItems() as $rel) { $this->addCmsBlockItem($items, $stats, $rel); }
        }
        if ($key === 'business_verticals') {
            foreach ($this->discoverBusinessVerticalItems() as $rel) { $this->addCmsBlockItem($items, $stats, $rel); }
        }

        $items = array_values(array_unique($items));
        sort($items, SORT_NATURAL | SORT_FLAG_CASE);
        return ['items' => $items, 'stats' => $stats, 'count' => count($items)];
    }

    private function globRelative(string $pattern): array
    {
        $pattern = ltrim(str_replace('\\', '/', $pattern), '/');
        $matches = glob($this->rootDir . '/' . $pattern, GLOB_BRACE) ?: [];
        $out = [];
        foreach ($matches as $p) {
            $out[] = $this->relativePath((string)$p);
        }
        return array_values(array_unique($out));
    }

    private function scanPathRelative(string $relPath, array $keywords = [], int $limit = 120): array
    {
        $relPath = trim(str_replace('\\', '/', $relPath), '/');
        if ($relPath === '.') { $relPath = ''; }
        $path = $this->rootDir . ($relPath !== '' ? '/' . $relPath : '');
        if (!file_exists($path)) { return []; }
        if (is_file($path)) { return [$this->relativePath($path)]; }
        $out = [];
        try {
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($path, \FilesystemIterator::SKIP_DOTS));
            foreach ($it as $f) {
                $rel = $this->relativePath((string)$f->getPathname());
                if ($this->isHiddenOrRuntimePath($rel)) { continue; }
                if ($keywords && !$this->matchesKeywords($rel, $keywords)) { continue; }
                $out[] = $rel;
                if (count($out) >= $limit) { break; }
            }
        } catch (Throwable $e) {
            $this->log('block_scan_error', ['path' => $relPath, 'error' => $e->getMessage()]);
        }
        return array_values(array_unique($out));
    }

    private function addCmsBlockItem(array &$items, array &$stats, string $rel): void
    {
        $rel = trim(str_replace('\\', '/', $rel), '/');
        if ($rel === '' || $this->isHiddenOrRuntimePath($rel)) { return; }
        if (in_array($rel, $items, true)) { return; }
        $items[] = $rel;
        $abs = $this->rootDir . '/' . $rel;
        $isDir = is_dir($abs);
        if ($isDir) { $stats['dirs']++; } else { $stats['files']++; }
        if (!$isDir && preg_match('~\.php$~i', $rel)) { $stats['php']++; }
        if (preg_match('~(^|/)controllers?/|Controller\.php$~i', $rel)) { $stats['controllers']++; }
        if (preg_match('~(^|/)views?/|(^|/)pages?/|\.phtml$|\.tpl$|\.blade\.php$~i', $rel)) { $stats['views']++; }
        if (preg_match('~(^|/)templates?/|(^|/)themes?/|template|theme~i', $rel)) { $stats['templates']++; }
        if (preg_match('~(^|/)extensions/vendor/[^/]+~i', $rel)) { $stats['extensions']++; }
        if (preg_match('~(^|/)workers?/|worker~i', $rel)) { $stats['workers']++; }
        if (preg_match('~(^|/)agents?/|agent~i', $rel)) { $stats['agents']++; }
        if (preg_match('~(^|/)migrations?/|\.sql$|migration~i', $rel)) { $stats['migrations']++; }
        if (preg_match('~(^|/)cron/|cron|health-cron\.php|run\.php$~i', $rel)) { $stats['cron_endpoints']++; }
        if (preg_match('~^[^/]+\.php$|robots\.txt$|sitemap\.xml$|\.xml$~i', $rel)) { $stats['public_endpoints']++; }
        if (preg_match('~\.(css|js|png|jpg|jpeg|gif|webp|avif|svg|ico)$~i', $rel)) { $stats['assets']++; }
        if (preg_match('~^data/~i', $rel)) { $stats['data_dirs']++; }
    }

    private function appendDynamicExtensionBlocks(array $out, array $switches): array
    {
        $vendor = $this->rootDir . '/extensions/vendor';
        if (!is_dir($vendor)) { return $out; }
        foreach (glob($vendor . '/*/enix-extension.json') ?: [] as $manifestFile) {
            $dir = dirname((string)$manifestFile);
            $id = basename($dir);
            if ($id === '' || $id === 'uptime_gate') { continue; }
            $json = json_decode((string)@file_get_contents((string)$manifestFile), true);
            $title = is_array($json) ? (string)($json['title'] ?? $id) : $id;
            $version = is_array($json) ? (string)($json['version'] ?? '') : '';
            $key = 'extension_' . preg_replace('~[^a-z0-9_]+~i', '_', strtolower($id));
            $items = [];
            $stats = ['files' => 0, 'dirs' => 0, 'php' => 0, 'controllers' => 0, 'views' => 0, 'templates' => 0, 'extensions' => 0, 'workers' => 0, 'agents' => 0, 'migrations' => 0, 'cron_endpoints' => 0, 'public_endpoints' => 0, 'assets' => 0, 'data_dirs' => 0];
            foreach ($this->scanPathRelative('extensions/vendor/' . $id, [], 120) as $rel) { $this->addCmsBlockItem($items, $stats, $rel); }
            foreach ($this->scanPathRelative('data/extensions/' . $id, [], 60) as $rel) { $this->addCmsBlockItem($items, $stats, $rel); }
            $enabled = !isset($switches[$key]) ? true : !empty($switches[$key]['enabled']);
            $out[$key] = [
                'key' => $key,
                'title' => 'EX: ' . $title . ($version !== '' ? ' ' . $version : ''),
                'description' => 'Отдельное установленное расширение. При отключении через Uptime Gate bootstrap/register EX-модуля пропускается до require_once, данные не удаляются.',
                'group' => 'Интеграции и EX-модули',
                'protected' => false,
                'disable_mode' => 'runtime_extension_gate',
                'disable_note' => 'Системный Uptime Gate останавливает загрузку EX через ExtensionRuntime до bootstrap/register.',
                'enabled' => $enabled,
                'count' => count($items),
                'items' => array_slice(array_values(array_unique($items)), 0, 120),
                'stats' => $stats,
                'paths' => ['extensions/vendor/' . $id, 'data/extensions/' . $id],
                'affects_menu' => true,
                'affects_public' => (int)$stats['public_endpoints'] > 0,
                'affects_cron' => (int)$stats['cron_endpoints'] > 0,
                'status' => count($items) > 0 ? 'ok' : 'notice',
                'updated_at' => $this->now(),
            ];
        }
        return $out;
    }

    private function discoverExtensionItems(): array
    {
        $out = [];
        foreach (glob($this->rootDir . '/extensions/vendor/*/enix-extension.json') ?: [] as $manifestFile) {
            $rel = $this->relativePath((string)$manifestFile);
            $out[] = $rel;
            $dir = dirname($rel);
            foreach (['src','cron','assets'] as $sub) {
                foreach ($this->scanPathRelative($dir . '/' . $sub, [], 40) as $item) { $out[] = $item; }
            }
        }
        return array_values(array_unique($out));
    }

    private function discoverPublicEndpointItems(): array
    {
        $out = [];
        foreach (glob($this->rootDir . '/*') ?: [] as $p) {
            $rel = $this->relativePath((string)$p);
            if (is_dir((string)$p)) { continue; }
            if (preg_match('~\.(php|xml|txt)$~i', $rel)) { $out[] = $rel; }
        }
        return array_values(array_unique($out));
    }

    private function discoverBusinessVerticalItems(): array
    {
        $keys = ['cinema','movie','realty','estate','portfolio','school','medical','hotel','restaurant','auto','jobs','vacancy','company','knowledge','charity','sport','crypto','status','m3u'];
        $roots = ['modules','verticals','templates','admin/controllers','admin/views'];
        $out = [];
        foreach ($roots as $root) {
            foreach ($this->scanPathRelative($root, $keys, 180) as $rel) { $out[] = $rel; }
        }
        return array_values(array_unique($out));
    }

    private function relativePath(string $path): string
    {
        $path = str_replace('\\', '/', $path);
        $root = rtrim($this->rootDir, '/') . '/';
        if (str_starts_with($path, $root)) { return ltrim(substr($path, strlen($root)), '/'); }
        return ltrim($path, '/');
    }

    private function isHiddenOrRuntimePath(string $rel): bool
    {
        $rel = trim(str_replace('\\', '/', $rel), '/');
        if ($rel === '') { return true; }
        if (preg_match('~(^|/)\.git(/|$)|(^|/)node_modules(/|$)|(^|/)vendor(/|$)|(^|/)\.idea(/|$)~i', $rel)) { return true; }
        if (preg_match('~^data/(cache|logs|backups|updates|tmp|sessions)(/|$)~i', $rel)) { return true; }
        if (preg_match('~\.(zip|tar|gz|tgz|bak|tmp|log)$~i', $rel)) { return true; }
        return false;
    }

    private function matchesKeywords(string $rel, array $keywords): bool
    {
        if (!$keywords) { return true; }
        $hay = strtolower(str_replace(['-', '.', '/'], '_', $rel));
        foreach ($keywords as $kw) {
            $kw = strtolower((string)$kw);
            if ($kw !== '' && str_contains($hay, $kw)) { return true; }
        }
        return false;
    }

    private function detectSlowSpots(array $report, array $settings): array
    {
        $spots = [];
        $assetSummary = $this->assetSummary((array)($report['assets'] ?? []));

        foreach ((array)($report['pages'] ?? []) as $p) {
            $spot = $this->diagnosePageSpot($p, $assetSummary, $settings);
            if ($spot !== null) { $spots[] = $spot; }
        }

        if ((int)$assetSummary['broken_css'] > 0) {
            $spots[] = [
                'level' => 'critical',
                'place' => 'CSS активного шаблона',
                'type' => 'assets',
                'culprit' => 'битые CSS / неправильные пути assets',
                'time_ms' => (int)$assetSummary['slowest_ms'],
                'reason' => 'Найдены CSS-файлы, которые не загрузились. Это прямой кандидат на эффект “голая страница без стилей”.',
                'evidence' => ['Битых CSS: ' . (int)$assetSummary['broken_css'], 'Всего CSS проверено: ' . (int)$assetSummary['css'], 'Самый медленный ассет: ' . (int)$assetSummary['slowest_ms'] . ' ms'],
                'advice' => 'Проверить пути шаблона, сборку assets, .htaccess и публикацию CSS-файлов. После исправления пересобрать/очистить кэш.'
            ];
        } elseif ((int)$assetSummary['render_blocking_slow'] > 0) {
            $spots[] = [
                'level' => 'warning',
                'place' => 'Render-blocking CSS/JS',
                'type' => 'assets',
                'culprit' => 'ассеты блокируют отрисовку',
                'time_ms' => (int)$assetSummary['slowest_ms'],
                'reason' => 'Есть CSS/JS без defer/async или stylesheet, который грузится медленно и может задерживать применение интерфейса.',
                'evidence' => ['Медленных блокирующих ассетов: ' . (int)$assetSummary['render_blocking_slow'], 'Медленных ассетов всего: ' . (int)$assetSummary['slow_assets']],
                'advice' => 'Критический CSS держать локально и лёгким, второстепенные JS перевести на defer, тяжёлые изображения вынести из первого экрана.'
            ];
        }

        if ((int)$assetSummary['heavy_images'] > 0) {
            $spots[] = [
                'level' => 'warning',
                'place' => 'Изображения главной',
                'type' => 'image',
                'culprit' => 'тяжёлые изображения',
                'time_ms' => (int)$assetSummary['slowest_ms'],
                'reason' => 'Найдены изображения больше 1 MB. Они могут создавать ощущение тормоза даже при нормальной работе PHP и базы.',
                'evidence' => ['Тяжёлых изображений: ' . (int)$assetSummary['heavy_images'], 'Изображений проверено: ' . (int)$assetSummary['images']],
                'advice' => 'Сжать изображения, включить WebP/AVIF, lazy-loading для не первого экрана и проверить размеры в Media Center.'
            ];
        }

        foreach ((array)($report['assets'] ?? []) as $a) {
            if (($a['status'] ?? '') !== 'ok') {
                $risks = (array)($a['risk'] ?? []);
                $spots[] = [
                    'level' => ($a['status'] === 'critical' ? 'critical' : 'warning'),
                    'place' => (string)$a['url'],
                    'type' => (string)$a['type'],
                    'culprit' => empty($a['ok']) ? 'битый ассет' : 'медленный/тяжёлый ассет',
                    'time_ms' => (int)$a['total_ms'],
                    'reason' => empty($a['ok']) ? 'Ассет не загрузился: HTTP ' . (int)$a['http_code'] : implode('; ', $risks),
                    'evidence' => ['HTTP: ' . (int)$a['http_code'], 'Время: ' . (int)$a['total_ms'] . ' ms', 'Размер: ' . $this->formatBytes((int)$a['size']), 'Cache: ' . (string)($a['cache_hint'] ?? '')],
                    'advice' => 'Проверить путь, кэш, сжатие, размер файла и правила отдачи assets.'
                ];
            }
        }
        foreach ((array)($report['files'] ?? []) as $f) {
            if (($f['status'] ?? '') !== 'ok') {
                $spots[] = ['level' => ($f['status'] === 'critical' ? 'critical' : 'warning'), 'place' => (string)$f['name'], 'type' => 'files', 'culprit' => 'права/папки CMS', 'time_ms' => 0, 'reason' => 'Проблема прав или отсутствует папка.', 'evidence' => ['exists=' . (!empty($f['exists']) ? 'yes' : 'no'), 'readable=' . (!empty($f['readable']) ? 'yes' : 'no'), 'writable=' . (!empty($f['writable']) ? 'yes' : 'no')], 'advice' => 'Проверить права на папку и владельца файлов.'];
            }
        }
        if (($report['database']['status'] ?? '') === 'critical') {
            $spots[] = ['level' => 'critical', 'place' => 'База данных', 'type' => 'database', 'culprit' => 'БД / PDO', 'time_ms' => 0, 'reason' => (string)$report['database']['message'], 'evidence' => ['driver=' . (string)($report['database']['driver'] ?? ''), 'status=critical'], 'advice' => 'Проверить подключение MySQL/SQLite и конфиг CMS.'];
        } elseif (($report['database']['status'] ?? '') === 'unknown') {
            $spots[] = ['level' => 'notice', 'place' => 'База данных', 'type' => 'database', 'culprit' => 'адаптер БД не передан в EX-runtime', 'time_ms' => 0, 'reason' => (string)$report['database']['message'], 'evidence' => ['Прямой PDO не найден в $GLOBALS'], 'advice' => 'Для глубокой DB-диагностики на следующем этапе подключить адаптер ядра CMS.'];
        }
        usort($spots, static function(array $a, array $b): int {
            $rank = ['critical' => 0, 'warning' => 1, 'notice' => 2, 'ok' => 3];
            return ($rank[$a['level'] ?? 'notice'] ?? 9) <=> ($rank[$b['level'] ?? 'notice'] ?? 9) ?: ((int)($b['time_ms'] ?? 0) <=> (int)($a['time_ms'] ?? 0));
        });
        return $spots;
    }


    private function diagnosePageSpot(array $p, array $assetSummary, array $settings): ?array
    {
        $status = (string)($p['status'] ?? '');
        if ($status === 'ok') { return null; }
        $http = (int)($p['http_code'] ?? 0);
        $first = (int)($p['first_http_code'] ?? 0);
        $total = (int)($p['total_ms'] ?? 0);
        $ttfb = (int)($p['ttfb_ms'] ?? 0);
        $size = (int)($p['size'] ?? 0);
        $evidence = ['HTTP: ' . $http, 'TTFB: ' . $ttfb . ' ms', 'Total: ' . $total . ' ms', 'Размер HTML: ' . $this->formatBytes($size)];
        if ($first > 0 && $first !== $http) { $evidence[] = 'Первичный HTTP: ' . $first; }
        if (!empty($p['diagnostic_note'])) {
            return [
                'level' => $status === 'critical' ? 'critical' : 'warning',
                'place' => (string)($p['title'] ?? 'Страница'),
                'type' => 'probe',
                'culprit' => 'WAF / anti-bot / loopback-проверка',
                'time_ms' => $total,
                'reason' => (string)$p['diagnostic_note'],
                'evidence' => $evidence,
                'advice' => 'Не считать страницу сломанной только по server-probe. Проверить WAF/Cloudflare/anti-bot/лимиты самозапросов и сравнить с обычным браузером.'
            ];
        }
        if ($http >= 500) {
            return ['level' => 'critical', 'place' => (string)($p['title'] ?? 'Страница'), 'type' => 'page', 'culprit' => 'PHP/ядро/шаблон/БД на стороне сервера', 'time_ms' => $total, 'reason' => 'Страница вернула серверную ошибку HTTP ' . $http . '.', 'evidence' => $evidence, 'advice' => 'Проверить error_log, последние изменения шаблона, расширения и подключение БД.'];
        }
        if ($http === 404) {
            return ['level' => 'critical', 'place' => (string)($p['title'] ?? 'Страница'), 'type' => 'route', 'culprit' => 'маршрут / rewrite / удалённая страница', 'time_ms' => $total, 'reason' => 'Страница не найдена.', 'evidence' => $evidence, 'advice' => 'Проверить маршрутизацию, .htaccess, публикацию страницы и правильность URL.'];
        }
        if ($http === 403) {
            return ['level' => 'warning', 'place' => (string)($p['title'] ?? 'Страница'), 'type' => 'access', 'culprit' => 'права доступа / WAF / закрытая зона', 'time_ms' => $total, 'reason' => 'Страница вернула 403.', 'evidence' => $evidence, 'advice' => 'Проверить права, защиту админки, WAF и необходимость авторизации.'];
        }
        if ($total >= (int)$settings['slow_ms']) {
            $delta = max(0, $total - $ttfb);
            if ($ttfb >= (int)round($total * 0.70)) {
                return ['level' => $status === 'critical' ? 'critical' : 'warning', 'place' => (string)($p['title'] ?? 'Страница'), 'type' => 'server_ttfb', 'culprit' => 'серверная часть: ядро / контроллер / БД / внешний API', 'time_ms' => $total, 'reason' => 'Основная задержка приходится на TTFB. Значит браузер ждёт ответ от PHP/CMS.', 'evidence' => array_merge($evidence, ['Доля TTFB: ~' . (int)round(($ttfb / max(1, $total)) * 100) . '%']), 'advice' => 'Смотреть PHP error_log, запросы к БД, кэш, тяжёлый контроллер или внешний API.'];
            }
            if ((int)$assetSummary['issues'] > 0) {
                return ['level' => $status === 'critical' ? 'critical' : 'warning', 'place' => (string)($p['title'] ?? 'Страница'), 'type' => 'frontend_assets', 'culprit' => 'шаблон / CSS / JS / изображения', 'time_ms' => $total, 'reason' => 'HTML приходит быстрее, чем общий отклик, и при этом найдены проблемы в ассетах.', 'evidence' => array_merge($evidence, ['Задержка после TTFB: ' . $delta . ' ms', 'Проблемных ассетов: ' . (int)$assetSummary['issues']]), 'advice' => 'Проверить вкладку “Ассеты”: битые CSS/JS/images, тяжёлые изображения, блокирующие ресурсы.'];
            }
            if ($size > 524288) {
                return ['level' => 'warning', 'place' => (string)($p['title'] ?? 'Страница'), 'type' => 'html_size', 'culprit' => 'слишком большой HTML / шаблон', 'time_ms' => $total, 'reason' => 'HTML-ответ большой и может тормозить первый вывод.', 'evidence' => $evidence, 'advice' => 'Уменьшить объём HTML, убрать лишние блоки с первого экрана, включить кэширование.'];
            }
            return ['level' => $status === 'critical' ? 'critical' : 'warning', 'place' => (string)($p['title'] ?? 'Страница'), 'type' => 'page_slow', 'culprit' => 'смешанная задержка: сервер + сеть + шаблон', 'time_ms' => $total, 'reason' => 'Страница отвечает медленнее установленного порога.', 'evidence' => array_merge($evidence, ['Задержка после TTFB: ' . $delta . ' ms']), 'advice' => 'Сравнить TTFB и assets: если TTFB растёт — сервер/БД; если assets — шаблон/ресурсы.'];
        }
        return null;
    }

    private function assetSummary(array $assets): array
    {
        $s = ['total' => count($assets), 'css' => 0, 'js' => 0, 'images' => 0, 'broken' => 0, 'broken_css' => 0, 'broken_js' => 0, 'broken_images' => 0, 'slow_assets' => 0, 'heavy_images' => 0, 'render_blocking_slow' => 0, 'slowest_ms' => 0, 'issues' => 0];
        foreach ($assets as $a) {
            $type = (string)($a['type'] ?? '');
            if ($type === 'css') { $s['css']++; }
            elseif ($type === 'js') { $s['js']++; }
            elseif ($type === 'image') { $s['images']++; }
            $ms = (int)($a['total_ms'] ?? 0); $s['slowest_ms'] = max($s['slowest_ms'], $ms);
            if (empty($a['ok'])) {
                $s['broken']++;
                if ($type === 'css') { $s['broken_css']++; }
                elseif ($type === 'js') { $s['broken_js']++; }
                elseif ($type === 'image') { $s['broken_images']++; }
            }
            if ($ms > 1200) { $s['slow_assets']++; }
            if ($type === 'image' && (int)($a['size'] ?? 0) > 1048576) { $s['heavy_images']++; }
            if (!empty($a['render_blocking']) && $ms > 500) { $s['render_blocking_slow']++; }
        }
        $s['issues'] = $s['broken'] + $s['slow_assets'] + $s['heavy_images'] + $s['render_blocking_slow'];
        return $s;
    }

    private function assetRisks(array $a): array
    {
        $risks = [];
        $type = (string)($a['type'] ?? '');
        $size = (int)($a['size'] ?? 0);
        $ms = (int)($a['total_ms'] ?? 0);
        if (empty($a['ok'])) { $risks[] = 'не загрузился'; return $risks; }
        if ($ms > 1200) { $risks[] = 'медленный: ' . $ms . ' ms'; }
        if ($type === 'image' && $size > 1048576) { $risks[] = 'тяжёлая картинка: ' . $this->formatBytes($size); }
        if (in_array($type, ['css','js'], true) && $size > 524288) { $risks[] = 'тяжёлый ' . strtoupper($type) . ': ' . $this->formatBytes($size); }
        if (!empty($a['render_blocking']) && $ms > 500) { $risks[] = 'блокирует отрисовку'; }
        if ($this->assetCacheHint($a) === 'кэш слабый' && in_array($type, ['css','js','image'], true) && $size > 102400) { $risks[] = 'слабый cache-control'; }
        return array_values(array_unique($risks));
    }

    private function assetCacheHint(array $a): string
    {
        $cc = strtolower((string)($a['cache_control'] ?? ''));
        if ($cc === '') { return 'нет cache-control'; }
        if (str_contains($cc, 'no-store') || str_contains($cc, 'no-cache')) { return 'кэш отключён'; }
        if (preg_match('~max-age=(\d+)~', $cc, $m)) { return ((int)$m[1] >= 86400) ? 'кэш OK' : 'кэш слабый'; }
        return 'cache-control есть';
    }

    private function parseHeaders(array $headers): array
    {
        $out = [];
        foreach ($headers as $h) {
            $pos = strpos($h, ':');
            if ($pos === false) { continue; }
            $name = strtolower(trim(substr($h, 0, $pos)));
            $value = trim(substr($h, $pos + 1));
            if ($name !== '') { $out[$name] = $value; }
        }
        return $out;
    }

    private function attrValue(string $tag, string $attr): string
    {
        if (preg_match('~\b' . preg_quote($attr, '~') . '\s*=\s*(["\'])(.*?)\1~i', $tag, $m)) { return trim((string)$m[2]); }
        return '';
    }



    private function summarizeReport(array $report): array
    {
        $pages = (array)($report['pages'] ?? []);
        $assets = (array)($report['assets'] ?? []);
        $files = (array)($report['files'] ?? []);
        $extRows = (array)($report['extensions'] ?? []);
        $spots = (array)($report['slow_spots'] ?? []);
        $avg = 0; $max = 0;
        foreach ($pages as $p) { $avg += (int)($p['total_ms'] ?? 0); $max = max($max, (int)($p['total_ms'] ?? 0)); }
        $avg = count($pages) ? (int)round($avg / count($pages)) : 0;
        $crit = 0; $warn = 0;
        foreach ($spots as $s) { if (($s['level'] ?? '') === 'critical') $crit++; elseif (($s['level'] ?? '') === 'warning') $warn++; }
        return ['pages' => count($pages), 'assets' => count($assets), 'files' => count($files), 'extensions' => count($extRows), 'avg_ms' => $avg, 'max_ms' => $max, 'critical' => $crit, 'warnings' => $warn, 'issues' => $crit + $warn];
    }

    private function renderOverview(array $report, array $bridge, array $settings, array $blocks): string
    {
        $s = (array)($report['summary'] ?? []);
        $last = (string)($report['started_at'] ?? 'ещё не запускалась');
        $cmd = '';
        $url = '';
        if (!empty($bridge['uptime']['ok'])) {
            $url = (string)$bridge['uptime']['url'] . '?token=' . rawurlencode((string)$settings['public_token']);
            $cmd = 'curl -s "' . str_replace(['\\','"','$','`'], ['\\\\','\"','\$','\`'], $url) . '" >/dev/null 2>&1';
        }
        ob_start(); ?>
        <section class="upm-stats">
            <?= $this->statCard('Статус', !empty($report['ok']) ? 'OK' : 'Проблемы', 'Последняя проверка: ' . $last, !empty($report['ok']) ? 'ok' : 'fail'); ?>
            <?= $this->statCard('Средний отклик', (string)((int)($s['avg_ms'] ?? 0)) . ' ms', 'Максимум: ' . (int)($s['max_ms'] ?? 0) . ' ms'); ?>
            <?= $this->statCard('Критичные', (string)((int)($s['critical'] ?? 0)), 'Проблемы, которые требуют внимания', ((int)($s['critical'] ?? 0) > 0 ? 'fail' : 'ok')); ?>
            <?= $this->statCard('Предупреждения', (string)((int)($s['warnings'] ?? 0)), 'Медленные места и спорные зоны', ((int)($s['warnings'] ?? 0) > 0 ? 'warn' : 'ok')); ?>
            <?= $this->statCard('Блоки CMS', (string)count($blocks), 'Сгруппированные функциональные блоки'); ?>
            <?= $this->statCard('EX-модули', (string)((int)($s['extensions'] ?? 0)), 'Manifest / entry / cron endpoint'); ?>
        </section>
        <?= $this->renderAdminConclusionBox($report); ?>
        <section class="upm-card upm-command">
            <div class="upm-card-head"><div><h3>Cron / запуск проверки</h3><p>Можно запускать через Cron Center общим task=all или напрямую этой командой.</p></div></div>
            <div class="upm-grid2"><div><div class="upm-label">Команда HostMan</div><input class="upm-copy" readonly value="<?= $this->h($cmd !== '' ? $cmd : 'endpoint не создан'); ?>"></div><div><div class="upm-label">Прямая ссылка</div><input class="upm-copy" readonly value="<?= $this->h($url); ?>"></div></div>
            <div class="upm-muted">Для обнаружения Cron Center создан также endpoint <span class="upm-mono">/health-cron.php</span>.</div>
        </section>
        <section class="upm-card"><div class="upm-card-head"><div><h3>Краткий вывод</h3><p>Uptime Monitor показывает не только цифры, но и вероятного виновника.</p></div></div><?= $this->renderSlowList(array_slice((array)($report['slow_spots'] ?? []), 0, 6)); ?></section>
        <?php return (string)ob_get_clean();
    }

    private function renderPages(array $report): string
    {
        ob_start(); ?><section class="upm-card"><h3>Страницы и отклик</h3><p class="upm-muted">Проверка выполняется с сервера CMS. Если браузер открывает страницу, а server-probe видит 403/429/503, это чаще всего WAF/anti-bot/Cloudflare/loopback, а не поломка самой страницы.</p><div class="upm-table-wrap"><table class="upm-table"><thead><tr><th>Страница</th><th>HTTP</th><th>TTFB</th><th>Total</th><th>Размер</th><th>Статус</th></tr></thead><tbody><?php foreach ((array)($report['pages'] ?? []) as $p): ?><tr><td><strong><?= $this->h((string)$p['title']); ?></strong><div class="upm-muted upm-url"><?= $this->h((string)$p['url']); ?></div><?php if (!empty($p['diagnostic_note'])): ?><div class="upm-probe-note"><?= $this->h((string)$p['diagnostic_note']); ?></div><?php endif; ?></td><td><?= (int)$p['http_code']; ?><?php if (!empty($p['first_http_code']) && (int)$p['first_http_code'] !== (int)$p['http_code']): ?><div class="upm-muted">первично: <?= (int)$p['first_http_code']; ?></div><?php endif; ?></td><td><?= (int)$p['ttfb_ms']; ?> ms</td><td><?= (int)$p['total_ms']; ?> ms</td><td><?= $this->formatBytes((int)$p['size']); ?></td><td><?= $this->pill((string)$p['status']); ?><div class="upm-muted"><?= $this->h((string)($p['probe_mode'] ?? '')); ?></div></td></tr><?php endforeach; ?></tbody></table></div></section><?php return (string)ob_get_clean();
    }


    private function renderSlow(array $report): string
    { return '<section class="upm-card"><h3>Виновники</h3><p>Раздел показывает только подтверждённые источники нагрузки/ошибок по данным проверки. Если данных мало — выводится честное предупреждение, а не догадка.</p>' . $this->renderSlowList((array)($report['slow_spots'] ?? [])) . '</section>'; }

    private function renderSlowList(array $spots): string
    {
        if (!$spots) { return '<div class="upm-empty">Пока нет данных. Нажми «Проверить сейчас».</div>'; }
        $html = '<div class="upm-slow-list">';
        foreach ($spots as $s) {
            $html .= '<div class="upm-slow"><div class="upm-slow-head"><span class="upm-pill ' . $this->statusClass((string)($s['level'] ?? 'notice')) . '">' . $this->h($this->levelRu((string)($s['level'] ?? 'notice'))) . '</span><strong>' . $this->h((string)($s['place'] ?? '')) . '</strong></div>';
            if (!empty($s['culprit'])) { $html .= '<div class="upm-culprit">Источник: <b>' . $this->h((string)$s['culprit']) . '</b></div>'; }
            $html .= '<div class="upm-muted">' . $this->h((string)($s['reason'] ?? '')) . '</div>';
            $evidence = (array)($s['evidence'] ?? []);
            if ($evidence) { $html .= '<ul class="upm-evidence">'; foreach (array_slice($evidence, 0, 6) as $ev) { $html .= '<li>' . $this->h((string)$ev) . '</li>'; } $html .= '</ul>'; }
            $html .= '<div class="upm-advice">Что сделать: ' . $this->h((string)($s['advice'] ?? '')) . '</div></div>';
        }
        return $html . '</div>';
    }

    private function renderBlocks(array $blocks): string
    {
        $totals = ['groups' => count($blocks), 'items' => 0, 'php' => 0, 'controllers' => 0, 'views' => 0, 'templates' => 0, 'extensions' => 0, 'cron' => 0, 'public' => 0, 'protected' => 0, 'switchable' => 0];
        foreach ($blocks as $b) {
            $totals['items'] += (int)($b['count'] ?? 0);
            $st = (array)($b['stats'] ?? []);
            $totals['php'] += (int)($st['php'] ?? 0);
            $totals['controllers'] += (int)($st['controllers'] ?? 0);
            $totals['views'] += (int)($st['views'] ?? 0);
            $totals['templates'] += (int)($st['templates'] ?? 0);
            $totals['extensions'] += (int)($st['extensions'] ?? 0);
            $totals['cron'] += (int)($st['cron_endpoints'] ?? 0);
            $totals['public'] += (int)($st['public_endpoints'] ?? 0);
            if (!empty($b['protected'])) { $totals['protected']++; } else { $totals['switchable']++; }
        }
        ob_start(); ?>
        <?= $this->renderRuntimePolicyBox(); ?>
        <section class="upm-card">
            <div class="upm-card-head"><div><h3>Карта функциональных блоков CMS</h3><p>Политики применяются автоматически: нажали «Включено/Отключено» — скрытие меню, исключение cron и public-guard сразу пересобираются без отдельной кнопки синхронизации. Защищённые блоки ядра остаются заблокированными от отключения.</p><p class="upm-autosync-note">Авто-применение включено. Ручная пересборка оставлена во вкладке «Политики» как сервисная страховка.</p></div></div>
            <div class="upm-mini-summary">
                <span>Групп: <?= (int)$totals['groups']; ?></span><span>Элементов: <?= (int)$totals['items']; ?></span><span>PHP: <?= (int)$totals['php']; ?></span><span>Контроллеров: <?= (int)$totals['controllers']; ?></span><span>View: <?= (int)$totals['views']; ?></span><span>Шаблонов: <?= (int)$totals['templates']; ?></span><span>EX: <?= (int)$totals['extensions']; ?></span><span>Cron: <?= (int)$totals['cron']; ?></span><span>Public endpoint: <?= (int)$totals['public']; ?></span><span>Защищено: <?= (int)$totals['protected']; ?></span>
            </div>
            <div class="upm-blocks"><?php foreach ($blocks as $b): $stats = (array)($b['stats'] ?? []); ?>
                <article class="upm-block">
                    <div>
                        <div class="upm-block-title-row"><h4><?= $this->h((string)$b['title']); ?></h4><?= $this->pill((string)($b['status'] ?? 'unknown')); ?></div>
                        <?php if (!empty($b['description'])): ?><div class="upm-muted"><?= $this->h((string)$b['description']); ?></div><?php endif; ?>
                        <div class="upm-muted">Группа: <?= $this->h((string)($b['group'] ?? 'Прочее')); ?> · Ключ: <span class="upm-mono"><?= $this->h((string)$b['key']); ?></span> · Найдено элементов: <?= (int)$b['count']; ?> · Режим: <?= $this->h($this->disableModeRu((string)($b['disable_mode'] ?? 'safe_flag'))); ?></div>
                        <div class="upm-muted">Меню: <?= !empty($b['affects_menu']) ? 'да' : 'нет'; ?> · Публичная часть: <?= !empty($b['affects_public']) ? 'да' : 'нет'; ?> · Cron: <?= !empty($b['affects_cron']) ? 'да' : 'нет'; ?></div>
                    </div>
                    <div class="upm-block-stats">
                        <?php foreach ($this->visibleBlockStats($stats) as $label => $value): ?><span><?= $this->h($label); ?>: <?= (int)$value; ?></span><?php endforeach; ?>
                    </div>
                    <?php if (!empty($b['disable_note'])): ?><div class="upm-advice">Правило отключения: <?= $this->h((string)$b['disable_note']); ?></div><?php endif; ?>
                    <div class="upm-block-actions"><?php if (!empty($b['protected'])): ?><span class="upm-lock">🔒 Защищено ядром</span><?php else: ?><form method="post" action="<?= $this->actionUrl('blocks'); ?>"><?= $this->actionFields('toggle_block','blocks'); ?><input type="hidden" name="block_key" value="<?= $this->h((string)$b['key']); ?>"><button class="upm-toggle <?= !empty($b['enabled']) ? 'on' : ''; ?>" title="<?= !empty($b['enabled']) ? 'Отключить блок и сразу применить политики' : 'Включить блок и сразу применить политики'; ?>"><?= !empty($b['enabled']) ? 'Включено' : 'Отключено'; ?></button></form><?php endif; ?></div>
                    <details><summary>Показать найденные элементы</summary><div class="upm-items"><?php foreach ((array)$b['items'] as $item): ?><div class="upm-mono"><?= $this->h((string)$item); ?></div><?php endforeach; ?></div></details>
                </article>
            <?php endforeach; ?></div>
        </section>
        <?php return (string)ob_get_clean();
    }

    private function visibleBlockStats(array $stats): array
    {
        $map = ['php' => 'PHP', 'controllers' => 'Контроллеры', 'views' => 'View', 'templates' => 'Шаблоны', 'extensions' => 'EX', 'workers' => 'Workers', 'agents' => 'Agents', 'migrations' => 'Миграции', 'cron_endpoints' => 'Cron', 'public_endpoints' => 'Public', 'assets' => 'Assets', 'data_dirs' => 'Data'];
        $out = [];
        foreach ($map as $key => $label) {
            $value = (int)($stats[$key] ?? 0);
            if ($value > 0) { $out[$label] = $value; }
        }
        if (!$out) { $out['Найдено'] = (int)($stats['files'] ?? 0) + (int)($stats['dirs'] ?? 0); }
        return $out;
    }

    private function disableModeRu(string $mode): string
    {
        return [
            'protected' => 'защищён',
            'safe_flag' => 'флаг мониторинга',
            'menu_only' => 'скрытие меню',
            'menu_cron' => 'меню + cron',
            'menu_public_cron' => 'меню + публичная часть + cron',
            'cron_only' => 'только cron',
            'endpoint_guard' => 'точечная защита endpoint-ов',
            'extension_flag' => 'флаг EX-модуля',
            'runtime_extension_gate' => 'полная остановка EX-runtime',
            'runtime' => 'полная остановка runtime-ветки',
        ][$mode] ?? $mode;
    }

    private function renderDatabase(array $report): string
    {
        $db = (array)($report['database'] ?? []);
        // Раздел «База» должен показывать живой отклик, даже если полный отчёт ещё не запускали.
        if (empty($db) || empty($db['timings'])) {
            $db = $this->checkDatabase();
        }
        $timings = (array)($db['timings'] ?? []);
        $metrics = (array)($db['metrics'] ?? []);
        $topTables = (array)($db['top_tables'] ?? []);
        $failoverState = (array)($db['failover_state'] ?? []);
        $latency = $db['latency_ms'];
        $connect = $db['connect_ms'];
        ob_start(); ?>
        <section class="upm-card">
            <div class="upm-card-head"><div><h3>База данных и миграции</h3><p>Live-проверка отклика MySQL/SQLite, размера базы, таблиц, failover и миграций без раскрытия паролей.</p></div><?= $this->pill((string)($db['status'] ?? 'unknown')); ?></div>
            <div class="upm-advice"><?= $this->h((string)($db['message'] ?? 'Нет данных. Нажми «Проверить сейчас».')); ?></div>
            <div class="upm-mini-summary">
                <span>Отклик: <?= is_numeric($latency) ? ((int)$latency . ' ms') : 'н/д'; ?></span>
                <span>Подключение: <?= is_numeric($connect) ? ((int)$connect . ' ms') : 'н/д'; ?></span>
                <span>Driver: <?= $this->h((string)($db['driver'] ?? '')); ?></span>
                <span>База: <?= $this->h((string)($db['database_name'] ?? '')); ?></span>
                <span>Размер: <?= isset($metrics['database_size_bytes']) ? $this->formatBytes((int)$metrics['database_size_bytes']) : 'н/д'; ?></span>
                <span>Таблиц: <?= (int)($metrics['tables_total'] ?? $db['tables_checked'] ?? 0); ?></span>
                <span>Миграции: <?= (int)($db['migrations'] ?? 0); ?></span>
            </div>

            <h4>Отклик базы</h4>
            <?php if (!$timings): ?><div class="upm-empty">Live-тайминги ещё не получены.</div><?php else: ?>
            <div class="upm-table-wrap"><table class="upm-table"><thead><tr><th>Проверка</th><th>Время</th><th>Пояснение</th><th>Статус</th></tr></thead><tbody><?php foreach ($timings as $t): ?><tr><td><strong><?= $this->h((string)($t['name'] ?? '')); ?></strong></td><td><?= (int)($t['ms'] ?? 0); ?> ms</td><td><?= $this->h((string)($t['note'] ?? '')); ?></td><td><?= $this->pill((string)($t['status'] ?? 'unknown')); ?></td></tr><?php endforeach; ?></tbody></table></div>
            <?php endif; ?>

            <div class="upm-grid2">
                <div>
                    <h4>Сервер и параметры</h4>
                    <div class="upm-mono">Источник: <?= $this->h((string)($db['source'] ?? '')); ?></div>
                    <div class="upm-mono">Версия: <?= $this->h((string)($db['server_version'] ?? '')); ?></div>
                    <?php if (!empty($db['server_comment'])): ?><div class="upm-mono">Сервер: <?= $this->h((string)$db['server_comment']); ?></div><?php endif; ?>
                    <?php foreach (['max_connections'=>'max_connections','Threads_connected'=>'Threads_connected','Threads_running'=>'Threads_running','Slow_queries'=>'Slow_queries','wait_timeout'=>'wait_timeout','innodb_buffer_pool_size'=>'innodb_buffer_pool_size','character_set_server'=>'charset','collation_server'=>'collation'] as $key => $label): ?>
                        <?php if (array_key_exists($key, $metrics)): ?><div class="upm-mono"><?= $this->h((string)$label); ?>: <?= $this->h((string)$metrics[$key]); ?></div><?php endif; ?>
                    <?php endforeach; ?>
                    <?php if (isset($metrics['database_size_bytes'])): ?><div class="upm-mono">Размер базы: <?= $this->formatBytes((int)$metrics['database_size_bytes']); ?></div><?php endif; ?>
                </div>
                <div>
                    <h4>SQLite / Failover</h4>
                    <?php if (!empty($failoverState['state_file'])): ?>
                        <div class="upm-mono">mode: <?= $this->h((string)($failoverState['mode'] ?? '')); ?></div>
                        <div class="upm-mono">mirror_initialized_at: <?= $this->h((string)($failoverState['mirror_initialized_at'] ?? '')); ?></div>
                        <div class="upm-mono">pending_events: <?= $this->h((string)($failoverState['pending_events'] ?? '')); ?></div>
                        <div class="upm-mono">conflicts: <?= $this->h((string)($failoverState['conflicts'] ?? '')); ?></div>
                        <?php if (!empty($failoverState['last_error'])): ?><div class="upm-risk">last_error: <?= $this->h((string)$failoverState['last_error']); ?></div><?php endif; ?>
                    <?php else: ?>
                        <div class="upm-empty">state.json failover не найден.</div>
                    <?php endif; ?>
                    <?php foreach (array_merge((array)($db['sqlite_files'] ?? []), (array)($db['failover_files'] ?? [])) as $f): ?><div class="upm-mono"><?= $this->h((string)$f['path']); ?> · <?= $this->formatBytes((int)$f['size']); ?> · write: <?= !empty($f['writable']) ? 'да' : 'нет'; ?></div><?php endforeach; ?>
                </div>
            </div>

            <?php if ($topTables): ?>
            <h4>Самые крупные таблицы</h4>
            <div class="upm-table-wrap"><table class="upm-table"><thead><tr><th>Таблица</th><th>Строк</th><th>Данные</th><th>Индексы</th><th>Всего</th></tr></thead><tbody><?php foreach ($topTables as $row): ?><tr><td><strong><?= $this->h((string)($row['name'] ?? '')); ?></strong></td><td><?= (int)($row['rows'] ?? 0); ?></td><td><?= $this->formatBytes((int)($row['data_bytes'] ?? 0)); ?></td><td><?= $this->formatBytes((int)($row['index_bytes'] ?? 0)); ?></td><td><?= $this->formatBytes((int)($row['total_bytes'] ?? 0)); ?></td></tr><?php endforeach; ?></tbody></table></div>
            <?php endif; ?>

            <div class="upm-grid2">
                <div><h4>Конфиги</h4><?php foreach ((array)($db['config_files'] ?? []) as $c): ?><div class="upm-mono"><?= $this->h((string)$c['path']); ?> · <?= $this->formatBytes((int)$c['size']); ?> · read: <?= !empty($c['readable']) ? 'да' : 'нет'; ?></div><?php endforeach; ?><?php if (empty($db['config_files'])): ?><div class="upm-empty">Стандартные config-файлы не найдены.</div><?php endif; ?></div>
                <div><h4>Результаты проверок</h4><?php if (empty($db['checks'])): ?><div class="upm-empty">Дополнительных проверок нет.</div><?php else: ?><div class="upm-table-wrap"><table class="upm-table"><thead><tr><th>Проверка</th><th>Значение</th><th>Статус</th></tr></thead><tbody><?php foreach ((array)$db['checks'] as $ch): ?><tr><td><?= $this->h((string)$ch['name']); ?></td><td><?= $this->h((string)$ch['value']); ?></td><td><?= $this->pill((string)$ch['status']); ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?></div>
            </div>
        </section>
        <?php return (string)ob_get_clean();
    }

    private function renderExtensions(array $report): string
    {
        $rows = (array)($report['extensions'] ?? []);
        $cron = (array)($report['cron_center'] ?? []);
        ob_start(); ?>
        <section class="upm-card">
            <div class="upm-card-head"><div><h3>Cron Center</h3><p>Uptime Monitor не дублирует cron: он проверяет, виден ли общий центр запуска.</p></div><?= $this->pill((string)($cron['status'] ?? 'unknown')); ?></div>
            <div class="upm-advice"><?= $this->h((string)($cron['message'] ?? 'Нет данных.')); ?></div>
            <div class="upm-mini-summary"><span>Установлен: <?= !empty($cron['installed']) ? 'да' : 'нет'; ?></span><span>Версия: <?= $this->h((string)($cron['version'] ?? '')); ?></span><span>Bridge: <?= !empty($cron['bridge_ok']) ? 'ok' : 'нет'; ?></span><span>task=all: <?= !empty($cron['task_all']) ? 'да' : 'нет'; ?></span><span>История: <?= (int)($cron['last_runs'] ?? 0); ?></span></div>
            <?php if (!empty($cron['links']['dashboard'])): ?><a class="upm-btn" href="<?= $this->h((string)$cron['links']['dashboard']); ?>">Открыть Cron Center</a><?php endif; ?>
        </section>
        <section class="upm-card"><h3>EX-расширения</h3><p class="upm-muted">Проверка manifest, entry-файлов, data/extensions и cron endpoint-ов.</p><?php if (!$rows): ?><div class="upm-empty">EX-расширения не найдены или проверка ещё не запускалась.</div><?php endif; ?><div class="upm-table-wrap"><table class="upm-table"><thead><tr><th>Расширение</th><th>Версия</th><th>Entry</th><th>Data</th><th>Cron</th><th>Сообщение</th><th>Статус</th></tr></thead><tbody><?php foreach ($rows as $e): ?><tr><td><strong><?= $this->h((string)($e['title'] ?? $e['id'] ?? '')); ?></strong><div class="upm-muted upm-mono"><?= $this->h((string)($e['id'] ?? '')); ?></div></td><td><?= $this->h((string)($e['version'] ?? '')); ?></td><td><?= !empty($e['entry_ok']) ? 'ok' : 'нет'; ?></td><td><?= !empty($e['data_ok']) ? 'ok' : 'нет'; ?></td><td><?= count((array)($e['cron'] ?? [])); ?></td><td><?= $this->h((string)($e['message'] ?? '')); ?></td><td><?= $this->pill((string)($e['status'] ?? 'unknown')); ?></td></tr><?php endforeach; ?></tbody></table></div></section>
        <?php return (string)ob_get_clean();
    }

    private function renderFiles(array $report): string
    {
        ob_start(); ?><section class="upm-card"><h3>Файлы и папки</h3><div class="upm-table-wrap"><table class="upm-table"><thead><tr><th>Путь</th><th>Есть</th><th>Чтение</th><th>Запись</th><th>Размер</th><th>Статус</th></tr></thead><tbody><?php foreach ((array)($report['files'] ?? []) as $f): ?><tr><td><strong><?= $this->h((string)$f['name']); ?></strong><div class="upm-muted upm-url"><?= $this->h((string)$f['path']); ?></div></td><td><?= !empty($f['exists']) ? 'да' : 'нет'; ?></td><td><?= !empty($f['readable']) ? 'да' : 'нет'; ?></td><td><?= !empty($f['writable']) ? 'да' : 'нет'; ?></td><td><?= $this->formatBytes((int)$f['size']); ?></td><td><?= $this->pill((string)$f['status']); ?></td></tr><?php endforeach; ?></tbody></table></div></section><?php return (string)ob_get_clean();
    }

    private function renderAssets(array $report): string
    {
        $summary = $this->assetSummary((array)($report['assets'] ?? []));
        ob_start(); ?><section class="upm-card"><div class="upm-card-head"><div><h3>Ассеты главной страницы</h3><p>Проверка CSS/JS/images помогает найти эффект “голая страница”, битые пути и тяжёлые ресурсы.</p></div></div><div class="upm-mini-summary"><span>CSS: <?= (int)$summary['css']; ?></span><span>JS: <?= (int)$summary['js']; ?></span><span>Images: <?= (int)$summary['images']; ?></span><span>Битые CSS: <?= (int)$summary['broken_css']; ?></span><span>Тяжёлые картинки: <?= (int)$summary['heavy_images']; ?></span></div><div class="upm-table-wrap"><table class="upm-table"><thead><tr><th>Ресурс</th><th>Тип</th><th>HTTP</th><th>Время</th><th>Размер</th><th>Cache</th><th>Риск</th><th>Статус</th></tr></thead><tbody><?php foreach ((array)($report['assets'] ?? []) as $a): ?><tr><td><div class="upm-url"><?= $this->h((string)$a['url']); ?></div><?php if (!empty($a['tag_hint'])): ?><div class="upm-muted"><?= $this->h((string)$a['tag_hint']); ?></div><?php endif; ?></td><td><?= $this->h((string)$a['type']); ?><?= !empty($a['render_blocking']) ? '<div class="upm-muted">blocking</div>' : ''; ?></td><td><?= (int)$a['http_code']; ?></td><td><?= (int)$a['total_ms']; ?> ms</td><td><?= $this->formatBytes((int)$a['size']); ?></td><td><?= $this->h((string)($a['cache_hint'] ?? '')); ?></td><td><?php foreach ((array)($a['risk'] ?? []) as $risk): ?><div class="upm-risk"><?= $this->h((string)$risk); ?></div><?php endforeach; ?></td><td><?= $this->pill((string)$a['status']); ?></td></tr><?php endforeach; ?></tbody></table></div></section><?php return (string)ob_get_clean();
    }

    private function renderHistory(): string
    {
        $rows = $this->recentHistory(60);
        ob_start(); ?><section class="upm-card"><h3>История проверок</h3><?php if (!$rows): ?><div class="upm-empty">История пока пустая.</div><?php endif; ?><?php foreach ($rows as $r): ?><div class="upm-history"><span class="upm-pill <?= !empty($r['ok']) ? 'ok' : 'fail'; ?>"><?= !empty($r['ok']) ? 'OK' : 'Проблемы'; ?></span><strong><?= $this->h((string)($r['started_at'] ?? '')); ?></strong><span class="upm-muted">Источник: <?= $this->h((string)($r['source'] ?? '')); ?> · <?= (int)($r['duration_ms'] ?? 0); ?> ms · критичных: <?= (int)($r['summary']['critical'] ?? 0); ?> · предупреждений: <?= (int)($r['summary']['warnings'] ?? 0); ?></span></div><?php endforeach; ?></section><?php return (string)ob_get_clean();
    }

    private function renderSettings(array $settings, array $bridge): string
    {
        $url = !empty($bridge['uptime']['ok']) ? (string)$bridge['uptime']['url'] . '?token=' . rawurlencode((string)$settings['public_token']) : '';
        ob_start(); ?><section class="upm-card"><h3>Настройки</h3><form method="post" action="<?= $this->actionUrl('settings'); ?>" class="upm-settings"><?= $this->actionFields('save_settings','settings'); ?><label><input type="checkbox" name="enabled" value="1" <?= !empty($settings['enabled']) ? 'checked' : ''; ?>> Включить мониторинг</label><label>Порог медленной страницы, ms<input name="slow_ms" value="<?= (int)$settings['slow_ms']; ?>"></label><label>Порог критичной страницы, ms<input name="critical_ms" value="<?= (int)$settings['critical_ms']; ?>"></label><label>Лимит ассетов для проверки<input name="asset_limit" value="<?= (int)$settings['asset_limit']; ?>"></label><label>Хранить историю запусков<input name="history_limit" value="<?= (int)$settings['history_limit']; ?>"></label><label><input type="checkbox" name="check_assets" value="1" <?= !empty($settings['check_assets']) ? 'checked' : ''; ?>> Проверять CSS/JS/images</label><label><input type="checkbox" name="check_files" value="1" <?= !empty($settings['check_files']) ? 'checked' : ''; ?>> Проверять папки и права</label><label><input type="checkbox" name="check_blocks" value="1" <?= !empty($settings['check_blocks']) ? 'checked' : ''; ?>> Считать функциональные блоки</label><label><input type="checkbox" name="check_database" value="1" <?= !empty($settings['check_database']) ? 'checked' : ''; ?>> Проверять базу и миграции</label><label><input type="checkbox" name="check_extensions" value="1" <?= !empty($settings['check_extensions']) ? 'checked' : ''; ?>> Проверять EX-расширения и Cron Center</label><label>Дополнительные URL, по одному в строке<textarea name="extra_urls"><?= $this->h(implode("\n", (array)$settings['extra_urls'])); ?></textarea></label><button class="upm-btn upm-primary">Сохранить настройки</button></form></section><section class="upm-card"><div class="upm-card-head"><div><h3>Публичный endpoint</h3><p>Для Cron Center и прямого web-cron запуска.</p></div><form method="post" action="<?= $this->actionUrl('settings'); ?>" onsubmit="return confirm('Обновить token?')"><?= $this->actionFields('rotate_token','settings'); ?><button class="upm-btn upm-small">Обновить token</button></form></div><input class="upm-copy" readonly value="<?= $this->h($url); ?>"></section><?php return (string)ob_get_clean();
    }

    private function ensurePublicBridges(): array
    {
        $code = $this->publicBridgeCode();
        $items = [
            'uptime' => ['file' => 'uptime-monitor-run.php', 'url' => $this->siteBaseUrl() . '/uptime-monitor-run.php'],
            'health' => ['file' => 'health-cron.php', 'url' => $this->siteBaseUrl() . '/health-cron.php'],
        ];
        foreach ($items as $key => &$it) {
            $path = $this->rootDir . '/' . $it['file'];
            $it['path'] = $path;
            try {
                $need = true;
                if (is_file($path)) { $need = sha1((string)@file_get_contents($path)) !== sha1($code); }
                if ($need) {
                    $tmp = $path . '.tmp';
                    if (@file_put_contents($tmp, $code, LOCK_EX) === false) { throw new \RuntimeException('корень сайта недоступен для записи'); }
                    if (!@rename($tmp, $path)) { @unlink($tmp); throw new \RuntimeException('не удалось заменить endpoint'); }
                }
                $it['ok'] = is_file($path) && is_readable($path); $it['message'] = 'создан';
            } catch (Throwable $e) { $it['ok'] = false; $it['message'] = $e->getMessage(); }
        }
        unset($it);
        return $items;
    }

    private function publicBridgeCode(): string
    {
        return <<<'PHPBRIDGE'
<?php
/** ENIX Uptime Gate Monitor public bridge. Auto-generated by core panel. */
declare(strict_types=1);
@set_time_limit(0);
$root = __DIR__;
$core = $root . '/core/UptimeGate/UptimeGate.php';
$panel = $root . '/core/UptimeGate/UptimeGateMonitorPanel.php';
function uptime_gate_fail(int $code, string $message): void { http_response_code($code); header('Content-Type: text/plain; charset=utf-8'); header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0'); echo $message . "\n"; exit(1); }
if (!is_file($core) || !is_file($panel)) { uptime_gate_fail(500, 'ENIX Uptime Gate core panel not found'); }
require_once $core;
require_once $panel;
$token = (string)($_GET['token'] ?? $_POST['token'] ?? '');
try {
    $monitor = new \Enix\UptimeGate\UptimeGateMonitorPanel([], [], $root);
    $result = $monitor->runPublicCheck($token, 'web_cron');
    header('Content-Type: text/plain; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    echo 'ENIX Uptime Gate Monitor ' . (!empty($result['ok']) ? 'OK' : 'WARN') . "\n";
    echo 'started_at=' . (string)($result['started_at'] ?? '') . "\n";
    echo 'duration_ms=' . (int)($result['duration_ms'] ?? 0) . "\n";
    echo 'critical=' . (int)($result['summary']['critical'] ?? 0) . "\n";
    echo 'warnings=' . (int)($result['summary']['warnings'] ?? 0) . "\n";
} catch (Throwable $e) { uptime_gate_fail(500, 'ENIX Uptime Gate Monitor ERROR: ' . $e->getMessage()); }
PHPBRIDGE;
    }


    private function runtimePolicy(): array
    {
        if (!is_file($this->policyFile)) { return []; }
        $j = json_decode((string)@file_get_contents($this->policyFile), true);
        return is_array($j) ? $j : [];
    }

    private function syncRuntimePolicies(array $inventory): array
    {
        $disabled = [];
        $menu = [];
        $cron = [];
        $public = [];
        foreach ($inventory as $key => $block) {
            if (!empty($block['protected']) || !empty($block['enabled'])) { continue; }
            $mode = (string)($block['disable_mode'] ?? 'safe_flag');
            $item = [
                'key' => (string)$key,
                'title' => (string)($block['title'] ?? $key),
                'mode' => $mode,
                'updated_at' => $this->now(),
                'affects_menu' => !empty($block['affects_menu']),
                'affects_public' => !empty($block['affects_public']),
                'affects_cron' => !empty($block['affects_cron']),
                'note' => (string)($block['disable_note'] ?? ''),
                'paths' => array_values(array_slice((array)($block['paths'] ?? []), 0, 30)),
            ];
            $disabled[(string)$key] = $item;
            if (!empty($block['affects_menu'])) {
                foreach ($this->blockMenuPatterns((string)$key, $block) as $pattern) {
                    $menu[] = ['block' => (string)$key, 'title' => $item['title'], 'pattern' => $pattern, 'mode' => $mode];
                }
            }
            if (!empty($block['affects_cron'])) {
                foreach ($this->blockCronPatterns((string)$key, $block) as $pattern) {
                    $cron[] = ['block' => (string)$key, 'title' => $item['title'], 'pattern' => $pattern, 'mode' => $mode];
                }
            }
            if (!empty($block['affects_public'])) {
                foreach ($this->blockPublicPatterns((string)$key, $block) as $pattern) {
                    $public[] = ['block' => (string)$key, 'title' => $item['title'], 'pattern' => $pattern, 'mode' => $mode];
                }
            }
        }
        $policy = [
            'version' => '2.0.0-uptime-gate',
            'generated_at' => $this->now(),
            'module' => 'uptime_gate',
            'description' => 'Kernel runtime policy generated by ENIX Uptime Gate Monitor. Disabled blocks are stopped at admin/public/router/cron/ExtensionRuntime level. Files, uploads and database data are never deleted.',
            'disabled_blocks' => $disabled,
            'menu_suppression_file' => 'data/system/uptime_gate_monitor/menu_suppression.json',
            'cron_denylist_file' => 'data/system/uptime_gate_monitor/cron_denylist.json',
            'public_guard_file' => 'data/system/uptime_gate_monitor/public_guard.json',
            'runtime_helper' => 'data/system/uptime_gate_monitor/module_state.php',
            'kernel_gate_state' => 'data/system/uptime_gate/state.json',
            'kernel_gate_cache' => 'data/system/uptime_gate/policy_cache.php',
            'counts' => [
                'disabled_blocks' => count($disabled),
                'menu_patterns' => count($menu),
                'cron_patterns' => count($cron),
                'public_patterns' => count($public),
            ],
        ];
        @file_put_contents($this->policyFile, json_encode($policy, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT), LOCK_EX);
        @file_put_contents($this->menuPolicyFile, json_encode(['generated_at'=>$this->now(),'rules'=>$menu], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT), LOCK_EX);
        @file_put_contents($this->cronPolicyFile, json_encode(['generated_at'=>$this->now(),'rules'=>$cron], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT), LOCK_EX);
        @file_put_contents($this->publicPolicyFile, json_encode(['generated_at'=>$this->now(),'rules'=>$public], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT), LOCK_EX);
        $this->syncCoreUptimeGateState($policy, $inventory, $menu, $cron, $public);
        $this->writeRuntimeHelper();
        return $policy;
    }

    private function syncCoreUptimeGateState(array $policy, array $inventory, array $menu, array $cron, array $public): void
    {
        $dir = $this->rootDir . '/data/system/uptime_gate';
        if (!is_dir($dir)) { @mkdir($dir, 0775, true); }
        $blocks = [];
        foreach ($inventory as $key => $block) {
            $blocks[(string)$key] = [
                'key' => (string)$key,
                'title' => (string)($block['title'] ?? $key),
                'group' => (string)($block['group'] ?? $this->blockGroup((string)$key)),
                'enabled' => !empty($block['enabled']),
                'protected' => !empty($block['protected']),
                'mode' => (string)($block['disable_mode'] ?? (!empty($block['protected']) ? 'protected' : 'runtime')),
                'updated_at' => $this->now(),
                'safe_enable_checks' => ['files','controllers','policy_cache','dependencies'],
            ];
        }
        $state = [
            'version' => '2.0.0',
            'product' => 'ENIX Uptime Gate Monitor',
            'source' => 'core/UptimeGate/UptimeGateMonitorPanel.php',
            'generated_at' => $this->now(),
            'blocks' => $blocks,
            'disabled_blocks' => (array)($policy['disabled_blocks'] ?? []),
            'legacy' => [
                'menu_rules' => $menu,
                'cron_rules' => $cron,
                'public_rules' => $public,
            ],
            'description' => 'Kernel-level state: admin/public/router/cron/EX gates read this file or the generated PHP cache. Disabling never deletes database rows, uploads or configuration.',
        ];
        @file_put_contents($dir . '/state.json', json_encode($state, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT), LOCK_EX);
        @file_put_contents($dir . '/policy_cache.php', "<?php\nreturn " . var_export($state, true) . ";\n", LOCK_EX);
        @file_put_contents($dir . '/README_RU.md', "# ENIX Uptime Gate Monitor\n\nЭтот каталог создан ENIX Uptime Gate Monitor 2.0. Здесь хранится системное состояние runtime-gate: `state.json` и быстрый `policy_cache.php`. Отключение блоков останавливает admin/public/router/cron/EX ветки без удаления данных.\n", LOCK_EX);
        if (class_exists('\\Enix\\UptimeGate\\UptimeGate')) { \Enix\UptimeGate\UptimeGate::resetCache(); }
    }

    private function blockGroup(string $key): string
    {
        if (in_array($key, ['core','admin','database_migrations'], true)) { return 'Ядро и системные службы'; }
        if ($key === 'content') { return 'Контент'; }
        if ($key === 'media') { return 'Медиа'; }
        if ($key === 'communications') { return 'Коммуникации'; }
        if (in_array($key, ['integrations','extensions'], true) || str_starts_with($key, 'extension_')) { return 'Интеграции и EX-модули'; }
        if (in_array($key, ['verticals','business_verticals'], true)) { return 'Портальные вертикали'; }
        if ($key === 'forum') { return 'Форум и социальные функции'; }
        if (in_array($key, ['maintenance','workers_agents','public_endpoints'], true)) { return 'Обслуживание'; }
        return 'Прочее';
    }

    private function blockMenuPatterns(string $key, array $block): array
    {
        $map = [
            'verticals' => ['vertical','verticals','Вертикали','Вертикаль','Центр вертикалей','Операции вертикалей'],
            'business_verticals' => ['cinema','realty','estate','portfolio','school','clinic','hotel','restaurant','auto','jobs','company','knowledge','charity','sport','crypto','status','m3u','Кино','Недвижимость','Каталог'],
            'forum' => ['forum','forums','Форум','Темы','Сообщения форума','Модерация форума'],
            'communications' => ['email','mail','newsletter','telegram','support','message','Рассылка','Email','Telegram','Поддержка','Сообщения'],
            'integrations' => ['integrations','cloud','rss','oauth','cdn','Интеграции','Cloud','RSS','OAuth'],
            'media' => ['media','gallery','video','banner','player','Медиа','Галерея','Видео','Баннеры'],
            'content' => ['content','posts','articles','pages','comments','seo','Контент','Публикации','Страницы','Комментарии','SEO'],
            'templates' => ['templates','themes','layout','email_templates','Шаблоны','Темы','Дизайн'],
            'maintenance' => ['utilities','maintenance','backup','update','security','logs','Обслуживание','Бэкапы','Обновления','Журналы'],
        ];
        $out = $map[$key] ?? [];
        if (str_starts_with($key, 'extension_')) {
            $id = preg_replace('~^extension_~', '', $key);
            $out[] = $id;
            $out[] = str_replace('_', '-', (string)$id);
        }
        foreach ((array)($block['paths'] ?? []) as $p) {
            $parts = preg_split('~/+~', (string)$p) ?: [];
            foreach ($parts as $part) {
                $part = trim((string)$part);
                if ($part !== '' && strlen($part) >= 4) { $out[] = $part; }
            }
        }
        return $this->uniqueSmallPatterns($out);
    }

    private function blockCronPatterns(string $key, array $block): array
    {
        $out = [$key];
        $explicit = [
            'content' => ['rss','content','posts','comments'],
            'media' => ['m3u','media','thumb','preview','image'],
            'communications' => ['email','mail','newsletter','telegram','support','notification'],
            'integrations' => ['rss_inbound','rss','cloud','cloudflare','sync','import'],
            'verticals' => ['vertical','trading','m3u','status'],
            'business_verticals' => ['cinema','movie','realty','estate','portfolio','school','medical','hotel','restaurant','auto','jobs','crypto','status','m3u'],
            'forum' => ['forum'],
            'maintenance' => ['cloud-backup-cron.php','backup','antivirus','scan','audit'],
            'workers_agents' => ['cron','worker','queue','jobs'],
        ];
        foreach (($explicit[$key] ?? []) as $pattern) { $out[] = $pattern; }
        foreach ((array)($block['items'] ?? []) as $item) {
            $item = (string)$item;
            if (preg_match('~(^|/)(cron|workers?|jobs?)/|cron|health|run\.php$~i', $item)) { $out[] = $item; }
        }
        if (str_starts_with($key, 'extension_')) {
            $id = preg_replace('~^extension_~', '', $key);
            $out[] = (string)$id;
            $out[] = str_replace('_', '-', (string)$id);
        }
        return $this->uniqueSmallPatterns($out, 80);
    }

    private function blockPublicPatterns(string $key, array $block): array
    {
        $explicit = [
            'content' => ['/post','/post/','/news','/news/','/page','/page/','/pages','/tag','/tag/','/tags','/comments','/comments/','/rss'],
            'forum' => ['/forum','/forum/'],
            'media' => ['/media','/media/','/gallery','/gallery/','/video','/video/','/player','/m3u'],
            'communications' => ['/api/support','/api/support/','/api/telegram','/api/telegram/'],
            'verticals' => ['/cars','/cars/','/jobs','/jobs/','/companies','/companies/','/knowledge','/knowledge/','/charity','/charity/','/sports','/sports/','/crypto','/crypto/','/status','/status/','/academy','/clinic','/hotel','/restaurant','/portfolio','/showcase'],
            'business_verticals' => ['/cinema','/movies','/realty','/estate','/portfolio','/academy','/clinic','/hotel','/restaurant','/cars','/jobs','/companies','/knowledge','/charity','/sports','/crypto','/status','/m3u'],
            'integrations' => ['/rss','/rss/','/api/rss','/api/rss/'],
            'workers_agents' => ['/cron','/cron/'],
        ];
        $out = $explicit[$key] ?? [];
        foreach ((array)($block['items'] ?? []) as $item) {
            $item = trim((string)$item);
            if ($item === '' || in_array($item, ['index.php','admin/index.php','uptime-monitor-run.php','health-cron.php','cron-center-run.php'], true)) { continue; }
            if (preg_match('~^[^/]+\.(php|xml|txt)$~i', $item)) { $out[] = '/' . $item; }
            if (preg_match('~(^|/)(public|routes|controllers?)/~i', $item)) { $out[] = $item; }
        }
        if (str_starts_with($key, 'extension_')) {
            $id = preg_replace('~^extension_~', '', $key);
            $out[] = '/' . str_replace('_', '-', (string)$id) . '-run.php';
            $out[] = '/' . str_replace('_', '-', (string)$id) . '.php';
        }
        return $this->uniqueSmallPatterns($out, 80);
    }

    private function uniqueSmallPatterns(array $items, int $limit = 60): array
    {
        $out = [];
        foreach ($items as $item) {
            $item = trim((string)$item);
            if ($item === '' || strlen($item) > 180) { continue; }
            $lc = strtolower($item);
            if (isset($out[$lc])) { continue; }
            $out[$lc] = $item;
            if (count($out) >= $limit) { break; }
        }
        return array_values($out);
    }

    private function writeRuntimeHelper(): void
    {
        $code = <<<'PHP'
<?php
/**
 * ENIX Uptime Gate Monitor — system runtime state helper.
 * This file is generated automatically. It is safe to include from core hooks.
 */
if (!function_exists('uptime_gate_policy_file')) {
    function uptime_gate_policy_file(string $name): string {
        return __DIR__ . '/' . $name;
    }
}
if (!function_exists('uptime_gate_read_json')) {
    function uptime_gate_read_json(string $file): array {
        if (!is_file($file)) { return []; }
        $json = json_decode((string)@file_get_contents($file), true);
        return is_array($json) ? $json : [];
    }
}
if (!function_exists('uptime_gate_block_enabled')) {
    function uptime_gate_block_enabled(string $blockKey): bool {
        $policy = uptime_gate_read_json(uptime_gate_policy_file('block_runtime_policy.json'));
        return empty($policy['disabled_blocks'][$blockKey]);
    }
}
if (!function_exists('uptime_gate_match_rule')) {
    function uptime_gate_match_rule(string $value, array $rules): ?array {
        $valueLower = strtolower($value);
        foreach ($rules as $rule) {
            $pattern = strtolower((string)($rule['pattern'] ?? ''));
            if ($pattern !== '' && strpos($valueLower, $pattern) !== false) { return $rule; }
        }
        return null;
    }
}
if (!function_exists('uptime_gate_menu_allowed')) {
    function uptime_gate_menu_allowed(string $titleOrRoute): bool {
        $data = uptime_gate_read_json(uptime_gate_policy_file('menu_suppression.json'));
        return !uptime_gate_match_rule($titleOrRoute, (array)($data['rules'] ?? []));
    }
}
if (!function_exists('uptime_gate_cron_allowed')) {
    function uptime_gate_cron_allowed(string $taskIdOrUrl): bool {
        $data = uptime_gate_read_json(uptime_gate_policy_file('cron_denylist.json'));
        return !uptime_gate_match_rule($taskIdOrUrl, (array)($data['rules'] ?? []));
    }
}
if (!function_exists('uptime_gate_public_allowed')) {
    function uptime_gate_public_allowed(string $pathOrRoute): bool {
        $data = uptime_gate_read_json(uptime_gate_policy_file('public_guard.json'));
        return !uptime_gate_match_rule($pathOrRoute, (array)($data['rules'] ?? []));
    }
}
PHP;
        @file_put_contents($this->runtimeHelperFile, $code, LOCK_EX);
    }

    private function renderRuntimePolicyBox(): string
    {
        $policy = $this->runtimePolicy();
        $counts = (array)($policy['counts'] ?? []);
        $disabled = (array)($policy['disabled_blocks'] ?? []);
        ob_start(); ?>
        <section class="upm-card upm-policy-card">
            <div class="upm-card-head">
                <div><h3>Runtime-политики отключения</h3><p>Ползунки теперь не просто пометки. Они собирают отдельные политики для меню, cron и публичной части. Данные и файлы не удаляются.</p></div>
                <div class="upm-actions-inline">
                    <form method="post" action="<?= $this->actionUrl('blocks'); ?>"><?= $this->actionFields('sync_block_policies','blocks'); ?><button class="upm-btn upm-small">Пересобрать политики</button></form>
                    <form method="post" action="<?= $this->actionUrl('blocks'); ?>" onsubmit="return confirm('Вернуть все блоки во включённое состояние?')"><?= $this->actionFields('reset_block_switches','blocks'); ?><button class="upm-btn upm-small">Включить всё</button></form>
                    <form method="post" action="<?= $this->actionUrl('policies'); ?>" onsubmit="return confirm('Аварийно очистить все политики Uptime Monitor и включить все блоки?')"><?= $this->actionFields('emergency_reset_all','policies'); ?><button class="upm-btn upm-small upm-danger">Аварийный откат</button></form>
                </div>
            </div>
            <div class="upm-mini-summary">
                <span>Отключено блоков: <?= (int)($counts['disabled_blocks'] ?? count($disabled)); ?></span>
                <span>Правил меню: <?= (int)($counts['menu_patterns'] ?? 0); ?></span>
                <span>Правил cron: <?= (int)($counts['cron_patterns'] ?? 0); ?></span>
                <span>Правил public: <?= (int)($counts['public_patterns'] ?? 0); ?></span>
                <span>Обновлено: <?= $this->h((string)($policy['generated_at'] ?? 'ещё нет')); ?></span>
            </div>
            <div class="upm-policy-files">
                <div><b>Меню:</b> <span class="upm-mono">data/system/uptime_gate_monitor/menu_suppression.json</span></div>
                <div><b>Cron:</b> <span class="upm-mono">data/system/uptime_gate_monitor/cron_denylist.json</span></div>
                <div><b>Public:</b> <span class="upm-mono">data/system/uptime_gate_monitor/public_guard.json</span></div>
                <div><b>Helper:</b> <span class="upm-mono">data/system/uptime_gate_monitor/module_state.php</span></div>
            </div>
            <?php if ($disabled): ?><div class="upm-disabled-list"><?php foreach ($disabled as $d): ?><div class="upm-disabled-item"><strong><?= $this->h((string)($d['title'] ?? $d['key'] ?? '')); ?></strong><span><?= $this->h($this->disableModeRu((string)($d['mode'] ?? 'safe_flag'))); ?></span></div><?php endforeach; ?></div><?php else: ?><div class="upm-empty">Отключённых блоков нет. Все runtime-политики пустые.</div><?php endif; ?>
        </section>
        <?php return (string)ob_get_clean();
    }


    private function renderPolicyApplication(): string
    {
        $policy = $this->runtimePolicy();
        $state = $this->policyApplicationState();
        $counts = (array)($policy['counts'] ?? []);
        $disabled = (array)($policy['disabled_blocks'] ?? []);
        ob_start(); ?>
        <section class="upm-card">
            <div class="upm-card-head">
                <div><h3>Применение runtime-политик</h3><p>Здесь видно, какие политики реально созданы, читаются ли файлы и есть ли слой core-hook. Это финальный контроль перед боевым отключением больших блоков.</p></div>
                <div class="upm-actions-inline">
                    <form method="post" action="<?= $this->actionUrl('policies'); ?>"><?= $this->actionFields('sync_block_policies','policies'); ?><button class="upm-btn upm-small">Пересобрать политики</button></form>
                    <form method="post" action="<?= $this->actionUrl('policies'); ?>" onsubmit="return confirm('Аварийно включить все блоки и очистить политики меню/cron/public?')"><?= $this->actionFields('emergency_reset_all','policies'); ?><button class="upm-btn upm-small upm-danger">Вернуть все блоки CMS</button></form>
                </div>
            </div>
            <div class="upm-mini-summary">
                <span>Отключено блоков: <?= (int)($counts['disabled_blocks'] ?? count($disabled)); ?></span>
                <span>Меню: <?= (int)($counts['menu_patterns'] ?? 0); ?> правил</span>
                <span>Cron: <?= (int)($counts['cron_patterns'] ?? 0); ?> правил</span>
                <span>Public: <?= (int)($counts['public_patterns'] ?? 0); ?> правил</span>
                <span>Core-hook: <?= !empty($state['core_hook_loaded']) ? 'найден' : 'не найден'; ?></span>
                <span>Последняя синхронизация: <?= $this->h((string)($policy['generated_at'] ?? 'ещё нет')); ?></span>
            </div>
            <div class="upm-table-wrap"><table class="upm-table"><thead><tr><th>Слой</th><th>Файл</th><th>Состояние</th><th>Правил</th><th>Комментарий</th></tr></thead><tbody>
                <?php foreach ((array)$state['files'] as $row): ?><tr><td><strong><?= $this->h((string)$row['label']); ?></strong></td><td><span class="upm-mono"><?= $this->h((string)$row['rel']); ?></span></td><td><?= $this->pill((string)$row['status']); ?></td><td><?= (int)($row['rules'] ?? 0); ?></td><td><?= $this->h((string)$row['message']); ?></td></tr><?php endforeach; ?>
            </tbody></table></div>
            <?php if ($disabled): ?><h4>Отключённые блоки</h4><div class="upm-disabled-list"><?php foreach ($disabled as $d): ?><div class="upm-disabled-item"><strong><?= $this->h((string)($d['title'] ?? $d['key'] ?? '')); ?></strong><span><?= $this->h($this->disableModeRu((string)($d['mode'] ?? 'safe_flag'))); ?></span></div><?php endforeach; ?></div><?php else: ?><div class="upm-empty">Отключённых блоков нет. Все политики пустые, меню/cron/public работают в штатном режиме.</div><?php endif; ?>
        </section>
        <?php return (string)ob_get_clean();
    }

    private function renderSelfTest(array $bridge): string
    {
        $test = $this->selfTest($bridge);
        ob_start(); ?>
        <section class="upm-card">
            <div class="upm-card-head"><div><h3>Self-test ENIX Uptime Gate Monitor</h3><p>Проверка самого модуля: bridge, права, политики, core-hook и связка с Cron Center.</p></div><div><?= $this->pill((string)($test['status'] ?? 'unknown')); ?></div></div>
            <div class="upm-advice"><?= $this->h((string)($test['message'] ?? '')); ?></div>
            <div class="upm-actions-inline"><form method="post" action="<?= $this->actionUrl('selftest'); ?>"><?= $this->actionFields('run_self_test','selftest'); ?><button class="upm-btn upm-primary">Запустить self-test</button></form></div>
            <div class="upm-table-wrap"><table class="upm-table"><thead><tr><th>Проверка</th><th>Статус</th><th>Детали</th><th>Что сделать</th></tr></thead><tbody><?php foreach ((array)($test['checks'] ?? []) as $c): ?><tr><td><strong><?= $this->h((string)$c['title']); ?></strong></td><td><?= $this->pill((string)$c['status']); ?></td><td><?= $this->h((string)$c['details']); ?></td><td><?= $this->h((string)($c['advice'] ?? '')); ?></td></tr><?php endforeach; ?></tbody></table></div>
        </section>
        <?php return (string)ob_get_clean();
    }

    private function renderAdminReport(array $report, array $bridge, array $blocks): string
    {
        if (!$report) {
            $report = ['summary'=>[], 'slow_spots'=>[], 'blocks'=>$blocks, 'bridges'=>$bridge, 'self_test'=>$this->selfTest($bridge)];
        }
        if (empty($report['final_admin_report'])) { $report['final_admin_report'] = $this->buildFinalAdminReport($report); }
        $r = (array)$report['final_admin_report'];
        ob_start(); ?>
        <section class="upm-card upm-final-report">
            <div class="upm-card-head"><div><h3>Финальный отчёт администратора</h3><p>Короткий вывод: работает ли CMS, что тормозит, что отключено и что сделать дальше.</p></div><div><?= $this->pill((string)($r['status'] ?? 'unknown')); ?></div></div>
            <h4><?= $this->h((string)($r['headline'] ?? 'Нет данных. Запусти проверку.')); ?></h4>
            <div class="upm-mini-summary">
                <?php foreach ((array)($r['facts'] ?? []) as $fact): ?><span><?= $this->h((string)$fact); ?></span><?php endforeach; ?>
            </div>
            <?php if (!empty($r['findings'])): ?><h4>Что обнаружено</h4><ul class="upm-evidence"><?php foreach ((array)$r['findings'] as $f): ?><li><?= $this->h((string)$f); ?></li><?php endforeach; ?></ul><?php endif; ?>
            <?php if (!empty($r['recommendations'])): ?><h4>Что делать дальше</h4><div class="upm-slow-list"><?php foreach ((array)$r['recommendations'] as $rec): ?><div class="upm-advice"><?= $this->h((string)$rec); ?></div><?php endforeach; ?></div><?php endif; ?>
        </section>
        <?php return (string)ob_get_clean();
    }

    private function renderAdminConclusionBox(array $report): string
    {
        if (!$report) { return '<section class="upm-card"><h3>Финальный вывод</h3><div class="upm-empty">Пока нет полного отчёта. Нажми «Проверить сейчас».</div></section>'; }
        $r = (array)($report['final_admin_report'] ?? $this->buildFinalAdminReport($report));
        $items = '';
        foreach (array_slice((array)($r['recommendations'] ?? []), 0, 3) as $rec) { $items .= '<li>' . $this->h((string)$rec) . '</li>'; }
        return '<section class="upm-card"><div class="upm-card-head"><div><h3>Финальный вывод</h3><p>' . $this->h((string)($r['headline'] ?? 'Нет данных.')) . '</p></div>' . $this->pill((string)($r['status'] ?? 'notice')) . '</div>' . ($items !== '' ? '<ul class="upm-evidence">' . $items . '</ul>' : '') . '<a class="upm-btn upm-small" href="index.php?page=uptime_gate&uptime_tab=report">Открыть полный отчёт</a></section>';
    }

    private function selfTest(array $bridge = []): array
    {
        if (!$bridge) { $bridge = $this->ensurePublicBridges(); }
        $checks = [];
        $add = static function(string $title, string $status, string $details, string $advice = '') use (&$checks): void { $checks[] = ['title'=>$title,'status'=>$status,'details'=>$details,'advice'=>$advice]; };
        $add('data/system/uptime_gate_monitor', is_dir($this->dataDir) && is_writable($this->dataDir) ? 'ok' : 'critical', is_dir($this->dataDir) ? (is_writable($this->dataDir) ? 'Каталог есть и доступен для записи.' : 'Каталог есть, но недоступен для записи.') : 'Каталог не создан.', 'Проверить права на data/system/uptime_gate_monitor.');
        $add('Public endpoint /uptime-monitor-run.php', is_file($this->rootDir . '/uptime-monitor-run.php') ? 'ok' : 'critical', is_file($this->rootDir . '/uptime-monitor-run.php') ? 'Файл найден.' : 'Файл не найден.', 'Переустановить Uptime Monitor 1.5.0 или открыть dashboard для создания bridge.');
        $add('Fallback endpoint /health-cron.php', is_file($this->rootDir . '/health-cron.php') ? 'ok' : 'warning', is_file($this->rootDir . '/health-cron.php') ? 'Файл найден.' : 'Fallback не найден.', 'Переустановить расширение или нажать «Проверить сейчас».');
        $coreHook = $this->rootDir . '/core/UptimeMonitorRuntimePolicy.php';
        $adminIndex = $this->rootDir . '/admin/index.php';
        $publicIndex = $this->rootDir . '/index.php';
        $adminCode = is_file($adminIndex) ? (string)@file_get_contents($adminIndex) : '';
        $publicCode = is_file($publicIndex) ? (string)@file_get_contents($publicIndex) : '';
        $add('Core hook файл', is_file($coreHook) ? 'ok' : 'warning', is_file($coreHook) ? 'core/UptimeMonitorRuntimePolicy.php найден.' : 'Core hook не найден.', 'Установить core-hook fix-only пакет через Центр обновлений CMS.');
        $gateClass = $this->rootDir . '/core/UptimeGate/UptimeGate.php';
        $add('Kernel Uptime Gate', is_file($gateClass) ? 'ok' : 'critical', is_file($gateClass) ? 'core/UptimeGate/UptimeGate.php найден: admin/public/router/cron/EX могут физически останавливать runtime-ветки.' : 'Ядровой Uptime Gate не найден.', 'Установить Uptime Gate Monitor 2.0 hotfix.');
        if (class_exists('\Enix\UptimeGate\UptimeGate')) {
            foreach ((array)(\Enix\UptimeGate\UptimeGate::selfTest($this->rootDir)['checks'] ?? []) as $gateCheck) {
                $add('Gate: ' . (string)($gateCheck['title'] ?? ''), (string)($gateCheck['status'] ?? 'notice'), (string)($gateCheck['details'] ?? ''), 'Проверить установку ядрового hotfix.');
            }
        }
        $add('Admin menu/admin guard hook', $adminCode !== '' && str_contains($adminCode, 'UptimeMonitorRuntimePolicy') ? 'ok' : 'warning', $adminCode !== '' && str_contains($adminCode, 'UptimeMonitorRuntimePolicy') ? 'admin/index.php подключает runtime policy.' : 'admin/index.php не содержит явного подключения hook.', 'Установить или переустановить core-hook пакет.');
        $add('Public guard hook', $publicCode !== '' && str_contains($publicCode, 'UptimeMonitorRuntimePolicy') ? 'ok' : 'notice', $publicCode !== '' && str_contains($publicCode, 'UptimeMonitorRuntimePolicy') ? 'Публичный index.php подключает runtime policy.' : 'В публичном index.php hook не найден или public guard не нужен.', 'Если public-блоки должны отключаться, установить core-hook пакет.');
        foreach ([['block_runtime_policy.json',$this->policyFile],['menu_suppression.json',$this->menuPolicyFile],['cron_denylist.json',$this->cronPolicyFile],['public_guard.json',$this->publicPolicyFile],['module_state.php',$this->runtimeHelperFile]] as $pair) {
            [$name,$file] = $pair;
            $status = is_file($file) ? 'ok' : ($name === 'module_state.php' ? 'warning' : 'notice');
            $details = is_file($file) ? 'Файл найден, размер ' . $this->formatBytes((int)@filesize($file)) . '.' : 'Файл пока не создан.';
            $add('Policy: ' . $name, $status, $details, 'Нажать «Синхронизировать политики».');
        }
        $cronManifest = $this->rootDir . '/extensions/vendor/enix_cron_center/enix-extension.json';
        $cronBridge = $this->rootDir . '/cron-center-run.php';
        $add('Cron Center', is_file($cronManifest) ? (is_file($cronBridge) ? 'ok' : 'warning') : 'notice', is_file($cronManifest) ? (is_file($cronBridge) ? 'Cron Center установлен, bridge найден.' : 'Cron Center установлен, но bridge не найден.') : 'Cron Center не найден.', 'Установить Cron Center 1.1.6+ и нажать «Обновить список задач».');
        $status = 'ok';
        foreach ($checks as $c) { if ($c['status'] === 'critical') { $status = 'critical'; break; } if ($c['status'] === 'warning' && $status === 'ok') { $status = 'warning'; } }
        $message = $status === 'ok' ? 'Self-test пройден. Uptime Monitor готов к боевому использованию.' : ($status === 'warning' ? 'Self-test прошёл с предупреждениями. Основной модуль работает, но часть интеграций стоит проверить.' : 'Self-test нашёл критичные проблемы. Сначала исправить их, затем применять отключение блоков.');
        return ['status'=>$status,'message'=>$message,'checked_at'=>$this->now(),'checks'=>$checks];
    }

    private function policyApplicationState(): array
    {
        $files = [];
        $defs = [
            ['label'=>'Блоки','rel'=>'data/system/uptime_gate_monitor/block_runtime_policy.json','path'=>$this->policyFile],
            ['label'=>'Меню','rel'=>'data/system/uptime_gate_monitor/menu_suppression.json','path'=>$this->menuPolicyFile],
            ['label'=>'Cron','rel'=>'data/system/uptime_gate_monitor/cron_denylist.json','path'=>$this->cronPolicyFile],
            ['label'=>'Public','rel'=>'data/system/uptime_gate_monitor/public_guard.json','path'=>$this->publicPolicyFile],
            ['label'=>'Helper','rel'=>'data/system/uptime_gate_monitor/module_state.php','path'=>$this->runtimeHelperFile],
        ];
        foreach ($defs as $d) {
            $exists = is_file((string)$d['path']);
            $json = $exists && preg_match('~\.json$~', (string)$d['path']) ? $this->readJsonFileSafe((string)$d['path']) : [];
            $rules = is_array($json['rules'] ?? null) ? count((array)$json['rules']) : (is_array($json['disabled_blocks'] ?? null) ? count((array)$json['disabled_blocks']) : 0);
            $files[] = ['label'=>$d['label'],'rel'=>$d['rel'],'status'=>$exists ? 'ok' : 'notice','rules'=>$rules,'message'=>$exists ? 'Файл создан и читается.' : 'Файл ещё не создан. Нажми «Синхронизировать политики».'];
        }
        return ['files'=>$files,'core_hook_loaded'=>is_file($this->rootDir . '/core/UptimeMonitorRuntimePolicy.php')];
    }

    private function buildFinalAdminReport(array $report): array
    {
        $summary = (array)($report['summary'] ?? []);
        $spots = (array)($report['slow_spots'] ?? []);
        $policy = $this->runtimePolicy();
        $counts = (array)($policy['counts'] ?? []);
        $self = (array)($report['self_test'] ?? []);
        $critical = (int)($summary['critical'] ?? 0);
        $warnings = (int)($summary['warnings'] ?? 0);
        $selfStatus = (string)($self['status'] ?? 'notice');
        $status = $critical > 0 || $selfStatus === 'critical' ? 'critical' : ($warnings > 0 || $selfStatus === 'warning' ? 'warning' : 'ok');
        $headline = $status === 'ok' ? 'CMS работает штатно. Критичных тормозов и проблем интеграции не найдено.' : ($status === 'warning' ? 'CMS работает, но есть предупреждения: стоит проверить медленные места и интеграции.' : 'Есть критичные проблемы: сначала устранить их, затем включать/отключать блоки.');
        $facts = [
            'Страниц: ' . (int)($summary['pages'] ?? 0),
            'Средний отклик: ' . (int)($summary['avg_ms'] ?? 0) . ' ms',
            'Максимум: ' . (int)($summary['max_ms'] ?? 0) . ' ms',
            'Критично: ' . $critical,
            'Предупреждений: ' . $warnings,
            'Отключено блоков: ' . (int)($counts['disabled_blocks'] ?? 0),
            'Self-test: ' . strtoupper($selfStatus),
        ];
        $findings = [];
        foreach (array_slice($spots, 0, 5) as $s) { $findings[] = (string)($s['place'] ?? '') . ': ' . (string)($s['culprit'] ?? $s['reason'] ?? ''); }
        if (!$findings) { $findings[] = 'Явных виновников тормозов не найдено. Продолжай регулярный мониторинг через Cron Center.'; }
        $recommendations = [];
        if ((int)($counts['disabled_blocks'] ?? 0) > 0) { $recommendations[] = 'Проверить вкладку «Политики»: убедиться, что меню, cron и public guard применились к отключённым блокам.'; }
        if ($selfStatus !== 'ok') { $recommendations[] = 'Открыть вкладку «Self-test» и исправить предупреждения: endpoint, core-hook, права data/extensions или Cron Center.'; }
        if ($spots) { foreach (array_slice($spots, 0, 3) as $s) { $recommendations[] = (string)($s['advice'] ?? 'Проверить проблему: ' . (string)($s['place'] ?? '')); } }
        if (!$recommendations) { $recommendations[] = 'Оставить общий cron через Cron Center и смотреть динамику отклика в истории.'; }
        return ['status'=>$status,'headline'=>$headline,'facts'=>$facts,'findings'=>array_values(array_unique($findings)),'recommendations'=>array_values(array_unique($recommendations)),'generated_at'=>$this->now()];
    }

    private function emergencyResetAll(string $source): void
    {
        @file_put_contents($this->blocksFile, '{}', LOCK_EX);
        $this->syncRuntimePolicies($this->blockInventory(true));
        @file_put_contents($this->dataDir . '/last_emergency_reset.json', json_encode(['source'=>$source,'at'=>$this->now(),'message'=>'All Uptime Monitor block switches were enabled and runtime policies were cleared.'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT), LOCK_EX);
        $this->recordHistory(['started_at'=>$this->now(),'source'=>$source,'ok'=>true,'duration_ms'=>0,'summary'=>['critical'=>0,'warnings'=>0,'issues'=>0]]);
    }

    private function readJsonFileSafe(string $file): array
    {
        if (!is_file($file)) { return []; }
        $json = json_decode((string)@file_get_contents($file), true);
        return is_array($json) ? $json : [];
    }

    private function settings(): array
    {
        $defaults = ['enabled' => true, 'public_token' => '', 'admin_action_token' => '', 'slow_ms' => 1500, 'critical_ms' => 3000, 'asset_limit' => 25, 'history_limit' => 200, 'check_assets' => true, 'check_files' => true, 'check_blocks' => true, 'check_database' => true, 'check_extensions' => true, 'extra_urls' => [], 'created_at' => $this->now()];
        $data = [];
        if (is_file($this->settingsFile)) { $j = json_decode((string)@file_get_contents($this->settingsFile), true); if (is_array($j)) { $data = $j; } }
        $s = array_merge($defaults, $data);
        $changed = false;
        if ((string)$s['public_token'] === '') { $s['public_token'] = $this->randomToken(24); $changed = true; }
        if ((string)$s['admin_action_token'] === '') { $s['admin_action_token'] = $this->randomToken(16); $changed = true; }
        if (!is_array($s['extra_urls'])) { $s['extra_urls'] = []; $changed = true; }
        if ($changed) { $this->saveSettings($s); }
        return $s;
    }

    private function saveSettings(array $s): void { @file_put_contents($this->settingsFile, json_encode($s, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT), LOCK_EX); }
    private function lastReport(): array
    {
        if (!is_file($this->lastReportFile)) { return []; }
        $j = json_decode((string)@file_get_contents($this->lastReportFile), true);
        if (!is_array($j)) { return []; }
        $clean = $this->sanitizeReportForStorage($j);
        if ($clean !== $j) {
            @file_put_contents($this->lastReportFile, json_encode($clean, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT), LOCK_EX);
        }
        return $clean;
    }
    private function saveLastReport(array $r): void
    {
        $r = $this->sanitizeReportForStorage($r);
        @file_put_contents($this->lastReportFile, json_encode($r, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT), LOCK_EX);
    }
    private function recordHistory(array $r): void { @file_put_contents($this->historyFile, json_encode(['started_at'=>$r['started_at']??$this->now(),'source'=>$r['source']??'','ok'=>!empty($r['ok']),'duration_ms'=>(int)($r['duration_ms']??0),'summary'=>$r['summary']??[]], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n", FILE_APPEND | LOCK_EX); $this->trimJsonl($this->historyFile, (int)$this->settings()['history_limit']); }
    private function recentHistory(int $limit): array { if (!is_file($this->historyFile)) { return []; } $lines = file($this->historyFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: []; $rows=[]; foreach (array_reverse(array_slice($lines, -$limit)) as $line) { $r=json_decode($line,true); if(is_array($r))$rows[]=$r; } return $rows; }
    private function blockSwitches(): array { if (!is_file($this->blocksFile)) { return []; } $j = json_decode((string)@file_get_contents($this->blocksFile), true); return is_array($j) ? $j : []; }
    private function saveBlockSwitches(array $b): void { @file_put_contents($this->blocksFile, json_encode($b, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT), LOCK_EX); }

    private function actionFields(string $action, string $tab): string
    {
        $s = $this->settings();
        $csrf = (string)($_SESSION['csrf_token'] ?? '');
        return '<input type="hidden" name="uptime_action" value="' . $this->h($action) . '"><input type="hidden" name="uptime_admin_token" value="' . $this->h((string)$s['admin_action_token']) . '"><input type="hidden" name="csrf_token" value="' . $this->h($csrf) . '">';
    }
    private function actionUrl(string $tab): string { return 'index.php?page=uptime_gate&amp;uptime_tab=' . rawurlencode($tab); }
    private function checkActionToken(): void { $expected=(string)$this->settings()['admin_action_token']; $got=(string)($_POST['uptime_admin_token']??''); if($expected===''||!hash_equals($expected,$got)){ throw new \RuntimeException('Сессия действия устарела. Обнови страницу Uptime Monitor.'); } }
    private function tabLink(string $key, string $title, string $active): string { $url = 'index.php?' . http_build_query(['page'=>'uptime_gate','uptime_tab'=>$key]); return '<a class="upm-tab ' . ($key===$active?'active':'') . '" href="' . $this->h($url) . '">' . $this->h($title) . '</a>'; }
    private function statCard(string $title, string $value, string $text, string $tone = ''): string { return '<div class="upm-stat ' . $this->h($tone) . '"><div class="upm-stat-value">' . $this->h($value) . '</div><div class="upm-stat-title">' . $this->h($title) . '</div><div class="upm-muted">' . $this->h($text) . '</div></div>'; }
    private function pill(string $status): string { return '<span class="upm-pill ' . $this->statusClass($status) . '">' . $this->h($this->levelRu($status)) . '</span>'; }
    private function statusClass(string $s): string { return $s === 'ok' ? 'ok' : (in_array($s, ['critical','fail'], true) ? 'fail' : (in_array($s, ['warning','warn'], true) ? 'warn' : 'notice')); }
    private function levelRu(string $s): string { return ['ok'=>'OK','warning'=>'предупреждение','warn'=>'предупреждение','critical'=>'критично','fail'=>'ошибка','notice'=>'заметка','unknown'=>'неизвестно'][$s] ?? $s; }
    private function browserUserAgent(): string { return 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0 Safari/537.36'; }
    private function siteBaseUrl(): string
    {
        $https = false;
        if (class_exists('\\Enix\\Security\\TrustedProxyResolver') && method_exists('\\Enix\\Security\\TrustedProxyResolver', 'isHttps')) {
            try { $https = (bool)\Enix\Security\TrustedProxyResolver::isHttps($this->config); }
            catch (Throwable $e) { $https = false; }
        } else {
            $httpsValue = strtolower((string)($_SERVER['HTTPS'] ?? ''));
            $forwarded = strtolower(trim(explode(',', (string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ''))[0] ?? ''));
            $port = (int)($_SERVER['SERVER_PORT'] ?? 0);
            $https = in_array($httpsValue, ['1', 'on', 'true'], true) || $forwarded === 'https' || $port === 443;
        }
        $host = (string)($_SERVER['HTTP_HOST'] ?? 'localhost');
        $host = preg_replace('/[^A-Za-z0-9.\-:\[\]]/', '', $host) ?: 'localhost';
        return ($https ? 'https' : 'http') . '://' . $host;
    }
    private function absoluteUrl(string $url, string $base, string $current): string { if (preg_match('~^https?://~i',$url)) return $url; if (str_starts_with($url,'//')) return (str_starts_with($base,'https:')?'https:':'http:').$url; if (str_starts_with($url,'/')) return rtrim($base,'/').$url; return rtrim(dirname($current),'/').'/'.$url; }
    private function normalizeLines(string $s): array { $out=[]; foreach (preg_split('~\R+~u',$s) ?: [] as $line) { $line=trim($line); if($line!=='')$out[]=$line; } return array_values(array_unique($out)); }
    private function sanitizeReportForStorage(array $report): array
    {
        if (empty($report['pages']) || !is_array($report['pages'])) {
            return $report;
        }
        foreach ($report['pages'] as &$page) {
            if (!is_array($page) || !array_key_exists('body_sample', $page)) {
                continue;
            }
            $body = is_string($page['body_sample']) ? $page['body_sample'] : '';
            if ($body !== '') {
                $page['body_sha256'] = hash('sha256', $body);
                if (empty($page['ok'])) {
                    $text = preg_replace('~<script\b[^>]*>.*?</script>~is', ' [script removed] ', $body) ?? '';
                    $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
                    $text = preg_replace('/\b[A-Fa-f0-9]{32,}\b/', '[redacted-token]', $text) ?? '';
                    $text = preg_replace('/\b[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}\b/i', '[redacted-email]', $text) ?? '';
                    $text = preg_replace('/(?i)(password|passwd|secret|token|csrf|authorization)\s*[:=]\s*[^\s,;]+/', '$1=[redacted]', $text) ?? '';
                    $page['body_excerpt'] = function_exists('mb_substr') ? mb_substr(trim($text), 0, 16384, 'UTF-8') : substr(trim($text), 0, 16384);
                }
            }
            unset($page['body_sample']);
        }
        unset($page);
        $report['body_storage_policy'] = 'success-body-omitted; failed-body-text-redacted-16kb';
        return $report;
    }
    private function writeJsonFileAtomic(string $file, array $data): bool
    {
        $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
        if (!is_string($json)) { return false; }
        $tmp = $file . '.tmp';
        if (@file_put_contents($tmp, $json, LOCK_EX) === false) { return false; }
        if (@rename($tmp, $file)) { return true; }
        @unlink($tmp);
        return false;
    }

    private function ensureRuntimeDirs(): void { if (!is_dir($this->dataDir)) { @mkdir($this->dataDir, 0775, true); } }
    private function now(): string { return date('Y-m-d H:i:s'); }
    private function h(string $s): string { return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
    private function randomToken(int $bytes): string { try { return bin2hex(random_bytes($bytes)); } catch (Throwable $e) { return sha1(uniqid('', true) . mt_rand()); } }
    private function formatBytes(int $b): string { if($b>=1073741824)return round($b/1073741824,1).' GB'; if($b>=1048576)return round($b/1048576,1).' MB'; if($b>=1024)return round($b/1024,1).' KB'; return $b.' B'; }
    private function dirSizeSafe(string $path, int $limit): int { if (is_file($path)) return (int)@filesize($path); if(!is_dir($path))return 0; $size=0;$count=0; try { $it=new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($path, \FilesystemIterator::SKIP_DOTS)); foreach($it as $f){ $size += (int)$f->getSize(); $count++; if($count>$limit)break; } } catch(Throwable $e){} return $size; }
    private function trimJsonl(string $file, int $limit): void { if(!is_file($file))return; $lines=file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: []; if(count($lines)>$limit) @file_put_contents($file, implode("\n", array_slice($lines, -$limit))."\n", LOCK_EX); }
    private function log(string $event, array $data=[]): void { @file_put_contents($this->logFile, json_encode(['time'=>$this->now(),'event'=>$event,'data'=>$data], JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)."\n", FILE_APPEND|LOCK_EX); $this->trimJsonl($this->logFile, 500); }

    private function css(): string
    {
        return <<<'CSS'
.upm{font:14px/1.45 system-ui,-apple-system,Segoe UI,Roboto,Arial,sans-serif;color:#111827}.upm *{box-sizing:border-box}.upm-hero{display:flex;justify-content:space-between;gap:18px;align-items:flex-start;background:linear-gradient(135deg,#059669,#2563eb);color:#fff;border-radius:18px;padding:22px;margin:0 0 16px}.upm-kicker{font-size:12px;text-transform:uppercase;letter-spacing:.08em;opacity:.85}.upm-hero h2{margin:6px 0 8px;font-size:27px}.upm-hero p{margin:0;max-width:820px;opacity:.92}.upm-actions{display:flex;flex-direction:column;gap:8px;min-width:220px}.upm-btn{display:inline-flex;align-items:center;justify-content:center;border:0;border-radius:10px;padding:9px 13px;background:#e5e7eb;color:#111827;text-decoration:none;font-weight:800;cursor:pointer;min-height:38px}.upm-primary{background:#2563eb;color:#fff}.upm-danger{background:#dc2626;color:#fff}.upm-small{font-size:12px;min-height:30px;padding:6px 10px}.upm-alert{padding:11px 13px;border-radius:12px;margin-bottom:12px;border:1px solid}.upm-ok{background:#ecfdf3;color:#05603a;border-color:#bbf7d0}.upm-error{background:#fff1f2;color:#9f1239;border-color:#fecdd3}.upm-tabs{display:flex;gap:8px;flex-wrap:wrap;background:#fff;border:1px solid #e5e7eb;border-radius:14px;padding:8px;margin-bottom:14px}.upm-tab{padding:8px 11px;border-radius:10px;text-decoration:none;color:#334155;font-weight:800;background:#f8fafc}.upm-tab.active{background:#2563eb;color:#fff}.upm-stats{display:grid;grid-template-columns:repeat(6,minmax(0,1fr));gap:12px;margin-bottom:16px}.upm-stat,.upm-card{background:#fff;border:1px solid #e5e7eb;border-radius:16px;box-shadow:0 8px 22px rgba(15,23,42,.05)}.upm-stat{padding:14px}.upm-stat.ok{background:#ecfdf3}.upm-stat.warn{background:#fffbeb}.upm-stat.fail{background:#fff1f2}.upm-stat-value{font-size:25px;font-weight:900}.upm-stat-title{font-weight:900}.upm-muted{color:#6b7280;font-size:12px}.upm-probe-note{margin-top:6px;padding:7px 9px;border-radius:10px;background:#fff7ed;color:#9a3412;font-size:12px;line-height:1.35}.upm-card{padding:16px;margin-bottom:16px}.upm-card-head{display:flex;justify-content:space-between;gap:12px;align-items:flex-start;margin-bottom:12px}.upm-card h3,.upm-block h4{margin:0 0 4px}.upm-card p{margin:0;color:#6b7280}.upm-grid2{display:grid;grid-template-columns:1fr 1fr;gap:14px}.upm-label{font-size:12px;font-weight:900;color:#374151;margin:10px 0 4px;text-transform:uppercase;letter-spacing:.04em}.upm-copy,.upm-settings input,.upm-settings textarea{width:100%;border:1px solid #d1d5db;border-radius:10px;padding:10px;background:#f9fafb}.upm-copy{font:13px ui-monospace,SFMono-Regular,Menlo,Consolas,monospace}.upm-mono{font-family:ui-monospace,SFMono-Regular,Menlo,Consolas,monospace;font-size:12px;word-break:break-all}.upm-autosync-note{margin:.45rem 0 0;color:#166534;background:#ecfdf5;border:1px solid #bbf7d0;border-radius:12px;padding:.55rem .7rem;font-size:.9rem}.upm-table-wrap{overflow:auto}.upm-table{width:100%;border-collapse:separate;border-spacing:0}.upm-table th,.upm-table td{text-align:left;padding:10px;border-bottom:1px solid #e5e7eb;vertical-align:top}.upm-table th{font-size:12px;text-transform:uppercase;color:#64748b}.upm-url{max-width:560px;word-break:break-all}.upm-pill{display:inline-flex;border-radius:999px;padding:4px 9px;font-size:12px;font-weight:900}.upm-pill.ok{background:#dcfce7;color:#166534}.upm-pill.warn{background:#fef3c7;color:#92400e}.upm-pill.fail{background:#fee2e2;color:#991b1b}.upm-pill.notice{background:#e5e7eb;color:#374151}.upm-empty{padding:18px;border:1px dashed #cbd5e1;border-radius:12px;color:#64748b;text-align:center;background:#f8fafc}.upm-slow{padding:12px;border:1px solid #e5e7eb;border-radius:14px;margin-bottom:10px;background:#fcfcfd;display:grid;gap:5px}.upm-advice{background:#f8fafc;border-radius:10px;padding:8px;color:#334155}.upm-slow-head{display:flex;align-items:center;gap:8px;flex-wrap:wrap}.upm-culprit{padding:7px 9px;border-radius:10px;background:#eff6ff;color:#1e3a8a}.upm-evidence{margin:0;padding-left:19px;color:#475569}.upm-evidence li{margin:2px 0}.upm-mini-summary{display:flex;flex-wrap:wrap;gap:8px;margin:10px 0 12px}.upm-mini-summary span{display:inline-flex;border-radius:999px;background:#f1f5f9;color:#334155;padding:5px 9px;font-size:12px;font-weight:800}.upm-risk{display:inline-flex;border-radius:999px;background:#fff7ed;color:#9a3412;padding:3px 7px;font-size:11px;font-weight:800;margin:2px 2px 2px 0}.upm-blocks{display:grid;grid-template-columns:1fr;gap:12px}.upm-block{border:1px solid #e5e7eb;border-radius:14px;padding:14px;background:#fcfcfd}.upm-block{display:grid;gap:10px}.upm-block-actions{display:flex;gap:8px;align-items:center}.upm-lock{font-weight:900;color:#64748b}.upm-toggle{border:0;border-radius:999px;padding:7px 13px;font-weight:900;background:#fee2e2;color:#991b1b}.upm-toggle.on{background:#dcfce7;color:#166534}.upm-items{margin-top:8px;padding:8px;background:#f8fafc;border-radius:10px;max-height:180px;overflow:auto}.upm-history{display:flex;gap:10px;align-items:center;flex-wrap:wrap;border-bottom:1px solid #e5e7eb;padding:10px 0}.upm-settings{display:grid;grid-template-columns:1fr 1fr;gap:12px}.upm-settings label{display:grid;gap:5px;font-weight:700}.upm-settings textarea{min-height:110px;grid-column:1/-1}.upm-actions-inline{display:flex;gap:8px;flex-wrap:wrap;justify-content:flex-end}.upm-policy-files{display:grid;grid-template-columns:1fr 1fr;gap:8px;background:#f8fafc;border-radius:12px;padding:10px;margin:10px 0}.upm-disabled-list{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:8px;margin-top:10px}.upm-disabled-item{display:flex;justify-content:space-between;gap:8px;border:1px solid #e5e7eb;background:#fff;border-radius:10px;padding:8px}.upm-disabled-item span{font-size:12px;color:#64748b;font-weight:800}@media(max-width:900px){.upm-hero,.upm-card-head{flex-direction:column}.upm-actions{width:100%}.upm-actions-inline{width:100%;justify-content:stretch}.upm-actions-inline form{width:100%}.upm-stats{grid-template-columns:1fr 1fr}.upm-grid2,.upm-settings,.upm-policy-files,.upm-disabled-list{grid-template-columns:1fr}.upm-btn{width:100%}}@media(max-width:560px){.upm-stats{grid-template-columns:1fr}.upm-tabs{overflow:auto;flex-wrap:nowrap}.upm-tab{white-space:nowrap}}
CSS;
    }
    private function js(): string { return "document.addEventListener('click',function(e){var el=e.target;if(!el.classList||!el.classList.contains('upm-copy'))return;el.select();try{document.execCommand('copy')}catch(_){}});"; }
}
