<?php
$cloudflareEnabled = !empty($cloudflareEnabled);
$cloudflareSettings = is_array($cloudflareSettings ?? null) ? $cloudflareSettings : [];
$cloudflareStats = is_array($cloudflareStats ?? null) ? $cloudflareStats : [];
$cloudflareZone = is_array($cloudflareZone ?? null) ? $cloudflareZone : [];
$cloudflareChart = is_array($cloudflareChart ?? null) ? $cloudflareChart : ['labels' => [], 'requests' => [], 'cached' => []];
$cloudflareLastActionReport = is_array($cloudflareLastActionReport ?? null) ? $cloudflareLastActionReport : [];
$cloudflareHistory = is_array($cloudflareHistory ?? null) ? $cloudflareHistory : [];
$cloudflareGraphqlAnalytics = is_array($cloudflareGraphqlAnalytics ?? null) ? $cloudflareGraphqlAnalytics : [];
$cloudflareSecuritySettings = is_array($cloudflareSecuritySettings ?? null) ? $cloudflareSecuritySettings : [];
$cloudflareSecurityProfiles = is_array($cloudflareSecurityProfiles ?? null) ? $cloudflareSecurityProfiles : [];
$cloudflareOperationKey = (string)($cloudflareOperationKey ?? '');
$cloudflareTokenMask = (string)($cloudflareTokenMask ?? '—');
$cloudflareTurnstileSecretMask = (string)($cloudflareTurnstileSecretMask ?? '—');
$message = (string)($message ?? '');
$error = (string)($error ?? '');
?>

<?php if ($error !== ''): ?>
<div class="alert alert-error"><?= htmlspecialchars($error) ?></div>
<?php endif; ?>

<?php if ($message !== ''): ?>
<div class="alert alert-success"><?= htmlspecialchars($message) ?></div>
<?php endif; ?>

<div class="card" style="margin-bottom:14px;">
    <div class="card-header">
        <h3>CDN Security Center</h3>
            <p class="cf-head-note">Cloudflare CDN, умная очистка кеша, базовая безопасность и контроль операций без повторов при F5.</p>
    </div>
    <div class="card-body">
        <form method="post" style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">
            <input type="hidden" name="modules_action" value="toggle_module">
            <input type="hidden" name="cf_operation_key" value="<?= htmlspecialchars($cloudflareOperationKey) ?>">
            <input type="hidden" name="module_key" value="cloudflare_cdn">
            <input type="hidden" name="enabled" value="<?= $cloudflareEnabled ? '0' : '1' ?>">
            <button type="submit" class="btn <?= $cloudflareEnabled ? 'btn-danger' : 'btn-success' ?>">
                <?= $cloudflareEnabled ? 'Отключить модуль' : 'Включить модуль' ?>
            </button>
            <span class="badge <?= $cloudflareEnabled ? 'badge-success' : 'badge-secondary' ?>">
                <?= $cloudflareEnabled ? 'Активен' : 'Отключен' ?>
            </span>
        </form>
    </div>
</div>

<div class="cf-grid">
    <section class="card">
        <div class="card-header">
            <h3>Подключение и безопасные действия</h3>
        </div>
        <div class="card-body">
            <form method="post">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">
                <input type="hidden" name="cf_operation_key" value="<?= htmlspecialchars($cloudflareOperationKey) ?>">

                <div class="form-group">
                    <label>API Token Cloudflare</label>
                    <input type="password" name="api_token" class="form-control" autocomplete="off" value="" placeholder="<?= htmlspecialchars($cloudflareTokenMask !== '—' ? 'Токен сохранён: ' . $cloudflareTokenMask : 'Вставьте Cloudflare API Token') ?>">
                    <p class="cf-note">После сохранения токен не выводится в HTML. Оставьте поле пустым, чтобы не менять текущий токен.</p>
                </div>
                <div class="form-grid">
                    <div class="form-group">
                        <label>Zone ID</label>
                        <input type="text" name="zone_id" class="form-control" value="<?= htmlspecialchars((string)($cloudflareSettings['zone_id'] ?? '')) ?>">
                    </div>
                    <div class="form-group">
                        <label>Account ID (опционально)</label>
                        <input type="text" name="account_id" class="form-control" value="<?= htmlspecialchars((string)($cloudflareSettings['account_id'] ?? '')) ?>">
                    </div>
                    <div class="form-group">
                        <label>Период статистики</label>
                        <?php $period = (string)($cloudflareSettings['stats_period'] ?? '24h'); ?>
                        <select name="stats_period" class="form-control">
                            <option value="24h" <?= $period === '24h' ? 'selected' : '' ?>>Последние 24 часа</option>
                            <option value="7d" <?= $period === '7d' ? 'selected' : '' ?>>Последние 7 дней</option>
                            <option value="30d" <?= $period === '30d' ? 'selected' : '' ?>>Последние 30 дней</option>
                        </select>
                    </div>
                </div>

                <div class="cf-auto-box">
                    <h4>Автоочистка от CMS-событий</h4>
                    <label class="cf-check"><input type="checkbox" name="auto_purge_enabled" value="1" <?= !empty($cloudflareSettings['auto_purge_enabled']) ? 'checked' : '' ?>> Включить автоматическую точечную очистку</label>
                    <label class="cf-check"><input type="checkbox" name="auto_purge_posts" value="1" <?= !empty($cloudflareSettings['auto_purge_posts']) ? 'checked' : '' ?>> После сохранения, публикации или удаления публикаций</label>
                    <label class="cf-check"><input type="checkbox" name="auto_purge_sitemap" value="1" <?= !empty($cloudflareSettings['auto_purge_sitemap']) ? 'checked' : '' ?>> После генерации sitemap/robots/RSS-набора</label>
                    <label class="cf-check"><input type="checkbox" name="auto_purge_update_center" value="1" <?= !empty($cloudflareSettings['auto_purge_update_center']) ? 'checked' : '' ?>> После установки обновления через Update Center</label>
                    <label class="cf-check"><input type="checkbox" name="auto_warm_enabled" value="1" <?= !empty($cloudflareSettings['auto_warm_enabled']) ? 'checked' : '' ?>> После автоочистки мягко прогревать первые URL</label>
                    <label class="cf-check"><input type="checkbox" name="graphql_enabled" value="1" <?= !empty($cloudflareSettings['graphql_enabled']) ? 'checked' : '' ?>> Включить расширенную GraphQL-аналитику</label>
                    <p class="cf-note">Автоочистка не использует аварийный purge everything: очищаются только главная, sitemap, robots, RSS, изменённая публикация, категория и публичные CSS/JS/медиа после обновления. GraphQL-аналитика загружается только по кнопке, чтобы не тормозить админку.</p>
                </div>

                <div class="cf-turnstile-box">
                    <h4>Cloudflare Turnstile</h4>
                    <p class="cf-note">Защита форм без Google reCAPTCHA. Secret Key не выводится в HTML: оставьте поле пустым, чтобы не менять сохранённый ключ.</p>
                    <label class="cf-check"><input type="checkbox" name="turnstile_enabled" value="1" <?= !empty($cloudflareSettings['turnstile_enabled']) ? 'checked' : '' ?>> Включить Turnstile</label>
                    <div class="form-grid cf-turnstile-grid">
                        <div class="form-group">
                            <label>Site Key</label>
                            <input type="text" name="turnstile_site_key" class="form-control" value="<?= htmlspecialchars((string)($cloudflareSettings['turnstile_site_key'] ?? '')) ?>" autocomplete="off">
                        </div>
                        <div class="form-group">
                            <label>Secret Key</label>
                            <input type="password" name="turnstile_secret_key" class="form-control" value="" autocomplete="off" placeholder="<?= htmlspecialchars($cloudflareTurnstileSecretMask !== '—' ? 'Ключ сохранён: ' . $cloudflareTurnstileSecretMask : 'Вставьте Turnstile Secret Key') ?>">
                        </div>
                        <div class="form-group">
                            <label>Тема виджета</label>
                            <?php $turnstileTheme = (string)($cloudflareSettings['turnstile_theme'] ?? 'auto'); ?>
                            <select name="turnstile_theme" class="form-control">
                                <option value="auto" <?= $turnstileTheme === 'auto' ? 'selected' : '' ?>>Авто</option>
                                <option value="light" <?= $turnstileTheme === 'light' ? 'selected' : '' ?>>Светлая</option>
                                <option value="dark" <?= $turnstileTheme === 'dark' ? 'selected' : '' ?>>Тёмная</option>
                            </select>
                        </div>
                    </div>
                    <div class="cf-turnstile-scopes">
                        <label class="cf-check"><input type="checkbox" name="turnstile_admin_login" value="1" <?= !empty($cloudflareSettings['turnstile_admin_login']) ? 'checked' : '' ?>> Вход в админку</label>
                        <label class="cf-check"><input type="checkbox" name="turnstile_login" value="1" <?= !empty($cloudflareSettings['turnstile_login']) ? 'checked' : '' ?>> Вход на сайте</label>
                        <label class="cf-check"><input type="checkbox" name="turnstile_register" value="1" <?= !empty($cloudflareSettings['turnstile_register']) ? 'checked' : '' ?>> Регистрация</label>
                        <label class="cf-check"><input type="checkbox" name="turnstile_comments" value="1" <?= !empty($cloudflareSettings['turnstile_comments']) ? 'checked' : '' ?>> Комментарии гостей</label>
                    </div>
                </div>

                <div class="form-actions cf-settings-actions">
                    <button type="submit" name="modules_action" value="save_cloudflare_settings" class="btn btn-secondary">Сохранить настройки</button>
                    <button type="submit" name="modules_action" value="cloudflare_test_connection" class="btn btn-primary">Проверить подключение</button>
                    <button type="submit" name="modules_action" value="cloudflare_fetch_stats" class="btn btn-primary">Обновить статистику</button>
                    <button type="submit" name="modules_action" value="cloudflare_fetch_graphql_analytics" class="btn btn-primary">Обновить GraphQL</button>
                    <button type="submit" name="modules_action" value="cloudflare_check_turnstile_settings" class="btn btn-secondary">Проверить Turnstile</button>
                </div>
            </form>

            <?php if (!empty($cloudflareLastActionReport)): ?>
            <div class="cf-report">
                <h4>Последняя операция</h4>
                <ul>
                    <?php foreach ($cloudflareLastActionReport as $reportKey => $reportValue): ?>
                    <li>
                        <strong><?= htmlspecialchars((string)$reportKey) ?>:</strong>
                        <?php if (is_array($reportValue)): ?>
                            <?= htmlspecialchars((string)json_encode($reportValue, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?>
                        <?php else: ?>
                            <?= htmlspecialchars((string)$reportValue) ?>
                        <?php endif; ?>
                    </li>
                    <?php endforeach; ?>
                </ul>
            </div>
            <?php endif; ?>
        </div>
    </section>

    <section class="card">
        <div class="card-header">
            <h3>Обзор Cloudflare</h3>
        </div>
        <div class="card-body">
            <div class="cf-cards">
                <div class="cf-metric"><span>Запросы</span><strong><?= number_format((int)($cloudflareStats['requests_all'] ?? 0), 0, '.', ' ') ?></strong></div>
                <div class="cf-metric"><span>Кешировано</span><strong><?= number_format((int)($cloudflareStats['requests_cached'] ?? 0), 0, '.', ' ') ?></strong></div>
                <div class="cf-metric"><span>Hit ratio</span><strong><?= htmlspecialchars((string)($cloudflareStats['cached_ratio'] ?? '0')) ?>%</strong></div>
                <div class="cf-metric"><span>Трафик</span><strong><?= htmlspecialchars((string)($cloudflareStats['bandwidth_all_human'] ?? '0 B')) ?></strong></div>
                <div class="cf-metric"><span>Кеш трафик</span><strong><?= htmlspecialchars((string)($cloudflareStats['bandwidth_cached_human'] ?? '0 B')) ?></strong></div>
                <div class="cf-metric"><span>Угрозы</span><strong><?= number_format((int)($cloudflareStats['threats_blocked'] ?? 0), 0, '.', ' ') ?></strong></div>
            </div>

            <div class="cf-zone">
                <div><strong>Зона:</strong> <?= htmlspecialchars((string)($cloudflareZone['name'] ?? '—')) ?></div>
                <div><strong>Статус:</strong> <?= htmlspecialchars((string)($cloudflareZone['status'] ?? '—')) ?></div>
                <div><strong>Тариф:</strong> <?= htmlspecialchars((string)($cloudflareZone['plan'] ?? '—')) ?></div>
                <div><strong>CDN:</strong> <?= htmlspecialchars((string)($cloudflareStats['cdn_provider'] ?? 'Cloudflare')) ?></div>
            </div>

            <div class="cf-chart-wrap">
                <canvas id="cloudflareChart" height="140"></canvas>
            </div>
            <p class="cf-note">
                Интерактивный график показывает всплески общего трафика и кешированных запросов.
            </p>
        </div>
    </section>
</div>

<section class="card cf-smart-cache-card">
    <div class="card-header">
        <h3>Умная очистка и прогрев кеша</h3>
        <p class="cf-head-note">Сначала используйте точечную очистку. Полная очистка всей зоны оставлена только как аварийный режим.</p>
    </div>
    <div class="card-body">
        <div class="cf-cache-grid">
            <form method="post" class="cf-cache-box">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">
                <input type="hidden" name="cf_operation_key" value="<?= htmlspecialchars($cloudflareOperationKey) ?>">
                <h4>Очистить конкретные URL</h4>
                <p class="cf-note">Подходит после правки одной статьи, страницы или картинки. Можно вводить относительные пути.</p>
                <textarea name="purge_urls" class="form-control cf-textarea" placeholder="/&#10;/sitemap.xml&#10;/news/example"><?= htmlspecialchars((string)($cloudflareSettings['purge_urls'] ?? '')) ?></textarea>
                <button type="submit" name="modules_action" value="cloudflare_purge_urls" class="btn btn-primary">Очистить эти URL</button>
            </form>

            <form method="post" class="cf-cache-box">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">
                <input type="hidden" name="cf_operation_key" value="<?= htmlspecialchars($cloudflareOperationKey) ?>">
                <h4>Главная + sitemap + robots + RSS</h4>
                <p class="cf-note">Безопасный системный набор после публикаций и правок структуры сайта.</p>
                <div class="cf-mini-list">/ · /sitemap.xml · /robots.txt · /rss.xml · /feed.xml · /rss</div>
                <button type="submit" name="modules_action" value="cloudflare_purge_core_urls" class="btn btn-success">Очистить системные URL</button>
            </form>

            <form method="post" class="cf-cache-box">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">
                <input type="hidden" name="cf_operation_key" value="<?= htmlspecialchars($cloudflareOperationKey) ?>">
                <h4>Очистить по префиксам</h4>
                <p class="cf-note">Например раздел новостей или папку медиа. Если тариф/права Cloudflare не поддерживают prefix purge, модуль покажет ошибку.</p>
                <textarea name="purge_prefixes" class="form-control cf-textarea" placeholder="/category/news/&#10;/uploads/2026/"><?= htmlspecialchars((string)($cloudflareSettings['purge_prefixes'] ?? '')) ?></textarea>
                <button type="submit" name="modules_action" value="cloudflare_purge_prefixes" class="btn btn-secondary">Очистить префиксы</button>
            </form>

            <form method="post" class="cf-cache-box">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">
                <input type="hidden" name="cf_operation_key" value="<?= htmlspecialchars($cloudflareOperationKey) ?>">
                <h4>Прогреть кеш</h4>
                <p class="cf-note">Модуль прогреет главную, sitemap, robots, RSS, последние публикации и URL ниже. Админка, login, preview и URL с query не прогреваются.</p>
                <textarea name="warmup_urls" class="form-control cf-textarea" placeholder="/&#10;/sitemap.xml&#10;/category/news"><?= htmlspecialchars((string)($cloudflareSettings['warmup_urls'] ?? '')) ?></textarea>
                <button type="submit" name="modules_action" value="cloudflare_warm_cache" class="btn btn-success">Прогреть кеш</button>
            </form>
        </div>

        <form method="post" class="cf-danger-zone">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">
            <input type="hidden" name="cf_operation_key" value="<?= htmlspecialchars($cloudflareOperationKey) ?>">
            <div>
                <strong>Опасное действие</strong>
                <p class="cf-note">Используйте только если точечной очистки недостаточно: после крупной смены шаблона, массового обновления или аварии кеша.</p>
            </div>
            <button type="submit" name="modules_action" value="cloudflare_purge_cache" class="btn btn-danger cf-danger" onclick="return confirm('Аварийно очистить весь кеш Cloudflare для всей зоны? Используйте только если точечной очистки недостаточно.');">Аварийно очистить весь кеш</button>
        </form>
    </div>
</section>



<section class="card cf-graphql-card">
    <div class="card-header">
        <h3>Расширенная аналитика GraphQL</h3>
        <p class="cf-head-note">Top URL, страны, HTTP-коды и cache status загружаются вручную через Cloudflare GraphQL API. Если API или тариф не даст данные, базовая статистика выше продолжит работать.</p>
    </div>
    <div class="card-body">
        <div class="cf-graphql-head">
            <div>
                <strong>Последнее обновление:</strong>
                <?= htmlspecialchars((string)($cloudflareGraphqlAnalytics['date'] ?? 'ещё не загружалась')) ?>
                <?php if (!empty($cloudflareGraphqlAnalytics['source'])): ?>
                    <span class="cf-muted">· <?= htmlspecialchars((string)$cloudflareGraphqlAnalytics['source']) ?></span>
                <?php endif; ?>
            </div>
            <form method="post" class="cf-inline-form">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">
                <input type="hidden" name="cf_operation_key" value="<?= htmlspecialchars($cloudflareOperationKey) ?>">
                <button type="submit" name="modules_action" value="cloudflare_fetch_graphql_analytics" class="btn btn-primary">Обновить GraphQL-аналитику</button>
            </form>
        </div>

        <?php $gTotals = is_array($cloudflareGraphqlAnalytics['totals'] ?? null) ? (array)$cloudflareGraphqlAnalytics['totals'] : []; ?>
        <?php if (empty($cloudflareGraphqlAnalytics)): ?>
            <p class="cf-note">Данные ещё не загружались. Нажмите «Обновить GraphQL-аналитику». Нужны API Token и Zone ID; Account ID можно оставить сохранённым для дальнейших расширений.</p>
        <?php else: ?>
            <div class="cf-graphql-metrics">
                <div class="cf-metric"><span>GraphQL запросы</span><strong><?= number_format((int)($gTotals['requests'] ?? 0), 0, '.', ' ') ?></strong></div>
                <div class="cf-metric"><span>GraphQL кеш</span><strong><?= number_format((int)($gTotals['cached_requests'] ?? 0), 0, '.', ' ') ?></strong></div>
                <div class="cf-metric"><span>GraphQL hit ratio</span><strong><?= htmlspecialchars((string)($gTotals['cache_ratio'] ?? '0')) ?>%</strong></div>
                <div class="cf-metric"><span>GraphQL трафик</span><strong><?= htmlspecialchars((string)($gTotals['bytes_human'] ?? '0 B')) ?></strong></div>
                <div class="cf-metric"><span>GraphQL кеш трафик</span><strong><?= htmlspecialchars((string)($gTotals['cached_bytes_human'] ?? '0 B')) ?></strong></div>
                <div class="cf-metric"><span>GraphQL угрозы</span><strong><?= number_format((int)($gTotals['threats'] ?? 0), 0, '.', ' ') ?></strong></div>
            </div>

            <div class="cf-graphql-tables">
                <?php
                $graphqlTables = [
                    'top_paths' => ['title' => 'Top URL', 'label' => 'path'],
                    'countries' => ['title' => 'Страны', 'label' => 'country'],
                    'statuses' => ['title' => 'HTTP-коды', 'label' => 'status'],
                    'cache_statuses' => ['title' => 'Cache status', 'label' => 'status'],
                ];
                ?>
                <?php foreach ($graphqlTables as $tableKey => $tableMeta): ?>
                    <?php $rows = is_array($cloudflareGraphqlAnalytics[$tableKey] ?? null) ? (array)$cloudflareGraphqlAnalytics[$tableKey] : []; ?>
                    <div class="cf-graphql-table-card">
                        <h4><?= htmlspecialchars((string)$tableMeta['title']) ?></h4>
                        <?php if (empty($rows)): ?>
                            <p class="cf-note">Нет данных.</p>
                        <?php else: ?>
                            <table class="cf-compact-table">
                                <thead><tr><th>Значение</th><th>Запросы</th><th>Трафик</th><th>Угрозы</th></tr></thead>
                                <tbody>
                                <?php foreach (array_slice($rows, 0, 10) as $row): ?>
                                    <?php $row = is_array($row) ? $row : []; $labelKey = (string)$tableMeta['label']; ?>
                                    <tr>
                                        <td><?= htmlspecialchars((string)($row[$labelKey] ?? '—')) ?></td>
                                        <td><?= number_format((int)($row['requests'] ?? 0), 0, '.', ' ') ?></td>
                                        <td><?= htmlspecialchars((string)($row['bytes_human'] ?? '—')) ?></td>
                                        <td><?= number_format((int)($row['threats'] ?? 0), 0, '.', ' ') ?></td>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</section>

<section class="card cf-security-card">
    <div class="card-header">
        <h3>Security Profiles</h3>
        <p class="cf-head-note">Готовые профили Cloudflare для безопасного сайта, атаки и разработки. Профили меняют только базовые zone settings: HTTPS, browser check, security level и development mode.</p>
    </div>
    <div class="card-body">
        <?php $activeProfile = (string)($cloudflareSettings['security_profile'] ?? 'standard'); ?>
        <div class="cf-security-status">
            <div>
                <strong>Активный профиль в CMS:</strong>
                <?= htmlspecialchars((string)($cloudflareSecurityProfiles[$activeProfile]['title'] ?? $activeProfile)) ?>
                <?php if (!empty($cloudflareSettings['security_profile_last_applied'])): ?>
                    <span class="cf-muted">· применён <?= htmlspecialchars((string)$cloudflareSettings['security_profile_last_applied']) ?></span>
                <?php endif; ?>
            </div>
            <form method="post" class="cf-inline-form">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">
                <input type="hidden" name="cf_operation_key" value="<?= htmlspecialchars($cloudflareOperationKey) ?>">
                <button type="submit" name="modules_action" value="cloudflare_refresh_security_settings" class="btn btn-secondary">Обновить security status</button>
            </form>
        </div>

        <div class="cf-profile-grid">
            <?php foreach ($cloudflareSecurityProfiles as $profileKey => $profile): ?>
                <?php
                $profileTitle = (string)($profile['title'] ?? $profileKey);
                $profileNote = (string)($profile['note'] ?? '');
                $isActiveProfile = $profileKey === $activeProfile;
                $isDanger = !empty($profile['danger']);
                $isWarning = !empty($profile['warning']);
                $buttonClass = $isDanger ? 'btn-danger' : ($isWarning ? 'btn-secondary' : 'btn-primary');
                $confirmText = $isDanger
                    ? 'Включить профиль Атака? Он может показывать посетителям проверочную страницу Cloudflare.'
                    : ($isWarning ? 'Включить профиль Разработка? Он включает Development Mode и может снизить эффективность кеша.' : '');
                ?>
                <form method="post" class="cf-profile-card <?= $isActiveProfile ? 'is-active' : '' ?> <?= $isDanger ? 'is-danger' : '' ?>">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">
                    <input type="hidden" name="cf_operation_key" value="<?= htmlspecialchars($cloudflareOperationKey) ?>">
                    <input type="hidden" name="security_profile" value="<?= htmlspecialchars((string)$profileKey) ?>">
                    <div class="cf-profile-head">
                        <h4><?= htmlspecialchars($profileTitle) ?></h4>
                        <?php if ($isActiveProfile): ?><span class="badge badge-success">текущий</span><?php endif; ?>
                    </div>
                    <p class="cf-note"><?= htmlspecialchars($profileNote) ?></p>
                    <?php if (!empty($profile['settings']) && is_array($profile['settings'])): ?>
                        <ul class="cf-profile-list">
                            <?php foreach ((array)$profile['settings'] as $settingId => $value): ?>
                                <li><span><?= htmlspecialchars((string)$settingId) ?></span><strong><?= htmlspecialchars((string)$value) ?></strong></li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                    <button type="submit" name="modules_action" value="cloudflare_apply_security_profile" class="btn <?= $buttonClass ?>" <?= $confirmText !== '' ? 'onclick="return confirm(\'' . htmlspecialchars($confirmText, ENT_QUOTES) . '\');"' : '' ?>>Применить профиль</button>
                </form>
            <?php endforeach; ?>
        </div>

        <div class="cf-security-current">
            <h4>Текущие настройки Cloudflare</h4>
            <?php $securityItems = is_array($cloudflareSecuritySettings['items'] ?? null) ? (array)$cloudflareSecuritySettings['items'] : []; ?>
            <?php if (empty($securityItems)): ?>
                <p class="cf-note">Нажмите «Обновить security status», чтобы подтянуть текущие настройки зоны. Данные не загружаются автоматически на каждом открытии страницы, чтобы не тормозить админку.</p>
            <?php else: ?>
                <p class="cf-note">Последнее обновление: <?= htmlspecialchars((string)($cloudflareSecuritySettings['date'] ?? '')) ?></p>
                <div class="cf-security-table-wrap">
                    <table class="cf-security-table">
                        <thead><tr><th>Параметр</th><th>Значение</th><th>Статус</th></tr></thead>
                        <tbody>
                        <?php foreach ($securityItems as $settingId => $item): ?>
                            <?php $item = is_array($item) ? $item : []; $ok = (string)($item['status'] ?? '') === 'ok'; ?>
                            <tr>
                                <td><?= htmlspecialchars((string)($item['label'] ?? $settingId)) ?></td>
                                <td><code><?= htmlspecialchars((string)($item['value'] ?? '—')) ?></code></td>
                                <td><span class="badge <?= $ok ? 'badge-success' : 'badge-danger' ?>"><?= $ok ? 'ok' : 'error' ?></span></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>
</section>

<section class="card cf-history-card">
    <div class="card-header">
        <h3>История операций CDN Security Center</h3>
    </div>
    <div class="card-body">
        <?php if (empty($cloudflareHistory)): ?>
            <p class="cf-note">История пока пустая. После сохранения, проверки, очистки кеша или прогрева здесь появятся последние операции.</p>
        <?php else: ?>
            <div class="cf-history-table-wrap">
                <table class="cf-history-table">
                    <thead>
                    <tr>
                        <th>Дата</th>
                        <th>Операция</th>
                        <th>Статус</th>
                        <th>Пользователь</th>
                        <th>Детали</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach (array_slice($cloudflareHistory, 0, 20) as $historyItem): ?>
                        <?php $ok = !empty($historyItem['success']); $report = is_array($historyItem['report'] ?? null) ? (array)$historyItem['report'] : []; ?>
                        <tr>
                            <td><?= htmlspecialchars((string)($historyItem['date'] ?? '')) ?></td>
                            <td><?= htmlspecialchars((string)($historyItem['operation'] ?? '')) ?></td>
                            <td><span class="badge <?= $ok ? 'badge-success' : 'badge-danger' ?>"><?= $ok ? 'ok' : 'error' ?></span></td>
                            <td><?= htmlspecialchars((string)($historyItem['user'] ?? 'admin')) ?></td>
                            <td><?= htmlspecialchars((string)json_encode($report, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</section>

<style>
.cf-grid {
    display: grid;
    grid-template-columns: 1.15fr 1fr;
    gap: 14px;
}
.cf-grid .form-grid {
    display: grid;
    grid-template-columns: repeat(3, minmax(140px, 1fr));
    gap: 10px;
}
.cf-grid .form-actions {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 8px;
    margin-top: 10px;
}
.cf-grid .form-actions .btn,
.cf-cache-box .btn,
.cf-danger-zone .btn {
    width: auto !important;
    max-width: 100%;
    min-width: 0;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    padding: 7px 12px;
    font-size: 0.82rem;
    line-height: 1.2;
    border-radius: 8px;
    white-space: nowrap;
}
.cf-grid .form-actions .btn {
    flex: 0 0 auto;
    min-width: 138px;
}

.cf-auto-box {
    margin-top: 12px;
    padding: 10px;
    border: 1px solid #dbe3f0;
    border-radius: 9px;
    background: #fbfdff;
}
.cf-auto-box h4 {
    margin: 0 0 8px;
    color: #24324a;
}
.cf-turnstile-box {
    margin-top: 12px;
    padding: 10px;
    border: 1px solid #dbe3f0;
    border-radius: 9px;
    background: #fbfdff;
}
.cf-turnstile-box h4 {
    margin: 0 0 8px;
    color: #24324a;
}
.cf-turnstile-scopes {
    display: grid;
    grid-template-columns: repeat(2, minmax(180px, 1fr));
    gap: 2px 12px;
}
.cf-check {
    display: flex;
    align-items: flex-start;
    gap: 7px;
    margin: 6px 0;
    color: #334155;
    font-size: 0.9em;
}
.cf-check input {
    margin-top: 2px;
    flex: 0 0 auto;
}

.cf-textarea {
    min-height: 110px;
    font-family: Consolas, Menlo, Monaco, monospace;
    font-size: 12px;
}
.cf-cards {
    display: grid;
    grid-template-columns: repeat(2, minmax(130px, 1fr));
    gap: 8px;
    margin-bottom: 10px;
}
.cf-metric {
    border: 1px solid #dbe3f0;
    border-radius: 8px;
    padding: 8px 10px;
    background: #f8fbff;
}
.cf-metric span {
    display: block;
    font-size: 0.82em;
    color: #6a7890;
}
.cf-metric strong {
    display: block;
    margin-top: 3px;
    font-size: 1.02em;
    color: #24324a;
}
.cf-zone {
    display: grid;
    gap: 6px;
    margin-bottom: 10px;
    font-size: 0.92em;
}
.cf-report {
    margin-top: 12px;
    padding: 10px;
    background: #f8fbff;
    border: 1px solid #dbe3f0;
    border-radius: 8px;
}
.cf-report h4 {
    margin: 0 0 8px;
}
.cf-report ul {
    margin: 0;
    padding-left: 16px;
}
.cf-report li {
    margin-bottom: 4px;
}
.cf-chart-wrap {
    padding: 10px;
    border: 1px solid #e1e7f1;
    border-radius: 8px;
    background: #fff;
}
.cf-note {
    margin: 8px 0 0;
    color: #5e6b7e;
    font-size: 0.88em;
}
.cf-head-note {
    margin: 4px 0 0;
    color: #647086;
    font-size: 0.9em;
}
.cf-danger {
    font-weight: 700;
}
.cf-smart-cache-card,
.cf-history-card {
    margin-top: 14px;
}
.cf-cache-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(240px, 1fr));
    gap: 12px;
}
.cf-cache-box {
    border: 1px solid #dbe3f0;
    border-radius: 10px;
    background: #fbfdff;
    padding: 12px;
    display: grid;
    gap: 8px;
}
.cf-cache-box h4 {
    margin: 0;
    color: #24324a;
}
.cf-cache-box .btn {
    justify-self: start;
}
.cf-mini-list {
    padding: 10px;
    background: #fff;
    border: 1px dashed #cbd6e8;
    border-radius: 8px;
    color: #4d5b70;
    font-size: 0.9em;
}
.cf-danger-zone {
    margin-top: 12px;
    padding: 12px;
    border: 1px solid #ffd0d0;
    border-radius: 10px;
    background: #fff8f8;
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
    flex-wrap: wrap;
}
.cf-history-table-wrap {
    overflow-x: auto;
}
.cf-history-table {
    width: 100%;
    border-collapse: collapse;
    font-size: 0.88em;
}
.cf-history-table th,
.cf-history-table td {
    border-bottom: 1px solid #e5ebf5;
    padding: 7px 8px;
    text-align: left;
    vertical-align: top;
}
.cf-history-table th {
    color: #4d5b70;
    background: #f8fbff;
}
.cf-history-table td:last-child {
    max-width: 520px;
    word-break: break-word;
}
.cf-graphql-card,
.cf-security-card {
    margin-top: 14px;
}
.cf-graphql-head {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 10px;
    flex-wrap: wrap;
    margin-bottom: 12px;
}
.cf-graphql-metrics {
    display: grid;
    grid-template-columns: repeat(3, minmax(130px, 1fr));
    gap: 8px;
    margin-bottom: 12px;
}
.cf-graphql-tables {
    display: grid;
    grid-template-columns: repeat(2, minmax(250px, 1fr));
    gap: 12px;
}
.cf-graphql-table-card {
    border: 1px solid #dbe3f0;
    border-radius: 10px;
    background: #fbfdff;
    padding: 10px;
    overflow: hidden;
}
.cf-graphql-table-card h4 {
    margin: 0 0 8px;
    color: #24324a;
}
.cf-compact-table {
    width: 100%;
    border-collapse: collapse;
    font-size: 0.84em;
}
.cf-compact-table th,
.cf-compact-table td {
    border-bottom: 1px solid #e5ebf5;
    padding: 6px 7px;
    text-align: left;
    vertical-align: top;
}
.cf-compact-table th {
    background: #f8fbff;
    color: #4d5b70;
}
.cf-compact-table td:first-child {
    max-width: 220px;
    word-break: break-word;
}
.cf-security-status {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 10px;
    flex-wrap: wrap;
    margin-bottom: 12px;
}
.cf-muted {
    color: #6b7280;
    font-size: 0.9em;
}
.cf-inline-form {
    margin: 0;
}
.cf-profile-grid {
    display: grid;
    grid-template-columns: repeat(4, minmax(170px, 1fr));
    gap: 12px;
}
.cf-profile-card {
    border: 1px solid #dbe3f0;
    border-radius: 10px;
    background: #fbfdff;
    padding: 12px;
    display: grid;
    gap: 8px;
}
.cf-profile-card.is-active {
    border-color: #78c595;
    background: #f7fff9;
}
.cf-profile-card.is-danger {
    border-color: #ffd0d0;
    background: #fffafa;
}
.cf-profile-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
}
.cf-profile-head h4 {
    margin: 0;
    color: #24324a;
}
.cf-profile-list {
    margin: 0;
    padding: 0;
    list-style: none;
    display: grid;
    gap: 5px;
    font-size: 0.82em;
}
.cf-profile-list li {
    display: flex;
    justify-content: space-between;
    gap: 8px;
    border-bottom: 1px dashed #e1e7f1;
    padding-bottom: 4px;
}
.cf-profile-list span {
    color: #647086;
}
.cf-profile-list strong {
    color: #26344d;
    font-family: Consolas, Menlo, Monaco, monospace;
}
.cf-security-current {
    margin-top: 14px;
    border-top: 1px solid #e5ebf5;
    padding-top: 12px;
}
.cf-security-table-wrap {
    overflow-x: auto;
}
.cf-security-table {
    width: 100%;
    border-collapse: collapse;
    font-size: 0.88em;
}
.cf-security-table th,
.cf-security-table td {
    border-bottom: 1px solid #e5ebf5;
    padding: 7px 8px;
    text-align: left;
    vertical-align: top;
}
.cf-security-table th {
    background: #f8fbff;
    color: #4d5b70;
}
.cf-security-actions .btn,
.cf-inline-form .btn,
.cf-profile-card .btn {
    width: auto !important;
    min-width: 0;
    justify-self: start;
}
@media (max-width: 1250px) {
    .cf-profile-grid {
        grid-template-columns: repeat(2, minmax(170px, 1fr));
    }
    .cf-grid {
        grid-template-columns: 1fr;
    }
}
@media (max-width: 800px) {
    .cf-grid .form-grid,
    .cf-cache-grid,
    .cf-profile-grid,
    .cf-graphql-metrics,
    .cf-graphql-tables,
    .cf-turnstile-scopes {
        grid-template-columns: 1fr;
    }
    .cf-grid .form-actions {
        justify-content: flex-start;
    }
}
@media (max-width: 520px) {
    .cf-grid .form-actions .btn,
    .cf-cache-box .btn,
    .cf-danger-zone .btn {
        min-width: 0;
        padding: 7px 10px;
        font-size: 0.8rem;
        white-space: normal;
    }
}
/* Hard compact action buttons for mobile/admin inherited themes.
   Some ENIX skins add large min-height/min-width to .btn; this block must stay last. */
.cf-smart-cache-card .cf-cache-box > button.btn,
.cf-grid .form-actions > button.btn,
.cf-danger-zone > button.btn,
.cf-profile-card > button.btn,
.cf-inline-form > button.btn {
    display: inline-flex !important;
    flex: 0 0 auto !important;
    width: auto !important;
    min-width: 0 !important;
    max-width: max-content !important;
    min-height: 26px !important;
    height: 26px !important;
    padding: 0 9px !important;
    font-size: 11px !important;
    line-height: 1 !important;
    border-radius: 6px !important;
    align-self: flex-start !important;
    justify-self: start !important;
    white-space: nowrap !important;
    box-shadow: none;
}
.cf-grid .form-actions > button.btn {
    height: 27px !important;
    min-height: 27px !important;
}
.cf-danger-zone > button.btn {
    height: 30px !important;
    min-height: 30px !important;
    padding: 0 12px !important;
    font-size: 11px !important;
}

</style>

<script>
(function () {
    const labels = <?= json_encode(array_values((array)($cloudflareChart['labels'] ?? [])), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
    const requests = <?= json_encode(array_values((array)($cloudflareChart['requests'] ?? [])), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
    const cached = <?= json_encode(array_values((array)($cloudflareChart['cached'] ?? [])), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
    const canvas = document.getElementById('cloudflareChart');
    if (!canvas || labels.length === 0) { return; }
    const ctx = canvas.getContext('2d');
    if (!ctx) { return; }
    const width = canvas.clientWidth || 600;
    const height = parseInt(canvas.getAttribute('height') || '140', 10);
    canvas.width = width;
    canvas.height = height;
    const pad = 18;
    const all = requests.concat(cached).map(Number).filter(n => Number.isFinite(n));
    const max = Math.max(1, ...all);
    const drawSeries = function (values, stroke) {
        ctx.beginPath();
        values.forEach(function (value, index) {
            const x = pad + (values.length <= 1 ? 0 : index * ((width - pad * 2) / (values.length - 1)));
            const y = height - pad - (Number(value || 0) / max) * (height - pad * 2);
            if (index === 0) { ctx.moveTo(x, y); } else { ctx.lineTo(x, y); }
        });
        ctx.strokeStyle = stroke;
        ctx.lineWidth = 2;
        ctx.stroke();
    };
    ctx.clearRect(0, 0, width, height);
    ctx.strokeStyle = '#e5ebf5';
    ctx.lineWidth = 1;
    for (let i = 0; i <= 3; i++) {
        const y = pad + i * ((height - pad * 2) / 3);
        ctx.beginPath();
        ctx.moveTo(pad, y);
        ctx.lineTo(width - pad, y);
        ctx.stroke();
    }
    drawSeries(requests, '#2d8cff');
    drawSeries(cached, '#3ab66b');
    ctx.fillStyle = '#4d5b70';
    ctx.font = '11px sans-serif';
    ctx.fillText('Запросы', pad, 12);
    ctx.fillStyle = '#3ab66b';
    ctx.fillText('Кешировано', pad + 74, 12);
})();
</script>
