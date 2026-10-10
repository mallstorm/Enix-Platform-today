<?php
/** Enix Platform 2.1.0 — интеграция Cloudflare CDN. */
require_once __DIR__ . '/AdminToolBaseService.php';

class CloudflareAdminService extends AdminToolBaseService
{
    public function cloudflare($id = null): array {
        $message = '';
        $error = '';
        $stats = [];
        $chart = ['labels' => [], 'requests' => [], 'cached' => []];
        $zone = [];
        $lastActionReport = [];
        $graphqlAnalytics = [];
        $settings = $this->getCloudflareSettings();

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            $this->handleCloudflarePost($settings);
        }

        $flash = $this->pullCloudflareFlash();
        if (!empty($flash)) {
            $message = (string)($flash['message'] ?? '');
            $error = (string)($flash['error'] ?? '');
            $lastActionReport = (array)($flash['report'] ?? []);
        }

        if (empty($stats) && $this->isModuleEnabled('cloudflare_cdn')) {
            $auto = $this->fetchCloudflareDashboard($settings);
            if (!empty($auto['success'])) {
                $stats = (array)($auto['stats'] ?? []);
                $chart = (array)($auto['chart'] ?? $chart);
                $zone = (array)($auto['zone'] ?? []);
            }
        }

        return [
            'modules' => $this->getModulesForView(),
            'cloudflareEnabled' => $this->isModuleEnabled('cloudflare_cdn'),
            'cloudflareSettings' => $settings,
            'cloudflareStats' => $stats,
            'cloudflareZone' => $zone,
            'cloudflareChart' => $chart,
            'cloudflareLastActionReport' => $lastActionReport,
            'cloudflareHistory' => $this->readCloudflareHistory(),
            'cloudflareGraphqlAnalytics' => $this->readCloudflareGraphqlAnalytics(),
            'cloudflareSecuritySettings' => $this->readCloudflareCachedSecuritySettings(),
            'cloudflareSecurityProfiles' => $this->getCloudflareSecurityProfiles(),
            'cloudflareOperationKey' => $this->generateOperationKey(),
            'cloudflareTokenMask' => $this->maskSecret((string)($settings['api_token'] ?? '')),
            'cloudflareTurnstileSecretMask' => $this->maskSecret((string)($settings['turnstile_secret_key'] ?? '')),
            'message' => $message,
            'error' => $error
        ];
    }

    private function handleCloudflarePost(array $settings): void {
        $action = (string)($_POST['modules_action'] ?? '');
        $operationKey = trim((string)($_POST['cf_operation_key'] ?? ''));
        $message = '';
        $error = '';
        $report = [];

        if ($operationKey !== '' && !$this->consumeOperationKey($operationKey, $action)) {
            $this->flashCloudflare('', 'Повтор операции CDN Security Center пропущен: браузер повторно отправил уже обработанную форму.', [
                'operation' => $action,
                'status' => 'skipped_duplicate',
                'timestamp' => date('Y-m-d H:i:s')
            ]);
            $this->redirectCloudflare();
        }

        if ($action === 'toggle_module') {
            $moduleKey = trim((string)($_POST['module_key'] ?? ''));
            $enabled = (int)($_POST['enabled'] ?? 0) === 1;
            $toggleResult = $this->toggleModule($moduleKey, $enabled);
            if (!empty($toggleResult['success'])) {
                $message = 'Статус CDN Security Center обновлён.';
                $report = ['operation' => 'toggle_module', 'enabled' => $enabled ? 'yes' : 'no', 'timestamp' => date('Y-m-d H:i:s')];
            } else {
                $error = (string)($toggleResult['error'] ?? 'Не удалось изменить статус модуля.');
                $report = ['operation' => 'toggle_module', 'status' => 'error', 'timestamp' => date('Y-m-d H:i:s')];
            }
            $this->recordCloudflareHistory('toggle_module', $error === '', $report, $error);
        } elseif ($action === 'save_cloudflare_settings') {
            $settings = $this->normalizeCloudflareSettings($_POST, $settings);
            if ($this->saveCloudflareSettings($settings)) {
                $message = 'Настройки CDN Security Center сохранены.';
                $report = [
                    'operation' => 'save_settings',
                    'token' => $this->maskSecret((string)($settings['api_token'] ?? '')),
                    'zone_id' => $this->maskSecret((string)($settings['zone_id'] ?? ''), 6),
                    'account_id' => $this->maskSecret((string)($settings['account_id'] ?? ''), 6),
                    'turnstile_enabled' => !empty($settings['turnstile_enabled']) ? 'yes' : 'no',
                    'turnstile_site_key' => $this->maskSecret((string)($settings['turnstile_site_key'] ?? ''), 6),
                    'timestamp' => date('Y-m-d H:i:s')
                ];
            } else {
                $error = 'Не удалось сохранить настройки CDN Security Center.';
                $report = ['operation' => 'save_settings', 'status' => 'error', 'timestamp' => date('Y-m-d H:i:s')];
            }
            $this->recordCloudflareHistory('save_settings', $error === '', $report, $error);
        } elseif ($action === 'cloudflare_test_connection') {
            $settings = $this->normalizeCloudflareSettings($_POST, $settings);
            $this->saveCloudflareSettings($settings);
            $check = $this->cloudflareTestConnection($settings);
            if (!empty($check['success'])) {
                $message = 'Подключение к Cloudflare проверено.';
            } else {
                $error = (string)($check['error'] ?? 'Не удалось проверить подключение к Cloudflare.');
            }
            $report = (array)($check['report'] ?? []);
            $this->recordCloudflareHistory('test_connection', $error === '', $report, $error);
        } elseif ($action === 'cloudflare_fetch_stats') {
            $settings = $this->normalizeCloudflareSettings($_POST, $settings);
            $this->saveCloudflareSettings($settings);
            $dashboard = $this->fetchCloudflareDashboard($settings);
            if (!empty($dashboard['success'])) {
                $message = 'Статистика Cloudflare обновлена.';
                $report = [
                    'operation' => 'fetch_stats',
                    'period' => (string)($settings['stats_period'] ?? '24h'),
                    'zone' => (string)($dashboard['zone']['name'] ?? ''),
                    'requests' => (int)($dashboard['stats']['requests_all'] ?? 0),
                    'cached' => (int)($dashboard['stats']['requests_cached'] ?? 0),
                    'timestamp' => date('Y-m-d H:i:s')
                ];
            } else {
                $error = (string)($dashboard['error'] ?? 'Не удалось получить статистику Cloudflare.');
                $report = ['operation' => 'fetch_stats', 'status' => 'error', 'timestamp' => date('Y-m-d H:i:s')];
            }
            $this->recordCloudflareHistory('fetch_stats', $error === '', $report, $error);
        } elseif ($action === 'cloudflare_fetch_graphql_analytics') {
            if (!$this->isModuleEnabled('cloudflare_cdn')) {
                $error = 'Модуль CDN Security Center отключён. Сначала включите его переключателем.';
                $report = ['operation' => 'fetch_graphql_analytics', 'status' => 'blocked_disabled', 'timestamp' => date('Y-m-d H:i:s')];
            } else {
                $settings = $this->normalizeCloudflareSettings($_POST, $settings);
                $this->saveCloudflareSettings($settings);
                $analytics = $this->fetchCloudflareGraphqlAnalytics($settings);
                if (!empty($analytics['success'])) {
                    $message = 'Расширенная GraphQL-аналитика Cloudflare обновлена.';
                    $this->writeCloudflareGraphqlAnalytics((array)($analytics['analytics'] ?? []));
                } else {
                    $error = (string)($analytics['error'] ?? 'Не удалось получить GraphQL-аналитику Cloudflare.');
                }
                $report = (array)($analytics['report'] ?? []);
            }
            $this->recordCloudflareHistory('fetch_graphql_analytics', $error === '', $report, $error);
        } elseif ($action === 'cloudflare_purge_urls') {
            if (!$this->isModuleEnabled('cloudflare_cdn')) {
                $error = 'Модуль CDN Security Center отключён. Сначала включите его переключателем.';
                $report = ['operation' => 'purge_urls', 'status' => 'blocked_disabled', 'timestamp' => date('Y-m-d H:i:s')];
            } else {
                $settings = $this->normalizeCloudflareSettings($_POST, $settings);
                $this->saveCloudflareSettings($settings);
                $urls = $this->normalizeCloudflareUrlList((string)($_POST['purge_urls'] ?? ''), true);
                $purge = $this->cloudflarePurgeUrls($settings, $urls, 'purge_urls');
                if (!empty($purge['success'])) {
                    $message = 'Точечная очистка кеша Cloudflare выполнена.';
                } else {
                    $error = (string)($purge['error'] ?? 'Не удалось выполнить точечную очистку кеша Cloudflare.');
                }
                $report = (array)($purge['report'] ?? []);
            }
            $this->recordCloudflareHistory('purge_urls', $error === '', $report, $error);
        } elseif ($action === 'cloudflare_purge_core_urls') {
            if (!$this->isModuleEnabled('cloudflare_cdn')) {
                $error = 'Модуль CDN Security Center отключён. Сначала включите его переключателем.';
                $report = ['operation' => 'purge_core_urls', 'status' => 'blocked_disabled', 'timestamp' => date('Y-m-d H:i:s')];
            } else {
                $settings = $this->getCloudflareSettings();
                $urls = $this->buildCloudflareCoreUrls();
                $purge = $this->cloudflarePurgeUrls($settings, $urls, 'purge_core_urls');
                if (!empty($purge['success'])) {
                    $message = 'Кеш главной, sitemap, robots и RSS очищен.';
                } else {
                    $error = (string)($purge['error'] ?? 'Не удалось очистить системные URL Cloudflare.');
                }
                $report = (array)($purge['report'] ?? []);
            }
            $this->recordCloudflareHistory('purge_core_urls', $error === '', $report, $error);
        } elseif ($action === 'cloudflare_purge_prefixes') {
            if (!$this->isModuleEnabled('cloudflare_cdn')) {
                $error = 'Модуль CDN Security Center отключён. Сначала включите его переключателем.';
                $report = ['operation' => 'purge_prefixes', 'status' => 'blocked_disabled', 'timestamp' => date('Y-m-d H:i:s')];
            } else {
                $settings = $this->normalizeCloudflareSettings($_POST, $settings);
                $this->saveCloudflareSettings($settings);
                $prefixes = $this->normalizeCloudflareUrlList((string)($_POST['purge_prefixes'] ?? ''), true);
                $purge = $this->cloudflarePurgePrefixes($settings, $prefixes);
                if (!empty($purge['success'])) {
                    $message = 'Очистка кеша Cloudflare по префиксам выполнена.';
                } else {
                    $error = (string)($purge['error'] ?? 'Не удалось выполнить очистку по префиксам Cloudflare.');
                }
                $report = (array)($purge['report'] ?? []);
            }
            $this->recordCloudflareHistory('purge_prefixes', $error === '', $report, $error);
        } elseif ($action === 'cloudflare_refresh_security_settings') {
            if (!$this->isModuleEnabled('cloudflare_cdn')) {
                $error = 'Модуль CDN Security Center отключён. Сначала включите его переключателем.';
                $report = ['operation' => 'refresh_security_settings', 'status' => 'blocked_disabled', 'timestamp' => date('Y-m-d H:i:s')];
            } else {
                $settings = $this->getCloudflareSettings();
                $refresh = $this->cloudflareFetchSecuritySettings($settings);
                if (!empty($refresh['success'])) {
                    $message = 'Текущие настройки безопасности Cloudflare обновлены.';
                    $this->writeCloudflareCachedSecuritySettings((array)($refresh['settings'] ?? []));
                } else {
                    $error = (string)($refresh['error'] ?? 'Не удалось получить настройки безопасности Cloudflare.');
                }
                $report = (array)($refresh['report'] ?? []);
            }
            $this->recordCloudflareHistory('refresh_security_settings', $error === '', $report, $error);
        } elseif ($action === 'cloudflare_apply_security_profile') {
            if (!$this->isModuleEnabled('cloudflare_cdn')) {
                $error = 'Модуль CDN Security Center отключён. Сначала включите его переключателем.';
                $report = ['operation' => 'apply_security_profile', 'status' => 'blocked_disabled', 'timestamp' => date('Y-m-d H:i:s')];
            } else {
                $settings = $this->getCloudflareSettings();
                $profile = trim((string)($_POST['security_profile'] ?? ''));
                $apply = $this->cloudflareApplySecurityProfile($settings, $profile);
                if (!empty($apply['success'])) {
                    $message = 'Security Profile применён: ' . (string)($apply['profile_title'] ?? $profile) . '.';
                    $settings['security_profile'] = $profile;
                    $settings['security_profile_last_applied'] = date('Y-m-d H:i:s');
                    $this->saveCloudflareSettings($settings);
                    $refresh = $this->cloudflareFetchSecuritySettings($settings);
                    if (!empty($refresh['success'])) {
                        $this->writeCloudflareCachedSecuritySettings((array)($refresh['settings'] ?? []));
                    }
                } else {
                    $error = (string)($apply['error'] ?? 'Не удалось применить Security Profile Cloudflare.');
                }
                $report = (array)($apply['report'] ?? []);
            }
            $this->recordCloudflareHistory('apply_security_profile', $error === '', $report, $error);
        } elseif ($action === 'cloudflare_check_turnstile_settings') {
            $settings = $this->normalizeCloudflareSettings($_POST, $settings);
            $this->saveCloudflareSettings($settings);
            $check = $this->cloudflareCheckTurnstileSettings($settings);
            if (!empty($check['success'])) {
                $message = 'Настройки Turnstile проверены: ключи заданы, выбранные формы готовы к защите.';
            } else {
                $error = (string)($check['error'] ?? 'Настройки Turnstile неполные.');
            }
            $report = (array)($check['report'] ?? []);
            $this->recordCloudflareHistory('check_turnstile', $error === '', $report, $error);
        } elseif ($action === 'cloudflare_purge_cache') {
            if (!$this->isModuleEnabled('cloudflare_cdn')) {
                $error = 'Модуль CDN Security Center отключён. Сначала включите его переключателем.';
                $report = ['operation' => 'purge_everything', 'status' => 'blocked_disabled', 'timestamp' => date('Y-m-d H:i:s')];
            } else {
                $settings = $this->getCloudflareSettings();
                $purge = $this->cloudflarePurgeCache($settings);
                if (!empty($purge['success'])) {
                    $message = 'Весь кеш Cloudflare аварийно очищен.';
                } else {
                    $error = (string)($purge['error'] ?? 'Не удалось очистить кеш Cloudflare.');
                }
                $report = (array)($purge['report'] ?? []);
            }
            $this->recordCloudflareHistory('purge_everything', $error === '', $report, $error);
        } elseif ($action === 'cloudflare_warm_cache') {
            if (!$this->isModuleEnabled('cloudflare_cdn')) {
                $error = 'Модуль CDN Security Center отключён. Сначала включите его переключателем.';
                $report = ['operation' => 'warm_cache', 'status' => 'blocked_disabled', 'timestamp' => date('Y-m-d H:i:s')];
            } else {
                $settings = $this->normalizeCloudflareSettings($_POST, $settings);
                if (!$this->saveCloudflareSettings($settings)) {
                    $error = 'Не удалось сохранить список URL для прогрева кеша.';
                    $report = ['operation' => 'warm_cache', 'status' => 'settings_save_failed', 'timestamp' => date('Y-m-d H:i:s')];
                } else {
                    $warm = $this->cloudflareWarmCache($settings);
                    if (!empty($warm['success'])) {
                        $message = 'Прогрев кеша CDN выполнен.';
                    } else {
                        $error = (string)($warm['error'] ?? 'Ошибка прогрева кеша CDN.');
                    }
                    $report = (array)($warm['report'] ?? []);
                    $report['operation'] = 'warm_cache';
                }
            }
            $this->recordCloudflareHistory('warm_cache', $error === '', $report, $error);
        } else {
            $error = 'Неизвестная операция CDN Security Center.';
            $report = ['operation' => $action, 'status' => 'unknown', 'timestamp' => date('Y-m-d H:i:s')];
            $this->recordCloudflareHistory('unknown', false, $report, $error);
        }

        $this->flashCloudflare($message, $error, $report);
        $this->redirectCloudflare();
    }

    private function getDefaultCloudflareSettings(): array {
        return [
            'api_token' => '',
            'zone_id' => '',
            'account_id' => '',
            'stats_period' => '24h',
            'graphql_enabled' => true,
            'warmup_urls' => '',
            'purge_urls' => '',
            'purge_prefixes' => '',
            'auto_purge_enabled' => true,
            'auto_warm_enabled' => false,
            'auto_purge_posts' => true,
            'auto_purge_sitemap' => true,
            'auto_purge_update_center' => true,
            'security_profile' => 'standard',
            'security_profile_last_applied' => '',
            'turnstile_enabled' => false,
            'turnstile_site_key' => '',
            'turnstile_secret_key' => '',
            'turnstile_admin_login' => false,
            'turnstile_login' => false,
            'turnstile_register' => false,
            'turnstile_comments' => false,
            'turnstile_theme' => 'auto',
            'updated_at' => ''
        ];
    }

    private function getCloudflareSettings(): array {
        $defaults = $this->getDefaultCloudflareSettings();
        $module = (array)(($this->config['modules'] ?? [])['cloudflare_cdn'] ?? []);
        $settings = array_replace($defaults, $module);

        $settings['api_token'] = trim((string)($settings['api_token'] ?? ''));
        $settings['zone_id'] = trim((string)($settings['zone_id'] ?? ''));
        $settings['account_id'] = trim((string)($settings['account_id'] ?? ''));
        $settings['warmup_urls'] = trim((string)($settings['warmup_urls'] ?? ''));
        $settings['purge_urls'] = trim((string)($settings['purge_urls'] ?? ''));
        $settings['purge_prefixes'] = trim((string)($settings['purge_prefixes'] ?? ''));

        $period = trim((string)($settings['stats_period'] ?? '24h'));
        if (!in_array($period, ['24h', '7d', '30d'], true)) {
            $period = '24h';
        }
        $settings['stats_period'] = $period;

        $profile = trim((string)($settings['security_profile'] ?? 'standard'));
        if (!array_key_exists($profile, $this->getCloudflareSecurityProfiles())) {
            $profile = 'standard';
        }
        $settings['security_profile'] = $profile;
        $settings['security_profile_last_applied'] = trim((string)($settings['security_profile_last_applied'] ?? ''));
        $settings['turnstile_site_key'] = trim((string)($settings['turnstile_site_key'] ?? ''));
        $settings['turnstile_secret_key'] = trim((string)($settings['turnstile_secret_key'] ?? ''));
        $theme = trim((string)($settings['turnstile_theme'] ?? 'auto'));
        if (!in_array($theme, ['auto', 'light', 'dark'], true)) {
            $theme = 'auto';
        }
        $settings['turnstile_theme'] = $theme;

        return $settings;
    }

    private function normalizeCloudflareSettings(array $post, array $current): array {
        $settings = $current;
        $postedToken = trim((string)($post['api_token'] ?? ''));
        $settings['api_token'] = $postedToken !== '' ? $postedToken : trim((string)($current['api_token'] ?? ''));
        $settings['zone_id'] = preg_replace('/[^a-z0-9]/i', '', trim((string)($post['zone_id'] ?? $current['zone_id'] ?? '')));
        $settings['account_id'] = preg_replace('/[^a-z0-9]/i', '', trim((string)($post['account_id'] ?? $current['account_id'] ?? '')));
        $settings['warmup_urls'] = trim((string)($post['warmup_urls'] ?? $current['warmup_urls'] ?? ''));
        $settings['purge_urls'] = trim((string)($post['purge_urls'] ?? $current['purge_urls'] ?? ''));
        $settings['purge_prefixes'] = trim((string)($post['purge_prefixes'] ?? $current['purge_prefixes'] ?? ''));
        $settings['turnstile_site_key'] = trim((string)($post['turnstile_site_key'] ?? $current['turnstile_site_key'] ?? ''));
        $postedTurnstileSecret = trim((string)($post['turnstile_secret_key'] ?? ''));
        $settings['turnstile_secret_key'] = $postedTurnstileSecret !== '' ? $postedTurnstileSecret : trim((string)($current['turnstile_secret_key'] ?? ''));
        $theme = trim((string)($post['turnstile_theme'] ?? $current['turnstile_theme'] ?? 'auto'));
        if (!in_array($theme, ['auto', 'light', 'dark'], true)) {
            $theme = 'auto';
        }
        $settings['turnstile_theme'] = $theme;

        $profile = trim((string)($post['security_profile'] ?? $current['security_profile'] ?? 'standard'));
        if (!array_key_exists($profile, $this->getCloudflareSecurityProfiles())) {
            $profile = trim((string)($current['security_profile'] ?? 'standard'));
        }
        if (!array_key_exists($profile, $this->getCloudflareSecurityProfiles())) {
            $profile = 'standard';
        }
        $settings['security_profile'] = $profile;

        $action = (string)($post['modules_action'] ?? '');
        if (in_array($action, ['save_cloudflare_settings', 'cloudflare_test_connection', 'cloudflare_fetch_stats'], true)) {
            foreach (['auto_purge_enabled','auto_warm_enabled','auto_purge_posts','auto_purge_sitemap','auto_purge_update_center','graphql_enabled','turnstile_enabled','turnstile_admin_login','turnstile_login','turnstile_register','turnstile_comments'] as $flag) {
                $settings[$flag] = !empty($post[$flag]);
            }
        } else {
            foreach (['auto_purge_enabled','auto_warm_enabled','auto_purge_posts','auto_purge_sitemap','auto_purge_update_center','graphql_enabled','turnstile_enabled','turnstile_admin_login','turnstile_login','turnstile_register','turnstile_comments'] as $flag) {
                $settings[$flag] = !empty($current[$flag]);
            }
        }

        $period = trim((string)($post['stats_period'] ?? $current['stats_period'] ?? '24h'));
        if (!in_array($period, ['24h', '7d', '30d'], true)) {
            $period = '24h';
        }
        $settings['stats_period'] = $period;

        return $settings;
    }

    private function saveCloudflareSettings(array $settings): bool {
        $newConfig = $this->config;
        if (!isset($newConfig['modules']) || !is_array($newConfig['modules'])) {
            $newConfig['modules'] = [];
        }
        if (!isset($newConfig['modules']['cloudflare_cdn']) || !is_array($newConfig['modules']['cloudflare_cdn'])) {
            $newConfig['modules']['cloudflare_cdn'] = [];
        }

        $enabled = !empty($newConfig['modules']['cloudflare_cdn']['enabled']);
        $newConfig['modules']['cloudflare_cdn'] = array_merge(
            $newConfig['modules']['cloudflare_cdn'],
            $settings,
            [
                'enabled' => $enabled,
                'updated_at' => date('Y-m-d H:i:s')
            ]
        );

        try {
            \Enix\Core\ConfigVault::save($newConfig, $this->dataDir);
            $this->config = $newConfig;
            $GLOBALS['config'] = $newConfig;
            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }

    private function fetchCloudflareDashboard(array $settings): array {
        $token = trim((string)($settings['api_token'] ?? ''));
        $zoneId = trim((string)($settings['zone_id'] ?? ''));
        if ($token === '' || $zoneId === '') {
            return ['success' => false, 'error' => 'Укажите API Token и Zone ID Cloudflare.'];
        }

        $window = match ((string)($settings['stats_period'] ?? '24h')) {
            '30d' => 30 * 86400,
            '7d' => 7 * 86400,
            default => 86400,
        };
        $since = gmdate('Y-m-d\TH:i:s\Z', time() - $window);
        $until = gmdate('Y-m-d\TH:i:s\Z');

        $zoneResponse = $this->cloudflareApiRequest($settings, 'GET', '/zones/' . $zoneId);
        if (empty($zoneResponse['success'])) {
            return ['success' => false, 'error' => (string)($zoneResponse['error'] ?? 'Ошибка Cloudflare API (zone).')];
        }

        $dashboardResponse = $this->cloudflareApiRequest(
            $settings,
            'GET',
            '/zones/' . $zoneId . '/analytics/dashboard',
            null,
            ['since' => $since, 'until' => $until, 'continuous' => 'true']
        );
        if (empty($dashboardResponse['success'])) {
            return ['success' => false, 'error' => (string)($dashboardResponse['error'] ?? 'Ошибка Cloudflare API (analytics).')];
        }

        $zone = (array)($zoneResponse['result'] ?? []);
        $analytics = (array)($dashboardResponse['result'] ?? []);
        $totals = (array)($analytics['totals'] ?? []);
        $timeseries = (array)($analytics['timeseries'] ?? []);

        $requestsAll = (int)($totals['requests']['all'] ?? 0);
        $requestsCached = (int)($totals['requests']['cached'] ?? 0);
        $bandwidthAll = (int)($totals['bandwidth']['all'] ?? 0);
        $bandwidthCached = (int)($totals['bandwidth']['cached'] ?? 0);
        $threats = (int)($totals['threats']['all'] ?? 0);
        $cachedRatio = $requestsAll > 0 ? round(($requestsCached / $requestsAll) * 100, 2) : 0.0;

        $labels = [];
        $requestsSeries = [];
        $cachedSeries = [];
        foreach ($timeseries as $point) {
            $point = (array)$point;
            $dimensions = (array)($point['dimensions'] ?? []);
            $timeSlot = (string)($dimensions['timeslot'] ?? '');
            $label = $timeSlot !== '' ? gmdate('d.m H:i', strtotime($timeSlot)) : '';
            if ($label === '') {
                continue;
            }

            $labels[] = $label;
            $requestsSeries[] = (int)($point['requests']['all'] ?? 0);
            $cachedSeries[] = (int)($point['requests']['cached'] ?? 0);
        }

        return [
            'success' => true,
            'zone' => [
                'name' => (string)($zone['name'] ?? ''),
                'status' => (string)($zone['status'] ?? ''),
                'plan' => (string)($zone['plan']['name'] ?? 'Cloudflare'),
                'name_servers' => (array)($zone['name_servers'] ?? []),
            ],
            'stats' => [
                'requests_all' => $requestsAll,
                'requests_cached' => $requestsCached,
                'cached_ratio' => $cachedRatio,
                'bandwidth_all_human' => $this->formatBytes($bandwidthAll),
                'bandwidth_cached_human' => $this->formatBytes($bandwidthCached),
                'threats_blocked' => $threats,
                'cdn_provider' => 'Cloudflare Global CDN',
                'period' => (string)($settings['stats_period'] ?? '24h')
            ],
            'chart' => [
                'labels' => $labels,
                'requests' => $requestsSeries,
                'cached' => $cachedSeries
            ]
        ];
    }

    private function cloudflarePurgeCache(array $settings): array {
        $zoneId = trim((string)($settings['zone_id'] ?? ''));
        if ($zoneId === '') {
            return ['success' => false, 'error' => 'Укажите Zone ID для очистки кеша.'];
        }

        $response = $this->cloudflareApiRequest(
            $settings,
            'POST',
            '/zones/' . $zoneId . '/purge_cache',
            ['purge_everything' => true]
        );

        if (empty($response['success'])) {
            return ['success' => false, 'error' => (string)($response['error'] ?? 'Cloudflare не подтвердил очистку кеша.')];
        }

        return [
            'success' => true,
            'report' => [
                'operation' => 'purge_everything',
                'status' => 'ok',
                'zone_id' => $zoneId,
                'timestamp' => date('Y-m-d H:i:s')
            ]
        ];
    }

    private function cloudflarePurgeUrls(array $settings, array $urls, string $operation = 'purge_urls'): array {
        $zoneId = trim((string)($settings['zone_id'] ?? ''));
        if ($zoneId === '') {
            return ['success' => false, 'error' => 'Укажите Zone ID для точечной очистки кеша.'];
        }

        $urls = array_values(array_unique(array_filter($urls, static fn($url) => is_string($url) && trim($url) !== '')));
        $urls = array_slice($urls, 0, 30);
        if (empty($urls)) {
            return ['success' => false, 'error' => 'Не указан ни один URL для очистки кеша.'];
        }

        $response = $this->cloudflareApiRequest(
            $settings,
            'POST',
            '/zones/' . $zoneId . '/purge_cache',
            ['files' => $urls]
        );

        if (empty($response['success'])) {
            return [
                'success' => false,
                'error' => (string)($response['error'] ?? 'Cloudflare не подтвердил точечную очистку кеша.'),
                'report' => [
                    'operation' => $operation,
                    'status' => 'error',
                    'urls_total' => count($urls),
                    'urls' => array_slice($urls, 0, 30),
                    'http_status' => (int)($response['status'] ?? 0),
                    'timestamp' => date('Y-m-d H:i:s')
                ]
            ];
        }

        return [
            'success' => true,
            'report' => [
                'operation' => $operation,
                'status' => 'ok',
                'mode' => 'files',
                'urls_total' => count($urls),
                'urls' => array_slice($urls, 0, 30),
                'zone_id' => $this->maskSecret($zoneId, 6),
                'timestamp' => date('Y-m-d H:i:s')
            ]
        ];
    }

    private function cloudflarePurgePrefixes(array $settings, array $prefixes): array {
        $zoneId = trim((string)($settings['zone_id'] ?? ''));
        if ($zoneId === '') {
            return ['success' => false, 'error' => 'Укажите Zone ID для очистки кеша по префиксам.'];
        }

        $prefixes = array_values(array_unique(array_filter($prefixes, static fn($url) => is_string($url) && trim($url) !== '')));
        $prefixes = array_slice($prefixes, 0, 30);
        if (empty($prefixes)) {
            return ['success' => false, 'error' => 'Не указан ни один префикс для очистки кеша.'];
        }

        $response = $this->cloudflareApiRequest(
            $settings,
            'POST',
            '/zones/' . $zoneId . '/purge_cache',
            ['prefixes' => $prefixes]
        );

        if (empty($response['success'])) {
            return [
                'success' => false,
                'error' => (string)($response['error'] ?? 'Cloudflare не подтвердил очистку по префиксам. Возможно, тариф или права токена не поддерживают этот режим.'),
                'report' => [
                    'operation' => 'purge_prefixes',
                    'status' => 'error',
                    'prefixes_total' => count($prefixes),
                    'prefixes' => array_slice($prefixes, 0, 30),
                    'http_status' => (int)($response['status'] ?? 0),
                    'timestamp' => date('Y-m-d H:i:s')
                ]
            ];
        }

        return [
            'success' => true,
            'report' => [
                'operation' => 'purge_prefixes',
                'status' => 'ok',
                'mode' => 'prefixes',
                'prefixes_total' => count($prefixes),
                'prefixes' => array_slice($prefixes, 0, 30),
                'zone_id' => $this->maskSecret($zoneId, 6),
                'timestamp' => date('Y-m-d H:i:s')
            ]
        ];
    }

    private function cloudflareWarmCache(array $settings): array {
        $urls = $this->buildCloudflareWarmupUrls((string)($settings['warmup_urls'] ?? ''));
        if (empty($urls)) {
            return ['success' => false, 'error' => 'Не найдено URL для прогрева кеша.'];
        }

        $okCount = 0;
        $failed = [];
        $statuses = [];
        foreach ($urls as $url) {
            $response = $this->httpRequest($url, 'GET', ['User-Agent: Enix Platform-CDN-Security-Warmup/2.3.46n16'], null, 12);
            $status = (int)($response['status'] ?? 0);
            if ($status > 0) {
                $statuses[(string)$status] = (int)($statuses[(string)$status] ?? 0) + 1;
            }
            if (!empty($response['success']) && $status >= 200 && $status < 500) {
                $okCount++;
            } else {
                $failed[] = $url . ($status > 0 ? ' (HTTP ' . $status . ')' : '');
            }
        }

        return [
            'success' => $okCount > 0,
            'report' => [
                'operation' => 'warm_cache',
                'urls_total' => count($urls),
                'warmed' => $okCount,
                'failed' => count($failed),
                'statuses' => $statuses,
                'failed_list' => array_slice($failed, 0, 20),
                'timestamp' => date('Y-m-d H:i:s')
            ],
            'error' => $okCount > 0 ? '' : 'Не удалось прогреть кеш ни по одному URL.'
        ];
    }

    private function buildCloudflareWarmupUrls(string $rawCustom = ''): array {
        $urls = $this->buildCloudflareCoreUrls();

        try {
            $posts = $this->getCoreDb()->findAll('posts', ['status' => 'published'], ['order' => 'published_at DESC', 'limit' => 30]);
            foreach ($posts as $post) {
                $postId = (int)($post['id'] ?? 0);
                if ($postId <= 0) {
                    continue;
                }
                $slug = trim((string)($post['slug'] ?? ''));
                $path = $slug !== '' ? '/' . rawurlencode($slug) : '/post/' . $postId;
                $urls[] = $path;
            }
        } catch (\Throwable $e) {
            // Если БД недоступна, прогреваем только базовые URL.
        }

        $urls = array_merge($urls, $this->normalizeCloudflareUrlList($rawCustom, true));
        $urls = $this->normalizeCloudflareUrlList(implode("\n", $urls), true);
        $urls = array_values(array_filter($urls, fn($url) => !$this->isCloudflareUnsafeWarmupUrl($url)));
        return array_slice(array_values(array_unique($urls)), 0, 200);
    }

    private function buildCloudflareCoreUrls(): array {
        return $this->normalizeCloudflareUrlList("/\n/sitemap.xml\n/robots.txt\n/rss.xml\n/feed.xml\n/rss", true);
    }

    private function normalizeCloudflareUrlList(string $raw, bool $allowRelative = true): array {
        $siteUrl = rtrim((string)($this->config['site_url'] ?? ''), '/');
        if ($siteUrl === '' && !empty($_SERVER['HTTP_HOST'])) {
            $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
            $siteUrl = $scheme . '://' . trim((string)$_SERVER['HTTP_HOST']);
        }

        $urls = [];
        $raw = str_replace(["\r\n", "\r", ',', ';'], "\n", $raw);
        foreach (preg_split('/\n+/u', $raw, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $line) {
            $candidate = trim((string)$line);
            if ($candidate === '') {
                continue;
            }
            if (!preg_match('#^https?://#i', $candidate)) {
                if (!$allowRelative || $siteUrl === '') {
                    continue;
                }
                $candidate = $siteUrl . '/' . ltrim($candidate, '/');
            }
            $candidate = preg_replace('/\s+/u', '', $candidate) ?? $candidate;
            if (!preg_match('#^https?://[^/\s]+#i', $candidate)) {
                continue;
            }
            $urls[] = $candidate;
        }

        return array_values(array_unique($urls));
    }

    private function isCloudflareUnsafeWarmupUrl(string $url): bool {
        $path = (string)(parse_url($url, PHP_URL_PATH) ?: '/');
        $query = (string)(parse_url($url, PHP_URL_QUERY) ?: '');
        if ($query !== '') {
            return true;
        }
        return (bool)preg_match('#/(admin|login|logout|preview|install|api)(/|$)#i', $path);
    }

    private function cloudflareApiRequest(
        array $settings,
        string $method,
        string $path,
        ?array $payload = null,
        array $query = []
    ): array {
        $token = trim((string)($settings['api_token'] ?? ''));
        if ($token === '') {
            return ['success' => false, 'error' => 'API Token Cloudflare не задан.'];
        }

        $url = 'https://api.cloudflare.com/client/v4' . $path;
        if (!empty($query)) {
            $url .= '?' . http_build_query($query);
        }

        $headers = [
            'Authorization: Bearer ' . $token,
            'Content-Type: application/json',
            'Accept: application/json'
        ];
        $body = $payload !== null ? json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null;
        $http = $this->httpRequest($url, strtoupper($method), $headers, $body, 20);
        if (empty($http['success'])) {
            return ['success' => false, 'error' => (string)($http['error'] ?? 'Ошибка HTTP запроса к Cloudflare.')];
        }

        $decoded = json_decode((string)($http['body'] ?? ''), true);
        if (!is_array($decoded)) {
            return ['success' => false, 'error' => 'Cloudflare вернул некорректный JSON ответ.'];
        }

        if (empty($decoded['success'])) {
            $errors = [];
            foreach ((array)($decoded['errors'] ?? []) as $item) {
                if (is_array($item)) {
                    $errors[] = trim((string)($item['message'] ?? $item['code'] ?? 'unknown'));
                }
            }
            $msg = trim(implode('; ', array_filter($errors)));
            if ($msg === '') {
                $msg = 'Cloudflare API вернул ошибку.';
            }
            return ['success' => false, 'error' => $msg, 'status' => (int)($http['status'] ?? 0)];
        }

        return ['success' => true, 'result' => $decoded['result'] ?? null, 'status' => (int)($http['status'] ?? 0)];
    }

    private function getCloudflareSecurityProfiles(): array {
        return [
            'soft' => [
                'title' => 'Мягкий',
                'note' => 'Для спокойного сайта: базовый HTTPS и мягкая проверка браузера без агрессивных ограничений.',
                'settings' => [
                    'always_use_https' => 'on',
                    'automatic_https_rewrites' => 'on',
                    'browser_check' => 'on',
                    'security_level' => 'low',
                    'development_mode' => 'off',
                ],
            ],
            'standard' => [
                'title' => 'Стандартный',
                'note' => 'Рекомендуемый режим для публичного сайта: HTTPS, browser check и средний уровень безопасности.',
                'settings' => [
                    'always_use_https' => 'on',
                    'automatic_https_rewrites' => 'on',
                    'browser_check' => 'on',
                    'security_level' => 'medium',
                    'development_mode' => 'off',
                ],
            ],
            'attack' => [
                'title' => 'Атака',
                'note' => 'Временный режим при подозрительном трафике: включает Under Attack Mode. Не держать постоянно.',
                'settings' => [
                    'always_use_https' => 'on',
                    'automatic_https_rewrites' => 'on',
                    'browser_check' => 'on',
                    'security_level' => 'under_attack',
                    'development_mode' => 'off',
                ],
                'danger' => true,
            ],
            'dev' => [
                'title' => 'Разработка',
                'note' => 'Для отладки шаблонов и стилей: включает Development Mode и мягкий security_level.',
                'settings' => [
                    'always_use_https' => 'on',
                    'automatic_https_rewrites' => 'on',
                    'browser_check' => 'off',
                    'security_level' => 'low',
                    'development_mode' => 'on',
                ],
                'warning' => true,
            ],
        ];
    }

    private function cloudflareSecuritySettingLabels(): array {
        return [
            'always_use_https' => 'Always Use HTTPS',
            'automatic_https_rewrites' => 'Automatic HTTPS Rewrites',
            'browser_check' => 'Browser Integrity Check',
            'security_level' => 'Security Level',
            'development_mode' => 'Development Mode',
            'ssl' => 'SSL/TLS mode',
        ];
    }

    private function cloudflareApplySecurityProfile(array $settings, string $profileKey): array {
        $profiles = $this->getCloudflareSecurityProfiles();
        if (!isset($profiles[$profileKey])) {
            return [
                'success' => false,
                'error' => 'Неизвестный Security Profile.',
                'report' => ['operation' => 'apply_security_profile', 'status' => 'unknown_profile', 'profile' => $profileKey, 'timestamp' => date('Y-m-d H:i:s')]
            ];
        }

        $zoneId = trim((string)($settings['zone_id'] ?? ''));
        if ($zoneId === '') {
            return ['success' => false, 'error' => 'Укажите Zone ID для применения Security Profile.'];
        }

        $profile = (array)$profiles[$profileKey];
        $changes = (array)($profile['settings'] ?? []);
        $results = [];
        $errors = [];
        foreach ($changes as $settingId => $value) {
            $settingId = preg_replace('/[^a-z0-9_]/i', '', (string)$settingId);
            if ($settingId === '') {
                continue;
            }
            $response = $this->cloudflareApiRequest(
                $settings,
                'PATCH',
                '/zones/' . $zoneId . '/settings/' . $settingId,
                ['value' => (string)$value]
            );
            $ok = !empty($response['success']);
            $results[] = [
                'setting' => $settingId,
                'value' => (string)$value,
                'status' => $ok ? 'ok' : 'error',
                'http_status' => (int)($response['status'] ?? 0),
                'error' => $ok ? '' : (string)($response['error'] ?? 'Cloudflare API error'),
            ];
            if (!$ok) {
                $errors[] = $settingId . ': ' . (string)($response['error'] ?? 'Cloudflare API error');
            }
        }

        return [
            'success' => empty($errors),
            'profile_title' => (string)($profile['title'] ?? $profileKey),
            'error' => empty($errors) ? '' : ('Часть настроек профиля не применена: ' . implode('; ', array_slice($errors, 0, 5))),
            'report' => [
                'operation' => 'apply_security_profile',
                'profile' => $profileKey,
                'profile_title' => (string)($profile['title'] ?? $profileKey),
                'status' => empty($errors) ? 'ok' : 'partial_error',
                'settings_total' => count($changes),
                'errors_total' => count($errors),
                'results' => $results,
                'zone_id' => $this->maskSecret($zoneId, 6),
                'timestamp' => date('Y-m-d H:i:s')
            ]
        ];
    }

    private function cloudflareFetchSecuritySettings(array $settings): array {
        $zoneId = trim((string)($settings['zone_id'] ?? ''));
        if ($zoneId === '') {
            return ['success' => false, 'error' => 'Укажите Zone ID для получения настроек безопасности.'];
        }

        $settingIds = ['always_use_https', 'automatic_https_rewrites', 'browser_check', 'security_level', 'development_mode', 'ssl'];
        $labels = $this->cloudflareSecuritySettingLabels();
        $items = [];
        $errors = [];
        foreach ($settingIds as $settingId) {
            $response = $this->cloudflareApiRequest($settings, 'GET', '/zones/' . $zoneId . '/settings/' . $settingId);
            if (empty($response['success'])) {
                $items[$settingId] = [
                    'label' => (string)($labels[$settingId] ?? $settingId),
                    'value' => '—',
                    'status' => 'error',
                    'error' => (string)($response['error'] ?? 'Cloudflare API error'),
                ];
                $errors[] = $settingId;
                continue;
            }
            $result = (array)($response['result'] ?? []);
            $items[$settingId] = [
                'label' => (string)($labels[$settingId] ?? $settingId),
                'value' => (string)($result['value'] ?? '—'),
                'status' => 'ok',
                'editable' => !empty($result['editable']),
                'modified_on' => (string)($result['modified_on'] ?? ''),
            ];
        }

        $payload = [
            'date' => date('Y-m-d H:i:s'),
            'zone_id' => $this->maskSecret($zoneId, 6),
            'items' => $items,
        ];

        return [
            'success' => count($items) > count($errors),
            'settings' => $payload,
            'error' => count($items) > count($errors) ? '' : 'Не удалось получить настройки безопасности Cloudflare.',
            'report' => [
                'operation' => 'refresh_security_settings',
                'status' => empty($errors) ? 'ok' : 'partial_error',
                'items_total' => count($settingIds),
                'errors_total' => count($errors),
                'errors' => $errors,
                'timestamp' => date('Y-m-d H:i:s')
            ]
        ];
    }

    private function readCloudflareCachedSecuritySettings(): array {
        $path = $this->cloudflareRuntimePath('cloudflare_security_settings.json');
        $decoded = json_decode((string)@file_get_contents($path), true);
        return is_array($decoded) ? $decoded : [];
    }

    private function writeCloudflareCachedSecuritySettings(array $settings): bool {
        $path = $this->cloudflareRuntimePath('cloudflare_security_settings.json');
        $dir = dirname($path);
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        return @file_put_contents($path, json_encode($settings, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT), LOCK_EX) !== false;
    }

    private function cloudflareTestConnection(array $settings): array {
        $token = trim((string)($settings['api_token'] ?? ''));
        $zoneId = trim((string)($settings['zone_id'] ?? ''));
        if ($token === '' || $zoneId === '') {
            return [
                'success' => false,
                'error' => 'Укажите API Token и Zone ID для проверки подключения.',
                'report' => ['operation' => 'test_connection', 'status' => 'missing_credentials', 'timestamp' => date('Y-m-d H:i:s')]
            ];
        }

        $response = $this->cloudflareApiRequest($settings, 'GET', '/zones/' . $zoneId);
        if (empty($response['success'])) {
            return [
                'success' => false,
                'error' => (string)($response['error'] ?? 'Cloudflare API не подтвердил подключение.'),
                'report' => [
                    'operation' => 'test_connection',
                    'status' => 'error',
                    'zone_id' => $this->maskSecret($zoneId, 6),
                    'http_status' => (int)($response['status'] ?? 0),
                    'timestamp' => date('Y-m-d H:i:s')
                ]
            ];
        }

        $zone = (array)($response['result'] ?? []);
        return [
            'success' => true,
            'report' => [
                'operation' => 'test_connection',
                'status' => 'ok',
                'zone' => (string)($zone['name'] ?? ''),
                'zone_status' => (string)($zone['status'] ?? ''),
                'plan' => (string)($zone['plan']['name'] ?? 'Cloudflare'),
                'token' => $this->maskSecret($token),
                'timestamp' => date('Y-m-d H:i:s')
            ]
        ];
    }


    private function fetchCloudflareGraphqlAnalytics(array $settings): array {
        if (empty($settings['graphql_enabled'])) {
            return [
                'success' => false,
                'error' => 'GraphQL Analytics отключена в настройках CDN Security Center.',
                'report' => ['operation' => 'fetch_graphql_analytics', 'status' => 'disabled', 'timestamp' => date('Y-m-d H:i:s')]
            ];
        }

        $token = trim((string)($settings['api_token'] ?? ''));
        $zoneId = trim((string)($settings['zone_id'] ?? ''));
        if ($token === '' || $zoneId === '') {
            return [
                'success' => false,
                'error' => 'Для GraphQL Analytics нужны API Token и Zone ID.',
                'report' => ['operation' => 'fetch_graphql_analytics', 'status' => 'missing_credentials', 'timestamp' => date('Y-m-d H:i:s')]
            ];
        }

        $window = match ((string)($settings['stats_period'] ?? '24h')) {
            '30d' => 30 * 86400,
            '7d' => 7 * 86400,
            default => 86400,
        };
        $since = gmdate('Y-m-d\TH:i:s\Z', time() - $window);
        $until = gmdate('Y-m-d\TH:i:s\Z');
        $limit = (string)($settings['stats_period'] ?? '24h') === '24h' ? 48 : 240;

        $variables = [
            'zoneTag' => $zoneId,
            'since' => $since,
            'until' => $until,
            'limit' => $limit,
        ];

        $query = <<<'GRAPHQL'
query EnixCdnSecurityAnalytics($zoneTag: string!, $since: Time!, $until: Time!, $limit: int!) {
  viewer {
    zones(filter: {zoneTag: $zoneTag}) {
      httpRequests1hGroups(limit: $limit, filter: {datetime_geq: $since, datetime_leq: $until}, orderBy: [datetime_ASC]) {
        dimensions { datetime }
        sum { requests cachedRequests bytes cachedBytes threats }
      }
      topPaths: httpRequestsAdaptiveGroups(limit: 12, filter: {datetime_geq: $since, datetime_leq: $until}, orderBy: [sum_requests_DESC]) {
        dimensions { clientRequestPath }
        sum { requests bytes threats }
      }
      countries: httpRequestsAdaptiveGroups(limit: 12, filter: {datetime_geq: $since, datetime_leq: $until}, orderBy: [sum_requests_DESC]) {
        dimensions { clientCountryName }
        sum { requests bytes threats }
      }
      statuses: httpRequestsAdaptiveGroups(limit: 20, filter: {datetime_geq: $since, datetime_leq: $until}, orderBy: [sum_requests_DESC]) {
        dimensions { edgeResponseStatus }
        sum { requests }
      }
      cache: httpRequestsAdaptiveGroups(limit: 12, filter: {datetime_geq: $since, datetime_leq: $until}, orderBy: [sum_requests_DESC]) {
        dimensions { cacheStatus }
        sum { requests }
      }
    }
  }
}
GRAPHQL;

        $response = $this->cloudflareGraphqlRequest($settings, $query, $variables);
        if (empty($response['success'])) {
            return [
                'success' => false,
                'error' => (string)($response['error'] ?? 'Cloudflare GraphQL API вернул ошибку.'),
                'report' => [
                    'operation' => 'fetch_graphql_analytics',
                    'status' => 'error',
                    'zone_id' => $this->maskSecret($zoneId, 6),
                    'period' => (string)($settings['stats_period'] ?? '24h'),
                    'http_status' => (int)($response['status'] ?? 0),
                    'timestamp' => date('Y-m-d H:i:s')
                ]
            ];
        }

        $data = (array)($response['data'] ?? []);
        $zones = (array)($data['viewer']['zones'] ?? []);
        $zone = is_array($zones[0] ?? null) ? (array)$zones[0] : [];
        if (empty($zone)) {
            return [
                'success' => false,
                'error' => 'GraphQL Analytics не нашла зону по указанному Zone ID.',
                'report' => ['operation' => 'fetch_graphql_analytics', 'status' => 'zone_not_found', 'zone_id' => $this->maskSecret($zoneId, 6), 'timestamp' => date('Y-m-d H:i:s')]
            ];
        }

        $series = [];
        $totalRequests = 0;
        $totalCached = 0;
        $totalBytes = 0;
        $totalCachedBytes = 0;
        $totalThreats = 0;
        foreach ((array)($zone['httpRequests1hGroups'] ?? []) as $row) {
            $row = (array)$row;
            $dimensions = (array)($row['dimensions'] ?? []);
            $sum = (array)($row['sum'] ?? []);
            $datetime = (string)($dimensions['datetime'] ?? '');
            $requests = (int)($sum['requests'] ?? 0);
            $cached = (int)($sum['cachedRequests'] ?? 0);
            $bytes = (int)($sum['bytes'] ?? 0);
            $cachedBytes = (int)($sum['cachedBytes'] ?? 0);
            $threats = (int)($sum['threats'] ?? 0);
            $totalRequests += $requests;
            $totalCached += $cached;
            $totalBytes += $bytes;
            $totalCachedBytes += $cachedBytes;
            $totalThreats += $threats;
            $series[] = [
                'label' => $datetime !== '' ? gmdate('d.m H:i', strtotime($datetime)) : '',
                'requests' => $requests,
                'cached' => $cached,
                'bytes' => $bytes,
                'cached_bytes' => $cachedBytes,
                'threats' => $threats,
            ];
        }

        $analytics = [
            'date' => date('Y-m-d H:i:s'),
            'period' => (string)($settings['stats_period'] ?? '24h'),
            'source' => 'Cloudflare GraphQL API',
            'zone_id' => $this->maskSecret($zoneId, 6),
            'totals' => [
                'requests' => $totalRequests,
                'cached_requests' => $totalCached,
                'cache_ratio' => $totalRequests > 0 ? round(($totalCached / $totalRequests) * 100, 2) : 0,
                'bytes' => $totalBytes,
                'bytes_human' => $this->formatBytes($totalBytes),
                'cached_bytes' => $totalCachedBytes,
                'cached_bytes_human' => $this->formatBytes($totalCachedBytes),
                'threats' => $totalThreats,
            ],
            'series' => array_slice($series, -240),
            'top_paths' => $this->normalizeGraphqlDimensionRows((array)($zone['topPaths'] ?? []), 'clientRequestPath', 'path'),
            'countries' => $this->normalizeGraphqlDimensionRows((array)($zone['countries'] ?? []), 'clientCountryName', 'country'),
            'statuses' => $this->normalizeGraphqlDimensionRows((array)($zone['statuses'] ?? []), 'edgeResponseStatus', 'status'),
            'cache_statuses' => $this->normalizeGraphqlDimensionRows((array)($zone['cache'] ?? []), 'cacheStatus', 'status'),
        ];

        return [
            'success' => true,
            'analytics' => $analytics,
            'report' => [
                'operation' => 'fetch_graphql_analytics',
                'status' => 'ok',
                'period' => $analytics['period'],
                'requests' => $totalRequests,
                'cached_requests' => $totalCached,
                'top_paths' => count($analytics['top_paths']),
                'countries' => count($analytics['countries']),
                'statuses' => count($analytics['statuses']),
                'timestamp' => date('Y-m-d H:i:s')
            ]
        ];
    }

    private function cloudflareGraphqlRequest(array $settings, string $query, array $variables = []): array {
        $token = trim((string)($settings['api_token'] ?? ''));
        if ($token === '') {
            return ['success' => false, 'error' => 'API Token Cloudflare не задан.'];
        }
        $payload = json_encode(['query' => $query, 'variables' => $variables], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $http = $this->httpRequest(
            'https://api.cloudflare.com/client/v4/graphql',
            'POST',
            [
                'Authorization: Bearer ' . $token,
                'Content-Type: application/json',
                'Accept: application/json',
            ],
            $payload,
            25
        );
        if (empty($http['success'])) {
            return ['success' => false, 'error' => (string)($http['error'] ?? 'Ошибка HTTP запроса к Cloudflare GraphQL.'), 'status' => (int)($http['status'] ?? 0)];
        }
        $decoded = json_decode((string)($http['body'] ?? ''), true);
        if (!is_array($decoded)) {
            return ['success' => false, 'error' => 'Cloudflare GraphQL вернул некорректный JSON ответ.', 'status' => (int)($http['status'] ?? 0)];
        }
        if (!empty($decoded['errors'])) {
            $errors = [];
            foreach ((array)$decoded['errors'] as $item) {
                if (is_array($item)) {
                    $errors[] = trim((string)($item['message'] ?? 'GraphQL error'));
                }
            }
            return ['success' => false, 'error' => implode('; ', array_filter($errors)) ?: 'Cloudflare GraphQL API вернул ошибку.', 'status' => (int)($http['status'] ?? 0)];
        }
        return ['success' => true, 'data' => (array)($decoded['data'] ?? []), 'status' => (int)($http['status'] ?? 0)];
    }

    private function normalizeGraphqlDimensionRows(array $rows, string $dimensionKey, string $labelKey): array {
        $out = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $dimensions = (array)($row['dimensions'] ?? []);
            $sum = (array)($row['sum'] ?? []);
            $label = (string)($dimensions[$dimensionKey] ?? '');
            if ($label === '') {
                $label = '—';
            }
            $bytes = (int)($sum['bytes'] ?? 0);
            $out[] = [
                $labelKey => $label,
                'requests' => (int)($sum['requests'] ?? 0),
                'bytes' => $bytes,
                'bytes_human' => $bytes > 0 ? $this->formatBytes($bytes) : '—',
                'threats' => (int)($sum['threats'] ?? 0),
            ];
        }
        return array_slice($out, 0, 20);
    }

    private function readCloudflareGraphqlAnalytics(): array {
        $path = $this->cloudflareRuntimePath('cloudflare_graphql_analytics.json');
        $decoded = json_decode((string)@file_get_contents($path), true);
        return is_array($decoded) ? $decoded : [];
    }

    private function writeCloudflareGraphqlAnalytics(array $analytics): bool {
        $path = $this->cloudflareRuntimePath('cloudflare_graphql_analytics.json');
        $dir = dirname($path);
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        return @file_put_contents($path, json_encode($analytics, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT), LOCK_EX) !== false;
    }

    private function cloudflareCheckTurnstileSettings(array $settings): array {
        $enabled = !empty($settings['turnstile_enabled']);
        $siteKey = trim((string)($settings['turnstile_site_key'] ?? ''));
        $secretKey = trim((string)($settings['turnstile_secret_key'] ?? ''));
        $scopes = [];
        foreach (['turnstile_admin_login' => 'admin_login', 'turnstile_login' => 'login', 'turnstile_register' => 'register', 'turnstile_comments' => 'comments'] as $flag => $label) {
            if (!empty($settings[$flag])) {
                $scopes[] = $label;
            }
        }
        $report = [
            'operation' => 'check_turnstile',
            'enabled' => $enabled ? 'yes' : 'no',
            'site_key' => $this->maskSecret($siteKey, 6),
            'secret_key' => $this->maskSecret($secretKey, 4),
            'scopes' => $scopes,
            'timestamp' => date('Y-m-d H:i:s')
        ];
        if (!$enabled) {
            $report['status'] = 'disabled';
            return ['success' => true, 'report' => $report];
        }
        if ($siteKey === '' || $secretKey === '') {
            $report['status'] = 'missing_keys';
            return ['success' => false, 'error' => 'Для Turnstile нужны Site Key и Secret Key.', 'report' => $report];
        }
        if (empty($scopes)) {
            $report['status'] = 'no_scopes';
            return ['success' => false, 'error' => 'Выберите хотя бы одну форму для защиты Turnstile.', 'report' => $report];
        }
        $report['status'] = 'ok';
        return ['success' => true, 'report' => $report];
    }

    private function flashCloudflare(string $message, string $error = '', array $report = []): void {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return;
        }
        $_SESSION['cloudflare_flash'] = [
            'message' => $message,
            'error' => $error,
            'report' => $this->sanitizeCloudflareReport($report),
        ];
    }

    private function pullCloudflareFlash(): array {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return [];
        }
        $flash = $_SESSION['cloudflare_flash'] ?? [];
        unset($_SESSION['cloudflare_flash']);
        return is_array($flash) ? $flash : [];
    }

    private function redirectCloudflare(): void {
        header('Location: ?page=integrations&action=cloudflare', true, 303);
        exit;
    }

    private function generateOperationKey(): string {
        try {
            return bin2hex(random_bytes(16));
        } catch (\Throwable $e) {
            return hash('sha256', microtime(true) . mt_rand());
        }
    }

    private function consumeOperationKey(string $key, string $action): bool {
        $key = preg_replace('/[^a-f0-9]/i', '', $key);
        if ($key === '') {
            return true;
        }

        $path = $this->cloudflareRuntimePath('cloudflare_operation_keys.json');
        $items = $this->readJsonMap($path);
        $now = time();
        foreach ($items as $knownKey => $meta) {
            $ts = is_array($meta) ? (int)($meta['ts'] ?? 0) : 0;
            if ($ts > 0 && ($now - $ts) > 86400) {
                unset($items[$knownKey]);
            }
        }

        if (isset($items[$key])) {
            $this->writeJsonMap($path, $items);
            return false;
        }

        $items[$key] = [
            'action' => $action,
            'ts' => $now,
            'date' => date('Y-m-d H:i:s'),
        ];
        $this->writeJsonMap($path, $items);
        return true;
    }

    private function readCloudflareHistory(): array {
        $path = $this->cloudflareRuntimePath('cloudflare_history.json');
        $items = $this->readJsonList($path);
        return array_slice($items, 0, 100);
    }

    private function recordCloudflareHistory(string $operation, bool $success, array $report = [], string $error = ''): void {
        $path = $this->cloudflareRuntimePath('cloudflare_history.json');
        $items = $this->readJsonList($path);
        array_unshift($items, [
            'id' => substr(hash('sha256', microtime(true) . $operation . mt_rand()), 0, 12),
            'date' => date('Y-m-d H:i:s'),
            'user' => $this->currentAdminLabel(),
            'operation' => $operation,
            'success' => $success,
            'status' => $success ? 'ok' : 'error',
            'error' => $this->redactSecrets($error),
            'report' => $this->sanitizeCloudflareReport($report),
        ]);
        $items = array_slice($items, 0, 100);
        $this->writeJsonList($path, $items);
    }

    private function currentAdminLabel(): string {
        $user = is_array($_SESSION['admin_user'] ?? null) ? (array)$_SESSION['admin_user'] : [];
        $name = trim((string)($user['username'] ?? $user['name'] ?? $user['email'] ?? ''));
        if ($name !== '') {
            return $name;
        }
        $id = (int)($user['id'] ?? 0);
        return $id > 0 ? ('admin#' . $id) : 'admin';
    }

    private function sanitizeCloudflareReport(array $report): array {
        $safe = [];
        foreach ($report as $key => $value) {
            $keyString = (string)$key;
            if (preg_match('/token|secret|authorization|key/i', $keyString)) {
                $safe[$keyString] = $this->maskSecret((string)$value);
                continue;
            }
            if (is_array($value)) {
                $safe[$keyString] = $this->sanitizeCloudflareReport($value);
            } else {
                $safe[$keyString] = $this->redactSecrets((string)$value);
            }
        }
        return $safe;
    }

    private function maskSecret(string $value, int $tail = 4): string {
        $value = trim($value);
        if ($value === '') {
            return '—';
        }
        $tail = max(2, min(12, $tail));
        $suffix = mb_substr($value, -$tail);
        return '••••' . $suffix;
    }

    private function redactSecrets(string $value): string {
        if ($value === '') {
            return '';
        }
        $value = preg_replace('/Bearer\s+[A-Za-z0-9_\-.]+/i', 'Bearer ••••', $value) ?? $value;
        $value = preg_replace('/([A-Za-z0-9_\-]{18,}\.[A-Za-z0-9_\-.]{8,})/', '••••', $value) ?? $value;
        return $value;
    }

    private function cloudflareRuntimePath(string $file): string {
        $dir = $this->dataDir . '/runtime';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        return $dir . '/' . $file;
    }

    private function readJsonList(string $path): array {
        if (!is_file($path)) {
            return [];
        }
        $decoded = json_decode((string)@file_get_contents($path), true);
        return is_array($decoded) ? array_values($decoded) : [];
    }

    private function writeJsonList(string $path, array $items): bool {
        $dir = dirname($path);
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        return @file_put_contents($path, json_encode(array_values($items), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT), LOCK_EX) !== false;
    }

    private function readJsonMap(string $path): array {
        if (!is_file($path)) {
            return [];
        }
        $decoded = json_decode((string)@file_get_contents($path), true);
        return is_array($decoded) ? $decoded : [];
    }

    private function writeJsonMap(string $path, array $items): bool {
        $dir = dirname($path);
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        return @file_put_contents($path, json_encode($items, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT), LOCK_EX) !== false;
    }

}
