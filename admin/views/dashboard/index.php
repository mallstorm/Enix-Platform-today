<?php
$stats = $stats ?? [];
$recentPosts = $recentPosts ?? [];
$recentComments = $recentComments ?? [];
$activity = $activity ?? [];
$serviceStatus = $serviceStatus ?? [];
$systemAlerts = $systemAlerts ?? [];
$systemProfile = $systemProfile ?? [];
$quickActions = is_array($quickActions ?? null) ? $quickActions : [];
$statCards = is_array($statCards ?? null) ? $statCards : [];
$dashboardFeedProfile = is_array($dashboardFeedProfile ?? null) ? $dashboardFeedProfile : ['mode' => 'standard'];
$recentTemplateItems = is_array($recentTemplateItems ?? null) ? $recentTemplateItems : [];
$activeTemplateTitle = trim((string)($activeTemplateTitle ?? 'Стандартный контент'));
$dbRuntimeMode = (string)($systemProfile['db_runtime_mode'] ?? 'mysql');
$dbDiagnostics = (array)($systemProfile['db_diagnostics'] ?? []);

$dashboardIcon = static function (string $name): string {
    $icons = [
        'posts' => '<svg viewBox="0 0 24 24" aria-hidden="true"><rect x="4" y="3" width="15" height="18" rx="2.5" fill="#fff" stroke="#4338ca" stroke-width="1.6"/><path d="M8 8h7M8 11.5h7M8 15h4.5" stroke="#4338ca" stroke-width="1.6" stroke-linecap="round"/><path d="M15 3v4h4" fill="#e9d5ff" stroke="#4338ca" stroke-width="1.6" stroke-linejoin="round"/></svg>',
        'comments' => '<svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="4" width="18" height="14" rx="4" fill="#fff" stroke="#047857" stroke-width="1.6"/><path d="M8 10h8M8 13h5" stroke="#047857" stroke-width="1.6" stroke-linecap="round"/><path d="M9 18l-3 3v-3" fill="#fff" stroke="#047857" stroke-width="1.6" stroke-linejoin="round"/></svg>',
        'users' => '<svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="8" r="3.2" fill="#fde68a" stroke="#92400e" stroke-width="1.5"/><path d="M6 19c.7-3 3.1-4.8 6-4.8s5.3 1.8 6 4.8" fill="#fff" stroke="#92400e" stroke-width="1.5" stroke-linecap="round"/><circle cx="6.5" cy="10" r="2" fill="#f3f4f6" stroke="#374151" stroke-width="1.3"/><circle cx="17.5" cy="10" r="2" fill="#f3f4f6" stroke="#374151" stroke-width="1.3"/></svg>',
        'views' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M2.5 12s3.7-6 9.5-6 9.5 6 9.5 6-3.7 6-9.5 6-9.5-6-9.5-6Z" fill="#fff" stroke="#b91c1c" stroke-width="1.6"/><circle cx="12" cy="12" r="3.2" fill="#fee2e2" stroke="#b91c1c" stroke-width="1.6"/><circle cx="12" cy="12" r="1.2" fill="#b91c1c"/></svg>',
        'downloads' => '<svg viewBox="0 0 24 24" aria-hidden="true"><rect x="4" y="16" width="16" height="4.5" rx="1.8" fill="#fff" stroke="#0f766e" stroke-width="1.6"/><path d="M12 4v9" stroke="#0f766e" stroke-width="1.8" stroke-linecap="round"/><path d="m8.5 10.5 3.5 3.5 3.5-3.5" fill="none" stroke="#0f766e" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>',
        'quick' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M13.5 2 6.8 12.2h4L9.8 22 17.2 10h-4.3L13.5 2Z" fill="#f59e0b" stroke="#92400e" stroke-width="1.4" stroke-linejoin="round"/></svg>',
        'system' => '<svg viewBox="0 0 24 24" aria-hidden="true"><rect x="4" y="4" width="16" height="16" rx="3" fill="#eff6ff" stroke="#1d4ed8" stroke-width="1.6"/><circle cx="12" cy="8.5" r="1.2" fill="#1d4ed8"/><path d="M12 11v5" stroke="#1d4ed8" stroke-width="1.8" stroke-linecap="round"/></svg>',
        'latest_posts' => '<svg viewBox="0 0 24 24" aria-hidden="true"><rect x="5" y="3.5" width="14" height="17" rx="2" fill="#fff" stroke="#6b7280" stroke-width="1.5"/><path d="M8 8h8M8 11.5h8M8 15h5" stroke="#6b7280" stroke-width="1.5" stroke-linecap="round"/><path d="m5 6-2 2v11a2 2 0 0 0 2 2h9l2-2" fill="none" stroke="#d1a300" stroke-width="1.2" stroke-linejoin="round"/></svg>',
        'latest_comments' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 5h14a3 3 0 0 1 3 3v6a3 3 0 0 1-3 3h-8l-4.8 3V17H5a3 3 0 0 1-3-3V8a3 3 0 0 1 3-3Z" fill="#fff" stroke="#374151" stroke-width="1.5"/><path d="M8 10h8M8 13h5" stroke="#374151" stroke-width="1.5" stroke-linecap="round"/></svg>',
        'services' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M7 7h4v4H7zM13 13h4v4h-4z" fill="#dcfce7" stroke="#15803d" stroke-width="1.4"/><path d="M11 9h2m-6 6h2m8-6h2m-6 6h2M9 11v2m6-6v2m-6 6v2m6-6v2" stroke="#15803d" stroke-width="1.4" stroke-linecap="round"/></svg>',
        'alerts' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 4 21 20H3L12 4Z" fill="#fff7ed" stroke="#c2410c" stroke-width="1.6" stroke-linejoin="round"/><path d="M12 9v4.8" stroke="#c2410c" stroke-width="1.8" stroke-linecap="round"/><circle cx="12" cy="16.7" r="1.2" fill="#c2410c"/></svg>',
        'activity' => '<svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="8" fill="#fff" stroke="#4b5563" stroke-width="1.6"/><path d="M12 7.5v4.8l3 2" stroke="#4b5563" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>',
        'status_ok' => '<svg viewBox="0 0 20 20" aria-hidden="true"><rect x="2" y="2" width="16" height="16" rx="3" fill="#dcfce7" stroke="#16a34a" stroke-width="1.5"/><path d="m6 10 2.2 2.2L14 6.6" fill="none" stroke="#15803d" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>',
        'status_warn' => '<svg viewBox="0 0 20 20" aria-hidden="true"><rect x="2" y="2" width="16" height="16" rx="3" fill="#fef3c7" stroke="#d97706" stroke-width="1.5"/><path d="M10 5.5v5.2" stroke="#b45309" stroke-width="1.7" stroke-linecap="round"/><circle cx="10" cy="14" r="1.1" fill="#b45309"/></svg>',
        'status_error' => '<svg viewBox="0 0 20 20" aria-hidden="true"><rect x="2" y="2" width="16" height="16" rx="3" fill="#fee2e2" stroke="#dc2626" stroke-width="1.5"/><path d="M6.3 6.3 13.7 13.7M13.7 6.3 6.3 13.7" stroke="#b91c1c" stroke-width="1.8" stroke-linecap="round"/></svg>',
        'status_info' => '<svg viewBox="0 0 20 20" aria-hidden="true"><rect x="2" y="2" width="16" height="16" rx="3" fill="#dbeafe" stroke="#2563eb" stroke-width="1.5"/><path d="M10 5.8v.2M10 8.5v5.4" stroke="#1d4ed8" stroke-width="1.7" stroke-linecap="round"/><circle cx="10" cy="5.5" r="1" fill="#1d4ed8"/></svg>',
    ];

    return $icons[$name] ?? '';
};

$dashboardQuickIconName = static function (string $name): string {
    $safeName = preg_replace('/[^a-z0-9-]/', '', strtolower($name)) ?: 'default';
    $iconPath = dirname(__DIR__, 2) . '/assets/icons/quick-actions/' . $safeName . '.svg';
    return is_file($iconPath) ? $safeName : 'default';
};

$dashboardStatIcon = static function (string $name) use ($dashboardIcon, $dashboardQuickIconName): string {
    $inline = $dashboardIcon($name);
    if ($inline !== '') {
        return $inline;
    }

    $safeName = $dashboardQuickIconName($name);
    return '<img src="assets/icons/quick-actions/' . htmlspecialchars($safeName, ENT_QUOTES, 'UTF-8') . '.svg" alt="" aria-hidden="true" onerror="this.onerror=null;this.src=\'assets/icons/quick-actions/default.svg\';">';
};


$primaryQuickActions = array_values(array_slice($quickActions, 0, 6));
$technicalQuickActions = [
    ['title' => 'Cloud Sync', 'url' => '?page=integrations&action=cloud_backup', 'icon' => 'backup'],
    ['title' => 'Обновления', 'url' => '?page=updates', 'icon' => 'versions'],
    ['title' => 'Диагностика', 'url' => '?page=diagnostics', 'icon' => 'reports'],
    ['title' => 'Восстановление', 'url' => '?page=restore_center', 'icon' => 'backup'],
    ['title' => 'Аварийное зеркало', 'url' => '?page=failover', 'icon' => 'trading-sync'],
    ['title' => 'Uptime Gate', 'url' => '?page=uptime_gate', 'icon' => 'alerts'],
];
$seoQuickActions = [
    ['title' => 'SEO раздел', 'url' => '?page=seo', 'icon' => 'reports'],
    ['title' => 'Основные SEO', 'url' => '?page=settings#seo', 'icon' => 'public-pages'],
    ['title' => 'Robots.txt', 'url' => '?page=seo&action=robots', 'icon' => 'privacy'],
    ['title' => 'Sitemap XML', 'url' => '?page=seo&action=sitemap', 'icon' => 'tables'],
    ['title' => 'Nofollow', 'url' => '?page=seo&action=nofollow', 'icon' => 'responses'],
    ['title' => '301 редиректы', 'url' => '?page=redirects', 'icon' => 'versions'],
];
$systemDbEncoding = trim((string)($systemProfile['db_encoding'] ?? '')) ?: 'не определена';
$systemPhpMemoryLimit = trim((string)($systemProfile['php_memory_limit'] ?? '')) ?: 'не определён';
$systemMemoryUsage = trim((string)($systemProfile['memory_usage'] ?? '')) ?: '0 Б';
$systemMemoryPeak = trim((string)($systemProfile['memory_peak'] ?? '')) ?: '0 Б';
$systemDiskSummary = trim((string)($systemProfile['disk_summary'] ?? '')) ?: 'не определён';
$systemDiskFree = trim((string)($systemProfile['disk_free'] ?? '')) ?: 'не определён';
$systemDiskFreePercent = $systemProfile['disk_free_percent'] ?? null;
$systemDiskFreeLabel = $systemDiskFree . ($systemDiskFreePercent !== null ? ' · ' . (int)$systemDiskFreePercent . '% свободно' : '');
$systemServerExtensions = trim((string)($systemProfile['server_extensions'] ?? '')) ?: 'не определены';
$systemCmsModules = trim((string)($systemProfile['cms_modules'] ?? '')) ?: 'нет активных внешних модулей';
$failoverQueueStatus = is_array($systemProfile['failover_queue_status'] ?? null)
    ? $systemProfile['failover_queue_status']
    : [];
$failoverQueueLabel = trim((string)($failoverQueueStatus['label'] ?? 'Очередь failover')) ?: 'Очередь failover';
$failoverQueueText = trim((string)($failoverQueueStatus['text'] ?? 'данные недоступны')) ?: 'данные недоступны';
$failoverQueueDirection = preg_replace('/[^a-z0-9_\-]/', '', strtolower((string)($failoverQueueStatus['direction'] ?? 'inactive'))) ?: 'inactive';
?>

<!-- ENIX_DASHBOARD_ACTIVE_R20 -->
<div class="stats-grid dashboard-stats-grid" style="--enix-dashboard-stat-count: <?= max(1, min(6, count($statCards))) ?>; grid-template-columns:repeat(<?= max(1, min(6, count($statCards))) ?>,minmax(0,1fr));">
    <?php foreach ($statCards as $statCard): ?>
    <?php $tone = preg_replace('/[^a-z0-9-]/', '', strtolower((string)($statCard['tone'] ?? 'violet'))) ?: 'violet'; ?>
    <div class="stat-card">
        <div class="stat-icon stat-icon--<?= htmlspecialchars($tone) ?>"><?= $dashboardStatIcon((string)($statCard['icon'] ?? 'default')) ?></div>
        <div class="stat-info"><h4><?= number_format((int)($statCard['value'] ?? 0), 0, '.', ' ') ?></h4><p><?= htmlspecialchars((string)($statCard['label'] ?? 'Показатель')) ?></p></div>
    </div>
    <?php endforeach; ?>
</div>

<div class="dashboard-primary-grid" style="display:grid;grid-template-columns:minmax(0,2fr) minmax(272px,.8fr);gap:18px;margin-top:18px;">
    <div class="card dashboard-actions-card">
        <div class="card-header card-header--dashboard-actions">
            <h3 class="dashboard-heading"><?= $dashboardIcon('quick') ?><span>Быстрые действия</span></h3>
            <span class="dashboard-template-badge"><?= htmlspecialchars($activeTemplateTitle) ?></span>
        </div>
        <div class="card-body dashboard-actions-card__body">
            <?php
            $quickGroups = [
                ['title' => 'Основные', 'items' => $primaryQuickActions],
                ['title' => 'Технические', 'items' => $technicalQuickActions],
                ['title' => 'SEO инструменты', 'items' => $seoQuickActions],
            ];
            ?>
            <?php foreach ($quickGroups as $groupIndex => $quickGroup): ?>
            <div class="dashboard-action-group<?= $groupIndex > 0 ? ' dashboard-action-group--separated' : '' ?>">
                <div class="dashboard-action-group__title"><?= htmlspecialchars((string)$quickGroup['title']) ?></div>
                <div class="quick-actions dashboard-quick-actions" style="display:grid;grid-template-columns:repeat(6,minmax(0,1fr));gap:10px;">
                    <?php foreach ((array)$quickGroup['items'] as $quickAction):
                        $quickIcon = $dashboardQuickIconName((string)($quickAction['icon'] ?? 'default'));
                    ?>
                    <a href="<?= htmlspecialchars((string)($quickAction['url'] ?? '#')) ?>" class="quick-action">
                        <span class="icon"><img src="assets/icons/quick-actions/<?= htmlspecialchars($quickIcon) ?>.svg" alt="" aria-hidden="true" onerror="this.onerror=null;this.src='assets/icons/quick-actions/default.svg';"></span>
                        <span class="label"><?= htmlspecialchars((string)($quickAction['title'] ?? 'Открыть')) ?></span>
                    </a>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>

    <div class="card dashboard-system-card">
        <div class="card-header"><h3 class="dashboard-heading"><?= $dashboardIcon('system') ?><span>Система</span></h3></div>
        <div class="card-body">
            <ul class="system-list">
                <li class="system-list-item"><span>Платформа</span><strong><?= htmlspecialchars((string)($systemProfile['cms_name'] ?? 'Enix Platform')) ?></strong></li>
                <li class="system-list-item"><span>Версия</span><strong><?= htmlspecialchars((string)($systemProfile['cms_version'] ?? 'не задана в сборке')) ?></strong></li>
                <li class="system-list-item"><span>PHP</span><strong><?= htmlspecialchars((string)($systemProfile['php_version'] ?? '')) ?></strong></li>
                <li class="system-list-item"><span>База данных</span><strong><?= htmlspecialchars((string)($systemProfile['db_driver'] ?? '')) ?></strong></li>
                <li class="system-list-item"><span>Режим DB</span><strong data-dashboard-db-mode-value><?= htmlspecialchars((string)($systemProfile['db_runtime_label'] ?? ($dbRuntimeMode === 'mysql' ? 'MySQL (основной)' : 'SQLite (аварийный режим)'))) ?></strong></li>
                <li class="system-list-item"><span>Кодировка</span><strong><?= htmlspecialchars($systemDbEncoding) ?></strong></li>
                <li class="system-list-item"><span>Лимит PHP-процесса</span><strong><?= htmlspecialchars($systemPhpMemoryLimit) ?></strong></li>
                <li class="system-list-item"><span>Память запроса</span><strong><?= htmlspecialchars($systemMemoryUsage) ?> · пик <?= htmlspecialchars($systemMemoryPeak) ?></strong></li>
                <li class="system-list-item"><span>Файловая система PHP</span><strong><?= htmlspecialchars($systemDiskSummary) ?></strong></li>
                <li class="system-list-item"><span>Свободно в ФС</span><strong><?= htmlspecialchars($systemDiskFreeLabel) ?></strong></li>
                <li class="system-list-item"><span>Расширения PHP</span><strong><?= htmlspecialchars($systemServerExtensions) ?></strong></li>
                <li class="system-list-item"><span>Модули платформы</span><strong><?= htmlspecialchars($systemCmsModules) ?></strong></li>
                <li class="system-list-item">
                    <span>Кэширование</span>
                    <strong>Шаблоны: <?= htmlspecialchars((string)($systemProfile['template_cache'] ?? '')) ?>, данные: <?= htmlspecialchars((string)($systemProfile['data_cache'] ?? '')) ?>, TTL: <?= (int)($systemProfile['cache_lifetime'] ?? 0) ?> сек.</strong>
                </li>
                <li class="system-list-item"><span>Почтовый драйвер</span><strong><?= htmlspecialchars((string)($systemProfile['mail_driver'] ?? 'MAIL')) ?></strong></li>
                <?php if (!empty($dbDiagnostics)): ?>
                <li class="system-list-item dashboard-failover-queue" data-dashboard-failover-queue data-queue-direction="<?= htmlspecialchars($failoverQueueDirection, ENT_QUOTES, 'UTF-8') ?>">
                    <span data-dashboard-failover-queue-label><?= htmlspecialchars($failoverQueueLabel) ?></span>
                    <strong data-dashboard-failover-queue-value><?= htmlspecialchars($failoverQueueText) ?></strong>
                </li>
                <li class="system-list-item"><span>SQLite failover</span><strong><?= !empty($dbDiagnostics['sqlite_supported']) ? 'PDO SQLite доступен' : 'PDO SQLite отсутствует' ?></strong></li>
                <?php endif; ?>
                <?php if (!empty($systemProfile['db_last_error'])): ?>
                <li class="system-list-item system-list-item--danger"><span>Последняя ошибка failover</span><strong><?= htmlspecialchars((string)$systemProfile['db_last_error']) ?></strong></li>
                <?php endif; ?>
            </ul>
        </div>
    </div>
</div>

<?php if ((string)($dashboardFeedProfile['mode'] ?? 'standard') === 'standard'): ?>
<div class="dashboard-secondary-grid" style="display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:20px;margin-top:20px;">
    <div class="card">
        <div class="card-header card-header--compact">
            <h3 class="dashboard-heading"><?= $dashboardIcon('latest_posts') ?><span>Последние публикации</span></h3>
            <a href="?page=posts" class="btn btn-sm btn-secondary">Все записи</a>
        </div>
        <div class="card-body">
            <?php if (empty($recentPosts)): ?>
            <div class="empty-state empty-state--compact"><p>Публикации пока отсутствуют.</p></div>
            <?php else: ?>
            <div class="dashboard-feed-grid">
                <?php foreach ($recentPosts as $post): ?>
                <article class="dashboard-feed-card dashboard-feed-card--post">
                    <div class="dashboard-feed-card__main">
                        <div class="dashboard-feed-card__title-row">
                            <a href="?page=posts&action=edit&id=<?= (int)($post['id'] ?? 0) ?>" class="dashboard-feed-card__title dashboard-post-link">
                                <?= htmlspecialchars((string)($post['title'] ?? 'Без названия')) ?>
                            </a>
                            <?php if (!empty($post['preview_text'])): ?>
                            <div class="dashboard-post-preview">
                                <div class="dashboard-post-preview__label">Начало статьи</div>
                                <div class="dashboard-post-preview__text"><?= nl2br(htmlspecialchars((string)$post['preview_text'])) ?></div>
                            </div>
                            <?php endif; ?>
                        </div>
                        <div class="dashboard-feed-card__excerpt"><?= htmlspecialchars((string)($post['preview_excerpt'] ?? '')) ?></div>
                        <div class="dashboard-feed-card__meta">
                            <span>Автор: <?= htmlspecialchars((string)($post['author_name'] ?? 'Автор не указан')) ?></span>
                            <?php if (!empty($post['category_name'])): ?><span>Раздел: <?= htmlspecialchars((string)$post['category_name']) ?></span><?php endif; ?>
                        </div>
                    </div>
                    <div class="dashboard-feed-card__side">
                        <div class="dashboard-feed-card__time"><?= htmlspecialchars((string)($post['created_at'] ?? '')) ?></div>
                        <div class="dashboard-feed-card__metric">Просмотры: <?= (int)($post['views'] ?? 0) ?></div>
                    </div>
                </article>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <div class="card">
        <div class="card-header card-header--compact">
            <h3 class="dashboard-heading"><?= $dashboardIcon('latest_comments') ?><span>Последние комментарии</span></h3>
            <a href="?page=comments" class="btn btn-sm btn-secondary">Все комментарии</a>
        </div>
        <div class="card-body">
            <?php if (empty($recentComments)): ?>
            <div class="empty-state empty-state--compact"><p>Комментариев пока нет.</p></div>
            <?php else: ?>
            <div class="dashboard-feed-grid">
                <?php foreach ($recentComments as $comment): ?>
                <?php $status = (string)($comment['status'] ?? 'pending'); ?>
                <article class="dashboard-feed-card dashboard-feed-card--comment">
                    <div class="dashboard-feed-card__main">
                        <div class="dashboard-feed-card__title-row">
                            <div class="dashboard-feed-card__title dashboard-feed-card__title--static"><?= htmlspecialchars((string)($comment['author_name'] ?? 'Гость')) ?></div>
                            <span class="dashboard-feed-status dashboard-feed-status--<?= $status === 'approved' ? 'success' : ($status === 'pending' ? 'warning' : 'secondary') ?>">
                                <?= htmlspecialchars($status === 'approved' ? 'Одобрен' : ($status === 'pending' ? 'На модерации' : $status)) ?>
                            </span>
                        </div>
                        <?php if (!empty($comment['post_title'])): ?><div class="dashboard-feed-card__meta"><span>Публикация: <?= htmlspecialchars((string)$comment['post_title']) ?></span></div><?php endif; ?>
                        <div class="dashboard-feed-card__excerpt"><?= htmlspecialchars((string)($comment['preview_excerpt'] ?? '')) ?></div>
                    </div>
                    <div class="dashboard-feed-card__side">
                        <div class="dashboard-feed-card__time"><?= htmlspecialchars((string)($comment['created_at'] ?? '')) ?></div>
                    </div>
                </article>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
        </div>
    </div>
</div>
<?php else: ?>
<div class="card" style="margin-top:20px;">
    <div class="card-header card-header--compact">
        <h3 class="dashboard-heading"><?= $dashboardIcon('latest_posts') ?><span><?= htmlspecialchars((string)($dashboardFeedProfile['title'] ?? 'Последние профильные материалы')) ?></span></h3>
        <a href="<?= htmlspecialchars((string)($dashboardFeedProfile['url'] ?? '#')) ?>" class="btn btn-sm btn-secondary">Открыть список</a>
    </div>
    <div class="card-body">
        <?php if (empty($recentTemplateItems)): ?>
        <div class="empty-state empty-state--compact"><p>В активном профильном шаблоне материалы пока отсутствуют.</p></div>
        <?php else: ?>
        <div class="dashboard-feed-grid dashboard-feed-grid--profile">
            <?php foreach ($recentTemplateItems as $item): ?>
            <article class="dashboard-feed-card dashboard-feed-card--profile">
                <div class="dashboard-feed-card__main">
                    <div class="dashboard-feed-card__title-row">
                        <a href="<?= htmlspecialchars((string)($item['url'] ?? '#')) ?>" class="dashboard-feed-card__title dashboard-post-link"><?= htmlspecialchars((string)($item['title'] ?? 'Без названия')) ?></a>
                        <span class="dashboard-feed-status dashboard-feed-status--secondary"><?= htmlspecialchars((string)($item['type_label'] ?? 'Материал')) ?></span>
                    </div>
                    <?php if (!empty($item['excerpt'])): ?><div class="dashboard-feed-card__excerpt"><?= htmlspecialchars((string)$item['excerpt']) ?></div><?php endif; ?>
                </div>
                <div class="dashboard-feed-card__side">
                    <div class="dashboard-feed-card__time"><?= htmlspecialchars((string)($item['updated_at'] ?? '')) ?></div>
                </div>
            </article>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>
<?php
$serviceIssuesCount = count(array_filter($serviceStatus, static fn(array $service): bool => in_array((string)($service['state'] ?? ''), ['warning', 'error'], true)));
$alertsCount = count(array_filter($systemAlerts, static fn(array $alert): bool => (string)($alert['level'] ?? 'info') !== 'success'));
$activityCount = count($activity);

$mobileServiceRows = array_values($serviceStatus);
$servicePriority = ['error' => 0, 'warning' => 1, 'info' => 2, 'ok' => 3];
usort($mobileServiceRows, static function (array $a, array $b) use ($servicePriority): int {
    $stateA = (string)($a['state'] ?? (!empty($a['ok']) ? 'ok' : 'warning'));
    $stateB = (string)($b['state'] ?? (!empty($b['ok']) ? 'ok' : 'warning'));
    return ($servicePriority[$stateA] ?? 2) <=> ($servicePriority[$stateB] ?? 2);
});
$mobileVisibleServices = array_slice($mobileServiceRows, 0, 5);
$mobileHiddenServices = array_slice($mobileServiceRows, 5);
$mobileProblemAlerts = array_values(array_filter($systemAlerts, static fn(array $alert): bool => (string)($alert['level'] ?? 'info') !== 'success'));
$mobileSuccessAlert = null;
foreach ($systemAlerts as $alert) {
    if ((string)($alert['level'] ?? 'info') === 'success') {
        $mobileSuccessAlert = $alert;
        break;
    }
}
$mobileActivityRows = array_slice($activity, 0, 3);
$renderMobileServiceRow = static function (array $service) use ($dashboardIcon): void {
    $serviceState = (string)($service['state'] ?? (!empty($service['ok']) ? 'ok' : 'warning'));
    $serviceIcon = $serviceState === 'error'
        ? 'status_error'
        : ($serviceState === 'info' ? 'status_info' : ($serviceState === 'warning' ? 'status_warn' : 'status_ok'));
    $serviceUrl = trim((string)($service['url'] ?? ''));
    $tag = $serviceUrl !== '' ? 'a' : 'div';
    echo '<' . $tag . ' class="dashboard-mobile-service dashboard-mobile-service--' . htmlspecialchars($serviceState, ENT_QUOTES, 'UTF-8') . ($serviceUrl !== '' ? ' dashboard-mobile-service--link' : '') . '"' . ($serviceUrl !== '' ? ' href="' . htmlspecialchars($serviceUrl, ENT_QUOTES, 'UTF-8') . '"' : '') . '>';
    echo '<span class="dashboard-mobile-service__icon">' . $dashboardIcon($serviceIcon) . '</span>';
    echo '<span class="dashboard-mobile-service__main"><strong>' . htmlspecialchars((string)($service['label'] ?? 'Сервис'), ENT_QUOTES, 'UTF-8') . '</strong>';
    if (!empty($service['hint'])) {
        echo '<em>' . htmlspecialchars((string)$service['hint'], ENT_QUOTES, 'UTF-8') . '</em>';
    }
    echo '</span>';
    echo '<span class="dashboard-mobile-service__side"><b>' . htmlspecialchars((string)($service['value'] ?? ''), ENT_QUOTES, 'UTF-8') . '</b><small>' . htmlspecialchars((string)($service['state_label'] ?? ''), ENT_QUOTES, 'UTF-8') . '</small></span>';
    echo '</' . $tag . '>';
};
?>
<div class="dashboard-mobile-monitor" aria-label="Мобильная сводка состояния системы">
    <div class="dashboard-mobile-summary">
        <div class="dashboard-mobile-summary__item dashboard-mobile-summary__item--services">
            <span>Сервисы</span>
            <strong><?= (int)count($serviceStatus) ?></strong>
            <em><?= $serviceIssuesCount > 0 ? 'есть проблемы' : 'норма' ?></em>
        </div>
        <div class="dashboard-mobile-summary__item dashboard-mobile-summary__item--alerts">
            <span>Предупреждения</span>
            <strong><?= (int)$alertsCount ?></strong>
            <em><?= $alertsCount > 0 ? 'активно' : 'чисто' ?></em>
        </div>
        <div class="dashboard-mobile-summary__item dashboard-mobile-summary__item--activity">
            <span>Активность</span>
            <strong><?= (int)$activityCount ?></strong>
            <em>событий</em>
        </div>
    </div>

    <section class="dashboard-mobile-panel dashboard-mobile-panel--alerts <?= $alertsCount > 0 ? 'dashboard-mobile-panel--attention' : 'dashboard-mobile-panel--clean' ?>">
        <div class="dashboard-mobile-panel__head">
            <h3><?= $dashboardIcon('alerts') ?><span>Системные предупреждения</span></h3>
            <span><?= $alertsCount > 0 ? 'активно: ' . (int)$alertsCount : 'чисто' ?></span>
        </div>
        <?php if ($alertsCount === 0): ?>
        <div class="dashboard-mobile-alert dashboard-mobile-alert--success">
            <strong><?= htmlspecialchars((string)($mobileSuccessAlert['title'] ?? 'Критических предупреждений нет')) ?></strong>
            <p><?= htmlspecialchars((string)($mobileSuccessAlert['message'] ?? 'Ключевые сервисы панели прошли экспресс-проверку без явных проблем.')) ?></p>
        </div>
        <?php else: ?>
        <div class="dashboard-mobile-alert-list">
            <?php foreach (array_slice($mobileProblemAlerts, 0, 3) as $alert): ?>
            <?php $level = (string)($alert['level'] ?? 'info'); $alertUrl = trim((string)($alert['url'] ?? '')); ?>
            <<?= $alertUrl !== '' ? 'a' : 'article' ?> class="dashboard-mobile-alert dashboard-mobile-alert--<?= htmlspecialchars($level) ?><?= $alertUrl !== '' ? ' dashboard-mobile-alert--link' : '' ?>"<?= $alertUrl !== '' ? ' href="' . htmlspecialchars($alertUrl) . '"' : '' ?>>
                <strong><?= htmlspecialchars((string)($alert['title'] ?? 'Событие')) ?></strong>
                <p><?= htmlspecialchars((string)($alert['message'] ?? '')) ?></p>
            </<?= $alertUrl !== '' ? 'a' : 'article' ?>>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </section>

    <section class="dashboard-mobile-panel dashboard-mobile-panel--services">
        <div class="dashboard-mobile-panel__head">
            <h3><?= $dashboardIcon('services') ?><span>Состояние сервисов</span></h3>
            <span><?= $serviceIssuesCount > 0 ? 'проблем: ' . (int)$serviceIssuesCount : 'норма' ?></span>
        </div>
        <div class="dashboard-mobile-service-list">
            <?php foreach ($mobileVisibleServices as $service): ?><?php $renderMobileServiceRow($service); ?><?php endforeach; ?>
        </div>
        <?php if (!empty($mobileHiddenServices)): ?>
        <details class="dashboard-mobile-more">
            <summary>Показать все сервисы</summary>
            <div class="dashboard-mobile-service-list dashboard-mobile-service-list--more">
                <?php foreach ($mobileHiddenServices as $service): ?><?php $renderMobileServiceRow($service); ?><?php endforeach; ?>
            </div>
        </details>
        <?php endif; ?>
    </section>

    <section class="dashboard-mobile-panel dashboard-mobile-panel--activity">
        <div class="dashboard-mobile-panel__head">
            <h3><?= $dashboardIcon('activity') ?><span>Последняя активность</span></h3>
            <span><?= (int)$activityCount ?></span>
        </div>
        <?php if (empty($mobileActivityRows)): ?>
        <div class="empty-state empty-state--compact"><p>События аудита пока отсутствуют.</p></div>
        <?php else: ?>
        <div class="dashboard-mobile-activity-list">
            <?php foreach ($mobileActivityRows as $item): ?>
            <article class="dashboard-mobile-activity dashboard-mobile-activity--<?= htmlspecialchars((string)($item['level'] ?? 'info')) ?>">
                <div class="dashboard-mobile-activity__top">
                    <strong><?= htmlspecialchars((string)($item['title'] ?? 'Событие')) ?></strong>
                    <span><?= htmlspecialchars((string)($item['created_at'] ?? '')) ?></span>
                </div>
                <div class="dashboard-mobile-activity__meta">
                    <?php if (!empty($item['badge'])): ?><b><?= htmlspecialchars((string)$item['badge']) ?></b><?php endif; ?>
                    <?php if (!empty($item['context_preview'])): ?><em><?= htmlspecialchars((string)$item['context_preview']) ?></em><?php endif; ?>
                </div>
            </article>
            <?php endforeach; ?>
        </div>
        <a href="?page=logs" class="btn btn-sm btn-secondary dashboard-mobile-open-log">Открыть журнал</a>
        <?php endif; ?>
    </section>
</div>

<div class="dashboard-monitoring-grid">
    <div class="card dashboard-monitoring-card js-monitoring-card" data-auto-collapse="15000">
        <div class="card-header card-header--compact dashboard-monitoring-card__header">
            <h3 class="dashboard-heading"><?= $dashboardIcon('services') ?><span>Состояние сервисов</span></h3>
            <div class="dashboard-monitoring-card__header-actions">
                <span class="dashboard-mini-badge"><?= $serviceIssuesCount > 0 ? 'проблем: ' . $serviceIssuesCount : 'ok' ?></span>
                <button type="button" class="monitoring-toggle-btn" aria-expanded="false" aria-label="Развернуть секцию состояния сервисов" title="Развернуть секцию">
                    <span class="monitoring-toggle-btn__icon" aria-hidden="true"></span>
                </button>
            </div>
        </div>
        <div class="card-body dashboard-stack dashboard-stack--compact dashboard-monitoring-card__body">
            <?php foreach ($serviceStatus as $service): ?>
            <?php
            $serviceState = (string)($service['state'] ?? (!empty($service['ok']) ? 'ok' : 'warning'));
            $serviceIcon = $serviceState === 'error'
                ? 'status_error'
                : ($serviceState === 'info' ? 'status_info' : ($serviceState === 'warning' ? 'status_warn' : 'status_ok'));
            $serviceUrl = trim((string)($service['url'] ?? ''));
            ?>
            <<?= $serviceUrl !== '' ? 'a' : 'div' ?> class="service-card service-card--<?= htmlspecialchars($serviceState) ?><?= $serviceUrl !== '' ? ' service-card--link' : '' ?>"<?= $serviceUrl !== '' ? ' href="' . htmlspecialchars($serviceUrl) . '"' : '' ?>>
                <div class="service-card__main">
                    <div class="service-card__title"><?= htmlspecialchars((string)($service['label'] ?? 'Сервис')) ?></div>
                    <?php if (!empty($service['hint'])): ?><div class="service-card__hint"><?= htmlspecialchars((string)$service['hint']) ?></div><?php endif; ?>
                </div>
                <div class="service-card__side">
                    <div class="service-status-icon"><?= $dashboardIcon($serviceIcon) ?></div>
                    <div class="service-card__value"><?= htmlspecialchars((string)($service['value'] ?? '')) ?></div>
                    <div class="service-card__state service-card__state--<?= htmlspecialchars($serviceState) ?>"><?= htmlspecialchars((string)($service['state_label'] ?? '')) ?></div>
                </div>
            </<?= $serviceUrl !== '' ? 'a' : 'div' ?>>
            <?php endforeach; ?>
        </div>
    </div>

    <div class="card dashboard-monitoring-card js-monitoring-card" data-auto-collapse="15000">
        <div class="card-header card-header--compact dashboard-monitoring-card__header">
            <h3 class="dashboard-heading"><?= $dashboardIcon('alerts') ?><span>Системные предупреждения</span></h3>
            <div class="dashboard-monitoring-card__header-actions">
                <span class="dashboard-mini-badge"><?= $alertsCount > 0 ? 'активно: ' . $alertsCount : 'чисто' ?></span>
                <button type="button" class="monitoring-toggle-btn" aria-expanded="false" aria-label="Развернуть секцию системных предупреждений" title="Развернуть секцию">
                    <span class="monitoring-toggle-btn__icon" aria-hidden="true"></span>
                </button>
            </div>
        </div>
        <div class="card-body dashboard-stack dashboard-stack--compact dashboard-monitoring-card__body">
            <?php foreach (array_slice($systemAlerts, 0, 6) as $alert): ?>
            <?php
            $level = (string)($alert['level'] ?? 'info');
            $alertUrl = trim((string)($alert['url'] ?? ''));
            ?>
            <<?= $alertUrl !== '' ? 'a' : 'article' ?> class="alert-card alert-card--<?= htmlspecialchars($level) ?><?= $alertUrl !== '' ? ' alert-card--link' : '' ?>"<?= $alertUrl !== '' ? ' href="' . htmlspecialchars($alertUrl) . '"' : '' ?>>
                <div class="alert-card__title"><?= htmlspecialchars((string)($alert['title'] ?? 'Событие')) ?></div>
                <div class="alert-card__message"><?= htmlspecialchars((string)($alert['message'] ?? '')) ?></div>
                <?php if ($alertUrl !== ''): ?><div class="alert-card__action">Перейти к исправлению →</div><?php endif; ?>
            </<?= $alertUrl !== '' ? 'a' : 'article' ?>>
            <?php endforeach; ?>
        </div>
    </div>

    <div class="card dashboard-monitoring-card js-monitoring-card" data-auto-collapse="15000">
        <div class="card-header card-header--compact dashboard-monitoring-card__header">
            <h3 class="dashboard-heading"><?= $dashboardIcon('activity') ?><span>Последняя активность</span></h3>
            <div class="dashboard-monitoring-card__header-actions">
                <span class="dashboard-mini-badge"><?= $activityCount ?></span>
                <button type="button" class="monitoring-toggle-btn" aria-expanded="false" aria-label="Развернуть секцию последней активности" title="Развернуть секцию">
                    <span class="monitoring-toggle-btn__icon" aria-hidden="true"></span>
                </button>
            </div>
        </div>
        <div class="card-body dashboard-monitoring-card__body">
            <?php if (empty($activity)): ?>
            <div class="empty-state empty-state--compact"><p>События аудита пока отсутствуют.</p></div>
            <?php else: ?>
            <div class="activity-stream">
                <?php foreach (array_slice($activity, 0, 5) as $item): ?>
                <article class="activity-card activity-card--<?= htmlspecialchars((string)($item['level'] ?? 'info')) ?>">
                    <div class="activity-card__top">
                        <div class="activity-card__title-wrap">
                            <strong class="activity-card__title"><?= htmlspecialchars((string)($item['title'] ?? 'Событие')) ?></strong>
                            <span class="activity-card__badge activity-card__badge--<?= htmlspecialchars((string)($item['level'] ?? 'info')) ?>"><?= htmlspecialchars((string)($item['badge'] ?? 'Журнал')) ?></span>
                        </div>
                        <span class="activity-card__time"><?= htmlspecialchars((string)($item['created_at'] ?? '')) ?></span>
                    </div>
                    <div class="activity-card__meta-row">
                        <?php if (!empty($item['actor'])): ?><div class="activity-card__meta">Инициатор: <?= htmlspecialchars((string)$item['actor']) ?></div><?php endif; ?>
                        <?php if (!empty($item['ip_address'])): ?><div class="activity-card__ip">IP: <?= htmlspecialchars((string)$item['ip_address']) ?></div><?php endif; ?>
                    </div>
                    <?php if (!empty($item['context_preview'])): ?><div class="activity-card__excerpt"><?= htmlspecialchars((string)$item['context_preview']) ?></div><?php endif; ?>
                </article>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<style>
.stats-grid{
    gap:14px !important;
}
.stat-card{
    display:flex;
    align-items:center;
    gap:12px;
    padding:12px 14px;
}
.stat-icon{
    width:54px;
    height:54px;
    flex:0 0 54px;
    border-radius:12px;
    display:flex;
    align-items:center;
    justify-content:center;
    box-shadow:inset 0 0 0 1px rgba(255,255,255,.35);
}
.stat-icon svg,.stat-icon img{width:30px;height:30px;display:block}
.stat-icon--violet{background:linear-gradient(135deg,#ede9fe,#ddd6fe)}
.stat-icon--green{background:linear-gradient(135deg,#dcfce7,#bbf7d0)}
.stat-icon--amber{background:linear-gradient(135deg,#fef3c7,#fde68a)}
.stat-icon--red{background:linear-gradient(135deg,#fee2e2,#fecaca)}
.stat-icon--teal{background:linear-gradient(135deg,#ccfbf1,#99f6e4)}
.stat-info h4{margin:0 0 2px;font-size:1.45rem;line-height:1}
.stat-info p{margin:0;color:#667085;font-size:.92rem}
.dashboard-heading{
    display:flex;
    align-items:center;
    gap:8px;
    font-size:1.02rem;
}
.dashboard-heading svg{
    width:21px;
    height:21px;
    flex:0 0 21px;
    display:block;
}
.quick-action{
    display:flex;
    flex-direction:column;
    gap:6px;
    justify-content:center;
    align-items:center;
    min-height:74px;
    padding:10px 8px;
    border:1px solid #e5e7eb;
    border-radius:12px;
    background:#fff;
    color:#111827;
    text-decoration:none;
    transition:transform .16s ease, box-shadow .16s ease;
}
.quick-action:hover{transform:translateY(-2px);box-shadow:0 8px 20px rgba(16,24,40,.08)}
.quick-action .icon{width:26px;height:26px;line-height:1;display:flex;align-items:center;justify-content:center}
.quick-action .icon svg,.quick-action .icon img{width:30px;height:30px;display:block}
.quick-action .label{font-weight:600;line-height:1.15;text-align:center;font-size:.77rem}
.card-header--dashboard-actions{display:flex;align-items:center;justify-content:space-between;gap:12px}
.dashboard-template-badge{display:inline-flex;align-items:center;border:1px solid #dbeafe;border-radius:999px;background:#eff6ff;color:#1d4ed8;font-size:.72rem;font-weight:700;padding:5px 9px;white-space:nowrap}
.dashboard-actions-card__body{display:grid;align-content:start;gap:0}
.dashboard-action-group--separated{margin-top:10px;padding-top:9px;border-top:1px solid #eef2f6}
.dashboard-action-group__title{margin:0 0 7px;color:#475467;font-size:.76rem;font-weight:800;line-height:1.1}
.system-list{list-style:none;margin:0;padding:0}
.system-list-item{display:flex;justify-content:space-between;gap:10px;padding:6px 0;border-bottom:1px solid #eef2f6;font-size:.86rem}
.system-list-item:last-child{border-bottom:none}
.system-list-item strong{text-align:right;overflow-wrap:anywhere;max-width:58%}
.system-list-item--danger strong{color:#b42318}
.dashboard-list-card,.activity-card{
    padding:14px;
    border:1px solid #e5e7eb;
    border-radius:12px;
    background:#fff;
}
.dashboard-list-card__title{
    font-weight:700;
    color:#111827;
    text-decoration:none;
}
.dashboard-list-card__meta,.activity-card__meta{
    margin-top:6px;
    color:#667085;
    font-size:.92em;
}
.dashboard-list-card__excerpt,.activity-card__excerpt{
    margin-top:6px;
    color:#475467;
    line-height:1.55;
}
.dashboard-list-card__side{
    text-align:right;
    color:#667085;
    font-size:.9em;
}
.dashboard-feed-grid{
    display:grid;
    gap:8px;
}
.dashboard-feed-card{
    position:relative;
    display:flex;
    justify-content:space-between;
    gap:10px;
    align-items:flex-start;
    padding:10px 11px;
    border:1px solid #e5e7eb;
    border-radius:12px;
    background:#fff;
}
.dashboard-feed-card__main{
    min-width:0;
    flex:1 1 auto;
}
.dashboard-feed-card__side{
    min-width:112px;
    text-align:right;
    color:#667085;
    font-size:.76rem;
    display:grid;
    gap:4px;
}
.dashboard-feed-card__title-row{
    position:relative;
    display:flex;
    align-items:flex-start;
    justify-content:space-between;
    gap:8px;
}
.dashboard-feed-card__title{
    display:inline-block;
    color:#111827;
    font-weight:700;
    font-size:.9rem;
    line-height:1.25;
    text-decoration:none;
}
.dashboard-feed-card__title:hover{color:#1d4ed8}
.dashboard-feed-card__title--static:hover{color:#111827}
.dashboard-feed-card__excerpt{
    margin-top:5px;
    color:#475467;
    font-size:.8rem;
    line-height:1.38;
}
.dashboard-feed-card__meta{
    margin-top:5px;
    display:flex;
    flex-wrap:wrap;
    gap:6px 12px;
    color:#667085;
    font-size:.76rem;
}
.dashboard-feed-card__time{
    color:#667085;
    font-size:.75rem;
    white-space:nowrap;
}
.dashboard-feed-card__metric{
    color:#475467;
    font-size:.75rem;
    white-space:nowrap;
}
.dashboard-feed-status{
    display:inline-flex;
    align-items:center;
    padding:2px 7px;
    border-radius:999px;
    font-size:.69rem;
    font-weight:700;
    white-space:nowrap;
    border:1px solid transparent;
}
.dashboard-feed-status--success{background:#ecfdf3;color:#027a48;border-color:#b7e4c7}
.dashboard-feed-status--warning{background:#fffaeb;color:#b54708;border-color:#f2d29a}
.dashboard-feed-status--secondary{background:#f2f4f7;color:#475467;border-color:#d0d5dd}
.dashboard-post-link{
    position:relative;
    z-index:2;
}
.dashboard-post-preview{
    position:absolute;
    left:0;
    top:calc(100% + 8px);
    z-index:25;
    width:min(540px, calc(100vw - 120px));
    padding:12px 13px;
    border-radius:14px;
    border:1px solid rgba(30,41,59,.12);
    background:#ffffff;
    box-shadow:0 18px 42px rgba(15,23,42,.18);
    opacity:0;
    visibility:hidden;
    transform:translateY(6px);
    transition:opacity .14s ease, transform .14s ease, visibility .14s ease;
    pointer-events:none;
}
.dashboard-post-preview__label{
    margin-bottom:6px;
    color:#667085;
    font-size:.71rem;
    font-weight:700;
    text-transform:uppercase;
    letter-spacing:.04em;
}
.dashboard-post-preview__text{
    color:#111827;
    font-size:.84rem;
    line-height:1.52;
    max-height:220px;
    overflow:auto;
    white-space:normal;
}
.dashboard-post-link:hover + .dashboard-post-preview,
.dashboard-post-link:focus + .dashboard-post-preview{
    opacity:1;
    visibility:visible;
    transform:translateY(0);
}
.activity-card__ip{
    margin-top:4px;
    color:#98a2b3;
    font-size:.84em;
}
.dashboard-monitoring-grid{
    display:grid;
    grid-template-columns:minmax(0,1.02fr) minmax(0,1.02fr) minmax(290px,.88fr);
    gap:16px;
    margin-top:16px;
}
.dashboard-primary-grid{display:grid;grid-template-columns:minmax(0,2fr) minmax(272px,.8fr);gap:18px;margin-top:18px;align-items:stretch;}
.dashboard-primary-grid>.card{height:100%;min-height:0;}
.dashboard-actions-card,.dashboard-system-card{display:flex;flex-direction:column;}
.dashboard-actions-card>.card-body,.dashboard-system-card>.card-body{flex:1;min-height:0;}
.dashboard-secondary-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:20px;margin-top:20px;}
.dashboard-stats-grid{margin-top:0;}
.dashboard-quick-actions{display:grid;grid-template-columns:repeat(auto-fit,minmax(114px,1fr)) !important;gap:10px !important;}
.card-header--compact{
    display:flex;
    justify-content:space-between;
    align-items:center;
    gap:10px;
}
.dashboard-mini-badge{
    display:inline-flex;
    align-items:center;
    justify-content:center;
    min-height:24px;
    padding:0 10px;
    border-radius:999px;
    background:#f2f4f7;
    color:#344054;
    font-size:.76rem;
    font-weight:700;
    white-space:nowrap;
}
.dashboard-monitoring-card{overflow:hidden;}
.dashboard-monitoring-card__header{position:relative;}
.dashboard-monitoring-card__header-actions{display:flex;align-items:center;gap:8px;flex-wrap:nowrap;}
.dashboard-monitoring-card__body{overflow:hidden;max-height:0;opacity:0;padding-top:0 !important;padding-bottom:0 !important;transition:max-height .24s ease,opacity .18s ease,padding-top .18s ease,padding-bottom .18s ease,border-color .18s ease;}
.dashboard-monitoring-card.is-expanded .dashboard-monitoring-card__body{max-height:1400px;opacity:1;padding-top:13px !important;padding-bottom:13px !important;}
.monitoring-toggle-btn{appearance:none;border:1px solid #d0d5dd;background:linear-gradient(180deg,#ffffff 0%,#f8fafc 100%);color:#475467;width:30px;height:30px;min-width:30px;border-radius:9px;display:inline-flex;align-items:center;justify-content:center;cursor:pointer;transition:background .16s ease,border-color .16s ease,transform .16s ease,box-shadow .16s ease;box-shadow:0 1px 2px rgba(16,24,40,.05);}
.monitoring-toggle-btn:hover{border-color:#98a2b3;background:linear-gradient(180deg,#ffffff 0%,#eef2f6 100%);transform:translateY(-1px);}
.monitoring-toggle-btn:focus-visible{outline:2px solid #bfd7ff;outline-offset:2px;}
.monitoring-toggle-btn__icon{position:relative;display:block;width:12px;height:12px;}
.monitoring-toggle-btn__icon::before,.monitoring-toggle-btn__icon::after{content:"";position:absolute;left:1px;width:10px;height:2px;border-radius:999px;background:currentColor;top:5px;transition:transform .2s ease,top .2s ease,opacity .16s ease;}
.monitoring-toggle-btn__icon::before{transform:rotate(45deg);}
.monitoring-toggle-btn__icon::after{transform:rotate(-45deg);}
.dashboard-monitoring-card.is-expanded .monitoring-toggle-btn__icon::before{top:6px;transform:rotate(-45deg);}
.dashboard-monitoring-card.is-expanded .monitoring-toggle-btn__icon::after{top:6px;transform:rotate(45deg);}
.dashboard-monitoring-card.is-expanded .monitoring-toggle-btn{border-color:#bfd7ff;background:linear-gradient(180deg,#ffffff 0%,#eff6ff 100%);color:#1d4ed8;}
.dashboard-stack{display:grid;gap:10px}
.dashboard-stack--compact{gap:8px}
.service-card{
    display:flex;
    justify-content:space-between;
    gap:12px;
    padding:9px 10px;
    border:1px solid #e5e7eb;
    border-radius:12px;
    background:#fff;
}
.service-card--link{text-decoration:none;transition:transform .14s ease, box-shadow .14s ease}
.service-card--link:hover{transform:translateY(-1px);box-shadow:0 10px 24px rgba(15,23,42,.08)}
.service-card__main{min-width:0}
.service-card__side{text-align:right;min-width:108px}
.service-card--ok{background:#f8fff9;border-color:#cfead5}
.service-card--info{background:#f8fbff;border-color:#d5e4ff}
.service-card--warning{background:#fffaf2;border-color:#f6d7a7}
.service-card--error{background:#fff7f7;border-color:#f1b4b4}
.service-card__title{font-weight:700;color:#111827;font-size:.92rem;line-height:1.2}
.service-card__hint{font-size:.81rem;color:#667085;margin-top:3px;line-height:1.35}
.service-card__value{margin-top:3px;color:#111827;font-weight:700;font-size:.85rem}
.service-card__state{margin-top:3px;font-size:.72rem;font-weight:700;letter-spacing:.01em}
.service-card__state--ok{color:#15803d}
.service-card__state--info{color:#1d4ed8}
.service-card__state--warning{color:#b45309}
.service-card__state--error{color:#b91c1c}
.service-status-icon{display:flex;justify-content:flex-end}
 .service-status-icon svg{width:18px;height:18px;display:block}
.alert-card{
    padding:10px 11px;
    border-radius:12px;
    border:1px solid rgba(0,0,0,.06);
}
.alert-card--link{text-decoration:none;transition:transform .14s ease, box-shadow .14s ease}
.alert-card--link:hover{transform:translateY(-1px);box-shadow:0 10px 24px rgba(15,23,42,.08)}
.alert-card--success{background:#ecfdf3;color:#027a48}
.alert-card--info{background:#eff8ff;color:#175cd3}
.alert-card--warning{background:#fffaeb;color:#b54708}
.alert-card--danger{background:#fef3f2;color:#b42318}
.alert-card__title{font-weight:700;font-size:.88rem;line-height:1.25}
.alert-card__message{margin-top:3px;font-size:.81rem;line-height:1.35}
.empty-state--compact{padding:18px 0}
.activity-stream{display:grid;gap:8px}
.activity-card{
    padding:10px 11px;
    border-radius:12px;
}
.activity-card--success{border-color:#b7e4c7;background:#f7fff9}
.activity-card--info{border-color:#d9e7ff;background:#f8fbff}
.activity-card--warning{border-color:#f2d29a;background:#fffaf2}
.activity-card--danger{border-color:#f2c2c2;background:#fff8f8}
.activity-card__top{
    display:flex;
    justify-content:space-between;
    gap:10px;
    align-items:flex-start;
    flex-wrap:wrap;
}
.activity-card__title-wrap{display:flex;gap:8px;align-items:center;flex-wrap:wrap}
.activity-card__title{color:#111827;font-size:.88rem;line-height:1.2}
.activity-card__badge{
    display:inline-flex;
    align-items:center;
    padding:2px 7px;
    border-radius:999px;
    font-size:.69rem;
    font-weight:700;
    border:1px solid transparent;
}
.activity-card__badge--success{background:#ecfdf3;color:#027a48;border-color:#b7e4c7}
.activity-card__badge--info{background:#eff8ff;color:#175cd3;border-color:#bfd7ff}
.activity-card__badge--warning{background:#fffaeb;color:#b54708;border-color:#f2d29a}
.activity-card__badge--danger{background:#fef3f2;color:#b42318;border-color:#f2c2c2}
.activity-card__time{color:#667085;font-size:.74rem;white-space:nowrap}
.activity-card__meta-row{display:flex;justify-content:space-between;gap:8px;flex-wrap:wrap;margin-top:4px}
.activity-card__meta,.activity-card__ip{margin:0;font-size:.76rem;color:#667085}
.activity-card__excerpt{margin-top:4px;font-size:.79rem;line-height:1.3;color:#475467}
.card .card-header{padding:11px 15px}
.card .card-body{padding:13px 15px}
article.dashboard-list-card{padding:12px}

.dashboard-mobile-monitor{
    display:none;
}
.dashboard-mobile-summary{
    display:grid;
    grid-template-columns:repeat(3,minmax(0,1fr));
    gap:8px;
}
.dashboard-mobile-summary__item{
    min-width:0;
    padding:10px 11px;
    border:1px solid #e5e7eb;
    border-radius:14px;
    background:#fff;
    box-shadow:0 8px 20px rgba(15,23,42,.04);
}
.dashboard-mobile-summary__item span,
.dashboard-mobile-summary__item em{
    display:block;
    color:#667085;
    font-size:.68rem;
    line-height:1.15;
    font-style:normal;
    white-space:nowrap;
    overflow:hidden;
    text-overflow:ellipsis;
}
.dashboard-mobile-summary__item strong{
    display:block;
    margin:4px 0 2px;
    color:#111827;
    font-size:1.25rem;
    line-height:1;
}
.dashboard-mobile-panel{
    border:1px solid #e5e7eb;
    border-radius:16px;
    background:#fff;
    box-shadow:0 12px 28px rgba(15,23,42,.05);
    overflow:hidden;
}
.dashboard-mobile-panel__head{
    display:flex;
    align-items:center;
    justify-content:space-between;
    gap:10px;
    padding:10px 12px;
    border-bottom:1px solid #eef2f6;
}
.dashboard-mobile-panel__head h3{
    display:flex;
    align-items:center;
    gap:7px;
    margin:0;
    min-width:0;
    color:#111827;
    font-size:.95rem;
    line-height:1.2;
}
.dashboard-mobile-panel__head h3 svg{
    width:18px;
    height:18px;
    flex:0 0 18px;
}
.dashboard-mobile-panel__head h3 span{
    overflow:hidden;
    text-overflow:ellipsis;
    white-space:nowrap;
}
.dashboard-mobile-panel__head > span{
    display:inline-flex;
    align-items:center;
    min-height:22px;
    padding:0 8px;
    border-radius:999px;
    background:#f2f4f7;
    color:#344054;
    font-size:.7rem;
    font-weight:800;
    white-space:nowrap;
}
.dashboard-mobile-panel--clean .dashboard-mobile-panel__head > span{background:#ecfdf3;color:#027a48}
.dashboard-mobile-panel--attention .dashboard-mobile-panel__head > span{background:#fff2e5;color:#b54708}
.dashboard-mobile-alert-list,
.dashboard-mobile-service-list,
.dashboard-mobile-activity-list{
    display:grid;
    gap:7px;
    padding:10px 12px;
}
.dashboard-mobile-alert{
    display:block;
    padding:9px 10px;
    border:1px solid rgba(0,0,0,.06);
    border-radius:12px;
    text-decoration:none;
}
.dashboard-mobile-alert strong{
    display:block;
    font-size:.86rem;
    line-height:1.2;
}
.dashboard-mobile-alert p{
    margin:4px 0 0;
    font-size:.78rem;
    line-height:1.34;
}
.dashboard-mobile-alert--success{margin:10px 12px;background:#ecfdf3;color:#027a48;border-color:#b7e4c7}
.dashboard-mobile-alert--info{background:#eff8ff;color:#175cd3}
.dashboard-mobile-alert--warning{background:#fffaeb;color:#b54708}
.dashboard-mobile-alert--danger{background:#fef3f2;color:#b42318}
.dashboard-mobile-service{
    display:grid;
    grid-template-columns:22px minmax(0,1fr) auto;
    gap:8px;
    align-items:center;
    min-width:0;
    padding:8px 9px;
    border:1px solid #e5e7eb;
    border-radius:12px;
    background:#fff;
    color:#111827;
    text-decoration:none;
}
.dashboard-mobile-service--ok{background:#f8fff9;border-color:#cfead5}
.dashboard-mobile-service--info{background:#f8fbff;border-color:#d5e4ff}
.dashboard-mobile-service--warning{background:#fffaf2;border-color:#f6d7a7}
.dashboard-mobile-service--error{background:#fff7f7;border-color:#f1b4b4}
.dashboard-mobile-service__icon svg{
    width:18px;
    height:18px;
    display:block;
}
.dashboard-mobile-service__main{
    min-width:0;
    display:grid;
    gap:2px;
}
.dashboard-mobile-service__main strong{
    display:block;
    overflow:hidden;
    text-overflow:ellipsis;
    white-space:nowrap;
    color:#111827;
    font-size:.83rem;
    line-height:1.18;
}
.dashboard-mobile-service__main em{
    display:none;
    color:#667085;
    font-size:.72rem;
    line-height:1.2;
    font-style:normal;
}
.dashboard-mobile-service__side{
    display:grid;
    gap:2px;
    text-align:right;
    min-width:70px;
}
.dashboard-mobile-service__side b{
    color:#111827;
    font-size:.78rem;
    line-height:1.05;
    white-space:nowrap;
}
.dashboard-mobile-service__side small{
    color:#667085;
    font-size:.67rem;
    font-weight:800;
    line-height:1.05;
    white-space:nowrap;
}
.dashboard-mobile-more{
    border-top:1px solid #eef2f6;
}
.dashboard-mobile-more summary{
    cursor:pointer;
    list-style:none;
    padding:9px 12px;
    color:#1d4ed8;
    font-size:.78rem;
    font-weight:800;
}
.dashboard-mobile-more summary::-webkit-details-marker{display:none}
.dashboard-mobile-service-list--more{padding-top:0}
.dashboard-mobile-activity{
    padding:9px 10px;
    border:1px solid #e5e7eb;
    border-radius:12px;
    background:#fff;
}
.dashboard-mobile-activity--success{border-color:#b7e4c7;background:#f7fff9}
.dashboard-mobile-activity--info{border-color:#d9e7ff;background:#f8fbff}
.dashboard-mobile-activity--warning{border-color:#f2d29a;background:#fffaf2}
.dashboard-mobile-activity--danger{border-color:#f2c2c2;background:#fff8f8}
.dashboard-mobile-activity__top{
    display:flex;
    justify-content:space-between;
    align-items:flex-start;
    gap:8px;
}
.dashboard-mobile-activity__top strong{
    min-width:0;
    color:#111827;
    font-size:.84rem;
    line-height:1.22;
}
.dashboard-mobile-activity__top span{
    flex:0 0 auto;
    color:#667085;
    font-size:.68rem;
    white-space:nowrap;
}
.dashboard-mobile-activity__meta{
    display:flex;
    flex-wrap:wrap;
    gap:5px 8px;
    margin-top:5px;
    color:#667085;
    font-size:.72rem;
    line-height:1.2;
}
.dashboard-mobile-activity__meta b{
    padding:1px 6px;
    border-radius:999px;
    background:#eff8ff;
    color:#175cd3;
    font-size:.68rem;
}
.dashboard-mobile-activity__meta em{
    min-width:0;
    flex:1 1 160px;
    overflow:hidden;
    text-overflow:ellipsis;
    white-space:nowrap;
    font-style:normal;
}
.dashboard-mobile-open-log{
    margin:0 12px 12px;
    width:calc(100% - 24px);
    justify-content:center;
}

@media (max-width: 1280px){
    .stats-grid{grid-template-columns:repeat(3,minmax(0,1fr)) !important}
    .dashboard-monitoring-grid{grid-template-columns:repeat(2,minmax(0,1fr)) !important}
}
@media (max-width: 1180px){
    .dashboard-monitoring-grid{display:none !important}
    .dashboard-mobile-monitor{display:grid;gap:12px;margin-top:16px}
}
@media (max-width: 1100px){
    .dashboard-primary-grid,.dashboard-secondary-grid{grid-template-columns:1fr !important}
}
@media (max-width: 960px){
    .dashboard-primary-grid,.dashboard-secondary-grid,.dashboard-monitoring-grid{grid-template-columns:1fr !important}
    .dashboard-feed-card{flex-direction:column}
    .dashboard-feed-card__side{min-width:0;text-align:left;display:flex;gap:12px;flex-wrap:wrap}
    .dashboard-quick-actions{grid-template-columns:repeat(3,minmax(0,1fr)) !important}
}
@media (max-width: 720px){
    .stats-grid{grid-template-columns:repeat(2,minmax(0,1fr)) !important}
    .dashboard-quick-actions{grid-template-columns:repeat(2,minmax(0,1fr)) !important}
    .dashboard-post-preview{width:min(92vw, 420px)}
    .dashboard-mobile-summary{grid-template-columns:repeat(3,minmax(0,1fr));gap:6px}
    .dashboard-mobile-summary__item{padding:8px 7px;border-radius:12px}
    .dashboard-mobile-summary__item strong{font-size:1.08rem}
    .dashboard-mobile-summary__item span,.dashboard-mobile-summary__item em{font-size:.62rem}
    .dashboard-mobile-service__main em{display:block;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
}
@media (max-width: 520px){
    .stats-grid{grid-template-columns:repeat(2,minmax(0,1fr)) !important}
    .dashboard-quick-actions{grid-template-columns:1fr !important}
    .dashboard-mobile-panel__head{padding:9px 10px}
    .dashboard-mobile-panel__head h3{font-size:.88rem}
    .dashboard-mobile-alert-list,.dashboard-mobile-service-list,.dashboard-mobile-activity-list{padding:9px 10px}
    .dashboard-mobile-service{grid-template-columns:20px minmax(0,1fr) auto;padding:7px 8px}
    .dashboard-mobile-service__side{min-width:58px}
    .dashboard-mobile-activity__top{display:grid;gap:4px}
    .dashboard-mobile-activity__top span{white-space:normal}
}
@media (max-width: 380px){
    .dashboard-mobile-summary{grid-template-columns:1fr}
    .dashboard-mobile-summary__item{display:grid;grid-template-columns:minmax(0,1fr) auto;gap:2px 8px;align-items:end}
    .dashboard-mobile-summary__item strong{grid-row:1/3;grid-column:2;font-size:1.18rem}
}

.alert-card__action{
    margin-top:8px;
    font-size:.78rem;
    font-weight:700;
    text-decoration:underline;
    text-underline-offset:2px;
}


/* ENIX_ADMIN_DASHBOARD_STRICT_DESKTOP_GRID_V5
   Smartphone PC modes keep the dashboard as a real desktop topology:
   KPIs one row, Quick actions take all free space, System is fixed to a readable compact width,
   Posts + Comments 50/50, Services + Alerts + Activity three cards in the same row. */
@media (max-width: 992px) {
    body.admin-mobile-layout-desktop-parity .dashboard-stats-grid,
    body.admin-mobile-layout-compact-desktop .dashboard-stats-grid {
        display: grid !important;
        grid-template-columns: repeat(var(--enix-dashboard-stat-count, 5), minmax(0, 1fr)) !important;
        gap: clamp(4px, 1vw, 8px) !important;
        margin-bottom: clamp(7px, 1.6vw, 12px) !important;
    }

    body.admin-mobile-layout-desktop-parity .dashboard-primary-grid,
    body.admin-mobile-layout-compact-desktop .dashboard-primary-grid {
        display: grid !important;
        grid-template-columns: minmax(0, 1fr) clamp(208px, 24vw, 250px) !important;
        gap: clamp(7px, 1.35vw, 12px) !important;
        align-items: stretch !important;
        margin-top: clamp(7px, 1.6vw, 12px) !important;
    }

    body.admin-mobile-layout-desktop-parity .dashboard-secondary-grid,
    body.admin-mobile-layout-compact-desktop .dashboard-secondary-grid {
        display: grid !important;
        grid-template-columns: repeat(2, minmax(0, 1fr)) !important;
        gap: clamp(6px, 1.4vw, 12px) !important;
        align-items: stretch !important;
        margin-top: clamp(7px, 1.6vw, 12px) !important;
    }

    body.admin-mobile-layout-desktop-parity .dashboard-monitoring-grid,
    body.admin-mobile-layout-compact-desktop .dashboard-monitoring-grid {
        display: grid !important;
        grid-template-columns: repeat(3, minmax(0, 1fr)) !important;
        gap: clamp(6px, 1.4vw, 12px) !important;
        align-items: start !important;
        margin-top: clamp(7px, 1.6vw, 12px) !important;
    }

    body.admin-mobile-layout-desktop-parity .dashboard-mobile-monitor,
    body.admin-mobile-layout-compact-desktop .dashboard-mobile-monitor {
        display: none !important;
    }

    body.admin-mobile-layout-desktop-parity .dashboard-primary-grid > .card:nth-child(2),
    body.admin-mobile-layout-compact-desktop .dashboard-primary-grid > .card:nth-child(2) {
        justify-self: end !important;
        width: clamp(208px, 24vw, 250px) !important;
    }

    body.admin-mobile-layout-desktop-parity .dashboard-primary-grid > .card:nth-child(1),
    body.admin-mobile-layout-compact-desktop .dashboard-primary-grid > .card:nth-child(1) {
        width: 100% !important;
        height: 100% !important;
        align-self: stretch !important;
    }

    body.admin-mobile-layout-desktop-parity .dashboard-primary-grid > .card:nth-child(1) .card-body,
    body.admin-mobile-layout-compact-desktop .dashboard-primary-grid > .card:nth-child(1) .card-body {
        min-height: 0 !important;
    }

    body.admin-mobile-layout-desktop-parity .dashboard-primary-grid > .card,
    body.admin-mobile-layout-compact-desktop .dashboard-primary-grid > .card {
        display: flex !important;
        flex-direction: column !important;
        height: 100% !important;
        min-height: 100% !important;
        align-self: stretch !important;
    }

    body.admin-mobile-layout-desktop-parity .dashboard-primary-grid > .card > .card-body,
    body.admin-mobile-layout-compact-desktop .dashboard-primary-grid > .card > .card-body {
        flex: 1 1 auto !important;
    }

    body.admin-mobile-layout-desktop-parity .dashboard-primary-grid > .card,
    body.admin-mobile-layout-compact-desktop .dashboard-primary-grid > .card,
    body.admin-mobile-layout-desktop-parity .dashboard-secondary-grid > .card,
    body.admin-mobile-layout-compact-desktop .dashboard-secondary-grid > .card,
    body.admin-mobile-layout-desktop-parity .dashboard-monitoring-grid > .card,
    body.admin-mobile-layout-compact-desktop .dashboard-monitoring-grid > .card {
        min-width: 0 !important;
        overflow: hidden !important;
    }

    body.admin-mobile-layout-desktop-parity .dashboard-quick-actions,
    body.admin-mobile-layout-compact-desktop .dashboard-quick-actions {
        display: grid !important;
        grid-template-columns: repeat(6, minmax(68px, 82px)) !important;
        gap: clamp(4px, .8vw, 7px) !important;
        align-items: stretch !important;
        justify-content: space-between !important;
    }

    body.admin-mobile-layout-compact-desktop .dashboard-quick-actions {
        grid-template-columns: repeat(6, minmax(66px, 80px)) !important;
        gap: clamp(4px, .75vw, 6px) !important;
        justify-content: space-between !important;
    }

    body.admin-mobile-layout-desktop-parity .dashboard-quick-actions .quick-action,
    body.admin-mobile-layout-compact-desktop .dashboard-quick-actions .quick-action {
        aspect-ratio: 1 / 1 !important;
        min-height: 0 !important;
        height: auto !important;
        padding: clamp(3px, .65vw, 5px) !important;
        border-radius: clamp(8px, 1.7vw, 11px) !important;
        gap: clamp(1px, .35vw, 3px) !important;
        justify-content: center !important;
    }

    body.admin-mobile-layout-desktop-parity .dashboard-quick-actions .quick-action .icon,
    body.admin-mobile-layout-compact-desktop .dashboard-quick-actions .quick-action .icon {
        width: clamp(18px, 3.85vw, 24px) !important;
        height: clamp(18px, 3.85vw, 24px) !important;
        margin: 0 auto !important;
        flex: 0 0 auto !important;
    }

    body.admin-mobile-layout-desktop-parity .dashboard-quick-actions .quick-action .icon img,
    body.admin-mobile-layout-desktop-parity .dashboard-quick-actions .quick-action .icon svg,
    body.admin-mobile-layout-compact-desktop .dashboard-quick-actions .quick-action .icon img,
    body.admin-mobile-layout-compact-desktop .dashboard-quick-actions .quick-action .icon svg {
        width: clamp(15px, 3.25vw, 20px) !important;
        height: clamp(15px, 3.25vw, 20px) !important;
    }

    body.admin-mobile-layout-desktop-parity .dashboard-quick-actions .quick-action .label,
    body.admin-mobile-layout-compact-desktop .dashboard-quick-actions .quick-action .label {
        display: block !important;
        max-width: 100% !important;
        font-size: clamp(6.5px, 1.28vw, 8.4px) !important;
        line-height: 1.04 !important;
        white-space: nowrap !important;
        overflow: visible !important;
        text-overflow: clip !important;
        word-break: normal !important;
    }

    body.admin-mobile-layout-desktop-parity .dashboard-primary-grid > .card:nth-child(2) .card-body,
    body.admin-mobile-layout-compact-desktop .dashboard-primary-grid > .card:nth-child(2) .card-body {
        padding-left: clamp(6px, 1vw, 9px) !important;
        padding-right: clamp(6px, 1vw, 9px) !important;
    }

    body.admin-mobile-layout-desktop-parity .system-list-item,
    body.admin-mobile-layout-compact-desktop .system-list-item {
        display: grid !important;
        grid-template-columns: minmax(46px, .62fr) minmax(0, 1fr) !important;
        align-items: start !important;
        gap: clamp(4px, .75vw, 6px) !important;
        padding: clamp(4px, .92vw, 6px) 0 !important;
    }

    body.admin-mobile-layout-desktop-parity .system-list-item span,
    body.admin-mobile-layout-desktop-parity .system-list-item strong,
    body.admin-mobile-layout-compact-desktop .system-list-item span,
    body.admin-mobile-layout-compact-desktop .system-list-item strong {
        font-size: clamp(6.7px, 1.22vw, 8.4px) !important;
        line-height: 1.1 !important;
    }



    body.admin-mobile-layout-desktop-parity .system-list-item strong,
    body.admin-mobile-layout-compact-desktop .system-list-item strong {
        max-width: none !important;
        text-align: right !important;
        overflow-wrap: anywhere !important;
        word-break: normal !important;
    }

    body.admin-mobile-layout-desktop-parity .dashboard-monitoring-card__body,
    body.admin-mobile-layout-compact-desktop .dashboard-monitoring-card__body {
        max-height: none !important;
        opacity: 1 !important;
        overflow: visible !important;
        padding-top: clamp(7px, 1.5vw, 11px) !important;
        padding-bottom: clamp(7px, 1.5vw, 11px) !important;
    }

    body.admin-mobile-layout-desktop-parity .monitoring-toggle-btn,
    body.admin-mobile-layout-compact-desktop .monitoring-toggle-btn {
        display: none !important;
    }

    body.admin-mobile-layout-desktop-parity .dashboard-monitoring-card .card-header,
    body.admin-mobile-layout-compact-desktop .dashboard-monitoring-card .card-header {
        padding: clamp(7px, 1.45vw, 10px) clamp(8px, 1.65vw, 12px) !important;
    }

    body.admin-mobile-layout-desktop-parity .dashboard-mini-badge,
    body.admin-mobile-layout-compact-desktop .dashboard-mini-badge {
        min-height: clamp(18px, 3.8vw, 22px) !important;
        padding: 0 clamp(5px, 1.1vw, 8px) !important;
        font-size: clamp(7px, 1.7vw, 10px) !important;
    }

    body.admin-mobile-layout-desktop-parity .service-card,
    body.admin-mobile-layout-compact-desktop .service-card,
    body.admin-mobile-layout-desktop-parity .alert-card,
    body.admin-mobile-layout-compact-desktop .alert-card,
    body.admin-mobile-layout-desktop-parity .activity-card,
    body.admin-mobile-layout-compact-desktop .activity-card {
        padding: clamp(6px, 1.35vw, 9px) !important;
        border-radius: clamp(8px, 1.8vw, 12px) !important;
    }

    body.admin-mobile-layout-desktop-parity .service-card,
    body.admin-mobile-layout-compact-desktop .service-card {
        gap: clamp(5px, 1vw, 8px) !important;
    }

    body.admin-mobile-layout-desktop-parity .service-card__side,
    body.admin-mobile-layout-compact-desktop .service-card__side {
        min-width: clamp(42px, 9vw, 68px) !important;
    }

    body.admin-mobile-layout-desktop-parity .service-card__title,
    body.admin-mobile-layout-compact-desktop .service-card__title,
    body.admin-mobile-layout-desktop-parity .alert-card__title,
    body.admin-mobile-layout-compact-desktop .alert-card__title,
    body.admin-mobile-layout-desktop-parity .activity-card__title,
    body.admin-mobile-layout-compact-desktop .activity-card__title {
        font-size: clamp(8px, 1.9vw, 11px) !important;
        line-height: 1.15 !important;
    }

    body.admin-mobile-layout-desktop-parity .service-card__hint,
    body.admin-mobile-layout-desktop-parity .alert-card__message,
    body.admin-mobile-layout-desktop-parity .activity-card__excerpt,
    body.admin-mobile-layout-compact-desktop .service-card__hint,
    body.admin-mobile-layout-compact-desktop .alert-card__message,
    body.admin-mobile-layout-compact-desktop .activity-card__excerpt {
        font-size: clamp(7px, 1.65vw, 9.5px) !important;
        line-height: 1.22 !important;
        display: -webkit-box !important;
        -webkit-line-clamp: 2 !important;
        -webkit-box-orient: vertical !important;
        overflow: hidden !important;
    }

    body.admin-mobile-layout-desktop-parity .activity-card__top,
    body.admin-mobile-layout-compact-desktop .activity-card__top {
        gap: 5px !important;
        flex-wrap: nowrap !important;
    }

    body.admin-mobile-layout-desktop-parity .activity-card__time,
    body.admin-mobile-layout-compact-desktop .activity-card__time,
    body.admin-mobile-layout-desktop-parity .activity-card__meta,
    body.admin-mobile-layout-compact-desktop .activity-card__meta,
    body.admin-mobile-layout-desktop-parity .service-card__value,
    body.admin-mobile-layout-compact-desktop .service-card__value,
    body.admin-mobile-layout-desktop-parity .service-card__state,
    body.admin-mobile-layout-compact-desktop .service-card__state {
        font-size: clamp(6.5px, 1.55vw, 9px) !important;
        line-height: 1.1 !important;
    }
}

@media (max-width: 430px) {
    body.admin-mobile-layout-desktop-parity .dashboard-primary-grid,
    body.admin-mobile-layout-compact-desktop .dashboard-primary-grid {
        grid-template-columns: minmax(0, 1fr) clamp(202px, 24vw, 242px) !important;
        align-items: stretch !important;
    }

    body.admin-mobile-layout-desktop-parity .dashboard-monitoring-grid,
    body.admin-mobile-layout-compact-desktop .dashboard-monitoring-grid {
        grid-template-columns: repeat(3, minmax(0, 1fr)) !important;
    }

    body.admin-mobile-layout-compact-desktop .dashboard-quick-actions {
        grid-template-columns: repeat(6, minmax(64px, 78px)) !important;
        justify-content: space-between !important;
    }
}


/* ENIX_DASHBOARD_R18_COMPACT_GROUPS
   R17 correction: keep the late R16 compact topology for every action group.
   The system card stretches as a card, while its rows keep the original compact rhythm. */
@media (max-width: 992px) {
    body.admin-mobile-layout-desktop-parity .dashboard-actions-card__body,
    body.admin-mobile-layout-compact-desktop .dashboard-actions-card__body {
        display: grid !important;
        align-content: start !important;
        gap: 0 !important;
        padding-top: clamp(6px, 1.2vw, 9px) !important;
        padding-bottom: clamp(6px, 1.2vw, 9px) !important;
    }

    body.admin-mobile-layout-desktop-parity .dashboard-action-group--separated,
    body.admin-mobile-layout-compact-desktop .dashboard-action-group--separated {
        margin-top: clamp(5px, .9vw, 8px) !important;
        padding-top: clamp(5px, .9vw, 8px) !important;
    }

    body.admin-mobile-layout-desktop-parity .dashboard-action-group__title,
    body.admin-mobile-layout-compact-desktop .dashboard-action-group__title {
        margin-bottom: clamp(4px, .75vw, 6px) !important;
        font-size: clamp(6.8px, 1.25vw, 8.4px) !important;
        line-height: 1.05 !important;
    }

    body.admin-mobile-layout-desktop-parity .dashboard-action-group .dashboard-quick-actions,
    body.admin-mobile-layout-compact-desktop .dashboard-action-group .dashboard-quick-actions {
        grid-template-columns: repeat(6, minmax(68px, 82px)) !important;
        gap: clamp(4px, .8vw, 7px) !important;
        justify-content: space-between !important;
    }

    body.admin-mobile-layout-compact-desktop .dashboard-action-group .dashboard-quick-actions {
        grid-template-columns: repeat(6, minmax(66px, 80px)) !important;
    }

    body.admin-mobile-layout-desktop-parity .dashboard-system-card .system-list-item,
    body.admin-mobile-layout-compact-desktop .dashboard-system-card .system-list-item {
        padding: clamp(3px, .7vw, 5px) 0 !important;
    }

    body.admin-mobile-layout-desktop-parity .dashboard-system-card,
    body.admin-mobile-layout-compact-desktop .dashboard-system-card {
        height: 100% !important;
        min-height: 100% !important;
    }
}
/* ENIX_DASHBOARD_R19_WIDTH_AND_METRIC_CLARITY
   The action area is intentionally narrower; the system card receives the difference.
   Tile icons and gaps are reduced without changing the compact rhythm of system rows. */
@media (max-width: 992px) {
    body.admin-mobile-layout-desktop-parity .dashboard-primary-grid,
    body.admin-mobile-layout-compact-desktop .dashboard-primary-grid {
        grid-template-columns: minmax(0, 1fr) clamp(242px, 28vw, 292px) !important;
        gap: clamp(6px, 1.1vw, 10px) !important;
    }

    body.admin-mobile-layout-desktop-parity .dashboard-primary-grid > .card:nth-child(2),
    body.admin-mobile-layout-compact-desktop .dashboard-primary-grid > .card:nth-child(2) {
        width: clamp(242px, 28vw, 292px) !important;
    }

    body.admin-mobile-layout-desktop-parity .dashboard-action-group .dashboard-quick-actions,
    body.admin-mobile-layout-compact-desktop .dashboard-action-group .dashboard-quick-actions {
        grid-template-columns: repeat(6, minmax(58px, 72px)) !important;
        gap: clamp(2px, .45vw, 4px) !important;
        justify-content: space-between !important;
    }

    body.admin-mobile-layout-desktop-parity .dashboard-quick-actions .quick-action,
    body.admin-mobile-layout-compact-desktop .dashboard-quick-actions .quick-action {
        padding: clamp(2px, .4vw, 4px) !important;
        gap: clamp(1px, .22vw, 2px) !important;
        border-radius: clamp(7px, 1.35vw, 9px) !important;
    }

    body.admin-mobile-layout-desktop-parity .dashboard-quick-actions .quick-action .icon,
    body.admin-mobile-layout-compact-desktop .dashboard-quick-actions .quick-action .icon {
        width: clamp(15px, 3vw, 19px) !important;
        height: clamp(15px, 3vw, 19px) !important;
    }

    body.admin-mobile-layout-desktop-parity .dashboard-quick-actions .quick-action .icon img,
    body.admin-mobile-layout-desktop-parity .dashboard-quick-actions .quick-action .icon svg,
    body.admin-mobile-layout-compact-desktop .dashboard-quick-actions .quick-action .icon img,
    body.admin-mobile-layout-compact-desktop .dashboard-quick-actions .quick-action .icon svg {
        width: clamp(13px, 2.55vw, 17px) !important;
        height: clamp(13px, 2.55vw, 17px) !important;
    }

    body.admin-mobile-layout-desktop-parity .dashboard-quick-actions .quick-action .label,
    body.admin-mobile-layout-compact-desktop .dashboard-quick-actions .quick-action .label {
        font-size: clamp(6px, 1.12vw, 7.7px) !important;
    }
}

@media (max-width: 430px) {
    body.admin-mobile-layout-desktop-parity .dashboard-primary-grid,
    body.admin-mobile-layout-compact-desktop .dashboard-primary-grid {
        grid-template-columns: minmax(0, 1fr) clamp(232px, 28vw, 282px) !important;
    }

    body.admin-mobile-layout-desktop-parity .dashboard-primary-grid > .card:nth-child(2),
    body.admin-mobile-layout-compact-desktop .dashboard-primary-grid > .card:nth-child(2) {
        width: clamp(232px, 28vw, 282px) !important;
    }

    body.admin-mobile-layout-desktop-parity .dashboard-action-group .dashboard-quick-actions,
    body.admin-mobile-layout-compact-desktop .dashboard-action-group .dashboard-quick-actions {
        grid-template-columns: repeat(6, minmax(56px, 69px)) !important;
    }
}



/* ENIX_DASHBOARD_R20_EFFECTIVE_MOBILE_COMPACT
   Deliberately not wrapped in @media. In PC-like smartphone modes the browser may
   expose a virtual desktop viewport, so width media queries are not a reliable
   activation signal. The server-generated is-mobile-device class is authoritative. */
body.is-mobile-device.admin-mobile-layout-desktop-parity .dashboard-primary-grid,
body.is-mobile-device.admin-mobile-layout-compact-desktop .dashboard-primary-grid {
    display: grid !important;
    grid-template-columns: minmax(0, 1fr) clamp(286px, 29vw, 330px) !important;
    gap: 6px !important;
    align-items: stretch !important;
}

body.is-mobile-device.admin-mobile-layout-desktop-parity .dashboard-primary-grid > .dashboard-system-card,
body.is-mobile-device.admin-mobile-layout-compact-desktop .dashboard-primary-grid > .dashboard-system-card {
    width: clamp(286px, 29vw, 330px) !important;
    min-width: 0 !important;
    justify-self: end !important;
    height: 100% !important;
}

body.is-mobile-device.admin-mobile-layout-desktop-parity .dashboard-primary-grid > .dashboard-actions-card,
body.is-mobile-device.admin-mobile-layout-compact-desktop .dashboard-primary-grid > .dashboard-actions-card {
    min-width: 0 !important;
    width: 100% !important;
    height: 100% !important;
}

body.is-mobile-device.admin-mobile-layout-desktop-parity .dashboard-action-group .dashboard-quick-actions,
body.is-mobile-device.admin-mobile-layout-compact-desktop .dashboard-action-group .dashboard-quick-actions {
    display: grid !important;
    grid-template-columns: repeat(6, minmax(52px, 64px)) !important;
    column-gap: 3px !important;
    row-gap: 3px !important;
    justify-content: space-between !important;
    align-items: start !important;
}

body.is-mobile-device.admin-mobile-layout-desktop-parity .dashboard-action-group .quick-action,
body.is-mobile-device.admin-mobile-layout-compact-desktop .dashboard-action-group .quick-action {
    aspect-ratio: 1 / 1 !important;
    min-height: 0 !important;
    height: auto !important;
    padding: 2px !important;
    gap: 1px !important;
    border-radius: 7px !important;
}

body.is-mobile-device.admin-mobile-layout-desktop-parity .dashboard-action-group .quick-action .icon,
body.is-mobile-device.admin-mobile-layout-compact-desktop .dashboard-action-group .quick-action .icon {
    width: 16px !important;
    height: 16px !important;
    flex: 0 0 16px !important;
}

body.is-mobile-device.admin-mobile-layout-desktop-parity .dashboard-action-group .quick-action .icon img,
body.is-mobile-device.admin-mobile-layout-desktop-parity .dashboard-action-group .quick-action .icon svg,
body.is-mobile-device.admin-mobile-layout-compact-desktop .dashboard-action-group .quick-action .icon img,
body.is-mobile-device.admin-mobile-layout-compact-desktop .dashboard-action-group .quick-action .icon svg {
    width: 14px !important;
    height: 14px !important;
}

body.is-mobile-device.admin-mobile-layout-desktop-parity .dashboard-action-group .quick-action .label,
body.is-mobile-device.admin-mobile-layout-compact-desktop .dashboard-action-group .quick-action .label {
    font-size: 6.8px !important;
    line-height: 1.03 !important;
    white-space: nowrap !important;
    overflow: visible !important;
    text-overflow: clip !important;
}

body.is-mobile-device.admin-mobile-layout-desktop-parity .dashboard-action-group__title,
body.is-mobile-device.admin-mobile-layout-compact-desktop .dashboard-action-group__title {
    margin-bottom: 4px !important;
    font-size: 7.2px !important;
    line-height: 1 !important;
}

body.is-mobile-device.admin-mobile-layout-desktop-parity .dashboard-action-group--separated,
body.is-mobile-device.admin-mobile-layout-compact-desktop .dashboard-action-group--separated {
    margin-top: 5px !important;
    padding-top: 5px !important;
}

body.is-mobile-device.admin-mobile-layout-desktop-parity .dashboard-system-card .system-list-item,
body.is-mobile-device.admin-mobile-layout-compact-desktop .dashboard-system-card .system-list-item {
    padding: 2.5px 0 !important;
    gap: 5px !important;
    font-size: 7.6px !important;
    line-height: 1.08 !important;
}

body.is-mobile-device.admin-mobile-layout-desktop-parity .dashboard-system-card .system-list-item span,
body.is-mobile-device.admin-mobile-layout-desktop-parity .dashboard-system-card .system-list-item strong,
body.is-mobile-device.admin-mobile-layout-compact-desktop .dashboard-system-card .system-list-item span,
body.is-mobile-device.admin-mobile-layout-compact-desktop .dashboard-system-card .system-list-item strong {
    line-height: 1.08 !important;
}

body.is-mobile-device.admin-mobile-layout-desktop-parity .dashboard-system-card .system-list-item strong,
body.is-mobile-device.admin-mobile-layout-compact-desktop .dashboard-system-card .system-list-item strong {
    max-width: 62% !important;
}


/* ENIX_ADMIN_DASHBOARD_ADAPTIVE_V6
   Adaptive (not "PC mode") phones and tablets: compact tiles instead of a one-column ribbon. */
@media (min-width: 700px) and (max-width: 1100px) {
    body:not(.admin-mobile-layout-desktop-parity):not(.admin-mobile-layout-compact-desktop) .dashboard-secondary-grid{grid-template-columns:repeat(2,minmax(0,1fr)) !important}
    body:not(.admin-mobile-layout-desktop-parity):not(.admin-mobile-layout-compact-desktop) .dashboard-quick-actions{grid-template-columns:repeat(4,minmax(0,1fr)) !important}
}
@media (max-width: 699px) {
    body:not(.admin-mobile-layout-desktop-parity):not(.admin-mobile-layout-compact-desktop) .dashboard-quick-actions{grid-template-columns:repeat(3,minmax(0,1fr)) !important;gap:8px !important}
    body:not(.admin-mobile-layout-desktop-parity):not(.admin-mobile-layout-compact-desktop) .dashboard-quick-actions .quick-action{padding:10px 4px 9px;min-height:78px;border-radius:12px;justify-content:center;gap:5px;box-shadow:none;border:1px solid #e6ecf3;text-align:center}
    body:not(.admin-mobile-layout-desktop-parity):not(.admin-mobile-layout-compact-desktop) .dashboard-quick-actions .quick-action .icon{margin:0;width:30px;height:30px;display:flex;align-items:center;justify-content:center}
    body:not(.admin-mobile-layout-desktop-parity):not(.admin-mobile-layout-compact-desktop) .dashboard-quick-actions .quick-action .icon img{width:24px;height:24px}
    body:not(.admin-mobile-layout-desktop-parity):not(.admin-mobile-layout-compact-desktop) .dashboard-quick-actions .quick-action .label{font-size:.7rem;line-height:1.2;overflow-wrap:anywhere}
    body:not(.admin-mobile-layout-desktop-parity):not(.admin-mobile-layout-compact-desktop) .dashboard-stats-grid .stat-card:last-child:nth-child(odd){grid-column:1/-1}
    body:not(.admin-mobile-layout-desktop-parity):not(.admin-mobile-layout-compact-desktop) .dashboard-action-group__title{font-size:.68rem;letter-spacing:.06em;text-transform:uppercase;margin:2px 0 8px}
    body:not(.admin-mobile-layout-desktop-parity):not(.admin-mobile-layout-compact-desktop) .dashboard-system-card .system-list{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:8px}
    body:not(.admin-mobile-layout-desktop-parity):not(.admin-mobile-layout-compact-desktop) .dashboard-system-card .system-list-item{flex-direction:column;justify-content:flex-start;gap:2px;padding:8px 10px;border:1px solid #e9eef4;border-radius:10px;background:#f8fafc;font-size:.72rem}
    body:not(.admin-mobile-layout-desktop-parity):not(.admin-mobile-layout-compact-desktop) .dashboard-system-card .system-list-item:last-child{border-bottom:1px solid #e9eef4}
    body:not(.admin-mobile-layout-desktop-parity):not(.admin-mobile-layout-compact-desktop) .dashboard-system-card .system-list-item span{color:#64748b}
    body:not(.admin-mobile-layout-desktop-parity):not(.admin-mobile-layout-compact-desktop) .dashboard-system-card .system-list-item strong{max-width:100%;text-align:left;font-size:.8rem}
    body:not(.admin-mobile-layout-desktop-parity):not(.admin-mobile-layout-compact-desktop) .dashboard-system-card .system-list-item:nth-child(n+11),
    body:not(.admin-mobile-layout-desktop-parity):not(.admin-mobile-layout-compact-desktop) .dashboard-system-card .system-list-item--danger,
    body:not(.admin-mobile-layout-desktop-parity):not(.admin-mobile-layout-compact-desktop) .dashboard-system-card .system-list-item[data-dashboard-failover-queue]{grid-column:1/-1}
    body:not(.admin-mobile-layout-desktop-parity):not(.admin-mobile-layout-compact-desktop) .dashboard-actions-card .card-header,
    body:not(.admin-mobile-layout-desktop-parity):not(.admin-mobile-layout-compact-desktop) .dashboard-system-card .card-header{padding:12px 14px}
    body:not(.admin-mobile-layout-desktop-parity):not(.admin-mobile-layout-compact-desktop) .dashboard-actions-card__body,
    body:not(.admin-mobile-layout-desktop-parity):not(.admin-mobile-layout-compact-desktop) .dashboard-system-card .card-body{padding:12px}
}
</style>

<script>
document.addEventListener('DOMContentLoaded', function () {
    var cards = document.querySelectorAll('.js-monitoring-card');
    cards.forEach(function (card) {
        var button = card.querySelector('.monitoring-toggle-btn');
        if (!button) { return; }
        var delay = parseInt(card.getAttribute('data-auto-collapse') || '15000', 10);
        var timer = null;
        function clearCollapseTimer() {
            if (timer) {
                window.clearTimeout(timer);
                timer = null;
            }
        }
        function collapseCard() {
            clearCollapseTimer();
            card.classList.remove('is-expanded');
            button.setAttribute('aria-expanded', 'false');
            button.setAttribute('title', 'Развернуть секцию');
        }
        function scheduleCollapse() {
            clearCollapseTimer();
            timer = window.setTimeout(collapseCard, delay);
        }
        function expandCard() {
            card.classList.add('is-expanded');
            button.setAttribute('aria-expanded', 'true');
            button.setAttribute('title', 'Свернуть секцию');
            scheduleCollapse();
        }
        button.addEventListener('click', function () {
            if (card.classList.contains('is-expanded')) { collapseCard(); } else { expandCard(); }
        });
        card.addEventListener('mouseenter', function () { if (card.classList.contains('is-expanded')) { clearCollapseTimer(); } });
        card.addEventListener('mouseleave', function () { if (card.classList.contains('is-expanded')) { scheduleCollapse(); } });
        card.addEventListener('focusin', function () { if (card.classList.contains('is-expanded')) { clearCollapseTimer(); } });
        card.addEventListener('focusout', function () { if (card.classList.contains('is-expanded')) { scheduleCollapse(); } });
        collapseCard();
    });
    window.addEventListener('pagehide', function () {
        document.querySelectorAll('.js-monitoring-card').forEach(function (card) {
            card.classList.remove('is-expanded');
            var button = card.querySelector('.monitoring-toggle-btn');
            if (button) {
                button.setAttribute('aria-expanded', 'false');
                button.setAttribute('title', 'Развернуть секцию');
            }
        });
    });

    window.addEventListener('enix:failover-heartbeat', function (event) {
        var detail = event && event.detail ? event.detail : {};
        var status = detail.dashboard_queue || null;
        if (!status || status.available === false) { return; }

        var row = document.querySelector('[data-dashboard-failover-queue]');
        if (!row) { return; }
        var label = row.querySelector('[data-dashboard-failover-queue-label]');
        var value = row.querySelector('[data-dashboard-failover-queue-value]');
        var runtimeValue = document.querySelector('[data-dashboard-db-mode-value]');

        if (label && typeof status.label === 'string' && status.label !== '') {
            label.textContent = status.label;
        }
        if (value && typeof status.text === 'string' && status.text !== '') {
            value.textContent = status.text;
        }
        if (runtimeValue && typeof status.runtime_label === 'string' && status.runtime_label !== '') {
            runtimeValue.textContent = status.runtime_label;
        }
        if (typeof status.direction === 'string' && status.direction !== '') {
            row.setAttribute('data-queue-direction', status.direction);
        }
    });
});
</script>
