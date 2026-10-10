<?php
$sitemapSettings = is_array($sitemapSettings ?? null) ? $sitemapSettings : [];
$sitemapStatus = is_array($sitemapStatus ?? null) ? $sitemapStatus : [];
$sitemapAudit = is_array($sitemapAudit ?? null) ? $sitemapAudit : [];
$sitemapPreview = (string)($sitemapPreview ?? '');
$sitemapGenerationReport = is_array($sitemapGenerationReport ?? null) ? $sitemapGenerationReport : [];
$sitemapNotifyReport = is_array($sitemapNotifyReport ?? null) ? $sitemapNotifyReport : [];
$message = (string)($message ?? '');
$error = (string)($error ?? '');

$enabled = static function (array $settings, string $key): string {
    return !empty($settings[$key]) ? 'checked' : '';
};
$auditCounts = ['danger' => 0, 'warning' => 0, 'info' => 0, 'ok' => 0];
foreach ($sitemapAudit as $auditItem) {
    $level = (string)($auditItem['level'] ?? 'info');
    if (isset($auditCounts[$level])) {
        $auditCounts[$level]++;
    }
}
$sections = (array)($sitemapGenerationReport['sections'] ?? []);
$writtenFiles = (array)($sitemapGenerationReport['written_files'] ?? []);
?>

<?php if ($error !== ''): ?>
<div class="alert alert-error"><?= htmlspecialchars($error) ?></div>
<?php endif; ?>

<?php if ($message !== ''): ?>
<div class="alert alert-success"><?= htmlspecialchars($message) ?></div>
<?php endif; ?>

<div class="sitemap-shell">
    <section class="sitemap-hero card">
        <div class="sitemap-hero__main">
            <div class="sitemap-kicker">SEO и индексация</div>
            <h2>Карта сайта</h2>
            <p>Генерация чистого <code>sitemap.xml</code> с учётом SEO-политики: в карту попадают публичные, канонические и разрешённые для индексации страницы.</p>
        </div>
        <div class="sitemap-hero__actions">
            <a class="btn btn-secondary" href="<?= htmlspecialchars((string)($sitemapStatus['url'] ?? '')) ?>" target="_blank" rel="noopener">Открыть sitemap.xml</a>
            <a class="btn btn-secondary" href="?page=seo&action=robots">Robots.txt</a>
        </div>
    </section>

    <div class="sitemap-status-grid">
        <div class="sitemap-status-card <?= !empty($sitemapStatus['exists']) ? 'is-ok' : 'is-warn' ?>">
            <span>Файл</span>
            <strong><?= !empty($sitemapStatus['exists']) ? 'найден' : 'не создан' ?></strong>
        </div>
        <div class="sitemap-status-card <?= !empty($sitemapStatus['writable']) ? 'is-ok' : 'is-danger' ?>">
            <span>Запись</span>
            <strong><?= !empty($sitemapStatus['writable']) ? 'доступна' : 'нет прав' ?></strong>
        </div>
        <div class="sitemap-status-card <?= !empty($sitemapStatus['seo_policy_used']) ? 'is-ok' : 'is-warn' ?>">
            <span>SEO-фильтр</span>
            <strong><?= !empty($sitemapStatus['seo_policy_used']) ? 'активен' : 'не применён' ?></strong>
        </div>
        <div class="sitemap-status-card <?= !empty($sitemapStatus['robots_has_sitemap']) ? 'is-ok' : 'is-warn' ?>">
            <span>Robots.txt</span>
            <strong><?= !empty($sitemapStatus['robots_has_sitemap']) ? 'Sitemap указан' : 'нет Sitemap' ?></strong>
        </div>
        <div class="sitemap-status-card">
            <span>Размер</span>
            <strong><?= htmlspecialchars((string)($sitemapStatus['size_human'] ?? '0 B')) ?></strong>
        </div>
        <div class="sitemap-status-card">
            <span>Частей</span>
            <strong><?= (int)($sitemapStatus['parts_count'] ?? 0) ?></strong>
        </div>
    </div>

    <div class="sitemap-layout">
        <section class="card sitemap-panel sitemap-main-panel">
            <div class="card-header sitemap-card-head">
                <div>
                    <h3>Генерация sitemap.xml</h3>
                    <p>Настройте источники URL и нажмите генерацию. Ручная правка sitemap обычно не нужна: файл должен собираться из данных CMS.</p>
                </div>
            </div>
            <div class="card-body">
                <form method="post" class="sitemap-form">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">

                    <div class="sitemap-form-grid">
                        <label class="sitemap-field">
                            <span>URL в одном файле</span>
                            <input type="number" class="form-control" name="urls_per_file" min="200" max="50000" value="<?= (int)($sitemapSettings['urls_per_file'] ?? $sitemapSettings['posts_per_file'] ?? 1200) ?>">
                            <small>Лимит протокола — до 50 000 URL на файл. Практично держать меньше.</small>
                        </label>
                        <label class="sitemap-field">
                            <span>Приоритет публикаций</span>
                            <input type="number" class="form-control" step="0.1" min="0" max="1" name="priority_posts" value="<?= htmlspecialchars((string)($sitemapSettings['priority_posts'] ?? '0.6')) ?>">
                            <small>Используется только если включены priority/changefreq.</small>
                        </label>
                        <label class="sitemap-field">
                            <span>Приоритет категорий</span>
                            <input type="number" class="form-control" step="0.1" min="0" max="1" name="priority_categories" value="<?= htmlspecialchars((string)($sitemapSettings['priority_categories'] ?? '0.7')) ?>">
                            <small>Для публичных разделов и рубрик.</small>
                        </label>
                    </div>

                    <div class="sitemap-check-grid">
                        <label><input type="checkbox" name="include_posts" value="1" <?= $enabled($sitemapSettings, 'include_posts') ?>> Новости и статьи</label>
                        <label><input type="checkbox" name="include_pages" value="1" <?= $enabled($sitemapSettings, 'include_pages') ?>> Статические страницы</label>
                        <label><input type="checkbox" name="include_categories" value="1" <?= $enabled($sitemapSettings, 'include_categories') ?>> Категории и разделы</label>
                        <label><input type="checkbox" name="include_forum" value="1" <?= $enabled($sitemapSettings, 'include_forum') ?>> Форумные разделы и темы</label>
                        <label><input type="checkbox" name="include_marketplace" value="1" <?= $enabled($sitemapSettings, 'include_marketplace') ?>> Маркетплейс / каталог</label>
                        <label class="is-important"><input type="checkbox" name="respect_seo_policy" value="1" <?= $enabled($sitemapSettings, 'respect_seo_policy') ?>> Учитывать SEO-политику</label>
                        <label><input type="checkbox" name="include_lastmod" value="1" <?= $enabled($sitemapSettings, 'include_lastmod') ?>> Добавлять lastmod</label>
                        <label><input type="checkbox" name="include_priority_changefreq" value="1" <?= $enabled($sitemapSettings, 'include_priority_changefreq') ?>> Добавлять priority/changefreq</label>
                        <label><input type="checkbox" name="notify_yandex_on_generate" value="1" <?= $enabled($sitemapSettings, 'notify_yandex_on_generate') ?>> Уведомлять Yandex</label>
                    </div>

                    <div class="sitemap-note">
                        <strong>Рекомендуемый режим:</strong> держать включённым «Учитывать SEO-политику». Тогда поиск, пагинация, token/private/action-страницы и прочий мусор не попадут в sitemap.
                    </div>

                    <details class="sitemap-advanced">
                        <summary>Расширенные параметры</summary>
                        <div class="sitemap-form-grid" style="margin-top:10px;">
                            <label class="sitemap-field">
                                <span>Приоритет статических страниц</span>
                                <input type="number" class="form-control" step="0.1" min="0" max="1" name="priority_pages" value="<?= htmlspecialchars((string)($sitemapSettings['priority_pages'] ?? '0.5')) ?>">
                            </label>
                            <label class="sitemap-field sitemap-legacy-ping">
                                <span>Google legacy ping</span>
                                <label class="sitemap-inline-check"><input type="checkbox" name="notify_google_on_generate" value="1" <?= $enabled($sitemapSettings, 'notify_google_on_generate') ?>> включить вручную</label>
                                <small>Обычно не нужен. Для Google используйте Search Console и строку Sitemap в robots.txt.</small>
                            </label>
                        </div>
                    </details>

                    <div class="sitemap-actions">
                        <button type="submit" name="modules_action" value="save_sitemap_settings" class="btn btn-secondary">Сохранить настройки</button>
                        <button type="submit" name="modules_action" value="generate_sitemap_files" class="btn btn-primary">Сгенерировать карту</button>
                        <button type="submit" name="modules_action" value="notify_sitemap_engines" class="btn btn-secondary">Уведомить</button>
                    </div>
                </form>
            </div>
        </section>

        <aside class="card sitemap-panel sitemap-audit-panel">
            <div class="card-header sitemap-card-head">
                <div>
                    <h3>Проверка</h3>
                    <p>Короткий аудит текущей карты и настроек.</p>
                </div>
            </div>
            <div class="card-body">
                <div class="sitemap-audit-summary">
                    <span class="risk"><?= (int)$auditCounts['danger'] ?> рисков</span>
                    <span class="warn"><?= (int)$auditCounts['warning'] ?> внимание</span>
                    <span><?= (int)$auditCounts['info'] ?> инфо</span>
                    <span class="ok"><?= (int)$auditCounts['ok'] ?> OK</span>
                </div>
                <div class="sitemap-audit-list">
                    <?php foreach ($sitemapAudit as $auditItem): ?>
                    <?php $level = htmlspecialchars((string)($auditItem['level'] ?? 'info')); ?>
                    <div class="sitemap-audit-item level-<?= $level ?>">
                        <strong><?= htmlspecialchars((string)($auditItem['title'] ?? 'Проверка')) ?></strong>
                        <p><?= htmlspecialchars((string)($auditItem['text'] ?? '')) ?></p>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </aside>
    </div>

    <div class="sitemap-lower-grid">
        <section class="card sitemap-panel">
            <div class="card-header sitemap-card-head">
                <div>
                    <h3>Текущий sitemap.xml</h3>
                    <p>Быстрый просмотр индекса. Для больших карт здесь показывается начало файла.</p>
                </div>
            </div>
            <div class="card-body">
                <pre class="sitemap-preview"><?= htmlspecialchars($sitemapPreview) ?></pre>
            </div>
        </section>

        <section class="card sitemap-panel">
            <div class="card-header sitemap-card-head">
                <div>
                    <h3>Статистика</h3>
                    <p>Сводка по доступному контенту и последней генерации.</p>
                </div>
            </div>
            <div class="card-body">
                <div class="sitemap-stats-list">
                    <div><span>URL sitemap</span><a href="<?= htmlspecialchars((string)($sitemapStatus['url'] ?? '')) ?>" target="_blank" rel="noopener"><?= htmlspecialchars((string)($sitemapStatus['url'] ?? '')) ?></a></div>
                    <div><span>Обновлён</span><strong><?= htmlspecialchars((string)($sitemapStatus['updated_at'] ?? '—')) ?></strong></div>
                    <div><span>Публикаций</span><strong><?= (int)($sitemapStatus['posts_count'] ?? 0) ?></strong></div>
                    <div><span>Категорий</span><strong><?= (int)($sitemapStatus['categories_count'] ?? 0) ?></strong></div>
                    <div><span>Страниц</span><strong><?= (int)($sitemapStatus['pages_count'] ?? 0) ?></strong></div>
                    <div><span>Форумных тем</span><strong><?= (int)($sitemapStatus['forum_count'] ?? 0) ?></strong></div>
                </div>

                <?php if (!empty($sitemapGenerationReport)): ?>
                <hr class="sitemap-sep">
                <div class="sitemap-report-box">
                    <h4>Последняя генерация</h4>
                    <div><strong>Время:</strong> <?= htmlspecialchars((string)($sitemapGenerationReport['generated_at'] ?? '')) ?></div>
                    <div><strong>URL включено:</strong> <?= (int)($sitemapGenerationReport['urls_total'] ?? 0) ?></div>
                    <div><strong>Исключено SEO-политикой:</strong> <?= (int)($sitemapGenerationReport['excluded_by_policy'] ?? 0) ?></div>
                    <div><strong>Файлов записано:</strong> <?= (int)($sitemapGenerationReport['files_total'] ?? 0) ?></div>
                </div>
                <?php if (!empty($sections)): ?>
                <div class="sitemap-chip-row">
                    <?php foreach ($sections as $sectionName => $count): ?>
                    <span><?= htmlspecialchars((string)$sectionName) ?>: <?= (int)$count ?></span>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
                <?php if (!empty($writtenFiles)): ?>
                <div class="sitemap-file-list">
                    <?php foreach ($writtenFiles as $fileName): ?>
                    <code><?= htmlspecialchars((string)$fileName) ?></code>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
                <?php endif; ?>

                <?php if (!empty($sitemapNotifyReport)): ?>
                <hr class="sitemap-sep">
                <h4>Уведомления</h4>
                <div class="sitemap-notify-list">
                    <?php foreach ($sitemapNotifyReport as $notifyRow): ?>
                    <div>
                        <span><?= htmlspecialchars((string)($notifyRow['name'] ?? '')) ?></span>
                        <?php if (!empty($notifyRow['success'])): ?>
                        <strong class="ok">OK</strong>
                        <?php else: ?>
                        <strong class="risk">HTTP <?= (int)($notifyRow['status'] ?? 0) ?></strong>
                        <?php endif; ?>
                    </div>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
            </div>
        </section>
    </div>
</div>

<style>
.sitemap-shell { display: grid; gap: 14px; }
.sitemap-hero { padding: 0; overflow: hidden; }
.sitemap-hero .card-body { padding: 0; }
.sitemap-hero { display:flex; justify-content:space-between; gap:18px; align-items:center; padding:18px 20px; border:1px solid #e6ecf5; background:linear-gradient(135deg,#ffffff 0%,#f7faff 100%); }
.sitemap-kicker { color:#64748b; font-size:12px; font-weight:700; text-transform:uppercase; letter-spacing:.06em; margin-bottom:4px; }
.sitemap-hero h2 { margin:0 0 6px; font-size:24px; color:#0f172a; }
.sitemap-hero p { margin:0; color:#526173; max-width:820px; line-height:1.45; }
.sitemap-hero__actions { display:flex; gap:8px; flex-wrap:wrap; justify-content:flex-end; }
.sitemap-status-grid { display:grid; grid-template-columns:repeat(6,minmax(120px,1fr)); gap:10px; }
.sitemap-status-card { background:#fff; border:1px solid #e7edf6; border-radius:14px; padding:12px 14px; box-shadow:0 10px 25px rgba(15,23,42,.04); }
.sitemap-status-card span { display:block; color:#64748b; font-size:12px; margin-bottom:4px; }
.sitemap-status-card strong { color:#0f172a; font-size:15px; }
.sitemap-status-card.is-ok { border-color:#ccebd6; background:#f7fff9; }
.sitemap-status-card.is-warn { border-color:#fde7bd; background:#fffaf0; }
.sitemap-status-card.is-danger { border-color:#ffd0d4; background:#fff6f7; }
.sitemap-layout { display:grid; grid-template-columns:minmax(0,1fr) 340px; gap:14px; align-items:start; }
.sitemap-lower-grid { display:grid; grid-template-columns:minmax(0,1.1fr) minmax(320px,.9fr); gap:14px; align-items:start; }
.sitemap-card-head { align-items:flex-start; }
.sitemap-card-head h3 { margin:0 0 4px; }
.sitemap-card-head p { margin:0; color:#64748b; font-size:13px; line-height:1.4; }
.sitemap-form-grid { display:grid; grid-template-columns:repeat(3,minmax(0,1fr)); gap:12px; }
.sitemap-field span { display:block; font-weight:700; color:#172033; margin-bottom:6px; }
.sitemap-field small { display:block; margin-top:5px; color:#7a8799; line-height:1.35; }
.sitemap-check-grid { display:grid; grid-template-columns:repeat(3,minmax(0,1fr)); gap:8px 12px; margin-top:14px; }
.sitemap-check-grid label, .sitemap-inline-check { display:flex; align-items:center; gap:8px; padding:9px 10px; border:1px solid #e6ecf5; border-radius:12px; background:#fbfdff; color:#27364b; }
.sitemap-check-grid label.is-important { border-color:#c7d2fe; background:#eef2ff; font-weight:700; }
.sitemap-note { margin-top:12px; padding:11px 12px; border-radius:12px; background:#fff7ed; border:1px solid #fed7aa; color:#9a3412; line-height:1.45; }
.sitemap-advanced { margin-top:12px; border:1px dashed #d7dfec; border-radius:12px; padding:10px 12px; background:#fbfdff; }
.sitemap-advanced summary { cursor:pointer; font-weight:700; color:#334155; }
.sitemap-actions { display:flex; justify-content:flex-end; flex-wrap:wrap; gap:8px; margin-top:14px; }
.sitemap-audit-summary { display:grid; grid-template-columns:1fr 1fr; gap:8px; margin-bottom:10px; }
.sitemap-audit-summary span { padding:8px 9px; border-radius:10px; background:#f1f5f9; color:#475569; font-size:12px; font-weight:700; text-align:center; }
.sitemap-audit-summary .risk { background:#fff1f2; color:#be123c; }
.sitemap-audit-summary .warn { background:#fff7ed; color:#c2410c; }
.sitemap-audit-summary .ok { background:#f0fdf4; color:#15803d; }
.sitemap-audit-list { display:grid; gap:8px; max-height:440px; overflow:auto; padding-right:4px; }
.sitemap-audit-item { border:1px solid #e6ecf5; border-radius:13px; padding:10px 12px; background:#fff; }
.sitemap-audit-item strong { display:block; color:#172033; margin-bottom:4px; }
.sitemap-audit-item p { margin:0; color:#64748b; font-size:12px; line-height:1.45; }
.sitemap-audit-item.level-danger { border-color:#fecdd3; background:#fff6f7; }
.sitemap-audit-item.level-warning { border-color:#fed7aa; background:#fffaf0; }
.sitemap-audit-item.level-ok { border-color:#bbf7d0; background:#f7fff9; }
.sitemap-preview { min-height:320px; max-height:520px; overflow:auto; white-space:pre-wrap; word-break:break-word; background:#0f172a; color:#dbeafe; border-radius:14px; padding:16px; font-size:12px; line-height:1.55; margin:0; }
.sitemap-stats-list { display:grid; gap:8px; }
.sitemap-stats-list div, .sitemap-notify-list div { display:flex; justify-content:space-between; gap:12px; padding:9px 0; border-bottom:1px solid #edf2f7; }
.sitemap-stats-list span { color:#64748b; }
.sitemap-stats-list strong { color:#172033; }
.sitemap-stats-list a { word-break:break-all; text-align:right; }
.sitemap-sep { border:0; border-top:1px solid #edf2f7; margin:14px 0; }
.sitemap-report-box { display:grid; gap:5px; color:#334155; }
.sitemap-report-box h4 { margin:0 0 6px; color:#172033; }
.sitemap-chip-row { display:flex; flex-wrap:wrap; gap:6px; margin-top:10px; }
.sitemap-chip-row span { background:#eef2ff; color:#3730a3; padding:5px 8px; border-radius:999px; font-size:12px; }
.sitemap-file-list { display:flex; flex-wrap:wrap; gap:6px; margin-top:10px; }
.sitemap-file-list code { background:#f1f5f9; border:1px solid #e2e8f0; border-radius:8px; padding:4px 6px; color:#334155; }
.sitemap-notify-list .ok { color:#15803d; }
.sitemap-notify-list .risk { color:#be123c; }
@media (max-width: 1280px) {
    .sitemap-status-grid { grid-template-columns:repeat(3,minmax(0,1fr)); }
    .sitemap-layout, .sitemap-lower-grid { grid-template-columns:1fr; }
}
@media (max-width: 760px) {
    .sitemap-hero { flex-direction:column; align-items:flex-start; }
    .sitemap-status-grid, .sitemap-form-grid, .sitemap-check-grid { grid-template-columns:1fr; }
    .sitemap-actions { justify-content:flex-start; }
}
</style>
