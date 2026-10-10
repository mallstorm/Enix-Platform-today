<?php
namespace EnixExtension\EnixVpnWatch;

use Enix\Extensions\EnixExtensionInterface;
use Enix\Extensions\ExtensionRegistry;
use Throwable;

final class EnixVpnWatchExtension implements EnixExtensionInterface
{
    private array $manifest;
    private array $config;
    private string $rootDir;
    private string $dataDir;
    private string $profilesFile;
    private string $checksFile;
    private string $settingsFile;
    private string $engineDir;
    private string $logFile;
    private string $message = '';
    private string $error = '';

    private const SUPPORTED_SCHEMES = ['vless','vmess','trojan','ss','ssr','hysteria2','hy2','tuic','socks','socks4','socks4a','socks5','socks5h','http','https'];
    private const HISTORY_LIMIT = 50;

    public function __construct(array $manifest = [], array $config = [], string $rootDir = '')
    {
        $this->manifest = $manifest;
        $this->config = $config;
        $this->rootDir = rtrim(str_replace('\\', '/', $rootDir !== '' ? $rootDir : dirname(__DIR__, 5)), '/');
        $this->dataDir = $this->rootDir . '/data/extensions/enix_vpn_watch';
        $this->profilesFile = $this->dataDir . '/profiles.json';
        $this->checksFile = $this->dataDir . '/checks.jsonl';
        $this->settingsFile = $this->dataDir . '/settings.json';
        $this->engineDir = $this->dataDir . '/engine_runtime';
        $this->logFile = $this->dataDir . '/vpn_watch.log';
        $this->ensureRuntimeDirs();
    }

    public function id(): string
    {
        return 'enix_vpn_watch';
    }

    public function title(): string
    {
        return 'ENIX VPN Watch EX';
    }

    public function register(ExtensionRegistry $registry): void
    {
        $registry->addAdminPage('monitor', 'VPN Watch', function (array $context = []): string {
            return $this->renderPage($context);
        }, [
            'description' => 'Проверка VLESS/VMess/Trojan/Shadowsocks/Hysteria2/TUIC/SOCKS/HTTP/WireGuard/OpenVPN профилей',
            'icon' => '🛡',
            'menu_section' => 'integrations',
            'menu_title' => 'VPN Watch',
            'menu_badge' => 'ex',
            'menu_badge_tone' => 'ex',
        ]);
    }

    public function renderPage(array $context = []): string
    {
        $this->handleRequest();
        $settings = $this->settings();
        $subscriptionEndpoint = $this->ensurePublicSubscriptionBridge();
        $cronEndpoint = $this->ensurePublicCronBridge();
        $engine = $this->engineStatus($settings);
        $showEnginePanel = $this->shouldShowEnginePanel($engine, $settings);
        $allProfiles = $this->profilesSorted();
        $profiles = $this->applyCountryExclusions($allProfiles, $settings);
        $hiddenByCountry = count($allProfiles) - count($profiles);
        $stats = $this->stats($profiles);
        $filter = strtolower(trim((string)($_GET['vpn_filter'] ?? '')));
        if ($filter !== '') {
            $profiles = array_values(array_filter($profiles, static function (array $p) use ($filter): bool {
                if ($filter === 'enabled') { return !empty($p['enabled']); }
                if ($filter === 'disabled') { return empty($p['enabled']); }
                return (string)($p['liveness_class'] ?? '') === $filter || (string)($p['type'] ?? '') === $filter;
            }));
        }

        ob_start();
        ?>
        <div class="vpnw" data-enix-vpn-watch="1">
            <style><?= $this->css(); ?></style>
            <script><?= $this->js(); ?></script>

            <section class="vpnw-hero">
                <div>
                    <span class="vpnw-kicker">Расширение · EX · ENIX PLATFORM 2.3</span>
                    <h2>ENIX VPN Watch</h2>
                    <p>Проверка списков и отдельных VPN/Proxy-профилей: VLESS, VMess, Trojan, Shadowsocks, Hysteria2, TUIC, SOCKS4/5, HTTP/HTTPS, WireGuard и OpenVPN. Таблица живучести строится по истории проверок.</p>
                </div>
                <div class="vpnw-hero-actions">
                    <form method="post">
                        <?= $this->csrfField() ?>
                        <input type="hidden" name="vpn_action" value="check_all">
                        <button class="vpnw-btn vpnw-btn-primary">Проверить все</button>
                    </form>
                    <a class="vpnw-btn" href="<?= $this->u(['vpn_filter' => null]) ?>">Сбросить фильтр</a>
                    <form method="post" class="vpnw-hero-danger-row" onsubmit="return confirm('Удалить все профили со статусом мёртвый?')">
                        <?= $this->csrfField() ?>
                        <input type="hidden" name="vpn_action" value="bulk_delete_all_dead">
                        <button class="vpnw-btn vpnw-btn-small vpnw-danger">Удалить мёртвые</button>
                    </form>
                </div>
            </section>

            <?php if ($this->error !== ''): ?><div class="vpnw-alert vpnw-error"><?= $this->h($this->error) ?></div><?php endif; ?>
            <?php if ($this->message !== ''): ?><div class="vpnw-alert vpnw-ok"><?= $this->h($this->message) ?></div><?php endif; ?>
            <?php if ($hiddenByCountry > 0): ?><div class="vpnw-note">Скрыто по исключённым странам: <?= $this->h((string)$hiddenByCountry) ?>. Эти профили не отображаются в списке и не попадают в умную подписку.</div><?php endif; ?>

            <section class="vpnw-stats">
                <?= $this->statCard('Всего', (string)$stats['total'], 'Профилей в базе') ?>
                <?= $this->statCard('Стабильные', (string)$stats['stable'], 'Лучшие по истории проверок') ?>
                <?= $this->statCard('Живые', (string)$stats['live'], 'Работают, но есть просадки') ?>
                <?= $this->statCard('Полумёртвые', (string)$stats['weak'], 'Много ошибок или высокий тайминг') ?>
                <?= $this->statCard('Мёртвые', (string)$stats['dead'], 'Не проходят проверки') ?>
            </section>

            <?= $showEnginePanel ? $this->renderEnginePanel($engine, $settings) : ''; ?>

            <?= $this->renderSubscriptionPanel($profiles, $settings, $subscriptionEndpoint); ?>

            <section class="vpnw-grid">
                <div class="vpnw-card">
                    <h3>Добавить профиль или список</h3>
                    <form method="post" enctype="multipart/form-data">
                        <?= $this->csrfField() ?>
                        <input type="hidden" name="vpn_action" value="add_text">
                        <label>Имя источника</label>
                        <input name="source" placeholder="ручной список / моя подписка / резервный список">
                        <label>Профили текстом</label>
                        <textarea name="profiles_text" placeholder="vless://...&#10;vmess://...&#10;trojan://...&#10;ss://...&#10;socks5://user:pass@host:1080#name&#10;socks4://host:1080#name&#10;http://user:pass@host:8080#name&#10;https://host:8443#name&#10;hysteria2://...&#10;tuic://...&#10;или WireGuard/OpenVPN конфиг блоком"></textarea>
                        <label>TXT-файл со списком профилей</label>
                        <input type="file" name="profiles_file" accept=".txt,.list,.conf,.ovpn,text/plain">
                        <p class="vpnw-muted">Можно загрузить TXT-список на сотни строк, например 400 профилей. Дубли и профили без определённой страны отсекаются сразу на импорте и не попадают в проверку.</p>
                        <button class="vpnw-btn vpnw-btn-primary">Добавить / загрузить список</button>
                    </form>
                </div>

                <div class="vpnw-card">
                    <h3>Импорт ссылки подписки</h3>
                    <form method="post">
                        <?= $this->csrfField() ?>
                        <input type="hidden" name="vpn_action" value="import_url">
                        <label>Ссылка подписки или вставленный профиль</label>
                        <input name="source_url" placeholder="https://example.com/my-subscription или vless://..." autocomplete="off">
                        <p class="vpnw-muted">Поддерживает https-ссылки подписок, обычный текст, base64 subscription и вставленные профили vless/vmess/trojan/ss/socks/http. Профили без определённой страны не добавляются.</p>
                        <button class="vpnw-btn">Импортировать</button>
                    </form>
                    <div class="vpnw-sep"></div>
                    <h3>Настройки проверки</h3>
                    <form method="post">
                        <?= $this->csrfField() ?>
                        <input type="hidden" name="vpn_action" value="save_settings">
                        <label>Тайм-аут TCP, сек.</label>
                        <input type="number" min="1" max="20" name="timeout" value="<?= $this->h((string)$settings['timeout']) ?>">
                        <label><input type="checkbox" name="geo_enabled" value="1" <?= !empty($settings['geo_enabled']) ? 'checked' : '' ?>> Определять страну хоста</label>
                        <label>Исключить страны из списка и подписки</label>
                        <textarea name="excluded_countries" class="vpnw-mini-textarea" placeholder="Россия, RU&#10;Unknown, неизвестно&#10;Iran, IR&#10;United States, US"><?= $this->h((string)($settings['excluded_countries'] ?? '')) ?></textarea>
                        <p class="vpnw-muted">Можно указать несколько стран через запятую или с новой строки. Работают коды стран: RU, IR, US, DE, названия вроде Россия/Russia, а также Unknown/неизвестно — чтобы скрыть профили без определённой страны.</p>
                        <label><input type="checkbox" name="auto_disable_dead" value="1" <?= !empty($settings['auto_disable_dead']) ? 'checked' : '' ?>> Авто-отключать мёртвые после 7 подряд ошибок</label>
                        <button class="vpnw-btn">Сохранить настройки</button>
                    </form>
                </div>
            </section>

            <section class="vpnw-toolbar">
                <div class="vpnw-filters">
                    <?= $this->filterLink('Все', '') ?>
                    <?= $this->filterLink('Стабильные', 'stable') ?>
                    <?= $this->filterLink('Живые', 'live') ?>
                    <?= $this->filterLink('Полумёртвые', 'weak') ?>
                    <?= $this->filterLink('Мёртвые', 'dead') ?>
                    <?= $this->filterLink('VLESS', 'vless') ?>
                    <?= $this->filterLink('VMess', 'vmess') ?>
                    <?= $this->filterLink('Trojan', 'trojan') ?>
                    <?= $this->filterLink('SS', 'ss') ?>
                    <?= $this->filterLink('SOCKS', 'socks5') ?>
                    <?= $this->filterLink('HTTP', 'http') ?>
                    <?= $this->filterLink('HTTPS', 'https') ?>
                    <?= $this->filterLink('WG', 'wireguard') ?>
                    <?= $this->filterLink('OVPN', 'openvpn') ?>
                </div>
            </section>

            <section class="vpnw-card">
                <div class="vpnw-card-head">
                    <div>
                        <h3>Таблица живучести</h3>
                        <p>Сортировка: стабильные → живые → полумёртвые → мёртвые.</p>
                    </div>
                    <div class="vpnw-muted">Последнее обновление: <?= $this->h($stats['last_checked'] ?: 'нет проверок') ?></div>
                </div>
                <?= $this->renderProfilesTable($profiles); ?>
            </section>

            <?= $this->renderCronPanel($settings, $cronEndpoint); ?>
        </div>
        <?php
        return (string)ob_get_clean();
    }

    /** CLI/web entry for cron/check.php and public web-cron bridge. */
    public function runCron(?string $token = null, string $source = 'cli'): array
    {
        $settings = $this->settings();
        $expected = (string)($settings['cron_token'] ?? '');
        if ($expected !== '' && ($token === null || $token === '' || !hash_equals($expected, $token))) {
            throw new \RuntimeException('Некорректный токен cron.');
        }

        $started = microtime(true);
        try {
            $result = $this->checkAll(true);
            $result['duration_ms'] = (int)round((microtime(true) - $started) * 1000);
            $this->recordCronRun('ok', $result, $source, '');
            return $result;
        } catch (Throwable $e) {
            $result = [
                'total' => 0,
                'ok' => 0,
                'fail' => 0,
                'duration_ms' => (int)round((microtime(true) - $started) * 1000),
            ];
            $this->recordCronRun('fail', $result, $source, $e->getMessage());
            throw $e;
        }
    }

    private function handleRequest(): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') { return; }
        $action = (string)($_POST['vpn_action'] ?? '');
        if ($action === '') { return; }
        if (!$this->validCsrf()) {
            $this->error = 'CSRF-токен отсутствует или устарел.';
            return;
        }

        try {
            if ($action === 'add_text') {
                $source = trim((string)($_POST['source'] ?? 'ручной ввод')) ?: 'ручной ввод';
                $parts = [];
                $text = trim((string)($_POST['profiles_text'] ?? ''));
                if ($text !== '') { $parts[] = $text; }

                $uploaded = $this->readUploadedProfilesFile('profiles_file');
                if ($uploaded['text'] !== '') {
                    $parts[] = $uploaded['text'];
                    if ($source === 'ручной ввод') {
                        $source = 'TXT файл: ' . $uploaded['name'];
                    }
                }

                if (!$parts) { throw new \InvalidArgumentException('Вставь профили текстом или выбери TXT-файл со списком.'); }

                $result = $this->importFromText(implode("\n", $parts), $source);
                $filePart = $uploaded['name'] !== '' ? ' Файл: ' . $uploaded['name'] . '.' : '';
                $countryPart = !empty($result['unknown_country']) ? ', без страны отсечены: ' . $result['unknown_country'] : '';
                $this->message = 'Импорт завершён. Найдено строк/профилей: ' . $result['found'] . ', добавлено новых: ' . $result['saved'] . ', дубли отсечены: ' . $result['duplicates'] . $countryPart . ', битые/неподдерживаемые: ' . $result['invalid'] . '.' . $filePart;
            } elseif ($action === 'import_url') {
                $url = trim((string)($_POST['source_url'] ?? ''));
                if ($url === '') { throw new \InvalidArgumentException('Поле ссылки или профиля пустое.'); }
                if (preg_match('~^https?://~i', $url) && !$this->looksLikePlainProxyUri($url)) {
                    $body = $this->fetchUrl($url, 25);
                    $result = $this->importFromText($body, $url);
                    $countryPart = !empty($result['unknown_country']) ? ', без страны отсечены: ' . $result['unknown_country'] : '';
                    $this->message = 'Импорт ссылки подписки завершён. Найдено строк/профилей: ' . $result['found'] . ', добавлено новых: ' . $result['saved'] . ', дубли отсечены: ' . $result['duplicates'] . $countryPart . ', битые/неподдерживаемые: ' . $result['invalid'] . '.';
                } else {
                    $result = $this->importFromText($url, 'вставлено в поле импорта');
                    $countryPart = !empty($result['unknown_country']) ? ', без страны отсечены: ' . $result['unknown_country'] : '';
                    $this->message = 'Вставленный профиль/список обработан. Найдено строк/профилей: ' . $result['found'] . ', добавлено новых: ' . $result['saved'] . ', дубли отсечены: ' . $result['duplicates'] . $countryPart . ', битые/неподдерживаемые: ' . $result['invalid'] . '.';
                }
            } elseif ($action === 'check_all') {
                $result = $this->checkAll(true);
                $this->message = 'Проверка завершена. Рабочие: ' . $result['ok'] . ', с ошибками: ' . $result['fail'] . ', всего: ' . $result['total'] . '.';
            } elseif ($action === 'bulk_check_selected') {
                $ids = $this->postedProfileIds();
                if (!$ids) { throw new \InvalidArgumentException('Выбери профили для массовой проверки.'); }
                $result = $this->checkSelected($ids);
                $this->message = 'Массовая проверка завершена. Рабочие: ' . $result['ok'] . ', с ошибками: ' . $result['fail'] . ', всего: ' . $result['total'] . '.';
            } elseif ($action === 'bulk_check_unchecked') {
                $result = $this->checkUnverified();
                $this->message = 'Проверка непроверенных завершена. Рабочие: ' . $result['ok'] . ', с ошибками: ' . $result['fail'] . ', всего: ' . $result['total'] . '.';
            } elseif ($action === 'bulk_delete_selected') {
                $ids = $this->postedProfileIds();
                if (!$ids) { throw new \InvalidArgumentException('Выбери профили для удаления.'); }
                $deleted = $this->deleteSelected($ids, false);
                $this->message = 'Удалено выбранных профилей: ' . $deleted . '.';
            } elseif ($action === 'bulk_delete_selected_dead') {
                $ids = $this->postedProfileIds();
                if (!$ids) { throw new \InvalidArgumentException('Выбери мёртвые профили для удаления.'); }
                $deleted = $this->deleteSelected($ids, true);
                $this->message = 'Удалено выбранных мёртвых профилей: ' . $deleted . '.';
            } elseif ($action === 'bulk_delete_all_dead') {
                $deleted = $this->deleteAllDead();
                $this->message = 'Удалено всех мёртвых профилей: ' . $deleted . '.';
            } elseif ($action === 'check_one') {
                $id = (string)($_POST['id'] ?? '');
                $result = $this->checkOneById($id, true);
                $this->message = 'Профиль проверен: ' . $this->statusLabel((string)$result['status']) . ($result['latency_ms'] !== null ? ', ' . $result['latency_ms'] . ' ms' : '') . '.';
            } elseif ($action === 'toggle') {
                $this->toggleProfile((string)($_POST['id'] ?? ''));
                $this->message = 'Статус профиля обновлён.';
            } elseif ($action === 'delete') {
                $this->deleteProfile((string)($_POST['id'] ?? ''));
                $this->message = 'Профиль удалён.';
            } elseif ($action === 'save_settings') {
                $settings = $this->settings();
                $settings['timeout'] = max(1, min(20, (int)($_POST['timeout'] ?? 6)));
                $settings['geo_enabled'] = !empty($_POST['geo_enabled']);
                $settings['excluded_countries'] = $this->cleanCountryExclusionInput((string)($_POST['excluded_countries'] ?? ''));
                $settings['auto_disable_dead'] = !empty($_POST['auto_disable_dead']);
                $this->saveSettings($settings);
                $this->message = 'Настройки сохранены.';
            } elseif ($action === 'save_engine_settings') {
                $settings = $this->settings();
                $mode = (string)($_POST['check_mode'] ?? 'auto');
                if (!in_array($mode, ['tcp','auto','proxy'], true)) { $mode = 'auto'; }
                $preferred = (string)($_POST['engine_preferred'] ?? 'auto');
                if (!in_array($preferred, ['auto','xray','sing-box'], true)) { $preferred = 'auto'; }
                $settings['check_mode'] = $mode;
                $settings['engine_preferred'] = $preferred;
                $settings['engine_path'] = trim((string)($_POST['engine_path'] ?? ''));
                $settings['engine_proxy_enabled'] = !empty($_POST['engine_proxy_enabled']);
                $settings['proxy_fallback_tcp'] = !empty($_POST['proxy_fallback_tcp']);
                $settings['test_url'] = trim((string)($_POST['test_url'] ?? 'https://www.gstatic.com/generate_204')) ?: 'https://www.gstatic.com/generate_204';
                $this->saveSettings($settings);
                $this->message = 'Настройки движка сохранены.';
            } elseif ($action === 'auto_configure_engine') {
                $settings = $this->autoConfigureEngineSettings($this->settings());
                $this->saveSettings($settings);
                $engine = $this->engineStatus($settings);
                $this->message = 'Автонастройка завершена: ' . (string)($engine['selected_label'] ?? 'базовая TCP-проверка') . '.';
            } elseif ($action === 'engine_self_test') {
                $settings = $this->settings();
                $engine = $this->engineStatus($settings);
                $test = $this->engineSelfTest($engine, $settings);
                $this->message = $test['message'];
            } elseif ($action === 'save_subscription_settings') {
                $settings = $this->settings();
                $settings['subscription_enabled'] = !empty($_POST['subscription_enabled']);
                $settings['subscription_max_latency'] = max(1, min(10000, (int)($_POST['subscription_max_latency'] ?? 90)));
                $settings['subscription_limit'] = max(1, min(500, (int)($_POST['subscription_limit'] ?? 10)));
                $settings['subscription_fallback_best'] = !empty($_POST['subscription_fallback_best']);
                $types = $_POST['subscription_types'] ?? ['vless'];
                if (!is_array($types)) { $types = ['vless']; }
                $allowed = ['vless','vmess','trojan','ss','ssr','hysteria2','tuic','socks','socks4','socks4a','socks5','socks5h','http','https'];
                $types = array_values(array_intersect($allowed, array_map('strval', $types)));
                $settings['subscription_types'] = $types ?: ['vless'];
                $format = (string)($_POST['subscription_format'] ?? 'base64');
                $settings['subscription_format'] = in_array($format, ['base64','plain'], true) ? $format : 'base64';
                $settings['subscription_label_enabled'] = !empty($_POST['subscription_label_enabled']);
                $settings['subscription_vpn_label'] = $this->cleanName((string)($_POST['subscription_vpn_label'] ?? 'EnixVPN'));
                $settings['subscription_proxy_label'] = $this->cleanName((string)($_POST['subscription_proxy_label'] ?? 'Enix Proxy'));
                if ($settings['subscription_vpn_label'] === 'VPN profile') { $settings['subscription_vpn_label'] = 'EnixVPN'; }
                if ($settings['subscription_proxy_label'] === 'VPN profile') { $settings['subscription_proxy_label'] = 'Enix Proxy'; }
                if ((string)($settings['subscription_token'] ?? '') === '') { $settings['subscription_token'] = $this->randomToken(24); }
                $this->saveSettings($settings);
                $this->message = 'Настройки умной подписки сохранены.';
            } elseif ($action === 'rotate_subscription_token') {
                $settings = $this->settings();
                $settings['subscription_token'] = $this->randomToken(24);
                $this->saveSettings($settings);
                $this->message = 'Токен подписки обновлён. Старый URL больше не будет работать.';
            } elseif ($action === 'test_cron_now') {
                $settings = $this->settings();
                $result = $this->runCron((string)$settings['cron_token'], 'admin_self_test');
                $this->message = 'Cron self-test выполнен. Проверено: ' . $result['total'] . ', работает: ' . $result['ok'] . ', ошибок: ' . $result['fail'] . ', время: ' . ($result['duration_ms'] ?? 0) . ' ms.';
            } elseif ($action === 'rotate_token') {
                $settings = $this->settings();
                $settings['cron_token'] = $this->randomToken(24);
                $this->saveSettings($settings);
                $this->ensurePublicCronBridge();
                $this->message = 'Токен cron обновлён. Старые CLI/web-cron ссылки больше не будут работать.';
            }
        } catch (Throwable $e) {
            $this->error = $e->getMessage();
            $this->log('error', ['action' => $action, 'error' => $e->getMessage()]);
        }
    }

    /** @return array{text:string,name:string} */
    private function readUploadedProfilesFile(string $field): array
    {
        if (empty($_FILES[$field]) || !is_array($_FILES[$field])) {
            return ['text' => '', 'name' => ''];
        }

        $file = $_FILES[$field];
        $error = (int)($file['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($error === UPLOAD_ERR_NO_FILE) {
            return ['text' => '', 'name' => ''];
        }
        if ($error !== UPLOAD_ERR_OK) {
            throw new \RuntimeException('Не удалось загрузить TXT-файл. Код ошибки загрузки: ' . $error . '.');
        }

        $name = basename((string)($file['name'] ?? 'profiles.txt'));
        $tmp = (string)($file['tmp_name'] ?? '');
        $size = (int)($file['size'] ?? 0);
        if ($tmp === '' || !is_uploaded_file($tmp)) {
            throw new \RuntimeException('Загруженный файл не найден во временной папке PHP.');
        }
        if ($size <= 0) {
            throw new \RuntimeException('TXT-файл пустой.');
        }
        if ($size > 10 * 1024 * 1024) {
            throw new \RuntimeException('TXT-файл слишком большой. Максимум 10 МБ.');
        }

        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        $allowed = ['txt', 'list', 'conf', 'ovpn', 'sub'];
        if ($ext !== '' && !in_array($ext, $allowed, true)) {
            throw new \RuntimeException('Поддерживаются файлы .txt, .list, .sub, .conf и .ovpn.');
        }

        $body = (string)@file_get_contents($tmp);
        $body = trim(str_replace("\r\n", "\n", $body));
        if ($body === '') {
            throw new \RuntimeException('TXT-файл не содержит профилей.');
        }

        return ['text' => $body, 'name' => $name];
    }

    private function importFromText(string $text, string $source): array
    {
        $items = $this->extractProfiles($text);
        $found = count($items);
        $profiles = $this->loadProfiles();
        $saved = 0;
        $invalid = 0;
        $duplicates = 0;
        $duplicateInList = 0;
        $duplicateInBase = 0;
        $unknownCountry = 0;
        $geoCache = [];

        $existingFingerprints = [];
        foreach ($profiles as $existingId => $existingProfile) {
            try {
                $fp = $this->profileFingerprint((string)($existingProfile['type'] ?? ''), (string)($existingProfile['raw'] ?? ''));
                if ($fp !== '') { $existingFingerprints[$fp] = (string)$existingId; }
            } catch (Throwable $e) {
                if (is_string($existingId) && $existingId !== '') { $existingFingerprints[(string)$existingId] = (string)$existingId; }
            }
        }

        $seenInThisImport = [];
        foreach ($items as $raw) {
            try {
                $parsed = $this->parseProfile($raw);
                $fingerprint = $this->profileFingerprint($parsed['type'], $parsed['raw']);
                if ($fingerprint === '') { throw new \InvalidArgumentException('Не удалось сформировать ключ профиля.'); }

                if (isset($seenInThisImport[$fingerprint])) {
                    $duplicates++;
                    $duplicateInList++;
                    continue;
                }
                $seenInThisImport[$fingerprint] = true;

                if (isset($existingFingerprints[$fingerprint])) {
                    $duplicates++;
                    $duplicateInBase++;
                    continue;
                }

                $geo = $this->geoForImport($parsed, $geoCache);
                if ($this->isUnknownCountryValue($this->normalizeCountryToken((string)($geo['country'] ?? '')), $this->normalizeCountryCode((string)($geo['country_code'] ?? '')))) {
                    $unknownCountry++;
                    continue;
                }

                $id = $this->profileId($parsed['type'], $parsed['raw']);
                while (isset($profiles[$id])) {
                    $id = substr($parsed['type'] . '_' . sha1($fingerprint . '_' . random_int(1000, 999999)), 0, 48);
                }

                $profiles[$id] = array_merge($parsed, [
                    'id' => $id,
                    'fingerprint' => $fingerprint,
                    'source' => $source,
                    'enabled' => true,
                    'created_at' => date('Y-m-d H:i:s'),
                    'updated_at' => date('Y-m-d H:i:s'),
                    'last_status' => 'never',
                    'last_latency_ms' => null,
                    'last_country' => (string)($geo['country'] ?? ''),
                    'last_country_code' => (string)($geo['country_code'] ?? ''),
                    'last_ip' => (string)($geo['ip'] ?? ''),
                    'last_error' => '',
                    'liveness_score' => 0,
                    'liveness_class' => 'unknown',
                    'fail_streak' => 0,
                    'checks' => [],
                ]);
                $existingFingerprints[$fingerprint] = $id;
                $saved++;
            } catch (Throwable $e) {
                $invalid++;
            }
        }

        if ($saved > 0) { $this->saveProfiles($profiles); }
        return [
            'found' => $found,
            'saved' => $saved,
            'skipped' => $duplicates + $invalid + $unknownCountry,
            'duplicates' => $duplicates,
            'unknown_country' => $unknownCountry,
            'duplicate_in_list' => $duplicateInList,
            'duplicate_in_base' => $duplicateInBase,
            'invalid' => $invalid,
        ];
    }

    private function geoForImport(array $parsed, array &$geoCache): array
    {
        $host = trim((string)($parsed['host'] ?? ''));
        if ($host === '') { return ['country' => '', 'country_code' => '', 'ip' => '']; }
        $cacheKey = strtolower($host);
        if (isset($geoCache[$cacheKey]) && is_array($geoCache[$cacheKey])) { return $geoCache[$cacheKey]; }

        $ip = $this->resolveIp($host);
        $lookupTarget = $ip !== '' ? $ip : $host;
        $geo = $this->geoLookupQuick($lookupTarget);
        if ((string)($geo['ip'] ?? '') === '') { $geo['ip'] = $ip !== '' ? $ip : $host; }
        $geoCache[$cacheKey] = $geo;
        return $geo;
    }

    /** @return array<int,string> */
    private function extractProfiles(string $text): array
    {
        $text = trim(str_replace("\r\n", "\n", $text));
        if ($text === '') { return []; }

        $variants = [$text];
        if (!preg_match('~(?:vless|vmess|trojan|ss|ssr|hysteria2|hy2|tuic|socks|socks4|socks4a|socks5|socks5h|http|https)://~i', $text)) {
            $decoded = base64_decode(preg_replace('/\s+/', '', $text), true);
            if (is_string($decoded) && $decoded !== '') { $variants[] = $decoded; }
        }

        $items = [];
        foreach ($variants as $body) {
            preg_match_all('~(?:vless|vmess|trojan|ss|ssr|hysteria2|hy2|tuic|socks|socks4|socks4a|socks5|socks5h|http|https)://[^\s<>"]+~i', $body, $m);
            foreach (($m[0] ?? []) as $uri) {
                $items[] = trim($uri);
            }
        }

        // WireGuard/OpenVPN как цельный конфиг-блок.
        if (stripos($text, '[Interface]') !== false && stripos($text, '[Peer]') !== false && preg_match('~Endpoint\s*=\s*([^\s#]+)~i', $text)) {
            $items[] = $text;
        } elseif (preg_match('~(^|\n)remote\s+([^\s]+)\s+(\d+)~i', $text) && preg_match('~(^|\n)client(\s|$)~i', $text)) {
            $items[] = $text;
        }

        // Здесь намеренно НЕ удаляем дубли по raw-строке: на следующем этапе
        // дубли режутся по нормализованному ключу профиля и честно считаются в отчёте импорта.
        return array_values(array_filter($items, static fn($v) => trim((string)$v) !== ''));
    }

    private function parseProfile(string $raw): array
    {
        $raw = trim($raw);
        if ($raw === '') { throw new \InvalidArgumentException('Пустой профиль.'); }

        if (stripos($raw, '[Interface]') !== false && stripos($raw, '[Peer]') !== false) {
            return $this->parseWireGuard($raw);
        }
        if (preg_match('~(^|\n)remote\s+([^\s]+)\s+(\d+)~i', $raw)) {
            return $this->parseOpenVpn($raw);
        }

        if (!preg_match('~^([a-z0-9]+)://~i', $raw, $m)) {
            throw new \InvalidArgumentException('Неподдерживаемый формат профиля.');
        }
        $scheme = strtolower((string)$m[1]);
        if (!in_array($scheme, self::SUPPORTED_SCHEMES, true)) {
            throw new \InvalidArgumentException('Неподдерживаемая схема: ' . $scheme);
        }

        if ($scheme === 'vmess') { return $this->parseVmess($raw); }
        if ($scheme === 'ss') { return $this->parseShadowsocks($raw); }
        if ($scheme === 'ssr') { return $this->parseShadowsocksR($raw); }
        if (in_array($scheme, ['socks','socks4','socks4a','socks5','socks5h','http','https'], true)) { return $this->parsePlainProxy($raw, $scheme); }

        $parts = parse_url($raw);
        if (!is_array($parts) || empty($parts['host']) || empty($parts['port'])) {
            throw new \InvalidArgumentException('Не удалось разобрать endpoint профиля.');
        }
        parse_str((string)($parts['query'] ?? ''), $query);
        $name = isset($parts['fragment']) ? rawurldecode((string)$parts['fragment']) : '';
        if ($name === '') { $name = strtoupper($scheme) . ' ' . $parts['host'] . ':' . $parts['port']; }
        $network = (string)($query['type'] ?? $query['network'] ?? $query['mode'] ?? 'tcp');
        $security = (string)($query['security'] ?? '');
        if ($security === '' && !empty($query['sni'])) { $security = 'tls/reality?'; }

        return [
            'type' => $scheme === 'hy2' ? 'hysteria2' : $scheme,
            'raw' => $raw,
            'name' => $this->cleanName($name),
            'host' => (string)$parts['host'],
            'port' => (int)$parts['port'],
            'transport' => $network,
            'security' => $security,
            'method' => 'tcp_connect',
            'summary' => $this->summaryFromQuery($query),
        ];
    }

    private function parseVmess(string $raw): array
    {
        $payload = substr($raw, strlen('vmess://'));
        $json = $this->base64UrlDecode($payload);
        $data = json_decode($json, true);
        if (!is_array($data)) { throw new \InvalidArgumentException('VMess base64 JSON не разобран.'); }
        $host = (string)($data['add'] ?? $data['host'] ?? '');
        $port = (int)($data['port'] ?? 0);
        if ($host === '' || $port <= 0) { throw new \InvalidArgumentException('VMess без host/port.'); }
        $name = (string)($data['ps'] ?? 'VMess ' . $host . ':' . $port);
        return [
            'type' => 'vmess',
            'raw' => $raw,
            'name' => $this->cleanName($name),
            'host' => $host,
            'port' => $port,
            'transport' => (string)($data['net'] ?? 'tcp'),
            'security' => (string)($data['tls'] ?? ''),
            'method' => 'tcp_connect',
            'summary' => 'net=' . (string)($data['net'] ?? 'tcp') . ', tls=' . (string)($data['tls'] ?? 'none'),
        ];
    }

    private function parseShadowsocks(string $raw): array
    {
        $without = substr($raw, strlen('ss://'));
        $name = '';
        if (str_contains($without, '#')) {
            [$without, $frag] = explode('#', $without, 2);
            $name = rawurldecode($frag);
        }
        $decoded = $without;
        if (!str_contains($decoded, '@')) {
            $candidate = $this->base64UrlDecode($decoded);
            if ($candidate !== '') { $decoded = $candidate; }
        }
        if (!str_contains($decoded, '@')) { throw new \InvalidArgumentException('Shadowsocks URI без endpoint.'); }
        [, $server] = explode('@', $decoded, 2);
        $server = preg_replace('~\?.*$~', '', $server) ?: $server;
        if (!preg_match('~^\[?([^\]]+)\]?:([0-9]+)$~', $server, $m)) {
            throw new \InvalidArgumentException('Shadowsocks endpoint не разобран.');
        }
        $host = (string)$m[1]; $port = (int)$m[2];
        return [
            'type' => 'ss',
            'raw' => $raw,
            'name' => $this->cleanName($name !== '' ? $name : 'SS ' . $host . ':' . $port),
            'host' => $host,
            'port' => $port,
            'transport' => 'tcp/udp',
            'security' => 'shadowsocks',
            'method' => 'tcp_connect',
            'summary' => 'Shadowsocks endpoint',
        ];
    }

    private function parseShadowsocksR(string $raw): array
    {
        $payload = substr($raw, strlen('ssr://'));
        $decoded = $this->base64UrlDecode($payload);
        $main = explode('/?', $decoded, 2)[0];
        $parts = explode(':', $main);
        if (count($parts) < 6) { throw new \InvalidArgumentException('SSR endpoint не разобран.'); }
        $host = (string)$parts[0]; $port = (int)$parts[1];
        return [
            'type' => 'ssr',
            'raw' => $raw,
            'name' => $this->cleanName('SSR ' . $host . ':' . $port),
            'host' => $host,
            'port' => $port,
            'transport' => 'tcp',
            'security' => 'shadowsocksr',
            'method' => 'tcp_connect',
            'summary' => 'SSR endpoint',
        ];
    }

    private function parsePlainProxy(string $raw, string $scheme): array
    {
        $parts = parse_url($raw);
        if (!is_array($parts) || empty($parts['host']) || empty($parts['port'])) {
            throw new \InvalidArgumentException('Proxy URI должен содержать host:port.');
        }
        $host = (string)$parts['host'];
        $port = (int)$parts['port'];
        if ($port <= 0 || $port > 65535) { throw new \InvalidArgumentException('Некорректный порт proxy.'); }
        $normalized = $scheme;
        if ($normalized === 'socks' || $normalized === 'socks5h') { $normalized = 'socks5'; }
        if ($normalized === 'socks4a') { $normalized = 'socks4'; }
        $name = isset($parts['fragment']) ? rawurldecode((string)$parts['fragment']) : '';
        if ($name === '') { $name = strtoupper($normalized) . ' proxy ' . $host . ':' . $port; }
        $hasAuth = ((string)($parts['user'] ?? '') !== '' || (string)($parts['pass'] ?? '') !== '');
        return [
            'type' => $normalized,
            'raw' => $raw,
            'name' => $this->cleanName($name),
            'host' => $host,
            'port' => $port,
            'transport' => ($normalized === 'https' ? 'http CONNECT/tls' : ($normalized === 'http' ? 'http proxy' : strtoupper($normalized))),
            'security' => $hasAuth ? 'auth' : 'none',
            'method' => 'tcp_connect',
            'summary' => ($hasAuth ? 'с авторизацией, ' : '') . 'обычный proxy endpoint',
        ];
    }

    private function parseWireGuard(string $raw): array
    {
        if (!preg_match('~Endpoint\s*=\s*([^\s#]+)~i', $raw, $m)) {
            throw new \InvalidArgumentException('WireGuard без Endpoint.');
        }
        $endpoint = trim((string)$m[1]);
        $endpoint = preg_replace('~[,;]+$~', '', $endpoint) ?: $endpoint;
        $host = $endpoint; $port = 51820;
        if (preg_match('~^\[([^\]]+)\]:(\d+)$~', $endpoint, $mm) || preg_match('~^(.+):(\d+)$~', $endpoint, $mm)) {
            $host = (string)$mm[1]; $port = (int)$mm[2];
        }
        return [
            'type' => 'wireguard',
            'raw' => $raw,
            'name' => 'WireGuard ' . $host . ':' . $port,
            'host' => $host,
            'port' => $port,
            'transport' => 'udp',
            'security' => 'wireguard',
            'method' => 'tcp_connect_endpoint_only',
            'summary' => 'WireGuard UDP endpoint; базовая TCP-проверка может быть неточной',
        ];
    }

    private function parseOpenVpn(string $raw): array
    {
        if (!preg_match('~(^|\n)remote\s+([^\s]+)\s+(\d+)(?:\s+([^\s]+))?~i', $raw, $m)) {
            throw new \InvalidArgumentException('OpenVPN без remote host port.');
        }
        $host = (string)$m[2]; $port = (int)$m[3]; $proto = strtolower((string)($m[4] ?? ''));
        if ($proto === '' && preg_match('~(^|\n)proto\s+([^\s]+)~i', $raw, $pm)) { $proto = strtolower((string)$pm[2]); }
        return [
            'type' => 'openvpn',
            'raw' => $raw,
            'name' => 'OpenVPN ' . $host . ':' . $port,
            'host' => $host,
            'port' => $port,
            'transport' => $proto ?: 'tcp/udp',
            'security' => 'openvpn',
            'method' => str_contains($proto, 'udp') ? 'tcp_connect_endpoint_only' : 'tcp_connect',
            'summary' => 'OpenVPN remote endpoint',
        ];
    }

    private function checkAll(bool $onlyEnabled = true): array
    {
        $profiles = $this->loadProfiles();
        $total = 0; $ok = 0; $fail = 0;
        foreach (array_keys($profiles) as $id) {
            if ($onlyEnabled && empty($profiles[$id]['enabled'])) { continue; }
            $total++;
            try {
                $result = $this->checkProfile($profiles[$id]);
                $profiles[$id] = $this->applyCheckResult($profiles[$id], $result);
                $result['status'] === 'ok' ? $ok++ : $fail++;
            } catch (Throwable $e) {
                $result = ['status' => 'fail', 'latency_ms' => null, 'country' => '', 'country_code' => '', 'ip' => '', 'error' => $e->getMessage(), 'checked_at' => date('Y-m-d H:i:s')];
                $profiles[$id] = $this->applyCheckResult($profiles[$id], $result);
                $fail++;
            }
        }
        $this->saveProfiles($profiles);
        return ['total' => $total, 'ok' => $ok, 'fail' => $fail];
    }

    /** @return list<string> */
    private function postedProfileIds(): array
    {
        $ids = $_POST['ids'] ?? [];
        if (!is_array($ids)) { return []; }
        $clean = [];
        foreach ($ids as $id) {
            $id = trim((string)$id);
            if ($id !== '') { $clean[$id] = true; }
        }
        return array_keys($clean);
    }

    /** @param list<string> $ids */
    private function checkSelected(array $ids): array
    {
        $profiles = $this->loadProfiles();
        $wanted = array_fill_keys($ids, true);
        $total = 0; $ok = 0; $fail = 0;
        foreach (array_keys($profiles) as $id) {
            if (!isset($wanted[$id])) { continue; }
            $total++;
            try {
                $result = $this->checkProfile($profiles[$id]);
                $profiles[$id] = $this->applyCheckResult($profiles[$id], $result);
                $result['status'] === 'ok' ? $ok++ : $fail++;
            } catch (Throwable $e) {
                $result = ['status' => 'fail', 'latency_ms' => null, 'country' => '', 'country_code' => '', 'ip' => '', 'error' => $e->getMessage(), 'method' => 'bulk_check', 'engine' => '', 'checked_at' => date('Y-m-d H:i:s')];
                $profiles[$id] = $this->applyCheckResult($profiles[$id], $result);
                $fail++;
            }
        }
        $this->saveProfiles($profiles);
        return ['total' => $total, 'ok' => $ok, 'fail' => $fail];
    }

    private function checkUnverified(): array
    {
        $profiles = $this->loadProfiles();
        $ids = [];
        foreach ($profiles as $id => $p) {
            if (empty($p['enabled'])) { continue; }
            $status = (string)($p['last_status'] ?? 'never');
            $checkedAt = trim((string)($p['checked_at'] ?? ''));
            if ($status === 'never' || $checkedAt === '') { $ids[] = (string)$id; }
        }
        return $ids ? $this->checkSelected($ids) : ['total' => 0, 'ok' => 0, 'fail' => 0];
    }

    /** @param list<string> $ids */
    private function deleteSelected(array $ids, bool $onlyDead): int
    {
        $profiles = $this->loadProfiles();
        $wanted = array_fill_keys($ids, true);
        $deleted = 0;
        foreach (array_keys($profiles) as $id) {
            if (!isset($wanted[$id])) { continue; }
            if ($onlyDead && (string)($profiles[$id]['liveness_class'] ?? 'unknown') !== 'dead') { continue; }
            unset($profiles[$id]);
            $deleted++;
        }
        $this->saveProfiles($profiles);
        return $deleted;
    }

    private function deleteAllDead(): int
    {
        $profiles = $this->loadProfiles();
        $deleted = 0;
        foreach (array_keys($profiles) as $id) {
            if ((string)($profiles[$id]['liveness_class'] ?? 'unknown') !== 'dead') { continue; }
            unset($profiles[$id]);
            $deleted++;
        }
        $this->saveProfiles($profiles);
        return $deleted;
    }

    private function checkOneById(string $id, bool $save): array
    {
        $profiles = $this->loadProfiles();
        if (!isset($profiles[$id])) { throw new \RuntimeException('Профиль не найден.'); }
        $result = $this->checkProfile($profiles[$id]);
        $profiles[$id] = $this->applyCheckResult($profiles[$id], $result);
        if ($save) { $this->saveProfiles($profiles); }
        return $result;
    }

    private function checkProfile(array $profile): array
    {
        $settings = $this->settings();
        $mode = (string)($settings['check_mode'] ?? 'auto');
        $engine = $this->engineStatus($settings);

        if (!empty($settings['engine_proxy_enabled']) && $mode !== 'tcp' && $this->canProxyCheck($profile, $engine)) {
            try {
                return $this->checkProfileViaEngine($profile, $engine, $settings);
            } catch (Throwable $e) {
                if ($mode === 'proxy' || empty($settings['proxy_fallback_tcp'])) {
                    throw $e;
                }
                $tcp = $this->checkProfileTcp($profile);
                $tcp['error'] = trim((string)($tcp['error'] ?? '') . ' возврат к TCP-проверке: ' . $e->getMessage());
                $tcp['method'] = 'endpoint_tcp_fallback';
                $tcp['engine'] = 'tcp';
                return $tcp;
            }
        }

        return $this->checkProfileTcp($profile);
    }

    private function checkProfileTcp(array $profile): array
    {
        $settings = $this->settings();
        $host = trim((string)($profile['host'] ?? ''));
        $port = (int)($profile['port'] ?? 0);
        if ($host === '' || $port <= 0 || $port > 65535) { throw new \RuntimeException('Некорректный host/port.'); }

        $timeout = max(1, min(20, (int)($settings['timeout'] ?? 6)));
        $started = microtime(true);
        $errno = 0; $errstr = '';
        $target = $host;
        if (filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) { $target = '[' . $host . ']'; }
        $fp = @fsockopen($target, $port, $errno, $errstr, $timeout);
        $latency = (int)round((microtime(true) - $started) * 1000);

        $ip = $this->resolveIp($host);
        $geo = !empty($settings['geo_enabled']) ? $this->geoLookup($ip ?: $host) : ['country' => '', 'country_code' => '', 'ip' => $ip];

        if (is_resource($fp)) {
            @fclose($fp);
            return [
                'status' => 'ok',
                'latency_ms' => $latency,
                'country' => (string)($geo['country'] ?? ''),
                'country_code' => (string)($geo['country_code'] ?? ''),
                'ip' => (string)($geo['ip'] ?? $ip),
                'error' => '',
                'method' => 'endpoint_tcp',
                'engine' => 'tcp',
                'checked_at' => date('Y-m-d H:i:s'),
            ];
        }

        return [
            'status' => 'fail',
            'latency_ms' => null,
            'country' => (string)($geo['country'] ?? ''),
            'country_code' => (string)($geo['country_code'] ?? ''),
            'ip' => (string)($geo['ip'] ?? $ip),
            'error' => trim(($errstr ?: 'TCP-подключение не удалось') . ($errno ? ' #' . $errno : '')),
            'method' => 'endpoint_tcp',
            'engine' => 'tcp',
            'checked_at' => date('Y-m-d H:i:s'),
        ];
    }

    private function applyCheckResult(array $profile, array $result): array
    {
        $history = (array)($profile['checks'] ?? []);
        array_unshift($history, $result);
        $history = array_slice($history, 0, self::HISTORY_LIMIT);

        $profile['checks'] = $history;
        $profile['last_status'] = (string)$result['status'];
        $profile['last_latency_ms'] = $result['latency_ms'];
        $profile['last_country'] = (string)($result['country'] ?? '');
        $profile['last_country_code'] = (string)($result['country_code'] ?? '');
        $profile['last_ip'] = (string)($result['ip'] ?? '');
        $profile['last_error'] = (string)($result['error'] ?? '');
        $profile['last_method'] = (string)($result['method'] ?? '');
        $profile['last_engine'] = (string)($result['engine'] ?? '');
        $profile['checked_at'] = (string)($result['checked_at'] ?? date('Y-m-d H:i:s'));
        $profile['updated_at'] = date('Y-m-d H:i:s');

        $live = $this->liveness($history);
        $profile['liveness_score'] = $live['score'];
        $profile['liveness_class'] = $live['class'];
        $profile['fail_streak'] = $live['fail_streak'];

        $settings = $this->settings();
        if (!empty($settings['auto_disable_dead']) && $live['fail_streak'] >= 7) {
            $profile['enabled'] = false;
        }

        $this->appendCheckLog((string)$profile['id'], $result);
        return $profile;
    }

    private function liveness(array $history): array
    {
        $slice = array_slice($history, 0, 20);
        $total = count($slice);
        if ($total === 0) { return ['score' => 0, 'class' => 'unknown', 'fail_streak' => 0]; }
        $ok = 0; $latencies = []; $failStreak = 0; $streakOpen = true;
        foreach ($slice as $row) {
            if (($row['status'] ?? '') === 'ok') {
                $ok++;
                if (isset($row['latency_ms']) && $row['latency_ms'] !== null) { $latencies[] = (int)$row['latency_ms']; }
                $streakOpen = false;
            } elseif ($streakOpen) {
                $failStreak++;
            }
        }
        $successRate = $ok / max(1, $total);
        $avg = $latencies ? array_sum($latencies) / count($latencies) : null;
        $penalty = 0;
        if ($avg === null) { $penalty += 35; }
        elseif ($avg > 3000) { $penalty += 30; }
        elseif ($avg > 1800) { $penalty += 20; }
        elseif ($avg > 900) { $penalty += 10; }
        $penalty += min(45, $failStreak * 10);
        $score = max(0, min(100, (int)round($successRate * 100) - $penalty));
        if ($failStreak >= 5 || $score < 20) { $class = 'dead'; }
        elseif ($score < 55) { $class = 'weak'; }
        elseif ($score < 80) { $class = 'live'; }
        else { $class = 'stable'; }
        return ['score' => $score, 'class' => $class, 'fail_streak' => $failStreak];
    }

    private function toggleProfile(string $id): void
    {
        $profiles = $this->loadProfiles();
        if (!isset($profiles[$id])) { throw new \RuntimeException('Профиль не найден.'); }
        $profiles[$id]['enabled'] = empty($profiles[$id]['enabled']);
        $profiles[$id]['updated_at'] = date('Y-m-d H:i:s');
        $this->saveProfiles($profiles);
    }

    private function deleteProfile(string $id): void
    {
        $profiles = $this->loadProfiles();
        if (!isset($profiles[$id])) { throw new \RuntimeException('Профиль не найден.'); }
        unset($profiles[$id]);
        $this->saveProfiles($profiles);
    }

    /** @return array<string,array<string,mixed>> */
    private function loadProfiles(): array
    {
        if (!is_file($this->profilesFile)) { return []; }
        $json = (string)@file_get_contents($this->profilesFile);
        $data = json_decode($json, true);
        return is_array($data) ? $data : [];
    }

    private function saveProfiles(array $profiles): void
    {
        $tmp = $this->profilesFile . '.tmp';
        $json = json_encode($profiles, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
        if (!is_string($json) || @file_put_contents($tmp, $json, LOCK_EX) === false) {
            throw new \RuntimeException('Не удалось сохранить profiles.json.');
        }
        @rename($tmp, $this->profilesFile);
    }

    private function settings(): array
    {
        $defaults = [
            'timeout' => 6,
            'geo_enabled' => true,
            'excluded_countries' => '',
            'auto_disable_dead' => false,
            'cron_token' => '',
            'cron_last_run' => '',
            'cron_last_status' => 'never',
            'cron_last_error' => '',
            'cron_last_total' => 0,
            'cron_last_ok' => 0,
            'cron_last_fail' => 0,
            'cron_last_duration_ms' => 0,
            'cron_last_source' => '',
            'check_mode' => 'auto',
            'engine_preferred' => 'auto',
            'engine_path' => '',
            'engine_proxy_enabled' => false,
            'proxy_fallback_tcp' => true,
            'test_url' => 'https://www.gstatic.com/generate_204',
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
        ];
        $data = [];
        if (is_file($this->settingsFile)) {
            $decoded = json_decode((string)@file_get_contents($this->settingsFile), true);
            if (is_array($decoded)) { $data = $decoded; }
        }
        $settings = array_merge($defaults, $data);
        $settingsChanged = false;
        if ((string)$settings['cron_token'] === '') {
            $settings['cron_token'] = $this->randomToken(24);
            $settingsChanged = true;
        }
        if ((string)($settings['subscription_token'] ?? '') === '') {
            $settings['subscription_token'] = $this->randomToken(24);
            $settingsChanged = true;
        }
        if (!is_array($settings['subscription_types'] ?? null)) { $settings['subscription_types'] = ['vless']; $settingsChanged = true; }
        if (!array_key_exists('subscription_label_enabled', $settings)) { $settings['subscription_label_enabled'] = true; $settingsChanged = true; }
        if (trim((string)($settings['subscription_vpn_label'] ?? '')) === '') { $settings['subscription_vpn_label'] = 'EnixVPN'; $settingsChanged = true; }
        if (trim((string)($settings['subscription_proxy_label'] ?? '')) === '') { $settings['subscription_proxy_label'] = 'Enix Proxy'; $settingsChanged = true; }
        if ($settingsChanged) { $this->saveSettings($settings); }
        return $settings;
    }

    private function saveSettings(array $settings): void
    {
        $json = json_encode($settings, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
        if (!is_string($json) || @file_put_contents($this->settingsFile, $json, LOCK_EX) === false) {
            throw new \RuntimeException('Не удалось сохранить settings.json.');
        }
    }

    private function profilesSorted(): array
    {
        $profiles = array_values($this->loadProfiles());
        usort($profiles, static function (array $a, array $b): int {
            $rank = ['stable' => 1, 'live' => 2, 'weak' => 3, 'dead' => 4, 'unknown' => 5];
            $ra = $rank[(string)($a['liveness_class'] ?? 'unknown')] ?? 6;
            $rb = $rank[(string)($b['liveness_class'] ?? 'unknown')] ?? 6;
            if ($ra !== $rb) { return $ra <=> $rb; }
            $sa = (int)($a['liveness_score'] ?? 0); $sb = (int)($b['liveness_score'] ?? 0);
            if ($sa !== $sb) { return $sb <=> $sa; }
            return strcmp((string)($a['name'] ?? ''), (string)($b['name'] ?? ''));
        });
        return $profiles;
    }

    private function stats(array $profiles): array
    {
        $s = ['total' => count($profiles), 'stable' => 0, 'live' => 0, 'weak' => 0, 'dead' => 0, 'unknown' => 0, 'last_checked' => ''];
        foreach ($profiles as $p) {
            $class = (string)($p['liveness_class'] ?? 'unknown');
            if (!isset($s[$class])) { $class = 'unknown'; }
            $s[$class]++;
            $checked = (string)($p['checked_at'] ?? '');
            if ($checked !== '' && strcmp($checked, $s['last_checked']) > 0) { $s['last_checked'] = $checked; }
        }
        return $s;
    }


    private function renderEnginePanel(array $engine, array $settings): string
    {
        $procOk = !empty($engine['proc_open']);
        $curlOk = !empty($engine['curl_ext']);
        $selected = (string)($engine['selected_label'] ?? 'Базовая TCP-проверка');
        $selectedOk = !empty($engine['selected_ok']);
        ob_start();
        ?>
        <section class="vpnw-card vpnw-engine">
            <div class="vpnw-card-head">
                <div>
                    <h3>Движок проверки</h3>
                    <p>Автообнаружение системных клиентов и включение полной проверки через временный локальный SOCKS.</p>
                </div>
                <div class="vpnw-engine-state <?= $selectedOk ? 'is-ok' : 'is-warn' ?>">
                    <?= $this->h($selected) ?>
                </div>
            </div>
            <div class="vpnw-engine-grid">
                <div>
                    <div class="vpnw-kv"><b>PHP proc_open</b><span><?= $procOk ? 'доступен' : 'недоступен' ?></span></div>
                    <div class="vpnw-kv"><b>PHP cURL</b><span><?= $curlOk ? 'доступен' : 'недоступен' ?></span></div>
                    <div class="vpnw-kv"><b>xray</b><span><?= $this->h((string)($engine['xray']['label'] ?? 'не обнаружен')) ?></span></div>
                    <div class="vpnw-kv"><b>sing-box</b><span><?= $this->h((string)($engine['sing-box']['label'] ?? 'не обнаружен')) ?></span></div>
                    <p class="vpnw-muted">WireGuard/OpenVPN в этом EX проверяются как endpoint. Для реального туннеля им обычно нужны системные права, tun/tap и отдельная установка на сервере.</p>
                </div>
                <div>
                    <form method="post">
                        <?= $this->csrfField() ?>
                        <input type="hidden" name="vpn_action" value="save_engine_settings">
                        <label>Режим проверки</label>
                        <select name="check_mode" class="vpnw-select">
                            <option value="tcp" <?= ((string)$settings['check_mode'] === 'tcp') ? 'selected' : '' ?>>Только базовая TCP-проверка</option>
                            <option value="auto" <?= ((string)$settings['check_mode'] === 'auto') ? 'selected' : '' ?>>Авто: полная проверка, иначе TCP</option>
                            <option value="proxy" <?= ((string)$settings['check_mode'] === 'proxy') ? 'selected' : '' ?>>Только полная проверка через движок</option>
                        </select>
                        <label>Предпочтительный движок</label>
                        <select name="engine_preferred" class="vpnw-select">
                            <option value="auto" <?= ((string)$settings['engine_preferred'] === 'auto') ? 'selected' : '' ?>>Авто</option>
                            <option value="xray" <?= ((string)$settings['engine_preferred'] === 'xray') ? 'selected' : '' ?>>xray</option>
                            <option value="sing-box" <?= ((string)$settings['engine_preferred'] === 'sing-box') ? 'selected' : '' ?>>sing-box</option>
                        </select>
                        <label>Путь к бинарнику вручную</label>
                        <input name="engine_path" value="<?= $this->h((string)$settings['engine_path']) ?>" placeholder="/usr/local/bin/xray или /usr/local/bin/sing-box">
                        <label>Тестовый URL</label>
                        <input name="test_url" value="<?= $this->h((string)$settings['test_url']) ?>">
                        <label><input type="checkbox" name="engine_proxy_enabled" value="1" <?= !empty($settings['engine_proxy_enabled']) ? 'checked' : '' ?>> Включить полную проверку, если движок доступен</label>
                        <label><input type="checkbox" name="proxy_fallback_tcp" value="1" <?= !empty($settings['proxy_fallback_tcp']) ? 'checked' : '' ?>> При ошибке движка возвращаться к базовой TCP-проверке</label>
                        <div class="vpnw-actions vpnw-engine-actions">
                            <button class="vpnw-btn">Сохранить</button>
                        </div>
                    </form>
                    <div class="vpnw-actions vpnw-engine-actions">
                        <form method="post"><?= $this->csrfField() ?><input type="hidden" name="vpn_action" value="auto_configure_engine"><button class="vpnw-btn vpnw-btn-primary">Автообнаружить и настроить</button></form>
                        <form method="post"><?= $this->csrfField() ?><input type="hidden" name="vpn_action" value="engine_self_test"><button class="vpnw-btn">Самопроверка</button></form>
                    </div>
                </div>
            </div>
        </section>
        <?php
        return (string)ob_get_clean();
    }

    private function autoConfigureEngineSettings(array $settings): array
    {
        $probe = $this->engineStatus(array_merge($settings, ['engine_preferred' => 'auto', 'engine_path' => '']));
        if (!empty($probe['xray']['ok'])) {
            $settings['engine_preferred'] = 'xray';
            $settings['engine_path'] = (string)$probe['xray']['path'];
            $settings['engine_proxy_enabled'] = true;
            $settings['check_mode'] = 'auto';
            $settings['proxy_fallback_tcp'] = true;
            return $settings;
        }
        if (!empty($probe['sing-box']['ok'])) {
            $settings['engine_preferred'] = 'sing-box';
            $settings['engine_path'] = (string)$probe['sing-box']['path'];
            $settings['engine_proxy_enabled'] = true;
            $settings['check_mode'] = 'auto';
            $settings['proxy_fallback_tcp'] = true;
            return $settings;
        }
        $settings['engine_preferred'] = 'auto';
        $settings['engine_path'] = '';
        $settings['engine_proxy_enabled'] = false;
        $settings['check_mode'] = 'tcp';
        return $settings;
    }

    private function engineStatus(array $settings): array
    {
        $procOpen = function_exists('proc_open');
        $curlExt = function_exists('curl_init');
        $manualPath = trim((string)($settings['engine_path'] ?? ''));
        $preferred = (string)($settings['engine_preferred'] ?? 'auto');

        $xray = $this->detectEngineBinary('xray', $manualPath, $preferred);
        $sing = $this->detectEngineBinary('sing-box', $manualPath, $preferred);
        $selected = null;

        if ($preferred === 'xray' && !empty($xray['ok'])) { $selected = $xray; }
        elseif ($preferred === 'sing-box' && !empty($sing['ok'])) { $selected = $sing; }
        elseif (!empty($xray['ok'])) { $selected = $xray; }
        elseif (!empty($sing['ok'])) { $selected = $sing; }

        $selectedOk = $selected && $procOpen && $curlExt;
        return [
            'proc_open' => $procOpen,
            'curl_ext' => $curlExt,
            'xray' => $xray,
            'sing-box' => $sing,
            'selected' => $selected,
            'selected_ok' => $selectedOk,
            'selected_label' => $selected ? (($selectedOk ? 'готов: ' : 'найден, но не готов: ') . $selected['name'] . ' ' . $selected['version_short']) : 'Базовая TCP-проверка',
        ];
    }

    private function detectEngineBinary(string $name, string $manualPath, string $preferred): array
    {
        $candidates = [];
        if ($manualPath !== '' && ($preferred === $name || $preferred === 'auto' || stripos(basename($manualPath), $name) !== false)) {
            $candidates[] = $manualPath;
        }
        $candidates = array_merge($candidates, [
            '/usr/local/bin/' . $name,
            '/usr/bin/' . $name,
            '/bin/' . $name,
            '/opt/homebrew/bin/' . $name,
            '/snap/bin/' . $name,
        ]);
        $fromPath = $this->commandWhich($name);
        if ($fromPath !== '') { array_unshift($candidates, $fromPath); }

        $seen = [];
        foreach ($candidates as $path) {
            $path = trim((string)$path);
            if ($path === '' || isset($seen[$path])) { continue; }
            $seen[$path] = true;
            if (!is_file($path) || !is_executable($path)) { continue; }
            $version = $this->engineVersion($name, $path);
            return [
                'name' => $name,
                'path' => $path,
                'ok' => true,
                'version' => $version,
                'version_short' => $this->shorten(preg_replace('/\s+/', ' ', $version) ?: $version, 80),
                'label' => $path . ($version !== '' ? ' · ' . $this->shorten(preg_replace('/\s+/', ' ', $version) ?: $version, 70) : ''),
            ];
        }
        return ['name' => $name, 'path' => '', 'ok' => false, 'version' => '', 'version_short' => '', 'label' => 'не обнаружен'];
    }

    private function commandWhich(string $binary): string
    {
        $binary = preg_replace('/[^a-zA-Z0-9_.-]/', '', $binary) ?: '';
        if ($binary === '') { return ''; }
        if (function_exists('shell_exec')) {
            $out = @shell_exec('command -v ' . escapeshellarg($binary) . ' 2>/dev/null');
            if (is_string($out)) {
                $line = trim(explode("\n", $out)[0] ?? '');
                if ($line !== '') { return $line; }
            }
        }
        return '';
    }

    private function engineVersion(string $name, string $path): string
    {
        if (!function_exists('shell_exec')) { return ''; }
        $cmd = escapeshellarg($path) . ($name === 'xray' ? ' version' : ' version') . ' 2>&1';
        $out = @shell_exec($cmd);
        return is_string($out) ? trim($out) : '';
    }

    private function engineSelfTest(array $engine, array $settings): array
    {
        if (empty($engine['selected'])) {
            return ['ok' => false, 'message' => 'Сейчас используется базовая TCP-проверка.'];
        }
        if (empty($engine['proc_open'])) {
            return ['ok' => false, 'message' => 'Движок найден, но PHP proc_open недоступен. Хостинг не разрешает запуск процесса.'];
        }
        if (empty($engine['curl_ext'])) {
            return ['ok' => false, 'message' => 'Движок найден, но PHP cURL недоступен. Для полной проверки нужен ext-curl.'];
        }
        $profiles = $this->profilesSorted();
        foreach ($profiles as $p) {
            if (empty($p['enabled']) || !$this->canProxyCheck($p, $engine)) { continue; }
            $r = $this->checkProfileViaEngine($p, $engine, $settings);
            return ['ok' => true, 'message' => 'Самопроверка успешна на профиле «' . (string)($p['name'] ?? '') . '»: ' . (string)$r['status'] . ', ' . (string)($r['latency_ms'] ?? '-') . ' ms, exit ' . (string)($r['ip'] ?? '') . ' ' . (string)($r['country_code'] ?? '') . '.'];
        }
        return ['ok' => true, 'message' => 'Движок запускается и доступен. Подходящих включённых профилей для полной проверки пока нет; добавь VLESS/VMess/Trojan/SS/Hysteria2/TUIC.'];
    }

    private function canProxyCheck(array $profile, array $engine): bool
    {
        if (empty($engine['selected_ok']) || empty($engine['selected']['path'])) { return false; }
        $type = strtolower((string)($profile['type'] ?? ''));
        $name = (string)$engine['selected']['name'];
        if ($name === 'xray') { return in_array($type, ['vless','vmess','trojan','ss'], true); }
        if ($name === 'sing-box') { return in_array($type, ['vless','vmess','trojan','ss','hysteria2','hy2','tuic'], true); }
        return false;
    }

    private function checkProfileViaEngine(array $profile, array $engine, array $settings): array
    {
        if (!function_exists('curl_init')) { throw new \RuntimeException('Для полной проверки нужен PHP cURL.'); }
        if (empty($engine['selected']['path']) || empty($engine['selected']['name'])) { throw new \RuntimeException('Движок полной проверки не выбран.'); }
        $port = $this->freeLocalPort();
        $name = (string)$engine['selected']['name'];
        $binary = (string)$engine['selected']['path'];
        $config = $name === 'sing-box' ? $this->buildSingBoxConfig($profile, $port) : $this->buildXrayConfig($profile, $port);
        [$proc, $configFile] = $this->startEngineProcess($name, $binary, $config);
        try {
            usleep(850000);
            $url = trim((string)($settings['test_url'] ?? 'https://www.gstatic.com/generate_204')) ?: 'https://www.gstatic.com/generate_204';
            $probe = $this->curlViaSocks($url, $port, max(6, (int)($settings['timeout'] ?? 6) + 6));
            if (empty($probe['ok'])) {
                throw new \RuntimeException('проверка через движок не прошла: HTTP ' . (string)$probe['http_code'] . ' ' . (string)$probe['error']);
            }
            $geo = !empty($settings['geo_enabled']) ? $this->geoViaSocks($port) : ['country' => '', 'country_code' => '', 'ip' => ''];
            return [
                'status' => 'ok',
                'latency_ms' => (int)$probe['latency_ms'],
                'country' => (string)($geo['country'] ?? ''),
                'country_code' => (string)($geo['country_code'] ?? ''),
                'ip' => (string)($geo['ip'] ?? ''),
                'error' => (string)($geo['error'] ?? ''),
                'method' => 'proxy_exit_check',
                'engine' => $name,
                'checked_at' => date('Y-m-d H:i:s'),
            ];
        } finally {
            $this->stopEngineProcess($proc, $configFile);
        }
    }

    private function freeLocalPort(): int
    {
        $sock = @stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
        if (!$sock) { throw new \RuntimeException('Не удалось подобрать локальный порт: ' . $errstr); }
        $name = (string)stream_socket_get_name($sock, false);
        fclose($sock);
        $port = (int)substr(strrchr($name, ':'), 1);
        if ($port <= 0) { throw new \RuntimeException('Не удалось определить локальный порт.'); }
        return $port;
    }

    private function startEngineProcess(string $name, string $binary, array $config): array
    {
        if (!function_exists('proc_open')) { throw new \RuntimeException('PHP proc_open недоступен.'); }
        if (!is_file($binary) || !is_executable($binary)) { throw new \RuntimeException('Бинарник движка не найден или не исполняемый: ' . $binary); }
        $file = $this->engineDir . '/' . $name . '_' . bin2hex(random_bytes(6)) . '.json';
        $json = json_encode($config, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
        if (!is_string($json) || @file_put_contents($file, $json, LOCK_EX) === false) { throw new \RuntimeException('Не удалось записать временный конфиг движка.'); }
        $cmd = escapeshellarg($binary) . ($name === 'sing-box' ? ' run -c ' : ' run -config ') . escapeshellarg($file);
        $errFile = $this->engineDir . '/' . $name . '_stderr.log';
        $outFile = $this->engineDir . '/' . $name . '_stdout.log';
        $proc = @proc_open($cmd, [0 => ['pipe','r'], 1 => ['file', $outFile, 'a'], 2 => ['file', $errFile, 'a']], $pipes, $this->engineDir);
        if (!is_resource($proc)) { @unlink($file); throw new \RuntimeException('Не удалось запустить ' . $name . '.'); }
        if (isset($pipes[0]) && is_resource($pipes[0])) { @fclose($pipes[0]); }
        usleep(300000);
        $st = @proc_get_status($proc);
        if (is_array($st) && empty($st['running'])) {
            $tail = is_file($errFile) ? $this->shorten((string)@file_get_contents($errFile), 500) : '';
            $this->stopEngineProcess($proc, $file);
            throw new \RuntimeException($name . ' не запустился. ' . $tail);
        }
        return [$proc, $file];
    }

    private function stopEngineProcess($proc, string $configFile): void
    {
        if (is_resource($proc)) {
            @proc_terminate($proc);
            usleep(250000);
            $st = @proc_get_status($proc);
            if (is_array($st) && !empty($st['running']) && !empty($st['pid']) && PHP_OS_FAMILY !== 'Windows') { @exec('kill -9 ' . (int)$st['pid']); }
            @proc_close($proc);
        }
        @unlink($configFile);
    }

    private function curlViaSocks(string $url, int $port, int $timeout): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_CONNECTTIMEOUT => min(8, $timeout),
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_PROXY => '127.0.0.1:' . $port,
            CURLOPT_PROXYTYPE => CURLPROXY_SOCKS5_HOSTNAME,
            CURLOPT_USERAGENT => 'ENIX VPN Watch Engine/1.1',
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ]);
        $body = curl_exec($ch);
        $err = curl_error($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $time = (float)curl_getinfo($ch, CURLINFO_TOTAL_TIME);
        curl_close($ch);
        return ['ok' => is_string($body) && $code > 0 && $code < 500, 'body' => is_string($body) ? $body : '', 'error' => $err, 'http_code' => $code, 'latency_ms' => (int)round($time * 1000)];
    }

    private function geoViaSocks(int $port): array
    {
        $r = $this->curlViaSocks('https://ipapi.co/json/', $port, 12);
        if (empty($r['ok'])) { return ['country' => '', 'country_code' => '', 'ip' => '', 'error' => $r['error'] ?: 'гео-проверка через движок не прошла']; }
        $j = json_decode((string)$r['body'], true);
        if (!is_array($j)) { return ['country' => '', 'country_code' => '', 'ip' => '', 'error' => 'гео-ответ не распознан']; }
        return ['country' => (string)($j['country_name'] ?? ''), 'country_code' => (string)($j['country_code'] ?? ''), 'ip' => (string)($j['ip'] ?? ''), 'error' => ''];
    }

    private function buildXrayConfig(array $profile, int $socksPort): array
    {
        $type = strtolower((string)($profile['type'] ?? ''));
        if ($type === 'vless') { $out = $this->buildXrayVless($profile); }
        elseif ($type === 'vmess') { $out = $this->buildXrayVmess($profile); }
        elseif ($type === 'trojan') { $out = $this->buildXrayTrojan($profile); }
        elseif ($type === 'ss') { $out = $this->buildXrayShadowsocks($profile); }
        else { throw new \RuntimeException('xray не поддерживает полную проверку для типа ' . $type . ' в этом расширении.'); }
        return [
            'log' => ['loglevel' => 'warning'],
            'inbounds' => [[
                'tag' => 'socks-in', 'listen' => '127.0.0.1', 'port' => $socksPort, 'protocol' => 'socks',
                'settings' => ['auth' => 'noauth', 'udp' => false],
            ]],
            'outbounds' => [$out, ['tag' => 'direct', 'protocol' => 'freedom']],
        ];
    }

    private function buildXrayVless(array $profile): array
    {
        $parts = parse_url((string)$profile['raw']); parse_str((string)($parts['query'] ?? ''), $q);
        if (!is_array($parts) || empty($parts['user'])) { throw new \RuntimeException('VLESS URI без UUID.'); }
        $user = ['id' => (string)$parts['user'], 'encryption' => (string)($q['encryption'] ?? 'none')];
        if (!empty($q['flow'])) { $user['flow'] = (string)$q['flow']; }
        return ['tag' => 'proxy', 'protocol' => 'vless', 'settings' => ['vnext' => [[ 'address' => (string)$profile['host'], 'port' => (int)$profile['port'], 'users' => [$user] ]]], 'streamSettings' => $this->xrayStreamSettings($q, (string)$profile['host'])];
    }

    private function buildXrayVmess(array $profile): array
    {
        $payload = substr((string)$profile['raw'], strlen('vmess://'));
        $data = json_decode($this->base64UrlDecode($payload), true);
        if (!is_array($data) || empty($data['id'])) { throw new \RuntimeException('VMess JSON без id.'); }
        $q = ['type' => (string)($data['net'] ?? 'tcp'), 'security' => !empty($data['tls']) ? 'tls' : 'none', 'sni' => (string)($data['sni'] ?? $data['host'] ?? '')];
        if (!empty($data['path'])) { $q['path'] = (string)$data['path']; }
        if (!empty($data['host'])) { $q['host'] = (string)$data['host']; }
        $user = ['id' => (string)$data['id'], 'alterId' => (int)($data['aid'] ?? 0), 'security' => (string)($data['scy'] ?? 'auto')];
        return ['tag' => 'proxy', 'protocol' => 'vmess', 'settings' => ['vnext' => [[ 'address' => (string)$profile['host'], 'port' => (int)$profile['port'], 'users' => [$user] ]]], 'streamSettings' => $this->xrayStreamSettings($q, (string)$profile['host'])];
    }

    private function buildXrayTrojan(array $profile): array
    {
        $parts = parse_url((string)$profile['raw']); parse_str((string)($parts['query'] ?? ''), $q);
        $password = rawurldecode((string)($parts['user'] ?? ''));
        if ($password === '') { throw new \RuntimeException('Trojan URI без password.'); }
        return ['tag' => 'proxy', 'protocol' => 'trojan', 'settings' => ['servers' => [[ 'address' => (string)$profile['host'], 'port' => (int)$profile['port'], 'password' => $password ]]], 'streamSettings' => $this->xrayStreamSettings($q, (string)$profile['host'])];
    }

    private function buildXrayShadowsocks(array $profile): array
    {
        [$method, $password] = $this->parseSsUserInfo((string)$profile['raw']);
        return ['tag' => 'proxy', 'protocol' => 'shadowsocks', 'settings' => ['servers' => [[ 'address' => (string)$profile['host'], 'port' => (int)$profile['port'], 'method' => $method, 'password' => $password ]]]];
    }

    private function xrayStreamSettings(array $q, string $host): array
    {
        $network = (string)($q['type'] ?? $q['network'] ?? 'tcp');
        $security = (string)($q['security'] ?? 'none');
        $stream = ['network' => $network, 'security' => $security];
        if ($security === 'tls') {
            $stream['tlsSettings'] = ['serverName' => (string)($q['sni'] ?? $q['host'] ?? $host), 'allowInsecure' => ((string)($q['allowInsecure'] ?? '0') === '1')];
            if (!empty($q['fp'])) { $stream['tlsSettings']['fingerprint'] = (string)$q['fp']; }
        } elseif ($security === 'reality') {
            $stream['realitySettings'] = ['serverName' => (string)($q['sni'] ?? $q['host'] ?? $host), 'fingerprint' => (string)($q['fp'] ?? 'chrome'), 'publicKey' => (string)($q['pbk'] ?? ''), 'shortId' => (string)($q['sid'] ?? ''), 'spiderX' => (string)($q['spx'] ?? '/')];
        }
        if ($network === 'ws') {
            $headers = [];
            if (!empty($q['host'])) { $headers['Host'] = (string)$q['host']; }
            $stream['wsSettings'] = ['path' => (string)($q['path'] ?? '/'), 'headers' => $headers];
        } elseif ($network === 'grpc') {
            $stream['grpcSettings'] = ['serviceName' => (string)($q['serviceName'] ?? '')];
        }
        return $stream;
    }

    private function buildSingBoxConfig(array $profile, int $socksPort): array
    {
        $out = $this->buildSingBoxOutbound($profile);
        return [
            'log' => ['level' => 'warn'],
            'inbounds' => [[ 'type' => 'socks', 'tag' => 'socks-in', 'listen' => '127.0.0.1', 'listen_port' => $socksPort ]],
            'outbounds' => [$out, ['type' => 'direct', 'tag' => 'direct']],
            'route' => ['final' => 'proxy'],
        ];
    }

    private function buildSingBoxOutbound(array $profile): array
    {
        $type = strtolower((string)($profile['type'] ?? ''));
        $host = (string)$profile['host']; $port = (int)$profile['port']; $raw = (string)$profile['raw'];
        if (in_array($type, ['vless','trojan','hysteria2','hy2','tuic'], true)) { $parts = parse_url($raw); parse_str((string)($parts['query'] ?? ''), $q); }
        else { $parts = []; $q = []; }
        if ($type === 'vless') {
            $out = ['type' => 'vless', 'tag' => 'proxy', 'server' => $host, 'server_port' => $port, 'uuid' => (string)($parts['user'] ?? '')];
            if (!empty($q['flow'])) { $out['flow'] = (string)$q['flow']; }
            $this->applySingBoxTlsTransport($out, $q, $host);
            return $out;
        }
        if ($type === 'vmess') {
            $data = json_decode($this->base64UrlDecode(substr($raw, strlen('vmess://'))), true);
            if (!is_array($data) || empty($data['id'])) { throw new \RuntimeException('VMess JSON без id.'); }
            $out = ['type' => 'vmess', 'tag' => 'proxy', 'server' => $host, 'server_port' => $port, 'uuid' => (string)$data['id'], 'security' => (string)($data['scy'] ?? 'auto'), 'alter_id' => (int)($data['aid'] ?? 0)];
            $qq = ['type' => (string)($data['net'] ?? 'tcp'), 'security' => !empty($data['tls']) ? 'tls' : 'none', 'sni' => (string)($data['sni'] ?? $data['host'] ?? ''), 'host' => (string)($data['host'] ?? ''), 'path' => (string)($data['path'] ?? '')];
            $this->applySingBoxTlsTransport($out, $qq, $host);
            return $out;
        }
        if ($type === 'trojan') {
            $out = ['type' => 'trojan', 'tag' => 'proxy', 'server' => $host, 'server_port' => $port, 'password' => rawurldecode((string)($parts['user'] ?? ''))];
            if (($q['security'] ?? 'tls') !== 'none') { $q['security'] = (string)($q['security'] ?? 'tls'); }
            $this->applySingBoxTlsTransport($out, $q, $host);
            return $out;
        }
        if ($type === 'ss') {
            [$method, $password] = $this->parseSsUserInfo($raw);
            return ['type' => 'shadowsocks', 'tag' => 'proxy', 'server' => $host, 'server_port' => $port, 'method' => $method, 'password' => $password];
        }
        if ($type === 'hysteria2' || $type === 'hy2') {
            $pass = rawurldecode((string)($parts['user'] ?? $q['auth'] ?? $q['password'] ?? ''));
            $out = ['type' => 'hysteria2', 'tag' => 'proxy', 'server' => $host, 'server_port' => $port, 'password' => $pass, 'tls' => ['enabled' => true, 'server_name' => (string)($q['sni'] ?? $host), 'insecure' => ((string)($q['insecure'] ?? '0') === '1')]];
            return $out;
        }
        if ($type === 'tuic') {
            $user = rawurldecode((string)($parts['user'] ?? ''));
            $uuid = $user; $password = (string)($q['password'] ?? '');
            if (str_contains($user, ':')) { [$uuid, $password] = explode(':', $user, 2); }
            return ['type' => 'tuic', 'tag' => 'proxy', 'server' => $host, 'server_port' => $port, 'uuid' => $uuid, 'password' => $password, 'tls' => ['enabled' => true, 'server_name' => (string)($q['sni'] ?? $host), 'insecure' => ((string)($q['insecure'] ?? '0') === '1')]];
        }
        throw new \RuntimeException('sing-box не поддерживает полную проверку для типа ' . $type . ' в этом расширении.');
    }

    private function applySingBoxTlsTransport(array &$out, array $q, string $host): void
    {
        $network = (string)($q['type'] ?? $q['network'] ?? 'tcp');
        $security = (string)($q['security'] ?? '');
        if ($security === 'tls' || $security === 'reality') {
            $out['tls'] = ['enabled' => true, 'server_name' => (string)($q['sni'] ?? $q['host'] ?? $host), 'insecure' => ((string)($q['allowInsecure'] ?? $q['insecure'] ?? '0') === '1')];
            if (!empty($q['fp'])) { $out['tls']['utls'] = ['enabled' => true, 'fingerprint' => (string)$q['fp']]; }
            if ($security === 'reality') { $out['tls']['reality'] = ['enabled' => true, 'public_key' => (string)($q['pbk'] ?? ''), 'short_id' => (string)($q['sid'] ?? '')]; }
        }
        if ($network === 'ws') {
            $headers = [];
            if (!empty($q['host'])) { $headers['Host'] = (string)$q['host']; }
            $out['transport'] = ['type' => 'ws', 'path' => (string)($q['path'] ?? '/'), 'headers' => $headers];
        } elseif ($network === 'grpc') {
            $out['transport'] = ['type' => 'grpc', 'service_name' => (string)($q['serviceName'] ?? '')];
        }
    }

    private function parseSsUserInfo(string $raw): array
    {
        $without = substr($raw, strlen('ss://'));
        if (str_contains($without, '#')) { [$without] = explode('#', $without, 2); }
        if (str_contains($without, '?')) { [$without] = explode('?', $without, 2); }
        $decoded = $without;
        if (!str_contains($decoded, '@')) { $candidate = $this->base64UrlDecode($decoded); if ($candidate !== '') { $decoded = $candidate; } }
        if (!str_contains($decoded, '@')) { throw new \RuntimeException('SS URI без userinfo.'); }
        [$userInfo] = explode('@', $decoded, 2);
        if (!str_contains($userInfo, ':')) { throw new \RuntimeException('SS URI без method/password.'); }
        [$method, $password] = explode(':', $userInfo, 2);
        return [rawurldecode($method), rawurldecode($password)];
    }

    private function renderCronPanel(array $settings, array $endpoint = []): string
    {
        $lastRun = trim((string)($settings['cron_last_run'] ?? ''));
        $lastStatus = (string)($settings['cron_last_status'] ?? 'never');
        $lastError = trim((string)($settings['cron_last_error'] ?? ''));
        $lastTotal = (int)($settings['cron_last_total'] ?? 0);
        $lastOk = (int)($settings['cron_last_ok'] ?? 0);
        $lastFail = (int)($settings['cron_last_fail'] ?? 0);
        $lastDuration = (int)($settings['cron_last_duration_ms'] ?? 0);
        $lastSource = trim((string)($settings['cron_last_source'] ?? ''));
        $statusLabel = $lastStatus === 'ok' ? 'последний запуск успешный' : ($lastStatus === 'fail' ? 'последний запуск с ошибкой' : 'ещё не запускался');
        $statusClass = $lastStatus === 'ok' ? 'is-ok' : ($lastStatus === 'fail' ? 'is-warn' : 'is-warn');
        $webCronUrl = (!empty($endpoint['ok']) && !empty($endpoint['url'])) ? (string)$endpoint['url'] . '?token=' . rawurlencode((string)$settings['cron_token']) : '';
        ob_start();
        ?>
        <section class="vpnw-card vpnw-cron">
            <div class="vpnw-card-head">
                <div>
                    <h3>Авто-чек по времени</h3>
                    <p>Теперь cron можно проверить по факту: расширение пишет дату последнего запуска, результат и ошибку, если она была.</p>
                </div>
                <div class="vpnw-engine-state <?= $this->h($statusClass) ?>"><?= $this->h($statusLabel) ?></div>
            </div>
            <div class="vpnw-engine-grid">
                <div>
                    <h4>Статус cron</h4>
                    <div class="vpnw-kv"><b>Последний запуск</b><span><?= $this->h($lastRun !== '' ? $lastRun : 'нет') ?></span></div>
                    <div class="vpnw-kv"><b>Источник</b><span><?= $this->h($lastSource !== '' ? $lastSource : '—') ?></span></div>
                    <div class="vpnw-kv"><b>Проверено</b><span><?= $this->h((string)$lastTotal) ?></span></div>
                    <div class="vpnw-kv"><b>Работает / ошибки</b><span><?= $this->h((string)$lastOk) ?> / <?= $this->h((string)$lastFail) ?></span></div>
                    <div class="vpnw-kv"><b>Время выполнения</b><span><?= $this->h((string)$lastDuration) ?> ms</span></div>
                    <?php if ($lastError !== ''): ?><div class="vpnw-alert vpnw-error">Последняя ошибка cron: <?= $this->h($lastError) ?></div><?php endif; ?>
                    <form method="post" class="vpnw-inline-form">
                        <?= $this->csrfField() ?>
                        <input type="hidden" name="vpn_action" value="test_cron_now">
                        <button class="vpnw-btn vpnw-btn-primary">Проверить cron сейчас</button>
                    </form>
                </div>
                <div>
                    <h4>CLI cron</h4>
                    <p class="vpnw-muted">Самый надёжный вариант для хостинга, где доступен запуск PHP по расписанию.</p>
                    <div class="vpnw-code">*/30 * * * * /usr/bin/php <?= $this->h($this->rootDir . '/extensions/vendor/enix_vpn_watch/cron/check.php') ?> <?= $this->h((string)$settings['cron_token']) ?> &gt;&gt; <?= $this->h($this->rootDir . '/data/extensions/enix_vpn_watch/cron.log') ?> 2&gt;&amp;1</div>
                    <h4>Web-cron URL</h4>
                    <?php if ($webCronUrl !== ''): ?>
                        <div class="vpnw-copy-row">
                            <input readonly value="<?= $this->h($webCronUrl) ?>">
                            <button type="button" class="vpnw-btn" data-vpnw-copy="<?= $this->h($webCronUrl) ?>">Копировать</button>
                        </div>
                        <p class="vpnw-muted">Для панелей хостинга, где cron запускает URL. Публичный файл: <span class="vpnw-mono">/vpn-watch-cron.php</span>.</p>
                    <?php else: ?>
                        <div class="vpnw-alert vpnw-error">Web-cron endpoint не создан: <?= $this->h((string)($endpoint['message'] ?? 'нет доступа на запись')) ?>.</div>
                    <?php endif; ?>
                    <form method="post" class="vpnw-inline-form">
                        <?= $this->csrfField() ?>
                        <input type="hidden" name="vpn_action" value="rotate_token">
                        <button class="vpnw-btn vpnw-danger" onclick="return confirm('Сменить токен cron? Старые cron-ссылки перестанут работать.')">Сменить токен cron</button>
                    </form>
                </div>
            </div>
        </section>
        <?php
        return (string)ob_get_clean();
    }

    private function recordCronRun(string $status, array $result, string $source, string $error): void
    {
        $settings = $this->settings();
        $settings['cron_last_run'] = date('Y-m-d H:i:s');
        $settings['cron_last_status'] = $status;
        $settings['cron_last_error'] = $error;
        $settings['cron_last_total'] = (int)($result['total'] ?? 0);
        $settings['cron_last_ok'] = (int)($result['ok'] ?? 0);
        $settings['cron_last_fail'] = (int)($result['fail'] ?? 0);
        $settings['cron_last_duration_ms'] = (int)($result['duration_ms'] ?? 0);
        $settings['cron_last_source'] = $source;
        $this->saveSettings($settings);
        $line = '[' . date('Y-m-d H:i:s') . '] source=' . $source . ' status=' . $status . ' total=' . (int)($result['total'] ?? 0) . ' ok=' . (int)($result['ok'] ?? 0) . ' fail=' . (int)($result['fail'] ?? 0) . ' duration_ms=' . (int)($result['duration_ms'] ?? 0) . ($error !== '' ? ' error=' . $error : '') . "\n";
        @file_put_contents($this->dataDir . '/cron.log', $line, FILE_APPEND | LOCK_EX);
    }

    private function renderSubscriptionPanel(array $profiles, array $settings, array $endpoint = []): string
    {
        $selection = $this->subscriptionSelection($profiles, $settings);
        $candidates = $selection['items'];
        $url = $this->subscriptionUrl($settings, $endpoint);
        $plainUrl = $url . '&format=plain';
        $debugUrl = $url . '&format=plain&debug=1';
        $types = (array)($settings['subscription_types'] ?? ['vless']);
        $typeCheckbox = function (string $type, string $label) use ($types): string {
            $checked = in_array($type, $types, true) ? 'checked' : '';
            return '<label class="vpnw-check"><input type="checkbox" name="subscription_types[]" value="' . $this->h($type) . '" ' . $checked . '> ' . $this->h($label) . '</label>';
        };
        ob_start();
        ?>
        <section class="vpnw-card vpnw-subscription">
            <div class="vpnw-card-head">
                <div>
                    <h3>Умная подписка для v2rayNG</h3>
                    <p>Ссылка отдаёт уже проверенные профили. Лимит берётся из поля «Максимальный тайминг»: сколько сохранил, столько и применяется в диагностике и выдаче. Если включён резервный режим и список по лимиту пустой — отдаёт ближайшие лучшие, чтобы клиент не получал пустую подписку.</p>
                </div>
                <div class="vpnw-engine-state is-ok">В подписке сейчас: <?= $this->h((string)count($candidates)) ?></div>
            </div>
            <div class="vpnw-sub-grid">
                <div>
                    <label>Ссылка подписки</label>
                    <div class="vpnw-copy-row">
                        <input readonly value="<?= $this->h($url) ?>">
                        <button type="button" class="vpnw-btn" data-vpnw-copy="<?= $this->h($url) ?>">Копировать</button>
                    </div>
                    <p class="vpnw-muted">Эту ссылку можно добавить в v2rayNG как subscription. Формат по умолчанию — base64-список URI, совместимый с v2rayNG.</p>
                    <div class="vpnw-mini-actions">
                        <a class="vpnw-small-link" href="<?= $this->h($plainUrl) ?>" target="_blank" rel="noopener">Открыть выдачу текстом</a>
                        <a class="vpnw-small-link" href="<?= $this->h($debugUrl) ?>" target="_blank" rel="noopener">Диагностика подписки</a>
                    </div>
                    <?php if (empty($endpoint['ok'])): ?>
                        <div class="vpnw-alert vpnw-error">Публичный файл подписки не создан: <?= $this->h((string)($endpoint['message'] ?? 'нет доступа на запись')) ?>. На этом хостинге прямой доступ к /extensions/ может отдавать 403, поэтому нужна корневая ссылка /vpn-watch-subscription.php.</div>
                    <?php else: ?>
                        <div class="vpnw-alert vpnw-ok">Ссылка подписки переведена на корневой публичный endpoint: /vpn-watch-subscription.php. Старую ссылку из /extensions/vendor/ больше не используй.</div>
                    <?php endif; ?>
                    <div class="vpnw-code vpnw-code-light"><?= $this->h($this->subscriptionPreview($selection)) ?></div>
                </div>
                <div>
                    <form method="post">
                        <?= $this->csrfField() ?>
                        <input type="hidden" name="vpn_action" value="save_subscription_settings">
                        <label><input type="checkbox" name="subscription_enabled" value="1" <?= !empty($settings['subscription_enabled']) ? 'checked' : '' ?>> Включить отдачу подписки по ссылке</label>
                        <label>Максимальный тайминг, ms</label>
                        <input type="number" min="1" max="10000" name="subscription_max_latency" value="<?= $this->h((string)($settings['subscription_max_latency'] ?? 90)) ?>">
                        <label>Сколько лучших профилей отдавать</label>
                        <input type="number" min="1" max="500" name="subscription_limit" value="<?= $this->h((string)($settings['subscription_limit'] ?? 10)) ?>">
                        <label><input type="checkbox" name="subscription_fallback_best" value="1" <?= !empty($settings['subscription_fallback_best']) ? 'checked' : '' ?>> Если в заданный лимит никто не вошёл, отдать ближайшие лучшие профили</label>
                        <p class="vpnw-muted">Текущий сохранённый лимит: <?= $this->h((string)($settings['subscription_max_latency'] ?? 90)) ?> ms. При изменении значения нажми «Сохранить подписку».</p>
                        <label><input type="checkbox" name="subscription_label_enabled" value="1" <?= !empty($settings['subscription_label_enabled']) ? 'checked' : '' ?>> Добавлять фирменную пометку в имена профилей</label>
                        <label>Пометка VPN-профилей</label>
                        <input name="subscription_vpn_label" value="<?= $this->h((string)($settings['subscription_vpn_label'] ?? 'EnixVPN')) ?>" placeholder="EnixVPN">
                        <label>Пометка proxy-профилей</label>
                        <input name="subscription_proxy_label" value="<?= $this->h((string)($settings['subscription_proxy_label'] ?? 'Enix Proxy')) ?>" placeholder="Enix Proxy">
                        <p class="vpnw-muted">Формат имени в подписке: 🇩🇪 Germany · 91ms · EnixVPN. Страна и тайминг сохраняются, пометка добавляется в конец.</p>
                        <label>Типы профилей в подписке</label>
                        <div class="vpnw-checks">
                            <?= $typeCheckbox('vless', 'VLESS') ?>
                            <?= $typeCheckbox('vmess', 'VMess') ?>
                            <?= $typeCheckbox('trojan', 'Trojan') ?>
                            <?= $typeCheckbox('ss', 'Shadowsocks') ?>
                            <?= $typeCheckbox('ssr', 'SSR') ?>
                            <?= $typeCheckbox('socks4', 'SOCKS4') ?>
                            <?= $typeCheckbox('socks5', 'SOCKS5') ?>
                            <?= $typeCheckbox('http', 'HTTP proxy') ?>
                            <?= $typeCheckbox('https', 'HTTPS proxy') ?>
                            <?= $typeCheckbox('hysteria2', 'Hysteria2') ?>
                            <?= $typeCheckbox('tuic', 'TUIC') ?>
                        </div>
                        <label>Формат выдачи</label>
                        <select name="subscription_format" class="vpnw-select">
                            <option value="base64" <?= ((string)($settings['subscription_format'] ?? 'base64') === 'base64') ? 'selected' : '' ?>>Base64 subscription для v2rayNG</option>
                            <option value="plain" <?= ((string)($settings['subscription_format'] ?? 'base64') === 'plain') ? 'selected' : '' ?>>Обычный текстовый список</option>
                        </select>
                        <div class="vpnw-actions vpnw-engine-actions">
                            <button class="vpnw-btn vpnw-btn-primary">Сохранить подписку</button>
                        </div>
                    </form>
                    <form method="post" class="vpnw-inline-form" onsubmit="return confirm('Обновить токен? Старый subscription URL перестанет работать.')">
                        <?= $this->csrfField() ?>
                        <input type="hidden" name="vpn_action" value="rotate_subscription_token">
                        <button class="vpnw-btn">Обновить токен подписки</button>
                    </form>
                </div>
            </div>
        </section>
        <?php
        return (string)ob_get_clean();
    }

    private function renderProfilesTable(array $profiles): string
    {
        ob_start();
        ?>
        <div class="vpnw-table-wrap">
            <table class="vpnw-table">
                <thead><tr>
                    <th>Профиль</th><th>Тип</th><th>Endpoint</th><th>Страна/IP</th><th>Живучесть</th><th>Тайминг</th><th>Последняя проверка</th><th>Действия</th>
                </tr></thead>
                <tbody>
                <?php foreach ($profiles as $p): ?>
                    <?php $class = (string)($p['liveness_class'] ?? 'unknown'); ?>
                    <tr data-vpnw-row-class="<?= $this->h($class) ?>">
                        <td data-label="Профиль">
                            <strong><?= $this->h((string)($p['name'] ?? '')) ?></strong>
                            <div class="vpnw-muted">Источник: <?= $this->h($this->shorten((string)($p['source'] ?? ''), 80)) ?></div>
                            <div class="vpnw-muted">ID: <?= $this->h((string)($p['id'] ?? '')) ?></div>
                        </td>
                        <td data-label="Тип"><span class="vpnw-type"><?= $this->h(strtoupper((string)($p['type'] ?? ''))) ?></span><div class="vpnw-muted"><?= $this->h((string)($p['transport'] ?? '')) ?></div></td>
                        <td data-label="Endpoint"><span class="vpnw-mono"><?= $this->h((string)($p['host'] ?? '')) ?>:<?= $this->h((string)($p['port'] ?? '')) ?></span><div class="vpnw-muted"><?= $this->h((string)($p['summary'] ?? '')) ?></div></td>
                        <td data-label="Страна/IP"><?= $this->h((string)($p['last_country'] ?? '')) ?> <?= $this->h((string)($p['last_country_code'] ?? '')) ?><div class="vpnw-muted"><?= $this->h((string)($p['last_ip'] ?? '')) ?></div></td>
                        <td data-label="Живучесть"><span class="vpnw-pill <?= $this->h($class) ?>"><?= $this->h($this->livenessLabel($class)) ?></span><div class="vpnw-muted">оценка <?= $this->h((string)($p['liveness_score'] ?? 0)) ?>/100 · ошибок подряд: <?= $this->h((string)($p['fail_streak'] ?? 0)) ?></div></td>
                        <td data-label="Тайминг"><?= isset($p['last_latency_ms']) && $p['last_latency_ms'] !== null ? $this->h((string)$p['last_latency_ms']) . ' ms' : '—' ?></td>
                        <td data-label="Последняя проверка"><?= $this->h($this->statusLabel((string)($p['last_status'] ?? 'never'))) ?><div class="vpnw-muted"><?= $this->h((string)($p['checked_at'] ?? '')) ?></div><div class="vpnw-muted">Метод: <?= $this->h($this->methodLabel((string)($p['last_method'] ?? '—'))) ?> <?= $this->h((string)($p['last_engine'] ?? '')) ?></div><div class="vpnw-muted vpnw-error-text"><?= $this->h($this->shorten((string)($p['last_error'] ?? ''), 100)) ?></div></td>
                        <td data-label="Действия"><div class="vpnw-actions">
                            <form method="post"><?= $this->csrfField() ?><input type="hidden" name="vpn_action" value="check_one"><input type="hidden" name="id" value="<?= $this->h((string)($p['id'] ?? '')) ?>"><button class="vpnw-btn">Проверить</button></form>
                            <form method="post"><?= $this->csrfField() ?><input type="hidden" name="vpn_action" value="toggle"><input type="hidden" name="id" value="<?= $this->h((string)($p['id'] ?? '')) ?>"><button class="vpnw-btn"><?= !empty($p['enabled']) ? 'Отключить' : 'Включить' ?></button></form>
                            <form method="post" onsubmit="return confirm('Удалить профиль из мониторинга?')"><?= $this->csrfField() ?><input type="hidden" name="vpn_action" value="delete"><input type="hidden" name="id" value="<?= $this->h((string)($p['id'] ?? '')) ?>"><button class="vpnw-btn vpnw-danger">Удалить</button></form>
                        </div></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$profiles): ?><tr><td colspan="8">Пока нет профилей.</td></tr><?php endif; ?>
                </tbody>
            </table>
        </div>
        <?php
        return (string)ob_get_clean();
    }

    private function subscriptionSelection(array $profiles, array $settings): array
    {
        $types = (array)($settings['subscription_types'] ?? ['vless']);
        $maxLatency = max(1, (int)($settings['subscription_max_latency'] ?? 90));
        $limit = max(1, min(500, (int)($settings['subscription_limit'] ?? 10)));
        $fallbackBest = !empty($settings['subscription_fallback_best']);

        $checked = [];
        $strict = [];
        $nearestLatency = null;
        $excludedTokens = $this->countryExclusionTokens($settings);
        foreach ($profiles as $p) {
            if (empty($p['enabled'])) { continue; }
            $countryNorm = $this->normalizeCountryToken((string)($p['last_country'] ?? ''));
            $codeNorm = $this->normalizeCountryCode((string)($p['last_country_code'] ?? ''));
            if ($this->isUnknownCountryValue($countryNorm, $codeNorm)) { continue; }
            if ($this->profileCountryExcluded($p, $excludedTokens)) { continue; }
            if ((string)($p['last_status'] ?? '') !== 'ok') { continue; }
            $lat = $p['last_latency_ms'] ?? null;
            if ($lat === null) { continue; }
            $type = (string)($p['type'] ?? '');
            if (!in_array($type, $types, true)) { continue; }
            if (trim((string)($p['raw'] ?? '')) === '') { continue; }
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

        if ($strict) {
            return [
                'items' => array_slice($strict, 0, $limit),
                'mode' => 'strict',
                'max_latency' => $maxLatency,
                'nearest_latency' => $nearestLatency,
                'checked_count' => count($checked),
                'strict_count' => count($strict),
            ];
        }

        if ($fallbackBest && $checked) {
            return [
                'items' => array_slice($checked, 0, $limit),
                'mode' => 'fallback',
                'max_latency' => $maxLatency,
                'nearest_latency' => $nearestLatency,
                'checked_count' => count($checked),
                'strict_count' => 0,
            ];
        }

        return [
            'items' => [],
            'mode' => 'empty',
            'max_latency' => $maxLatency,
            'nearest_latency' => $nearestLatency,
            'checked_count' => count($checked),
            'strict_count' => 0,
        ];
    }

    private function subscriptionCandidates(array $profiles, array $settings): array
    {
        $selection = $this->subscriptionSelection($profiles, $settings);
        return (array)($selection['items'] ?? []);
    }

    private function subscriptionPreview(array $selection): string
    {
        $candidates = (array)($selection['items'] ?? []);
        $mode = (string)($selection['mode'] ?? 'empty');
        $maxLatency = (int)($selection['max_latency'] ?? 0);
        $nearestLatency = $selection['nearest_latency'] ?? null;
        $checkedCount = (int)($selection['checked_count'] ?? 0);
        $strictCount = (int)($selection['strict_count'] ?? 0);

        if (!$candidates) {
            if ($checkedCount > 0 && $nearestLatency !== null) {
                return 'Проверенные профили есть, но ни один не вошёл в лимит ' . $maxLatency . ' ms. Лучший сейчас: ' . (string)$nearestLatency . ' ms. Увеличь лимит или включи режим выдачи ближайших лучших профилей.';
            }
            return 'Пока нет проверенных профилей для подписки. Запусти проверку профилей или включи нужные типы профилей.';
        }

        $lines = [];
        if ($mode === 'fallback') {
            $lines[] = 'Резервный режим: лимит ' . $maxLatency . ' ms пустой, поэтому будут отданы ближайшие лучшие профили. Лучший сейчас: ' . (string)$nearestLatency . ' ms.';
        } else {
            $lines[] = 'По текущему лимиту ' . $maxLatency . ' ms найдено: ' . (string)$strictCount . '.';
        }
        $previewSettings = $this->settings();
        foreach (array_slice($candidates, 0, 8) as $p) {
            $lines[] = $this->subscriptionDisplayName($p, $previewSettings) . ' · ' . strtoupper((string)($p['type'] ?? ''));
        }
        return implode("\n", $lines);
    }

    private function subscriptionDisplayName(array $p, array $settings): string
    {
        if (empty($settings['subscription_label_enabled'])) {
            return (string)($p['name'] ?? 'profile') . ' · ' . (string)($p['last_latency_ms'] ?? '-') . 'ms';
        }
        $country = trim((string)($p['last_country'] ?? ''));
        $code = strtoupper(trim((string)($p['last_country_code'] ?? '')));
        $flag = $this->countryFlag($code);
        $countryPart = trim(($flag !== '' ? $flag . ' ' : '') . ($country !== '' ? $country : ($code !== '' ? $code : 'Unknown')));
        $lat = $p['last_latency_ms'] !== null ? (string)((int)$p['last_latency_ms']) . 'ms' : '-';
        $label = $this->subscriptionLabelForType((string)($p['type'] ?? ''), $settings);
        return trim($countryPart . ' · ' . $lat . ' · ' . $label);
    }

    private function subscriptionLabelForType(string $type, array $settings): string
    {
        $type = strtolower($type);
        $proxyTypes = ['socks','socks4','socks4a','socks5','socks5h','http','https'];
        if (in_array($type, $proxyTypes, true)) {
            return trim((string)($settings['subscription_proxy_label'] ?? 'Enix Proxy')) ?: 'Enix Proxy';
        }
        return trim((string)($settings['subscription_vpn_label'] ?? 'EnixVPN')) ?: 'EnixVPN';
    }

    private function countryFlag(string $code): string
    {
        $code = strtoupper(preg_replace('/[^A-Z]/', '', $code) ?: '');
        if (strlen($code) !== 2) { return ''; }
        return $this->utf8Chr(0x1F1E6 + (ord($code[0]) - 65)) . $this->utf8Chr(0x1F1E6 + (ord($code[1]) - 65));
    }

    private function utf8Chr(int $code): string
    {
        if ($code <= 0x7F) { return chr($code); }
        if ($code <= 0x7FF) { return chr(0xC0 | ($code >> 6)) . chr(0x80 | ($code & 0x3F)); }
        if ($code <= 0xFFFF) { return chr(0xE0 | ($code >> 12)) . chr(0x80 | (($code >> 6) & 0x3F)) . chr(0x80 | ($code & 0x3F)); }
        return chr(0xF0 | ($code >> 18)) . chr(0x80 | (($code >> 12) & 0x3F)) . chr(0x80 | (($code >> 6) & 0x3F)) . chr(0x80 | ($code & 0x3F));
    }

    private function applyCountryExclusions(array $profiles, array $settings): array
    {
        $tokens = $this->countryExclusionTokens($settings);
        return array_values(array_filter($profiles, function (array $p) use ($tokens): bool {
            $country = $this->normalizeCountryToken((string)($p['last_country'] ?? ''));
            $code = $this->normalizeCountryCode((string)($p['last_country_code'] ?? ''));
            if ($this->isUnknownCountryValue($country, $code)) { return false; }
            return !$this->profileCountryExcluded($p, $tokens);
        }));
    }

    private function cleanCountryExclusionInput(string $value): string
    {
        $parts = preg_split('~[\r\n,;]+~u', $value) ?: [];
        $clean = [];
        foreach ($parts as $part) {
            $part = trim((string)$part);
            if ($part === '') { continue; }
            $clean[] = $part;
        }
        return implode("\n", array_values(array_unique($clean)));
    }

    /** @return list<string> */
    private function countryExclusionTokens(array $settings): array
    {
        $raw = (string)($settings['excluded_countries'] ?? '');
        if (trim($raw) === '') { return []; }
        $parts = preg_split('~[\r\n,;]+~u', $raw) ?: [];
        $tokens = [];
        foreach ($parts as $part) {
            $token = $this->normalizeCountryToken((string)$part);
            if ($token === '') { continue; }
            $alias = $this->countryAliasCode($token);
            $tokens[] = $alias !== '' ? $alias : $token;
        }
        return array_values(array_unique($tokens));
    }

    /** @param list<string> $tokens */
    private function profileCountryExcluded(array $profile, array $tokens): bool
    {
        if (!$tokens) { return false; }
        $country = $this->normalizeCountryToken((string)($profile['last_country'] ?? ''));
        $code = $this->normalizeCountryCode((string)($profile['last_country_code'] ?? ''));
        $ip = $this->normalizeCountryToken((string)($profile['last_ip'] ?? ''));
        $isUnknownCountry = $this->isUnknownCountryValue($country, $code);
        foreach ($tokens as $token) {
            if ($token === '__unknown__' && $isUnknownCountry) { return true; }
            $tokenCode = $this->normalizeCountryCode($token);
            if ($tokenCode !== '' && $code !== '' && $tokenCode === $code) { return true; }
            if ($country !== '' && ($token === $country || str_contains($country, $token) || str_contains($token, $country))) { return true; }
            if ($ip !== '' && $token === $ip) { return true; }
        }
        return false;
    }

    private function isUnknownCountryValue(string $country, string $code): bool
    {
        if ($code !== '') { return false; }
        if ($country === '') { return true; }
        return in_array($country, ['unknown','неизвестно','неизвестная страна','не определено','не определена','без страны','пусто','none','null','n a','na'], true);
    }

    private function normalizeCountryToken(string $value): string
    {
        $value = trim($value);
        if ($value === '') { return ''; }
        $value = function_exists('mb_strtolower') ? mb_strtolower($value, 'UTF-8') : strtolower($value);
        $value = preg_replace('~[^\p{L}\p{N}]+~u', ' ', $value) ?: '';
        return trim(preg_replace('~\s+~u', ' ', $value) ?: '');
    }

    private function normalizeCountryCode(string $value): string
    {
        $value = strtoupper(preg_replace('~[^A-Za-z]~', '', $value) ?: '');
        return strlen($value) === 2 ? strtolower($value) : '';
    }

    private function countryAliasCode(string $token): string
    {
        $aliases = [
            'unknown' => '__unknown__', 'неизвестно' => '__unknown__', 'неизвестная страна' => '__unknown__', 'не определено' => '__unknown__', 'не определена' => '__unknown__', 'без страны' => '__unknown__', 'пусто' => '__unknown__', 'none' => '__unknown__', 'null' => '__unknown__', 'n a' => '__unknown__', 'na' => '__unknown__',
            'unknown' => '__unknown__', 'неизвестно' => '__unknown__', 'неизвестная страна' => '__unknown__', 'не определено' => '__unknown__', 'не определена' => '__unknown__', 'без страны' => '__unknown__', 'пусто' => '__unknown__', 'none' => '__unknown__', 'null' => '__unknown__', 'n a' => '__unknown__', 'na' => '__unknown__',
        'россия' => 'ru', 'рф' => 'ru', 'russia' => 'ru', 'russian federation' => 'ru',
            'сша' => 'us', 'usa' => 'us', 'united states' => 'us', 'united states of america' => 'us',
            'германия' => 'de', 'germany' => 'de', 'немцы' => 'de',
            'нидерланды' => 'nl', 'netherlands' => 'nl', 'holland' => 'nl', 'голландия' => 'nl',
            'франция' => 'fr', 'france' => 'fr', 'польша' => 'pl', 'poland' => 'pl',
            'финляндия' => 'fi', 'finland' => 'fi', 'турция' => 'tr', 'turkey' => 'tr',
            'украина' => 'ua', 'ukraine' => 'ua', 'беларусь' => 'by', 'belarus' => 'by',
            'иран' => 'ir', 'iran' => 'ir', 'китай' => 'cn', 'china' => 'cn',
            'япония' => 'jp', 'japan' => 'jp', 'канада' => 'ca', 'canada' => 'ca',
            'великобритания' => 'gb', 'британия' => 'gb', 'united kingdom' => 'gb', 'uk' => 'gb',
        ];
        if (isset($aliases[$token])) { return $aliases[$token]; }
        $code = $this->normalizeCountryCode($token);
        return $code;
    }

    private function subscriptionUrl(array $settings, array $endpoint = []): string
    {
        $token = (string)($settings['subscription_token'] ?? '');
        $base = (!empty($endpoint['ok']) && !empty($endpoint['url']))
            ? (string)$endpoint['url']
            : $this->siteBaseUrl() . '/vpn-watch-subscription.php';
        return $base . '?token=' . rawurlencode($token);
    }

    /**
     * Создаёт корневой публичный endpoint подписки.
     * Нужен потому, что многие хостинги закрывают /extensions/ прямым доступом и отдают 403.
     * Endpoint не требует входа в админку, но отдаёт данные только по токену подписки.
     *
     * @return array{ok:bool,path:string,url:string,message:string}
     */
    private function ensurePublicSubscriptionBridge(): array
    {
        $path = $this->rootDir . '/vpn-watch-subscription.php';
        $url = $this->siteBaseUrl() . '/vpn-watch-subscription.php';
        $code = $this->publicSubscriptionBridgeCode();

        try {
            $needWrite = true;
            if (is_file($path)) {
                $current = (string)@file_get_contents($path);
                $needWrite = sha1($current) !== sha1($code);
            }
            if ($needWrite) {
                $tmp = $path . '.tmp';
                if (@file_put_contents($tmp, $code, LOCK_EX) === false) {
                    throw new \RuntimeException('корень сайта недоступен для записи');
                }
                if (!@rename($tmp, $path)) {
                    @unlink($tmp);
                    throw new \RuntimeException('не удалось заменить публичный endpoint');
                }
            }
            if (!is_file($path) || !is_readable($path)) {
                throw new \RuntimeException('публичный endpoint не читается после создания');
            }
            return ['ok' => true, 'path' => $path, 'url' => $url, 'message' => 'создан'];
        } catch (Throwable $e) {
            $this->log('subscription_endpoint_error', ['path' => $path, 'error' => $e->getMessage()]);
            return ['ok' => false, 'path' => $path, 'url' => $url, 'message' => $e->getMessage()];
        }
    }

    private function ensurePublicCronBridge(): array
    {
        $path = $this->rootDir . '/vpn-watch-cron.php';
        $url = $this->siteBaseUrl() . '/vpn-watch-cron.php';
        $code = $this->publicCronBridgeCode();

        try {
            $needWrite = true;
            if (is_file($path)) {
                $current = (string)@file_get_contents($path);
                $needWrite = sha1($current) !== sha1($code);
            }
            if ($needWrite) {
                $tmp = $path . '.tmp';
                if (@file_put_contents($tmp, $code, LOCK_EX) === false) {
                    throw new \RuntimeException('корень сайта недоступен для записи');
                }
                if (!@rename($tmp, $path)) {
                    @unlink($tmp);
                    throw new \RuntimeException('не удалось заменить web-cron endpoint');
                }
            }
            if (!is_file($path) || !is_readable($path)) {
                throw new \RuntimeException('web-cron endpoint не читается после создания');
            }
            return ['ok' => true, 'path' => $path, 'url' => $url, 'message' => 'создан'];
        } catch (Throwable $e) {
            $this->log('cron_endpoint_error', ['path' => $path, 'error' => $e->getMessage()]);
            return ['ok' => false, 'path' => $path, 'url' => $url, 'message' => $e->getMessage()];
        }
    }

    private function publicCronBridgeCode(): string
    {
        return <<<'PHP'
<?php
/**
 * ENIX VPN Watch public web-cron endpoint.
 * Auto-generated by ENIX VPN Watch EX.
 */
declare(strict_types=1);

@set_time_limit(0);
$root = __DIR__;
$interface = $root . '/core/Extensions/EnixExtensionInterface.php';
$registry = $root . '/core/Extensions/ExtensionRegistry.php';
$entry = $root . '/extensions/vendor/enix_vpn_watch/src/EnixVpnWatchExtension.php';
$manifestFile = $root . '/extensions/vendor/enix_vpn_watch/enix-extension.json';

function vpnw_cron_fail(int $code, string $message): void
{
    http_response_code($code);
    header('Content-Type: text/plain; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    echo $message . "\n";
    exit(1);
}

function vpnw_extension_enabled(string $root): bool
{
    $stateFile = rtrim($root, '/\\') . '/data/extensions/extensions.php';
    try { $state = is_file($stateFile) ? require $stateFile : []; }
    catch (Throwable $e) { return false; }
    return is_array($state) && !empty($state['installed']['enix_vpn_watch']['enabled']);
}

if (!vpnw_extension_enabled($root)) { vpnw_cron_fail(404, 'ENIX VPN Watch extension disabled'); }
if (!is_file($entry)) { vpnw_cron_fail(500, 'ENIX VPN Watch extension entry not found'); }
if (is_file($interface)) { require_once $interface; }
if (is_file($registry)) { require_once $registry; }
require_once $entry;

$manifest = is_file($manifestFile) ? json_decode((string)@file_get_contents($manifestFile), true) : [];
if (!is_array($manifest)) { $manifest = []; }
$token = (string)($_GET['token'] ?? $_POST['token'] ?? '');

try {
    $ext = new \EnixExtension\EnixVpnWatch\EnixVpnWatchExtension($manifest, [], $root);
    $result = $ext->runCron($token, 'web_cron');
    header('Content-Type: text/plain; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    echo 'ENIX VPN Watch cron OK' . "\n";
    echo 'total=' . (int)$result['total'] . "\n";
    echo 'ok=' . (int)$result['ok'] . "\n";
    echo 'fail=' . (int)$result['fail'] . "\n";
    echo 'duration_ms=' . (int)($result['duration_ms'] ?? 0) . "\n";
} catch (Throwable $e) {
    vpnw_cron_fail(500, 'ENIX VPN Watch cron ERROR: ' . $e->getMessage());
}
PHP;
    }

    private function publicSubscriptionBridgeCode(): string
    {
        return <<<'PHP'
<?php
/**
 * ENIX VPN Watch public subscription endpoint.
 * Auto-generated by ENIX VPN Watch EX.
 * Do not edit manually: extension may refresh this file.
 */
declare(strict_types=1);

$root = __DIR__;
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

function vpnw_country_is_unknown(string $country, string $code): bool
{
    if ($code !== '') { return false; }
    if ($country === '') { return true; }
    return in_array($country, ['unknown','неизвестно','неизвестная страна','не определено','не определена','без страны','пусто','none','null','n a','na'], true);
}

function vpnw_profile_country_excluded(array $p, array $tokens): bool
{
    if (!$tokens) { return false; }
    $country = vpnw_norm_country_token((string)($p['last_country'] ?? ''));
    $code = vpnw_norm_country_code((string)($p['last_country_code'] ?? ''));
    $isUnknownCountry = vpnw_country_is_unknown($country, $code);
    foreach ($tokens as $token) {
        if ($token === '__unknown__' && $isUnknownCountry) { return true; }
        $tokenCode = vpnw_norm_country_code($token);
        if ($tokenCode !== '' && $code !== '' && $tokenCode === $code) { return true; }
        if ($country !== '' && ($token === $country || str_contains($country, $token) || str_contains($token, $country))) { return true; }
    }
    return false;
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
    echo "endpoint: root bridge\n";
    echo "enabled: " . (!empty($settings['subscription_enabled']) ? 'yes' : 'no') . "\n";
    echo "mode: {$mode}\n";
    echo "max_latency_ms: {$maxLatency}\n";
    echo "limit: {$limit}\n";
    echo "types: " . implode(',', $types) . "\n";
    echo "excluded_countries: " . str_replace(["\r", "\n"], ["", ","], (string)($settings['excluded_countries'] ?? '')) . "\n";
    echo "excluded_skipped: " . (string)$excludedSkipped . "\n";
    echo "name_label_enabled: " . (!empty($settings['subscription_label_enabled']) ? 'yes' : 'no') . "\n";
    echo "vpn_label: " . (string)($settings['subscription_vpn_label'] ?? 'EnixVPN') . "\n";
    echo "proxy_label: " . (string)($settings['subscription_proxy_label'] ?? 'Enix Proxy') . "\n";
    echo "profiles_total: " . count($profiles) . "\n";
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
PHP;
    }

    private function siteBaseUrl(): string
    {
        $https = (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off') || ((int)($_SERVER['SERVER_PORT'] ?? 0) === 443);
        $scheme = $https ? 'https' : 'http';
        $host = (string)($_SERVER['HTTP_HOST'] ?? ($_SERVER['SERVER_NAME'] ?? 'localhost'));
        $script = str_replace('\\', '/', (string)($_SERVER['SCRIPT_NAME'] ?? ''));
        $basePath = '';
        $pos = strpos($script, '/admin/');
        if ($pos !== false) { $basePath = substr($script, 0, $pos); }
        elseif ($script !== '') { $basePath = rtrim(dirname($script), '/'); if ($basePath === '/') { $basePath = ''; } }
        return $scheme . '://' . $host . $basePath;
    }

    private function shouldShowEnginePanel(array $engine, array $settings): bool
    {
        if (trim((string)($settings['engine_path'] ?? '')) !== '') { return true; }
        if (!empty($engine['selected'])) { return true; }
        if (!empty($engine['xray']['ok']) || !empty($engine['sing-box']['ok'])) { return true; }
        return false;
    }

    private function livenessLabel(string $class): string
    {
        return [
            'stable' => 'стабильный',
            'live' => 'живой',
            'weak' => 'полумёртвый',
            'dead' => 'мёртвый',
            'unknown' => 'не проверен',
        ][$class] ?? $class;
    }

    private function statusLabel(string $status): string
    {
        return [
            'ok' => 'работает',
            'fail' => 'ошибка',
            'never' => 'ещё не проверялся',
            '' => 'ещё не проверялся',
        ][$status] ?? $status;
    }

    private function methodLabel(string $method): string
    {
        return [
            'endpoint_tcp' => 'базовая TCP-проверка',
            'endpoint_tcp_fallback' => 'возврат к TCP-проверке',
            'proxy_exit_check' => 'полная проверка через движок',
            'tcp' => 'базовая TCP-проверка',
            '—' => '—',
            '' => '—',
        ][$method] ?? $method;
    }

    private function statCard(string $title, string $value, string $hint): string
    {
        return '<div class="vpnw-stat"><span>' . $this->h($title) . '</span><b>' . $this->h($value) . '</b><small>' . $this->h($hint) . '</small></div>';
    }

    private function filterLink(string $title, string $value): string
    {
        $active = strtolower((string)($_GET['vpn_filter'] ?? '')) === $value;
        $url = $this->u(['vpn_filter' => $value !== '' ? $value : null]);
        return '<a class="vpnw-filter ' . ($active ? 'is-active' : '') . '" href="' . $this->h($url) . '">' . $this->h($title) . '</a>';
    }

    private function looksLikePlainProxyUri(string $url): bool
    {
        $parts = parse_url(trim($url));
        if (!is_array($parts)) { return false; }
        $scheme = strtolower((string)($parts['scheme'] ?? ''));
        if (!in_array($scheme, ['http', 'https'], true)) { return false; }
        if (empty($parts['host']) || empty($parts['port'])) { return false; }
        $path = (string)($parts['path'] ?? '');
        $query = (string)($parts['query'] ?? '');
        return ($path === '' || $path === '/') && $query === '';
    }

    private function fetchUrl(string $url, int $timeout): string
    {
        if (!filter_var($url, FILTER_VALIDATE_URL) || !preg_match('~^https?://~i', $url)) {
            throw new \InvalidArgumentException('Для загрузки подписки нужна http/https-ссылка. Обычные proxy URI вида http://host:port, https://host:port, socks5://host:port можно вставлять в поле профилей или в это поле при наличии host:port.');
        }
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_CONNECTTIMEOUT => min(10, $timeout),
                CURLOPT_TIMEOUT => $timeout,
                CURLOPT_USERAGENT => 'ENIX VPN Watch/1.0',
            ]);
            $body = curl_exec($ch);
            $err = curl_error($ch);
            $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            if (!is_string($body) || $body === '' || $code >= 400) { throw new \RuntimeException('Не удалось загрузить URL: HTTP ' . $code . ' ' . $err); }
            return $body;
        }
        $ctx = stream_context_create(['http' => ['timeout' => $timeout, 'header' => "User-Agent: ENIX VPN Watch/1.0\r\n"]]);
        $body = @file_get_contents($url, false, $ctx);
        if (!is_string($body) || $body === '') { throw new \RuntimeException('Не удалось загрузить URL.'); }
        return $body;
    }

    private function geoLookupQuick(string $hostOrIp): array
    {
        $hostOrIp = trim($hostOrIp);
        if ($hostOrIp === '') { return ['country' => '', 'country_code' => '', 'ip' => '']; }
        $url = 'http://ip-api.com/json/' . rawurlencode($hostOrIp) . '?fields=status,country,countryCode,query';
        try {
            $body = $this->fetchUrl($url, 3);
            $data = json_decode($body, true);
            if (is_array($data) && ($data['status'] ?? '') === 'success') {
                return ['country' => (string)($data['country'] ?? ''), 'country_code' => (string)($data['countryCode'] ?? ''), 'ip' => (string)($data['query'] ?? $hostOrIp)];
            }
        } catch (Throwable $e) {}
        return ['country' => '', 'country_code' => '', 'ip' => $hostOrIp];
    }

    private function geoLookup(string $hostOrIp): array
    {
        $hostOrIp = trim($hostOrIp);
        if ($hostOrIp === '') { return ['country' => '', 'country_code' => '', 'ip' => '']; }
        $url = 'http://ip-api.com/json/' . rawurlencode($hostOrIp) . '?fields=status,country,countryCode,query';
        try {
            $body = $this->fetchUrl($url, 8);
            $data = json_decode($body, true);
            if (is_array($data) && ($data['status'] ?? '') === 'success') {
                return ['country' => (string)($data['country'] ?? ''), 'country_code' => (string)($data['countryCode'] ?? ''), 'ip' => (string)($data['query'] ?? $hostOrIp)];
            }
        } catch (Throwable $e) {}
        return ['country' => '', 'country_code' => '', 'ip' => $hostOrIp];
    }

    private function resolveIp(string $host): string
    {
        if (filter_var($host, FILTER_VALIDATE_IP)) { return $host; }
        $records = @dns_get_record($host, DNS_A + DNS_AAAA);
        if (is_array($records)) {
            foreach ($records as $r) {
                if (!empty($r['ip'])) { return (string)$r['ip']; }
                if (!empty($r['ipv6'])) { return (string)$r['ipv6']; }
            }
        }
        $ip = @gethostbyname($host);
        return is_string($ip) && $ip !== $host ? $ip : '';
    }

    private function appendCheckLog(string $id, array $result): void
    {
        $row = ['profile_id' => $id] + $result;
        @file_put_contents($this->checksFile, json_encode($row, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n", FILE_APPEND | LOCK_EX);
    }

    private function log(string $event, array $context = []): void
    {
        @file_put_contents($this->logFile, json_encode(['created_at' => date('Y-m-d H:i:s'), 'event' => $event, 'context' => $context], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n", FILE_APPEND | LOCK_EX);
    }

    private function ensureRuntimeDirs(): void
    {
        if (!is_dir($this->dataDir)) { @mkdir($this->dataDir, 0755, true); }
        if (!is_dir($this->engineDir)) { @mkdir($this->engineDir, 0700, true); }
        $ht = $this->dataDir . '/.htaccess';
        if (!is_file($ht)) { @file_put_contents($ht, "Options -Indexes\nRequire all denied\n"); }
        if (!is_file($this->profilesFile)) { @file_put_contents($this->profilesFile, '{}', LOCK_EX); }
    }

    private function profileFingerprint(string $type, string $raw): string
    {
        $raw = trim($raw);
        $type = strtolower(trim($type));
        if ($raw === '') { return ''; }

        if ($type === 'wireguard' || (stripos($raw, '[Interface]') !== false && stripos($raw, '[Peer]') !== false)) {
            if (preg_match('~Endpoint\s*=\s*([^\s#]+)~i', $raw, $m)) {
                return 'wireguard|' . strtolower((string)$m[1]);
            }
            return 'wireguard|' . sha1(preg_replace('/\s+/', '', $raw) ?: $raw);
        }
        if ($type === 'openvpn' || preg_match('~(^|\n)remote\s+([^\s]+)\s+(\d+)~i', $raw, $m)) {
            return 'openvpn|' . strtolower((string)($m[2] ?? '')) . ':' . (string)($m[3] ?? '');
        }

        $scheme = $type;
        if (preg_match('~^([a-z0-9]+)://~i', $raw, $m)) { $scheme = strtolower((string)$m[1]); }
        if ($scheme === 'hy2') { $scheme = 'hysteria2'; }

        if ($scheme === 'vmess') {
            $payload = substr($raw, strlen('vmess://'));
            $json = $this->base64UrlDecode($payload);
            $data = json_decode($json, true);
            if (is_array($data)) {
                unset($data['ps'], $data['remark'], $data['remarks'], $data['name']);
                ksort($data);
                return 'vmess|' . sha1(json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: $json);
            }
        }

        $clean = preg_replace('~#.*$~', '', $raw) ?: $raw;
        if ($scheme === 'ss' || $scheme === 'ssr') {
            return $scheme . '|' . sha1(trim($clean));
        }

        $parts = parse_url($clean);
        if (is_array($parts) && !empty($parts['host'])) {
            $query = [];
            parse_str((string)($parts['query'] ?? ''), $query);
            ksort($query);
            $queryString = http_build_query($query, '', '&', PHP_QUERY_RFC3986);
            return implode('|', [
                $scheme,
                strtolower((string)($parts['host'] ?? '')),
                (string)($parts['port'] ?? ''),
                (string)($parts['user'] ?? ''),
                (string)($parts['pass'] ?? ''),
                (string)($parts['path'] ?? ''),
                $queryString,
            ]);
        }

        return $scheme . '|' . sha1(trim($clean));
    }

    private function profileId(string $type, string $raw): string
    {
        return substr(strtolower($type) . '_' . sha1($this->profileFingerprint($type, $raw)), 0, 48);
    }

    private function cleanName(string $name): string
    {
        $name = trim(preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $name) ?: $name);
        return $name !== '' ? $this->textCut($name, 120) : 'VPN profile';
    }

    private function summaryFromQuery(array $query): string
    {
        $pairs = [];
        foreach (['type','security','sni','host','path','flow','serviceName','fp'] as $key) {
            if (isset($query[$key]) && $query[$key] !== '') { $pairs[] = $key . '=' . (string)$query[$key]; }
        }
        return implode(', ', array_slice($pairs, 0, 5));
    }

    private function base64UrlDecode(string $value): string
    {
        $value = trim($value);
        $value = strtr($value, '-_', '+/');
        $pad = strlen($value) % 4;
        if ($pad) { $value .= str_repeat('=', 4 - $pad); }
        $decoded = base64_decode($value, true);
        return is_string($decoded) ? $decoded : '';
    }

    private function randomToken(int $bytes): string
    {
        try { return bin2hex(random_bytes($bytes)); }
        catch (Throwable $e) { return sha1(uniqid('', true) . microtime(true)); }
    }

    private function csrfField(): string
    {
        return '<input type="hidden" name="csrf_token" value="' . $this->h((string)($_SESSION['csrf_token'] ?? '')) . '">';
    }

    private function validCsrf(): bool
    {
        $token = (string)($_POST['csrf_token'] ?? '');
        return $token !== '' && hash_equals((string)($_SESSION['csrf_token'] ?? ''), $token);
    }

    private function u(array $params = []): string
    {
        $base = [
            'page' => 'extensions',
            'section' => 'runtime_page',
            'extension' => 'enix_vpn_watch',
            'extension_page' => 'monitor',
        ];
        $current = [];
        foreach (['vpn_filter'] as $key) {
            if (isset($_GET[$key]) && is_scalar($_GET[$key])) { $current[$key] = (string)$_GET[$key]; }
        }
        $query = array_merge($base, $current);
        foreach ($params as $key => $value) {
            if ($value === null) { unset($query[$key]); }
            else { $query[$key] = (string)$value; }
        }
        return '?' . http_build_query($query);
    }

    private function h(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    private function shorten(string $value, int $limit): string
    {
        $value = trim($value);
        if ($this->textLen($value) <= $limit) { return $value; }
        return $this->textCut($value, max(1, $limit - 1)) . '…';
    }


    private function textLen(string $value): int
    {
        return function_exists('mb_strlen') ? mb_strlen($value) : strlen($value);
    }

    private function textCut(string $value, int $limit): string
    {
        return function_exists('mb_substr') ? mb_substr($value, 0, $limit) : substr($value, 0, $limit);
    }

    private function css(): string
    {
        return <<<'CSS'
.vpnw{--bg:#f6f8fc;--card:#fff;--line:#dfe6f1;--txt:#111827;--muted:#667085;--blue:#2563eb;--green:#137a3a;--red:#b42318;--amber:#a15c00;font:14px/1.45 system-ui,-apple-system,Segoe UI,Roboto,Arial,sans-serif;color:var(--txt)}
.vpnw *{box-sizing:border-box}.vpnw-hero{display:flex;justify-content:space-between;gap:18px;align-items:flex-start;padding:22px;border-radius:22px;background:linear-gradient(135deg,#0f766e,#1d4ed8);color:#fff;margin-bottom:16px;box-shadow:0 14px 38px rgba(15,23,42,.18)}.vpnw-hero h2{margin:4px 0 8px;font-size:26px}.vpnw-hero p{margin:0;max-width:850px;opacity:.93}.vpnw-kicker{font-size:12px;text-transform:uppercase;letter-spacing:.08em;opacity:.85}.vpnw-hero-actions{display:flex;flex-direction:column;gap:8px;align-items:stretch;min-width:180px}.vpnw-hero-actions form{margin:0}.vpnw-hero-actions .vpnw-btn{width:100%}.vpnw-hero-danger-row{display:block;margin-top:0}.vpnw-btn{border:0;border-radius:10px;background:#eef2f7;color:#142033;padding:9px 12px;text-decoration:none;font-weight:700;cursor:pointer;display:inline-flex;align-items:center;justify-content:center;min-height:36px}.vpnw-btn-small{min-height:30px;padding:6px 10px;font-size:12px}.vpnw-btn-primary{background:#fff;color:#123c8c}.vpnw-danger{background:#fee2e2;color:#991b1b}.vpnw-alert{padding:11px 13px;border-radius:12px;margin:12px 0;border:1px solid}.vpnw-ok{background:#ecfdf3;border-color:#b7efcc;color:#065f2e}.vpnw-error{background:#fff1f1;border-color:#fecaca;color:#991b1b}.vpnw-note{background:#fff8e7;border:1px solid #ffe1a6;color:#6f4300;border-radius:14px;padding:12px 14px;margin-bottom:16px}.vpnw-stats{display:grid;grid-template-columns:repeat(5,minmax(120px,1fr));gap:12px;margin-bottom:16px}.vpnw-stat{background:#fff;border:1px solid var(--line);border-radius:16px;padding:14px;box-shadow:0 8px 24px rgba(15,23,42,.05)}.vpnw-stat span{display:block;color:var(--muted);font-size:12px;text-transform:uppercase}.vpnw-stat b{display:block;font-size:26px;margin:3px 0}.vpnw-stat small{color:var(--muted)}.vpnw-grid{display:grid;grid-template-columns:1fr 1fr;gap:16px}.vpnw-card{background:var(--card);border:1px solid var(--line);border-radius:18px;padding:16px;margin-bottom:16px;box-shadow:0 8px 24px rgba(15,23,42,.05)}.vpnw-card h3{margin:0 0 10px}.vpnw-card-head{display:flex;justify-content:space-between;gap:12px;align-items:flex-start}.vpnw-card-head p{margin:3px 0 0;color:var(--muted)}.vpnw label{display:block;font-weight:700;margin:10px 0 5px}.vpnw input:not([type=checkbox]),.vpnw textarea{width:100%;border:1px solid var(--line);border-radius:10px;padding:10px;background:#fff;color:var(--txt)}.vpnw textarea{min-height:126px;font-family:ui-monospace,SFMono-Regular,Menlo,Consolas,monospace;font-size:12px;resize:vertical}.vpnw textarea.vpnw-mini-textarea{min-height:72px}.vpnw-muted{color:var(--muted);font-size:12px}.vpnw-sep{height:1px;background:var(--line);margin:16px 0}.vpnw-toolbar{display:flex;justify-content:space-between;gap:12px;align-items:center;margin:8px 0 12px}.vpnw-filters{display:flex;gap:7px;flex-wrap:wrap}.vpnw-filter{padding:7px 10px;border:1px solid var(--line);border-radius:999px;text-decoration:none;color:#273449;background:#fff;font-weight:700}.vpnw-filter.is-active{background:#1d4ed8;color:#fff;border-color:#1d4ed8}.vpnw-table-wrap{overflow:auto}.vpnw-table{width:100%;border-collapse:separate;border-spacing:0}.vpnw-table th,.vpnw-table td{text-align:left;padding:10px;border-bottom:1px solid var(--line);vertical-align:top}.vpnw-table th{font-size:11px;color:var(--muted);text-transform:uppercase;letter-spacing:.05em}.vpnw-type,.vpnw-pill{display:inline-block;border-radius:999px;padding:4px 8px;font-size:12px;font-weight:800}.vpnw-type{background:#eef2ff;color:#3730a3}.vpnw-pill.stable{background:#dcfce7;color:#166534}.vpnw-pill.live{background:#dbeafe;color:#1e40af}.vpnw-pill.weak{background:#fef3c7;color:#92400e}.vpnw-pill.dead{background:#fee2e2;color:#991b1b}.vpnw-pill.unknown{background:#e5e7eb;color:#374151}.vpnw-actions{display:flex;gap:6px;flex-wrap:wrap}.vpnw-mono,.vpnw-code{font-family:ui-monospace,SFMono-Regular,Menlo,Consolas,monospace}.vpnw-code{background:#0f172a;color:#e2e8f0;border-radius:12px;padding:12px;overflow:auto}.vpnw-error-text{color:#b42318}.vpnw-inline-form{margin-top:12px}.vpnw-select{width:100%;border:1px solid var(--line);border-radius:10px;padding:10px;background:#fff}.vpnw-engine-grid{display:grid;grid-template-columns:1fr 1fr;gap:16px;margin-top:12px}.vpnw-engine-state{border-radius:999px;padding:7px 11px;font-weight:800;font-size:12px}.vpnw-engine-state.is-ok{background:#dcfce7;color:#166534}.vpnw-engine-state.is-warn{background:#fef3c7;color:#92400e}.vpnw-kv{display:flex;justify-content:space-between;gap:12px;border-bottom:1px solid var(--line);padding:8px 0}.vpnw-kv span{text-align:right;color:var(--muted);word-break:break-all}.vpnw-engine-actions{margin-top:10px}.vpnw-sub-grid{display:grid;grid-template-columns:1fr 1fr;gap:16px;margin-top:12px}.vpnw-copy-row{display:grid;grid-template-columns:1fr auto;gap:8px}.vpnw-mini-actions{display:flex;gap:10px;flex-wrap:wrap;margin:8px 0 10px}.vpnw-small-link{font-size:12px;font-weight:800;color:#1d4ed8;text-decoration:none}.vpnw-small-link:hover{text-decoration:underline}.vpnw-code-light{background:#f8fafc;color:#334155;border:1px solid var(--line);margin-top:10px;white-space:pre-wrap}.vpnw-checks{display:flex;gap:8px;flex-wrap:wrap}.vpnw-check{display:inline-flex!important;align-items:center;gap:5px;margin:4px 8px 4px 0!important;font-weight:700}.vpnw-check input{width:auto!important}.vpnw-bulk-form{margin:0}.vpnw-bulkbar{display:flex;justify-content:space-between;gap:12px;align-items:flex-start;border:1px solid var(--line);border-radius:14px;background:#f8fafc;padding:12px;margin:10px 0 14px}.vpnw-bulkbar-main{min-width:190px}.vpnw-bulkbar-actions{display:flex;gap:7px;flex-wrap:wrap;justify-content:flex-end}.vpnw-table input[type=checkbox]{width:auto!important;min-width:16px;min-height:16px}
@media(max-width:920px){.vpnw-hero,.vpnw-card-head{display:block}.vpnw-hero-actions{margin-top:14px}.vpnw-grid,.vpnw-stats,.vpnw-engine-grid,.vpnw-sub-grid{grid-template-columns:1fr}.vpnw-table,.vpnw-table thead,.vpnw-table tbody,.vpnw-table tr,.vpnw-table td{display:block}.vpnw-table thead{display:none}.vpnw-table tr{border:1px solid var(--line);border-radius:14px;margin-bottom:10px;padding:8px;background:#fff}.vpnw-table td{border:0;padding:6px}.vpnw-table td:before{content:attr(data-label);display:block;font-size:11px;color:var(--muted);text-transform:uppercase;margin-bottom:2px}}
CSS;
    }

    private function js(): string
    {
        return "document.addEventListener('click',function(e){var b=e.target.closest('[data-vpnw-copy]');if(b){navigator.clipboard&&navigator.clipboard.writeText(b.getAttribute('data-vpnw-copy')||'');return;}var checks=[].slice.call(document.querySelectorAll('[data-vpnw-row-check]'));if(e.target.closest('[data-vpnw-select-all]')||e.target.closest('[data-vpnw-head-check]')){var on=e.target.closest('[data-vpnw-head-check]')?e.target.checked:true;checks.forEach(function(c){c.checked=on;});return;}if(e.target.closest('[data-vpnw-select-dead]')){checks.forEach(function(c){c.checked=(c.getAttribute('data-vpnw-class')==='dead');});return;}if(e.target.closest('[data-vpnw-clear-selection]')){checks.forEach(function(c){c.checked=false;});var h=document.querySelector('[data-vpnw-head-check]');if(h)h.checked=false;return;}});";
    }
}
