<?php
$widgets = $widgets ?? [];
$stats = $stats ?? ['total' => 0, 'active' => 0, 'disabled' => 0, 'errors' => 0, 'stale' => 0];
$placements = $placements ?? [];
?>

<?php if (isset($_GET['saved'])): ?><div class="alert alert-success">RSS-информер сохранён и обновлён.</div><?php endif; ?>
<?php if (isset($_GET['deleted'])): ?><div class="alert alert-success">RSS-информер удалён.</div><?php endif; ?>
<?php if (isset($_GET['refreshed'])): ?><div class="alert alert-success">Информер принудительно обновлён.</div><?php endif; ?>
<?php if (isset($_GET['bulk_refreshed'])): ?><div class="alert alert-success">Все информеры обновлены. Ошибок: <?= (int)($_GET['bulk_errors'] ?? 0) ?>.</div><?php endif; ?>
<?php if (!empty($_GET['refresh_error'])): ?><div class="alert alert-error">Ошибка обновления: <?= htmlspecialchars((string)$_GET['refresh_error']) ?></div><?php endif; ?>

<div class="stats-grid" style="grid-template-columns:repeat(5,minmax(0,1fr));margin-bottom:18px;">
    <div class="stat-card"><div class="stat-info"><h4><?= (int)$stats['total'] ?></h4><p>Всего</p></div></div>
    <div class="stat-card"><div class="stat-info"><h4><?= (int)$stats['active'] ?></h4><p>Активных</p></div></div>
    <div class="stat-card"><div class="stat-info"><h4><?= (int)$stats['disabled'] ?></h4><p>Отключено</p></div></div>
    <div class="stat-card"><div class="stat-info"><h4><?= (int)$stats['errors'] ?></h4><p>С ошибками</p></div></div>
    <div class="stat-card"><div class="stat-info"><h4><?= (int)$stats['stale'] ?></h4><p>Устаревших</p></div></div>
</div>

<div class="card" style="margin-bottom:16px;">
    <div class="card-header">
        <h3>Управление RSS-информерами</h3>
        <div class="table-actions" style="flex-wrap:wrap;">
            <a class="btn btn-sm btn-primary" href="?page=rsswidgets&action=create">Добавить информер</a>
            <form method="post" action="?page=rsswidgets">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">
                <input type="hidden" name="refresh_all" value="1">
                <button class="btn btn-sm btn-secondary">Обновить все</button>
            </form>
        </div>
    </div>
    <div class="card-body">
        <div class="alert alert-info">
            Раздел управляет внешними RSS/Atom-лентами, их кэшированием и диагностикой ошибок. После сохранения информер выполняет тестовую загрузку и сохраняет последние элементы в кэш.
        </div>

        <?php if (!empty($placements)): ?>
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:12px;">
            <?php foreach ($placements as $token => $label): ?>
            <div style="padding:12px 14px;border:1px solid #e5e7eb;border-radius:12px;background:#fff;">
                <div style="font-weight:700;"><code><?= htmlspecialchars((string)$token) ?></code></div>
                <div style="margin-top:6px;color:#667085;"><?= htmlspecialchars((string)$label) ?></div>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div>
</div>

<div class="card">
    <div class="card-header"><h3>Список информеров</h3></div>
    <div class="card-body" style="display:grid;gap:16px;">
        <?php if (empty($widgets)): ?>
        <div class="empty-state">
            <div class="icon">📡</div>
            <h3>RSS-информеры ещё не созданы</h3>
            <p>Создайте первый информер, проверьте загрузку и убедитесь, что лента корректно кэшируется.</p>
        </div>
        <?php else: ?>
            <?php foreach ($widgets as $widget): ?>
            <section style="border:1px solid #e5e7eb;border-radius:12px;padding:16px;background:#fff;">
                <div style="display:flex;justify-content:space-between;gap:16px;align-items:flex-start;flex-wrap:wrap;margin-bottom:12px;">
                    <div>
                        <h4 style="margin:0 0 6px;"><?= htmlspecialchars((string)($widget['title'] ?? 'RSS')) ?></h4>
                        <div style="color:#64748b;font-size:13px;word-break:break-all;"><?= htmlspecialchars((string)($widget['feed_url'] ?? '')) ?></div>
                        <div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:8px;">
                            <span class="badge <?= (($widget['status'] ?? '') === 'active') ? 'badge-success' : 'badge-secondary' ?>"><?= (($widget['status'] ?? '') === 'active') ? 'Активен' : 'Отключён' ?></span>
                            <span class="badge <?= !empty($widget['has_error']) ? 'badge-danger' : 'badge-success' ?>"><?= !empty($widget['has_error']) ? 'Есть ошибка' : 'Без ошибок' ?></span>
                            <span class="badge <?= !empty($widget['is_stale']) ? 'badge-warning' : 'badge-secondary' ?>"><?= !empty($widget['is_stale']) ? 'Нуждается в обновлении' : 'Кэш свежий' ?></span>
                        </div>
                    </div>
                    <div class="table-actions" style="justify-content:flex-end;">
                        <a class="btn btn-sm btn-secondary" href="?page=rsswidgets&action=edit&id=<?= (int)$widget['id'] ?>">Настроить</a>
                        <form method="post" action="?page=rsswidgets&action=refresh&id=<?= (int)$widget['id'] ?>">
                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">
                            <button class="btn btn-sm btn-primary">Обновить</button>
                        </form>
                        <form method="post" action="?page=rsswidgets&action=delete&id=<?= (int)$widget['id'] ?>" onsubmit="return confirm('Удалить информер?')">
                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">
                            <button class="btn btn-sm btn-danger">Удалить</button>
                        </form>
                    </div>
                </div>

                <div style="display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:12px;margin-bottom:14px;">
                    <div><strong>ID:</strong> <?= (int)$widget['id'] ?></div>
                    <div><strong>Лимит:</strong> <?= (int)($widget['items_limit'] ?? 0) ?></div>
                    <div><strong>Кэш:</strong> <?= (int)($widget['cache_minutes'] ?? 0) ?> мин</div>
                    <div><strong>Обновление:</strong> <?= htmlspecialchars((string)($widget['last_fetched_label'] ?? 'Никогда')) ?></div>
                </div>

                <div style="margin-bottom:12px;padding:12px 14px;border-radius:10px;background:#f8fafc;border:1px solid #e2e8f0;">
                    <div style="font-weight:600;margin-bottom:4px;">Текущий способ вставки</div>
                    <code><?= htmlspecialchars((string)($widget['embed_token'] ?? '{rss_widgets}')) ?></code>
                    <div style="margin-top:6px;color:#64748b;font-size:13px;">Сейчас модуль выводится через общий RSS-блок шаблона. При необходимости можно расширить точечную вставку по зонам layout.</div>
                </div>

                <?php if (!empty($widget['has_error'])): ?>
                <div style="margin-bottom:12px;padding:12px 14px;border-radius:10px;background:#fff7ed;color:#9a3412;">
                    <strong>Последняя ошибка:</strong> <?= htmlspecialchars((string)($widget['last_error'] ?? '')) ?>
                </div>
                <?php endif; ?>

                <div>
                    <div style="font-weight:600;margin-bottom:8px;">Последний кэшированный предпросмотр</div>
                    <?php if (empty($widget['preview_items'])): ?>
                    <div style="color:#64748b;">Кэшированных элементов пока нет.</div>
                    <?php else: ?>
                    <div style="display:grid;gap:10px;">
                        <?php foreach ((array)$widget['preview_items'] as $item): ?>
                        <article style="padding:10px 0;border-bottom:1px solid #e5e7eb;">
                            <strong><a href="<?= htmlspecialchars((string)($item['link'] ?? '#')) ?>" target="_blank" rel="nofollow noopener"><?= htmlspecialchars((string)($item['title'] ?? 'Без названия')) ?></a></strong>
                            <?php if (!empty($item['date'])): ?><div style="font-size:12px;color:#64748b;margin-top:4px;"><?= htmlspecialchars((string)$item['date']) ?></div><?php endif; ?>
                        </article>
                        <?php endforeach; ?>
                    </div>
                    <?php endif; ?>
                </div>
            </section>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>
