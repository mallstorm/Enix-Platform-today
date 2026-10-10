<?php
namespace EnixExtension\EnixCronCenter;

use Enix\Extensions\EnixExtensionInterface;
use Enix\Extensions\ExtensionRegistry;
use Throwable;

final class EnixCronCenterExtension implements EnixExtensionInterface
{
    private array $manifest;
    private array $config;
    private string $rootDir;
    private string $dataDir;
    private string $tasksFile;
    private string $runsFile;
    private string $settingsFile;
    private string $logFile;
    private string $message = '';
    private string $error = '';

    public function __construct(array $manifest = [], array $config = [], string $rootDir = '')
    {
        $this->manifest = $manifest;
        $this->config = $config;
        $this->rootDir = rtrim(str_replace('\\', '/', $rootDir !== '' ? $rootDir : dirname(__DIR__, 5)), '/');
        $this->dataDir = $this->rootDir . '/data/extensions/enix_cron_center';
        $this->tasksFile = $this->dataDir . '/tasks.json';
        $this->runsFile = $this->dataDir . '/runs.jsonl';
        $this->settingsFile = $this->dataDir . '/settings.json';
        $this->logFile = $this->dataDir . '/cron_center.log';
        $this->ensureRuntimeDirs();
    }

    public function id(): string
    {
        return 'enix_cron_center';
    }

    public function title(): string
    {
        return 'ENIX Cron Center EX';
    }

    public function register(ExtensionRegistry $registry): void
    {
        $registry->addAdminPage('dashboard', 'Cron Center', function (array $context = []): string {
            return $this->renderPage($context);
        }, [
            'description' => 'Мониторинг cron-задач ENIX PLATFORM: один общий cron, статусы запусков, корректное открытие модулей и Uptime Monitor без CLI-дубля',
            'icon' => '⏱',
            'menu_section' => 'integrations',
            'menu_title' => 'Cron Center',
            'menu_badge' => 'ex',
            'menu_badge_tone' => 'ex',
        ]);
    }

    public function renderPage(array $context = []): string
    {
        $this->handleRequest();
        // Cron Center 1.1: задачи не настраиваются здесь повторно. Мы синхронизируем обнаруженные задачи,
        // а настройки самих модулей остаются в VPN Watch, RSS Center, Cloud Sync и других расширениях.
        $this->discoverTasks(false);

        $bridge = $this->ensurePublicBridge();
        $settings = $this->settings();
        $tasks = $this->tasksSorted();
        $runs = $this->recentRuns(35);
        $stats = $this->stats($tasks);
        $allCommand = '';
        $allUrl = '';
        if (!empty($bridge['ok'])) {
            $allUrl = rtrim((string)$bridge['url'], '/') . '?token=' . rawurlencode((string)$settings['public_token']) . '&task=all';
            $allCommand = 'curl -s "' . str_replace(['\\', '"', '$', '`'], ['\\\\', '\"', '\$', '\`'], $allUrl) . '" >/dev/null 2>&1';
        }

        ob_start();
        ?>
        <div class="cronc" data-enix-cron-center="1">
            <style><?= $this->css(); ?></style>
            <script><?= $this->js(); ?></script>

            <section class="cronc-hero">
                <div>
                    <span class="cronc-kicker">Расширение · EX · мониторинг</span>
                    <h2>ENIX Cron Center</h2>
                    <p>Единый мониторинг cron-задач CMS. Настройки остаются в своих модулях, а здесь видно состояние, ошибки, последний запуск и одна общая команда для HostMan.</p>
                </div>
                <div class="cronc-actions">
                    <form method="get" action="index.php">
                        <?= $this->csrfField(); ?>
                        <input type="hidden" name="cron_action" value="run_all">
                        <button class="cronc-btn cronc-primary">Запустить общий cron сейчас</button>
                    </form>
                    <form method="get" action="index.php">
                        <?= $this->csrfField(); ?>
                        <input type="hidden" name="cron_action" value="discover">
                        <button class="cronc-btn">Обновить список задач</button>
                    </form>
                    <form method="get" action="index.php" onsubmit="return confirm('Очистить историю запусков Cron Center?')">
                        <?= $this->csrfField(); ?>
                        <input type="hidden" name="cron_action" value="clear_logs">
                        <button class="cronc-btn cronc-small">Очистить логи</button>
                    </form>
                </div>
            </section>

            <?php if ($this->error !== ''): ?><div class="cronc-alert cronc-error"><?= $this->h($this->error); ?></div><?php endif; ?>
            <?php if ($this->message !== ''): ?><div class="cronc-alert cronc-ok"><?= $this->h($this->message); ?></div><?php endif; ?>

            <section class="cronc-stats">
                <?= $this->statCard('Всего задач', (string)$stats['total'], 'Обнаружены в CMS и расширениях'); ?>
                <?= $this->statCard('В общем cron', (string)$stats['enabled'], 'Будут запускаться через task=all'); ?>
                <?= $this->statCard('Работают', (string)$stats['ok'], 'Последний запуск успешен'); ?>
                <?= $this->statCard('Ошибки', (string)$stats['fail'], 'Последний запуск с ошибкой'); ?>
                <?= $this->statCard('Не запускались', (string)$stats['never'], 'Нет истории запуска'); ?>
            </section>

            <section class="cronc-card cronc-command-card">
                <div class="cronc-card-head">
                    <div>
                        <h3>Один общий cron для HostMan</h3>
                        <p>Эту команду ставим в панели хостинга. Она запускает все включённые задачи и записывает историю в Cron Center.</p>
                    </div>
                    <form method="get" action="index.php" onsubmit="return confirm('Обновить токен Cron Center? Старые команды cron перестанут работать.')">
                        <?= $this->csrfField(); ?>
                        <input type="hidden" name="cron_action" value="rotate_token">
                        <button class="cronc-btn cronc-small">Обновить токен</button>
                    </form>
                </div>
                <div class="cronc-grid2">
                    <div>
                        <div class="cronc-label">Команда HostMan</div>
                        <input class="cronc-copy cronc-command" readonly value="<?= $this->h($allCommand !== '' ? $allCommand : 'endpoint не создан: ' . (string)$bridge['message']); ?>">
                        <div class="cronc-muted">Рекомендуемый режим: каждые 30 минут или 1 раз в час.</div>
                    </div>
                    <div>
                        <div class="cronc-label">Прямая ссылка</div>
                        <input class="cronc-copy" readonly value="<?= $this->h($allUrl !== '' ? $allUrl : (string)$bridge['url']); ?>">
                        <div class="cronc-muted">Файл: <span class="cronc-mono"><?= $this->h((string)$bridge['path']); ?></span></div>
                    </div>
                </div>
            </section>

            <section class="cronc-card">
                <div class="cronc-card-head">
                    <div>
                        <h3>Задачи модулей</h3>
                        <p>Здесь нет повторной настройки VPN/RSS/списков. Настраивай задачу в родном модуле, а Cron Center только запускает и контролирует.</p>
                    </div>
                </div>
                <div class="cronc-tasks">
                    <?php if (!$tasks): ?>
                        <div class="cronc-empty">Задачи не найдены. Установи модуль с web-cron или нажми «Обновить список задач».</div>
                    <?php endif; ?>
                    <?php foreach ($tasks as $task): ?>
                        <?= $this->renderTaskCard($task, $bridge, $settings); ?>
                    <?php endforeach; ?>
                </div>
            </section>

            <section class="cronc-card">
                <div class="cronc-card-head">
                    <div>
                        <h3>История запусков</h3>
                        <p>Последние события общего cron и отдельных задач.</p>
                    </div>
                </div>
                <div class="cronc-history">
                    <?php if (!$runs): ?><div class="cronc-empty">История пока пустая.</div><?php endif; ?>
                    <?php foreach ($runs as $run): ?>
                        <div class="cronc-run">
                            <span class="cronc-pill <?= !empty($run['ok']) ? 'ok' : 'fail'; ?>"><?= !empty($run['ok']) ? 'успешно' : 'ошибка'; ?></span>
                            <strong><?= $this->h((string)($run['task_title'] ?? $run['task_id'] ?? 'задача')); ?></strong>
                            <span class="cronc-muted"><?= $this->h((string)($run['source'] ?? '')); ?> · <?= $this->h((string)($run['started_at'] ?? '')); ?> · <?= (int)($run['duration_ms'] ?? 0); ?> ms</span>
                            <?php if (isset($run['total'])): ?><div class="cronc-muted">Запущено: <?= (int)$run['total']; ?> · успешно: <?= (int)($run['success'] ?? $run['ok_count'] ?? 0); ?> · ошибок: <?= (int)($run['fail'] ?? $run['fail_count'] ?? 0); ?> · пропущено политикой: <?= (int)($run['skipped'] ?? 0); ?></div><?php endif; ?>
                            <?php if (!empty($run['error'])): ?><div class="cronc-muted"><?= $this->h((string)$run['error']); ?></div><?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            </section>
        </div>
        <?php
        return (string)ob_get_clean();
    }

    /**
     * Public bridge entry point. Supports task=all and task=<id>.
     */
    public function runTaskById(string $taskId, string $token = '', string $source = 'web_cron'): array
    {
        $settings = $this->settings();
        if ((string)$settings['public_token'] === '' || !hash_equals((string)$settings['public_token'], (string)$token)) {
            throw new \RuntimeException('Неверный token Cron Center.');
        }

        $this->discoverTasks(false);
        $taskId = trim($taskId);
        if ($taskId === 'all') {
            return $this->runAllEnabled($source . ':all');
        }

        $tasks = $this->tasks();
        if (!isset($tasks[$taskId])) {
            throw new \RuntimeException('Cron-задача не найдена: ' . $taskId);
        }
        $denyReason = $this->uptimePolicyCronBlockReason($tasks[$taskId]);
        if ($denyReason !== '') {
            throw new \RuntimeException($denyReason);
        }
        return $this->runTask($tasks[$taskId], $source);
    }

    private function handleRequest(): void
    {
        // Важно: действия Cron Center выполняются через GET-формы с внутренним токеном,
        // чтобы не попадать под общий CSRF-фильтр ядра runtime-страниц расширений.
        // Открытие dashboard остаётся обычным GET без действия.
        $action = (string)($_REQUEST['cron_action'] ?? '');
        if ($action === '') { return; }

        try {
            $this->checkCsrf();
            if ($action === 'discover') {
                $added = $this->discoverTasks(true);
                $this->message = 'Список задач обновлён. Найдено/обновлено задач: ' . $added . '.';
            } elseif ($action === 'run_one') {
                $id = (string)($_REQUEST['task_id'] ?? '');
                $tasks = $this->tasks();
                if (!isset($tasks[$id])) { throw new \RuntimeException('Задача не найдена.'); }
                $denyReason = $this->uptimePolicyCronBlockReason($tasks[$id]);
                if ($denyReason !== '') { throw new \RuntimeException($denyReason); }
                $result = $this->runTask($tasks[$id], 'admin_manual');
                $this->message = !empty($result['ok']) ? 'Задача выполнена успешно.' : 'Задача завершилась с ошибкой: ' . (string)($result['error'] ?? '');
            } elseif ($action === 'run_all') {
                $result = $this->runAllEnabled('admin_manual:all');
                $this->message = 'Общий запуск завершён. Успешно: ' . (int)($result['success'] ?? 0) . '; ошибок: ' . (int)($result['fail'] ?? 0) . '; пропущено политикой: ' . (int)($result['skipped'] ?? 0) . '; всего запущено: ' . (int)($result['total'] ?? 0) . '.';
            } elseif ($action === 'toggle_task') {
                $id = (string)($_REQUEST['task_id'] ?? '');
                $tasks = $this->tasks();
                if (!isset($tasks[$id])) { throw new \RuntimeException('Задача не найдена.'); }
                $tasks[$id]['enabled'] = empty($tasks[$id]['enabled']);
                $tasks[$id]['updated_at'] = $this->now();
                $this->saveTasks($tasks);
                $this->message = 'Участие задачи в общем cron обновлено.';
            } elseif ($action === 'clear_logs') {
                @file_put_contents($this->runsFile, '', LOCK_EX);
                @file_put_contents($this->logFile, '', LOCK_EX);
                $this->message = 'Логи очищены.';
            } elseif ($action === 'rotate_token') {
                $settings = $this->settings();
                $settings['public_token'] = $this->randomToken(24);
                $this->saveSettings($settings);
                $this->message = 'Токен Cron Center обновлён.';
            }
        } catch (Throwable $e) {
            $this->error = $e->getMessage();
            $this->log('request_error', ['action' => $action, 'error' => $e->getMessage()]);
        }
    }

    /**
     * Discover tasks from installed modules. Existing status/history is preserved.
     * This method intentionally does not copy module settings into Cron Center.
     */
    private function discoverTasks(bool $manual): int
    {
        $tasks = $this->tasks();
        $found = [];

        // VPN Watch EX
        if ($this->extensionIsEnabled('enix_vpn_watch') && (is_file($this->rootDir . '/extensions/vendor/enix_vpn_watch/src/EnixVpnWatchExtension.php') || is_file($this->rootDir . '/vpn-watch-cron.php'))) {
            $token = $this->readSettingToken('/data/extensions/enix_vpn_watch/settings.json', ['cron_token', 'public_token', 'token']);
            $url = $this->siteBaseUrl() . '/vpn-watch-cron.php' . ($token !== '' ? '?token=' . rawurlencode($token) : '?token=TOKEN_VPN_WATCH');
            $found['vpn_watch_profiles'] = [
                'id' => 'vpn_watch_profiles',
                'title' => 'VPN Watch — проверка профилей',
                'module' => 'VPN Watch EX',
                'module_url' => $this->adminUrl('extensions', ['section' => 'runtime_page', 'extension' => 'enix_vpn_watch', 'extension_page' => 'monitor']),
                'url' => $url,
                'schedule_hint' => 'Каждые 30 минут',
                'source' => 'auto:vpn_watch',
                'kind' => 'web_cron',
            ];
        }

        // ENIX Uptime Gate Monitor: core-level public web endpoint.
        // It is a monitoring task, so Cron Center must launch it through task=all instead of showing cron/run.php as a disabled CLI hint.
        if (is_file($this->rootDir . '/core/UptimeGate/UptimeGateMonitorPanel.php') || is_file($this->rootDir . '/uptime-monitor-run.php') || is_file($this->rootDir . '/health-cron.php')) {
            $token = $this->readSettingToken('/data/system/uptime_gate_monitor/settings.json', ['public_token', 'cron_token', 'token']);
            $endpoint = is_file($this->rootDir . '/uptime-monitor-run.php') ? '/uptime-monitor-run.php' : '/health-cron.php';
            $url = $this->siteBaseUrl() . $endpoint . ($token !== '' ? '?token=' . rawurlencode($token) : '?token=TOKEN_UPTIME_GATE');
            $found['uptime_gate_health'] = [
                'id' => 'uptime_gate_health',
                'title' => 'ENIX Uptime Gate Monitor — проверка CMS',
                'module' => 'ENIX Uptime Gate Monitor',
                'module_url' => $this->adminUrl('uptime_gate', []),
                'url' => $url,
                'schedule_hint' => 'Каждые 30 минут или 1 раз в час',
                'source' => 'auto:uptime_gate',
                'kind' => 'web_cron',
            ];
        }

        // RSS Center / RSS informer candidates.
        $rssCandidates = [
            '/rss-center-cron.php' => ['RSS Center — обновление лент', 'RSS Center', $this->adminUrl('integrations', ['action' => 'rss_center'])],
            '/enix-rss-cron.php' => ['RSS Center — обновление лент', 'RSS Center', $this->adminUrl('integrations', ['action' => 'rss_center'])],
            '/rss-cron.php' => ['RSS-информеры — обновление', 'RSS-информеры', $this->adminUrl('integrations', ['action' => 'rss'])],
            '/rss-import-cron.php' => ['RSS-импорт — обновление', 'RSS Center', $this->adminUrl('integrations', ['action' => 'rss_center'])],
        ];
        foreach ($rssCandidates as $path => $meta) {
            if (is_file($this->rootDir . $path)) {
                $id = $this->slug('rss_' . basename($path, '.php'));
                $found[$id] = [
                    'id' => $id,
                    'title' => $meta[0],
                    'module' => $meta[1],
                    'module_url' => $meta[2],
                    'url' => $this->siteBaseUrl() . $path,
                    'schedule_hint' => 'По расписанию RSS-модуля',
                    'source' => 'auto:rss',
                    'kind' => 'web_cron',
                ];
            }
        }

        // Cloud Sync / backups / cleanup.
        $cloudCandidates = [
            '/cloud-sync-cron.php' => ['Cloud Sync — служебный запуск', 'Cloud Sync', $this->adminUrl('integrations', ['action' => 'cloud_backup']), 'Каждый день ночью'],
            '/cloud-backup-cron.php' => ['Cloud Backup — резервное копирование', 'Cloud Sync', $this->adminUrl('integrations', ['action' => 'cloud_backup']), 'Каждый день ночью'],
            '/cloud-sync-cleanup.php' => ['Cloud Sync — очистка истории', 'Cloud Sync', $this->adminUrl('integrations', ['action' => 'cloud_backup']), '1 раз в день'],
        ];
        foreach ($cloudCandidates as $path => $meta) {
            if (is_file($this->rootDir . $path)) {
                $id = $this->slug('cloud_' . basename($path, '.php'));
                $found[$id] = [
                    'id' => $id,
                    'title' => $meta[0],
                    'module' => $meta[1],
                    'module_url' => $meta[2],
                    'url' => $this->siteBaseUrl() . $path,
                    'schedule_hint' => $meta[3],
                    'source' => 'auto:cloud_sync',
                    'kind' => 'web_cron',
                ];
            }
        }

        // Generic root web-cron endpoints. We add only known safe names and skip Cron Center itself.
        $rootCronFiles = glob($this->rootDir . '/*cron*.php') ?: [];
        foreach ($rootCronFiles as $file) {
            $base = basename($file);
            if (in_array($base, ['cron-center-run.php', 'vpn-watch-cron.php', 'rss-center-cron.php', 'enix-rss-cron.php', 'rss-cron.php', 'rss-import-cron.php', 'cloud-sync-cron.php', 'cloud-backup-cron.php'], true)) {
                continue;
            }
            if (preg_match('~^(update|cleanup|backup|sync|ib|ip|rss|feed|sitemap|health)[a-z0-9_\-]*\.php$~i', $base)) {
                $id = $this->slug('root_' . basename($base, '.php'));
                $found[$id] = [
                    'id' => $id,
                    'title' => $this->humanizeFile($base),
                    'module' => in_array($base, ['health-cron.php', 'uptime-monitor-run.php'], true) ? 'ENIX Uptime Gate Monitor' : 'Служебный cron',
                    'module_url' => in_array($base, ['health-cron.php', 'uptime-monitor-run.php'], true)
                        ? $this->adminUrl('uptime_gate', [])
                        : $this->adminUrl('extensions', []),
                    'url' => $this->siteBaseUrl() . '/' . $base,
                    'schedule_hint' => 'Уточнить в модуле',
                    'source' => 'auto:root_file',
                    'kind' => 'web_cron',
                ];
            }
        }

        // Vendor CLI hints are shown disabled. They are not launched by common web cron until module exposes web endpoint.
        $vendorCron = glob($this->rootDir . '/extensions/vendor/*/cron/*.php') ?: [];
        foreach ($vendorCron as $file) {
            $rel = str_replace($this->rootDir . '/', '', str_replace('\\', '/', $file));
            if (str_contains($rel, 'enix_cron_center/cron/run_all.php')) { continue; }
            if (str_contains($rel, 'enix_vpn_watch/cron/check.php') && isset($found['vpn_watch_profiles'])) { continue; }
            $parts = explode('/', $rel);
            $extId = $parts[2] ?? 'extension';
            if (!$this->extensionIsEnabled($extId)) { continue; }
            if ($extId === 'uptime_gate' && isset($found['uptime_gate_health'])) { continue; }
            $id = $this->slug('cli_' . $extId . '_' . basename($file, '.php'));
            if (isset($found[$id]) || isset($tasks[$id])) { continue; }
            $found[$id] = [
                'id' => $id,
                'title' => $this->humanizeId($extId) . ' — ' . basename($file),
                'module' => $this->humanizeId($extId),
                'module_url' => $this->adminUrl('extensions', ['section' => 'runtime_page', 'extension' => $extId, 'extension_page' => $this->defaultExtensionPage($extId)]),
                'url' => '',
                'cli_hint' => '/usr/bin/php ' . $file . ' TOKEN',
                'schedule_hint' => 'Нужен web endpoint или запуск из модуля',
                'enabled' => false,
                'source' => 'auto:cli_hint',
                'kind' => 'cli_hint',
            ];
        }

        // Удаляем ранее обнаруженные задачи отключённых/удалённых EX-модулей.
        // Иначе Cron Center продолжал показывать и запускать VPN Watch после его удаления.
        foreach (array_keys($tasks) as $existingId) {
            $task = (array)($tasks[$existingId] ?? []);
            $source = (string)($task['source'] ?? '');
            if ($source === 'auto:vpn_watch' && !$this->extensionIsEnabled('enix_vpn_watch')) {
                unset($tasks[$existingId]);
                continue;
            }
            if ($source === 'auto:cli_hint') {
                $moduleUrl = (string)($task['module_url'] ?? '');
                if (preg_match('~[?&]extension=([a-z][a-z0-9_]{2,64})(?:&|$)~', $moduleUrl, $m) && !$this->extensionIsEnabled((string)$m[1])) {
                    unset($tasks[$existingId]);
                }
            }
        }

        // Remove stale disabled CLI hints for modules that now expose a real web-cron task.
        if (isset($found['uptime_gate_health'])) {
            foreach (array_keys($tasks) as $existingId) {
                if (preg_match('~^cli_(enix_uptime_monitor|uptime_gate)_~', (string)$existingId)) {
                    unset($tasks[$existingId]);
                }
            }
        }

        $count = 0;
        foreach ($found as $id => $row) {
            $old = $tasks[$id] ?? [];
            $tasks[$id] = array_merge($old, $row, [
                'id' => $id,
                'enabled' => array_key_exists('enabled', $old) ? (bool)$old['enabled'] : (bool)($row['enabled'] ?? true),
                'discovered' => true,
                'created_at' => $old['created_at'] ?? $this->now(),
                'updated_at' => $this->now(),
                'last_status' => $old['last_status'] ?? 'never',
                'last_run' => $old['last_run'] ?? null,
                'last_duration_ms' => $old['last_duration_ms'] ?? 0,
                'last_http_code' => $old['last_http_code'] ?? 0,
                'last_error' => $old['last_error'] ?? '',
                'last_output' => $old['last_output'] ?? '',
                'run_count' => $old['run_count'] ?? 0,
                'fail_count' => $old['fail_count'] ?? 0,
            ]);
            $count++;
        }

        if ($count > 0 || $manual) {
            $this->saveTasks($tasks);
        }
        return $count;
    }

    private function runAllEnabled(string $source): array
    {
        $started = microtime(true);
        $tasks = $this->tasksSorted();
        $out = [
            'task_id' => 'all',
            'task_title' => 'Общий запуск Cron Center',
            'source' => $source,
            'started_at' => $this->now(),
            'ok' => true,
            'total' => 0,
            'success' => 0,
            'fail' => 0,
            'skipped' => 0,
            'duration_ms' => 0,
            'error' => '',
        ];

        foreach ($tasks as $task) {
            if (empty($task['enabled']) || trim((string)($task['url'] ?? '')) === '') { continue; }
            $denyReason = $this->uptimePolicyCronBlockReason($task);
            if ($denyReason !== '') {
                $out['skipped']++;
                $this->recordRun([
                    'task_id' => (string)($task['id'] ?? ''),
                    'task_title' => (string)($task['title'] ?? ($task['id'] ?? 'задача')),
                    'module' => (string)($task['module'] ?? ''),
                    'source' => $source . ':policy_skip',
                    'started_at' => $this->now(),
                    'ok' => true,
                    'http_code' => 0,
                    'duration_ms' => 0,
                    'output' => '',
                    'error' => $denyReason,
                    'policy_skipped' => true,
                ]);
                continue;
            }
            $out['total']++;
            $r = $this->runTask($task, $source . ':task');
            if (!empty($r['ok'])) { $out['success']++; } else { $out['fail']++; }
        }

        if ((int)$out['total'] === 0) {
            $out['ok'] = ((int)($out['skipped'] ?? 0) > 0);
            $out['error'] = ((int)($out['skipped'] ?? 0) > 0) ? 'Все подходящие задачи пропущены политикой ENIX Uptime Gate Monitor.' : 'Нет включённых web-cron задач для запуска.';
        } elseif ((int)$out['fail'] > 0) {
            $out['ok'] = false;
            $out['error'] = 'Часть задач завершилась с ошибкой.';
        }
        $out['duration_ms'] = (int)round((microtime(true) - $started) * 1000);
        $this->recordRun($out);
        return $out;
    }

    private function runTask(array $task, string $source): array
    {
        $started = microtime(true);
        $id = (string)($task['id'] ?? '');
        $title = (string)($task['title'] ?? $id);
        $url = trim((string)($task['url'] ?? ''));
        if ($url === '') { throw new \RuntimeException('У задачи нет web-cron URL.'); }
        $denyReason = $this->uptimePolicyCronBlockReason($task);
        if ($denyReason !== '') { throw new \RuntimeException($denyReason); }

        $result = [
            'task_id' => $id,
            'task_title' => $title,
            'module' => (string)($task['module'] ?? ''),
            'source' => $source,
            'started_at' => $this->now(),
            'ok' => false,
            'http_code' => 0,
            'duration_ms' => 0,
            'output' => '',
            'error' => '',
        ];

        try {
            $response = $this->httpGet($url, 90);
            $result['http_code'] = (int)$response['http_code'];
            $result['output'] = $this->shorten((string)$response['body'], 1000);
            $result['error'] = (string)$response['error'];
            $result['ok'] = $response['ok'];
            if (!$result['ok'] && $result['error'] === '') {
                $result['error'] = 'HTTP ' . (string)$result['http_code'];
            }
        } catch (Throwable $e) {
            $result['error'] = $e->getMessage();
        }

        $result['duration_ms'] = (int)round((microtime(true) - $started) * 1000);
        $this->recordRun($result);
        $this->updateTaskAfterRun($id, $result);
        return $result;
    }

    private function httpGet(string $url, int $timeout = 90): array
    {
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_CONNECTTIMEOUT => 12,
                CURLOPT_TIMEOUT => $timeout,
                CURLOPT_USERAGENT => 'ENIX Cron Center EX/1.1.6',
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
            ]);
            $body = curl_exec($ch);
            $err = curl_error($ch);
            $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            return [
                'ok' => is_string($body) && $code >= 200 && $code < 400,
                'http_code' => $code,
                'body' => is_string($body) ? $body : '',
                'error' => $err,
            ];
        }

        $ctx = stream_context_create([
            'http' => ['timeout' => $timeout, 'ignore_errors' => true, 'header' => "User-Agent: ENIX Cron Center EX/1.1.6\r\n"],
            'ssl' => ['verify_peer' => true, 'verify_peer_name' => true],
        ]);
        $body = @file_get_contents($url, false, $ctx);
        $headers = $http_response_header ?? [];
        $code = 0;
        foreach ($headers as $h) {
            if (preg_match('~^HTTP/\S+\s+(\d+)~', $h, $m)) { $code = (int)$m[1]; break; }
        }
        return [
            'ok' => is_string($body) && $code >= 200 && $code < 400,
            'http_code' => $code,
            'body' => is_string($body) ? $body : '',
            'error' => is_string($body) ? '' : 'file_get_contents failed',
        ];
    }

    private function updateTaskAfterRun(string $id, array $result): void
    {
        $tasks = $this->tasks();
        if (!isset($tasks[$id])) { return; }
        $tasks[$id]['last_status'] = !empty($result['ok']) ? 'ok' : 'fail';
        $tasks[$id]['last_run'] = (string)($result['started_at'] ?? $this->now());
        $tasks[$id]['last_duration_ms'] = (int)($result['duration_ms'] ?? 0);
        $tasks[$id]['last_http_code'] = (int)($result['http_code'] ?? 0);
        $tasks[$id]['last_error'] = (string)($result['error'] ?? '');
        $tasks[$id]['last_output'] = $this->shorten((string)($result['output'] ?? ''), 600);
        $tasks[$id]['run_count'] = (int)($tasks[$id]['run_count'] ?? 0) + 1;
        if (empty($result['ok'])) { $tasks[$id]['fail_count'] = (int)($tasks[$id]['fail_count'] ?? 0) + 1; }
        $tasks[$id]['updated_at'] = $this->now();
        $this->saveTasks($tasks);
    }

    private function uptimePolicyCronBlockReason(array $task): string
    {
        $gateFile = $this->rootDir . '/core/UptimeGate/UptimeGate.php';
        if (is_file($gateFile)) {
            require_once $gateFile;
            if (class_exists('\Enix\UptimeGate\UptimeGate')) {
                $reason = \Enix\UptimeGate\UptimeGate::cronBlockReason($task, $this->rootDir);
                if ($reason !== null) {
                    return 'Задача исключена из общего cron системным ENIX Uptime Gate: ' . $reason;
                }
            }
        }
        $policyFile = $this->rootDir . '/data/system/uptime_gate_monitor/cron_denylist.json';
        if (!is_file($policyFile) || !is_readable($policyFile)) { return ''; }
        $json = json_decode((string)@file_get_contents($policyFile), true);
        if (!is_array($json) || !is_array($json['rules'] ?? null)) { return ''; }
        $values = [];
        foreach (['id','title','module','url','source','schedule_hint'] as $key) {
            if (isset($task[$key]) && is_scalar($task[$key])) { $values[] = (string)$task[$key]; }
        }
        foreach ($values as $value) {
            $haystack = function_exists('mb_strtolower') ? mb_strtolower($value, 'UTF-8') : strtolower($value);
            foreach ((array)$json['rules'] as $rule) {
                if (!is_array($rule)) { continue; }
                $pattern = trim((string)($rule['pattern'] ?? ''));
                if ($pattern === '' || strlen($pattern) < 3) { continue; }
                $needle = function_exists('mb_strtolower') ? mb_strtolower($pattern, 'UTF-8') : strtolower($pattern);
                $pos = function_exists('mb_strpos') ? mb_strpos($haystack, $needle, 0, 'UTF-8') : strpos($haystack, $needle);
                if ($pos !== false) {
                    $title = trim((string)($rule['title'] ?? $rule['block'] ?? 'функциональный блок'));
                    return 'Задача исключена из общего cron политикой ENIX Uptime Gate Monitor: ' . ($title !== '' ? $title : 'функциональный блок') . '.';
                }
            }
        }
        return '';
    }

    private function renderTaskCard(array $task, array $bridge, array $settings): string
    {
        $id = (string)($task['id'] ?? '');
        $url = trim((string)($task['url'] ?? ''));
        $moduleUrl = (string)($task['module_url'] ?? '');
        $enabled = !empty($task['enabled']);
        ob_start();
        ?>
        <article class="cronc-task <?= !$enabled ? 'is-disabled' : ''; ?>">
            <div class="cronc-task-top">
                <div>
                    <h4><?= $this->h((string)($task['title'] ?? $id)); ?></h4>
                    <div class="cronc-muted">
                        Источник: <strong><?= $this->h((string)($task['module'] ?? 'модуль')); ?></strong>
                        · ID: <span class="cronc-mono"><?= $this->h($id); ?></span>
                        · <?= $this->h((string)($task['schedule_hint'] ?? '')); ?>
                    </div>
                </div>
                <span class="cronc-pill <?= $this->statusClass((string)($task['last_status'] ?? 'never')); ?>"><?= $this->statusRu((string)($task['last_status'] ?? 'never')); ?></span>
            </div>

            <?php if ($url !== ''): ?>
                <div class="cronc-task-meta">
                    <span>Последний запуск: <?= $this->h((string)($task['last_run'] ?? '—')); ?></span>
                    <span>HTTP: <?= (int)($task['last_http_code'] ?? 0); ?></span>
                    <span>Длительность: <?= (int)($task['last_duration_ms'] ?? 0); ?> ms</span>
                    <span>Запусков: <?= (int)($task['run_count'] ?? 0); ?></span>
                </div>
                <details class="cronc-details">
                    <summary>Служебная ссылка модуля</summary>
                    <input class="cronc-copy" readonly value="<?= $this->h($url); ?>">
                </details>
            <?php else: ?>
                <div class="cronc-task-meta">
                    <span>CLI-подсказка обнаружена, но общий web-cron её не запускает.</span>
                </div>
                <details class="cronc-details">
                    <summary>CLI-команда</summary>
                    <input class="cronc-copy" readonly value="<?= $this->h((string)($task['cli_hint'] ?? '')); ?>">
                </details>
            <?php endif; ?>

            <?php if (!empty($task['last_error'])): ?><div class="cronc-task-error"><?= $this->h((string)$task['last_error']); ?></div><?php endif; ?>
            <div class="cronc-task-actions">
                <?php if ($url !== ''): ?>
                <form method="get" action="index.php">
                    <?= $this->csrfField(); ?>
                    <input type="hidden" name="cron_action" value="run_one">
                    <input type="hidden" name="task_id" value="<?= $this->h($id); ?>">
                    <button class="cronc-btn cronc-primary">Запустить</button>
                </form>
                <form method="get" action="index.php">
                    <?= $this->csrfField(); ?>
                    <input type="hidden" name="cron_action" value="toggle_task">
                    <input type="hidden" name="task_id" value="<?= $this->h($id); ?>">
                    <button class="cronc-btn"><?= $enabled ? 'Исключить из общего cron' : 'Включить в общий cron'; ?></button>
                </form>
                <?php endif; ?>
                <?php if ($moduleUrl !== ''): ?>
                    <a class="cronc-btn cronc-link" href="<?= $this->h($moduleUrl); ?>">Открыть модуль</a>
                <?php endif; ?>
            </div>
        </article>
        <?php
        return (string)ob_get_clean();
    }

    private function ensurePublicBridge(): array
    {
        $path = $this->rootDir . '/cron-center-run.php';
        $url = $this->siteBaseUrl() . '/cron-center-run.php';
        $code = $this->publicBridgeCode();
        try {
            $need = true;
            if (is_file($path)) {
                $need = sha1((string)@file_get_contents($path)) !== sha1($code);
            }
            if ($need) {
                $tmp = $path . '.tmp';
                if (@file_put_contents($tmp, $code, LOCK_EX) === false) { throw new \RuntimeException('корень сайта недоступен для записи'); }
                if (!@rename($tmp, $path)) { @unlink($tmp); throw new \RuntimeException('не удалось заменить endpoint'); }
            }
            return ['ok' => is_file($path) && is_readable($path), 'path' => $path, 'url' => $url, 'message' => 'создан'];
        } catch (Throwable $e) {
            $this->log('bridge_error', ['error' => $e->getMessage()]);
            return ['ok' => false, 'path' => $path, 'url' => $url, 'message' => $e->getMessage()];
        }
    }

    private function publicBridgeCode(): string
    {
        return <<<'PHPBRIDGE'
<?php
/**
 * ENIX Cron Center public web-cron bridge.
 * Auto-generated by ENIX Cron Center EX.
 */
declare(strict_types=1);
@set_time_limit(0);
$root = __DIR__;
$interface = $root . '/core/Extensions/EnixExtensionInterface.php';
$registry = $root . '/core/Extensions/ExtensionRegistry.php';
$entry = $root . '/extensions/vendor/enix_cron_center/src/EnixCronCenterExtension.php';
$manifestFile = $root . '/extensions/vendor/enix_cron_center/enix-extension.json';
function cron_center_fail(int $code, string $message): void {
    http_response_code($code);
    header('Content-Type: text/plain; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    echo $message . "\n";
    exit(1);
}
if (!is_file($entry)) { cron_center_fail(500, 'ENIX Cron Center extension entry not found'); }
if (is_file($interface)) { require_once $interface; }
if (is_file($registry)) { require_once $registry; }
require_once $entry;
$manifest = is_file($manifestFile) ? json_decode((string)@file_get_contents($manifestFile), true) : [];
if (!is_array($manifest)) { $manifest = []; }
$token = (string)($_GET['token'] ?? $_POST['token'] ?? '');
$task = (string)($_GET['task'] ?? $_POST['task'] ?? '');
if ($task === '') { cron_center_fail(400, 'task is required'); }
try {
    $ext = new \EnixExtension\EnixCronCenter\EnixCronCenterExtension($manifest, [], $root);
    $result = $ext->runTaskById($task, $token, 'web_cron');
    header('Content-Type: text/plain; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    echo 'ENIX Cron Center' . (!empty($result['ok']) ? ' OK' : ' ERROR') . "\n";
    echo 'task=' . $task . "\n";
    echo 'ok=' . (!empty($result['ok']) ? '1' : '0') . "\n";
    if ($task === 'all') {
        echo 'total=' . (int)($result['total'] ?? 0) . "\n";
        echo 'success=' . (int)($result['success'] ?? 0) . "\n";
        echo 'fail=' . (int)($result['fail'] ?? 0) . "\n";
    } else {
        echo 'http_code=' . (int)($result['http_code'] ?? 0) . "\n";
    }
    echo 'duration_ms=' . (int)($result['duration_ms'] ?? 0) . "\n";
    if (empty($result['ok'])) { echo 'error=' . (string)($result['error'] ?? '') . "\n"; }
} catch (Throwable $e) {
    cron_center_fail(500, 'ENIX Cron Center ERROR: ' . $e->getMessage());
}
PHPBRIDGE;
    }

    private function readSettingToken(string $relativeFile, array $keys): string
    {
        $path = $this->rootDir . $relativeFile;
        if (!is_file($path)) { return ''; }
        $data = json_decode((string)@file_get_contents($path), true);
        if (!is_array($data)) { return ''; }
        foreach ($keys as $key) {
            if (!empty($data[$key]) && is_scalar($data[$key])) { return (string)$data[$key]; }
        }
        return '';
    }

    private function settings(): array
    {
        $defaults = ['public_token' => '', 'admin_action_token' => '', 'created_at' => $this->now()];
        $data = [];
        if (is_file($this->settingsFile)) {
            $decoded = json_decode((string)@file_get_contents($this->settingsFile), true);
            if (is_array($decoded)) { $data = $decoded; }
        }
        $settings = array_merge($defaults, $data);
        $changed = false;
        if ((string)$settings['public_token'] === '') {
            $settings['public_token'] = $this->randomToken(24);
            $changed = true;
        }
        if ((string)$settings['admin_action_token'] === '') {
            $settings['admin_action_token'] = $this->randomToken(16);
            $changed = true;
        }
        if ($changed) { $this->saveSettings($settings); }
        return $settings;
    }

    private function saveSettings(array $settings): void
    {
        @file_put_contents($this->settingsFile, json_encode($settings, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT), LOCK_EX);
    }

    private function tasks(): array
    {
        if (!is_file($this->tasksFile)) { return []; }
        $data = json_decode((string)@file_get_contents($this->tasksFile), true);
        return is_array($data) ? $data : [];
    }

    private function tasksSorted(): array
    {
        $tasks = array_values($this->tasks());
        usort($tasks, static function (array $a, array $b): int {
            if (!empty($a['enabled']) !== !empty($b['enabled'])) { return !empty($a['enabled']) ? -1 : 1; }
            return strcmp((string)($a['title'] ?? ''), (string)($b['title'] ?? ''));
        });
        return $tasks;
    }

    private function saveTasks(array $tasks): void
    {
        ksort($tasks);
        @file_put_contents($this->tasksFile, json_encode($tasks, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT), LOCK_EX);
    }

    private function recordRun(array $run): void
    {
        @file_put_contents($this->runsFile, json_encode($run, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n", FILE_APPEND | LOCK_EX);
        $this->trimJsonl($this->runsFile, 500);
    }

    private function recentRuns(int $limit): array
    {
        if (!is_file($this->runsFile)) { return []; }
        $lines = file($this->runsFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
        $lines = array_slice($lines, -$limit);
        $runs = [];
        foreach (array_reverse($lines) as $line) {
            $r = json_decode($line, true);
            if (is_array($r)) { $runs[] = $r; }
        }
        return $runs;
    }

    private function stats(array $tasks): array
    {
        $s = ['total' => count($tasks), 'enabled' => 0, 'ok' => 0, 'fail' => 0, 'never' => 0];
        foreach ($tasks as $t) {
            if (!empty($t['enabled'])) { $s['enabled']++; }
            $st = (string)($t['last_status'] ?? 'never');
            if ($st === 'ok') { $s['ok']++; } elseif ($st === 'fail') { $s['fail']++; } else { $s['never']++; }
        }
        return $s;
    }

    private function statCard(string $title, string $value, string $text): string
    {
        return '<div class="cronc-stat"><div class="cronc-stat-value">' . $this->h($value) . '</div><div class="cronc-stat-title">' . $this->h($title) . '</div><div class="cronc-muted">' . $this->h($text) . '</div></div>';
    }

    private function ensureRuntimeDirs(): void
    {
        if (!is_dir($this->dataDir)) { @mkdir($this->dataDir, 0775, true); }
    }

    private function csrfField(): string
    {
        // GET-форма должна сохранить маршрут runtime-страницы расширения.
        // Используем свой внутренний action-token, а не POST CSRF ядра, чтобы не ловить 403 до рендера страницы.
        $settings = $this->settings();
        $token = (string)($settings['admin_action_token'] ?? '');
        return
            '<input type="hidden" name="page" value="extensions">' .
            '<input type="hidden" name="section" value="runtime_page">' .
            '<input type="hidden" name="extension" value="enix_cron_center">' .
            '<input type="hidden" name="extension_page" value="dashboard">' .
            '<input type="hidden" name="cron_admin_token" value="' . $this->h($token) . '">';
    }

    private function checkCsrf(): void
    {
        $settings = $this->settings();
        $expected = (string)($settings['admin_action_token'] ?? '');
        $got = (string)($_REQUEST['cron_admin_token'] ?? '');
        if ($expected === '' || !hash_equals($expected, $got)) {
            throw new \RuntimeException('Сессия действия устарела. Обнови страницу Cron Center.');
        }
    }

    private function defaultExtensionPage(string $extensionId): string
    {
        $map = [
            'uptime_gate' => 'index',
            'enix_cron_center' => 'dashboard',
            'enix_vpn_watch' => 'monitor',
        ];
        return $map[$extensionId] ?? 'dashboard';
    }

    private function extensionIsEnabled(string $id): bool
    {
        $id = strtolower(trim($id));
        if (!preg_match('/^[a-z][a-z0-9_]{2,64}$/', $id)) { return false; }
        $stateFile = $this->rootDir . '/data/extensions/extensions.php';
        try { $state = is_file($stateFile) ? require $stateFile : []; }
        catch (Throwable $e) { return false; }
        return is_array($state) && !empty($state['installed'][$id]['enabled']);
    }

    private function siteBaseUrl(): string
    {
        $https = class_exists('Enix\Security\TrustedProxyResolver')
            ? \Enix\Security\TrustedProxyResolver::isHttps($this->config, $_SERVER)
            : (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
        $scheme = $https ? 'https' : 'http';
        $host = (string)($_SERVER['HTTP_HOST'] ?? 'localhost');
        return $scheme . '://' . $host;
    }

    private function adminUrl(string $page, array $params = []): string
    {
        // Важно: runtime-страница Cron Center уже открыта внутри /admin/.
        // Нельзя возвращать admin/index.php, иначе браузер строит /admin/admin/index.php и получаем 404.
        // Относительная ссылка index.php?... корректно остаётся внутри текущей админки.
        $query = array_merge(['page' => $page], $params);
        return 'index.php?' . http_build_query($query);
    }

    private function now(): string { return date('Y-m-d H:i:s'); }
    private function h(string $s): string { return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }

    private function randomToken(int $bytes): string
    {
        try { return bin2hex(random_bytes($bytes)); } catch (Throwable $e) { return sha1(uniqid('', true) . mt_rand()); }
    }

    private function shorten(string $s, int $max): string
    {
        $s = trim($s);
        return mb_strlen($s) > $max ? mb_substr($s, 0, $max - 1) . '…' : $s;
    }

    private function slug(string $s): string
    {
        $s = strtolower(trim($s));
        $s = preg_replace('/[^a-z0-9а-яё]+/iu', '_', $s) ?: 'task';
        $s = trim($s, '_');
        if ($s === '') { $s = 'task'; }
        if (function_exists('transliterator_transliterate')) {
            $t = transliterator_transliterate('Any-Latin; Latin-ASCII; Lower()', $s);
            if (is_string($t) && $t !== '') { $s = $t; }
        }
        $s = preg_replace('/[^a-z0-9_]+/i', '_', $s) ?: 'task';
        return substr(trim($s, '_') ?: 'task', 0, 64);
    }

    private function humanizeId(string $id): string
    {
        return trim(str_replace('_', ' ', ucwords($id, '_')));
    }

    private function humanizeFile(string $file): string
    {
        $name = preg_replace('~\.php$~i', '', $file) ?: $file;
        return trim(str_replace(['-', '_'], ' ', ucwords($name, '-_')));
    }

    private function statusRu(string $status): string
    {
        return ['ok' => 'работает', 'fail' => 'ошибка', 'never' => 'не запускалась'][$status] ?? $status;
    }

    private function statusClass(string $status): string
    {
        return $status === 'ok' ? 'ok' : ($status === 'fail' ? 'fail' : 'never');
    }

    private function trimJsonl(string $file, int $limit): void
    {
        if (!is_file($file)) { return; }
        $lines = file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
        if (count($lines) <= $limit) { return; }
        $lines = array_slice($lines, -$limit);
        @file_put_contents($file, implode("\n", $lines) . "\n", LOCK_EX);
    }

    private function log(string $event, array $data = []): void
    {
        $row = ['time' => $this->now(), 'event' => $event, 'data' => $data];
        @file_put_contents($this->logFile, json_encode($row, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n", FILE_APPEND | LOCK_EX);
        $this->trimJsonl($this->logFile, 500);
    }

    private function css(): string
    {
        return <<<'CSS'
.cronc{font:14px/1.45 system-ui,-apple-system,Segoe UI,Roboto,Arial,sans-serif;color:#111827}.cronc *{box-sizing:border-box}.cronc-hero{display:flex;justify-content:space-between;gap:18px;align-items:flex-start;background:linear-gradient(135deg,#0f766e,#1d4ed8);color:#fff;border-radius:18px;padding:22px;margin:0 0 16px}.cronc-kicker{font-size:12px;text-transform:uppercase;letter-spacing:.08em;opacity:.84}.cronc-hero h2{margin:6px 0 8px;font-size:27px}.cronc-hero p{margin:0;max-width:780px;opacity:.92}.cronc-actions{display:flex;flex-direction:column;gap:8px;min-width:220px}.cronc-btn{display:inline-flex;align-items:center;justify-content:center;border:0;border-radius:10px;padding:9px 13px;background:#e5e7eb;color:#111827;text-decoration:none;font-weight:700;cursor:pointer;min-height:38px}.cronc-primary{background:#2563eb;color:#fff}.cronc-link{background:#eef2ff;color:#3730a3}.cronc-small{font-size:12px;min-height:30px;padding:6px 10px}.cronc-alert{padding:11px 13px;border-radius:12px;margin-bottom:12px;border:1px solid}.cronc-ok{background:#ecfdf3;color:#05603a;border-color:#bbf7d0}.cronc-error{background:#fff1f2;color:#9f1239;border-color:#fecdd3}.cronc-stats{display:grid;grid-template-columns:repeat(5,minmax(0,1fr));gap:12px;margin-bottom:16px}.cronc-stat,.cronc-card{background:#fff;border:1px solid #e5e7eb;border-radius:16px;box-shadow:0 8px 22px rgba(15,23,42,.05)}.cronc-stat{padding:14px}.cronc-stat-value{font-size:28px;font-weight:900}.cronc-stat-title{font-weight:800}.cronc-muted{color:#6b7280;font-size:12px}.cronc-card{padding:16px;margin-bottom:16px}.cronc-card-head{display:flex;justify-content:space-between;gap:12px;align-items:flex-start;margin-bottom:12px}.cronc-card h3,.cronc-task h4{margin:0 0 4px}.cronc-card p{margin:0;color:#6b7280}.cronc-grid2{display:grid;grid-template-columns:1.25fr 1fr;gap:14px}.cronc-label{font-size:12px;font-weight:800;color:#374151;margin:10px 0 4px;text-transform:uppercase;letter-spacing:.04em}.cronc-mono{font-family:ui-monospace,SFMono-Regular,Menlo,Consolas,monospace;font-size:12px;word-break:break-all}.cronc-copy{width:100%;border:1px solid #d1d5db;border-radius:10px;padding:10px;font:13px ui-monospace,SFMono-Regular,Menlo,Consolas,monospace;background:#f9fafb}.cronc-command{font-weight:800}.cronc-tasks{display:grid;grid-template-columns:1fr;gap:12px}.cronc-task{border:1px solid #e5e7eb;border-radius:14px;padding:14px;background:#fcfcfd}.cronc-task.is-disabled{opacity:.62}.cronc-task-top{display:flex;justify-content:space-between;gap:10px;margin-bottom:8px}.cronc-pill{display:inline-flex;align-items:center;border-radius:999px;padding:4px 9px;font-size:12px;font-weight:800;white-space:nowrap}.cronc-pill.ok{background:#dcfce7;color:#166534}.cronc-pill.fail{background:#fee2e2;color:#991b1b}.cronc-pill.never{background:#e5e7eb;color:#374151}.cronc-task-meta{display:flex;flex-wrap:wrap;gap:10px;margin-top:8px;color:#6b7280;font-size:12px}.cronc-task-error{margin-top:8px;color:#991b1b;background:#fff1f2;border:1px solid #fecdd3;border-radius:10px;padding:8px}.cronc-task-actions{display:flex;gap:8px;flex-wrap:wrap;margin-top:10px}.cronc-details{margin-top:8px}.cronc-details summary{cursor:pointer;color:#475569;font-size:12px;font-weight:800}.cronc-run{padding:10px 0;border-bottom:1px solid #e5e7eb}.cronc-run:last-child{border-bottom:0}.cronc-empty{padding:18px;border:1px dashed #cbd5e1;border-radius:12px;color:#64748b;text-align:center;background:#f8fafc}@media(max-width:900px){.cronc-hero,.cronc-card-head{flex-direction:column}.cronc-actions{width:100%}.cronc-stats{grid-template-columns:1fr 1fr}.cronc-grid2{grid-template-columns:1fr}.cronc-task-top{flex-direction:column}.cronc-btn{width:100%}}@media(max-width:560px){.cronc-stats{grid-template-columns:1fr}}
CSS;
    }

    private function js(): string
    {
        return <<<'JS'
document.addEventListener('click',function(e){var el=e.target;if(!el.classList||!el.classList.contains('cronc-copy'))return;el.select();try{document.execCommand('copy')}catch(_){} });
JS;
    }
}
