<?php
$verticals = is_array($business_pack2_verticals ?? null) ? $business_pack2_verticals : [];
$summary = is_array($business_pack2_summary ?? null) ? $business_pack2_summary : [];
$reports = is_array($business_pack2_recent_reports ?? null) ? $business_pack2_recent_reports : [];
$result = is_array($business_pack2_result ?? null) ? $business_pack2_result : [];
?>

<?php if (!empty($message)): ?><div class="alert alert-success"><?= htmlspecialchars((string)$message, ENT_QUOTES, 'UTF-8') ?></div><?php endif; ?>
<?php if (!empty($error)): ?><div class="alert alert-error"><?= htmlspecialchars((string)$error, ENT_QUOTES, 'UTF-8') ?></div><?php endif; ?>

<?php if (!empty($result['url'])): ?>
<div class="admin-card" style="margin-bottom:18px;border-left:4px solid #2563eb">
    <h3>Отчёт готов</h3>
    <p style="color:#64748b;margin:6px 0 14px">JSON-отчёт создан в закрытом каталоге <code>data/exports/verticals/</code>.</p>
    <a class="btn btn-primary" href="<?= htmlspecialchars((string)$result['url'], ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener">Скачать JSON</a>
    <span style="margin-left:10px;color:#64748b;font-size:13px"><?= htmlspecialchars((string)($result['filename'] ?? ''), ENT_QUOTES, 'UTF-8') ?></span>
</div>
<?php endif; ?>

<style>
.bp2-hero{display:grid;grid-template-columns:1.4fr .9fr;gap:18px;margin-bottom:18px}.bp2-card{border:1px solid #e5e7eb;border-radius:20px;background:#fff;box-shadow:0 14px 35px rgba(15,23,42,.055);overflow:hidden}.bp2-card-pad{padding:20px}.bp2-title{margin:0 0 8px;font-size:24px}.bp2-muted{color:#64748b;line-height:1.55}.bp2-summary{display:grid;grid-template-columns:repeat(4,1fr);gap:10px;margin-top:16px}.bp2-metric{padding:13px;border:1px solid #e5e7eb;border-radius:14px;background:#f8fafc}.bp2-metric strong{font-size:22px;display:block}.bp2-actions{display:flex;gap:8px;flex-wrap:wrap;margin-top:16px}.bp2-actions form{margin:0}.bp2-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(340px,1fr));gap:16px}.bp2-head{padding:18px;background:linear-gradient(135deg,#f8fafc,#eef2ff);border-bottom:1px solid #e5e7eb}.bp2-head h3{margin:0 0 6px}.bp2-score{display:inline-flex;align-items:center;justify-content:center;min-width:64px;padding:7px 10px;border-radius:999px;font-weight:800;background:#dcfce7;color:#166534}.bp2-score.attention{background:#fef3c7;color:#92400e}.bp2-score.critical{background:#fee2e2;color:#991b1b}.bp2-body{padding:16px 18px}.bp2-metrics{display:grid;grid-template-columns:repeat(2,1fr);gap:8px;margin-bottom:14px}.bp2-mini{padding:10px 12px;border-radius:12px;background:#f8fafc;border:1px solid #eef2f7}.bp2-mini b{display:block}.bp2-warnings{display:grid;gap:8px;margin:12px 0}.bp2-warning{border:1px solid #e5e7eb;border-radius:12px;padding:10px 12px;background:#fff}.bp2-warning.critical{border-color:#fecaca;background:#fff1f2}.bp2-warning.warning{border-color:#fde68a;background:#fffbeb}.bp2-warning.info{border-color:#bfdbfe;background:#eff6ff}.bp2-chip{display:inline-block;font-size:11px;text-transform:uppercase;letter-spacing:.04em;margin-right:6px;color:#64748b}.bp2-list{margin:8px 0 0;padding-left:18px;color:#475569}.bp2-footer{display:flex;gap:8px;flex-wrap:wrap;padding:0 18px 18px}.bp2-footer form{margin:0}.bp2-events{display:grid;gap:8px}.bp2-event{padding:10px 12px;border:1px solid #eef2f7;border-radius:12px;background:#f8fafc}.bp2-reports{display:grid;gap:8px}.bp2-report{display:flex;align-items:center;justify-content:space-between;gap:10px;padding:10px 12px;border:1px solid #eef2f7;border-radius:12px;background:#f8fafc}@media(max-width:900px){.bp2-hero{grid-template-columns:1fr}.bp2-summary{grid-template-columns:repeat(2,1fr)}}@media(max-width:620px){.bp2-grid{grid-template-columns:1fr}.bp2-metrics{grid-template-columns:1fr}.bp2-summary{grid-template-columns:1fr}.bp2-report{align-items:flex-start;flex-direction:column}}
</style>

<div class="bp2-hero">
    <section class="bp2-card bp2-card-pad">
        <h2 class="bp2-title">Business Pack 2</h2>
        <p class="bp2-muted">Операционный слой второй группы сложных вертикалей: автосалон, вакансии и резюме, каталог компаний, база знаний, благотворительный фонд, спортивная лига, крипто-портфель и SaaS Status. Раздел анализирует реальные данные, показывает риски, формирует очередь уведомлений и JSON-отчёт. Демо-данные не создаются.</p>
        <div class="bp2-summary">
            <div class="bp2-metric"><strong><?= (int)($summary['verticals'] ?? count($verticals)) ?></strong><span>вертикалей</span></div>
            <div class="bp2-metric"><strong><?= (int)($summary['warnings'] ?? 0) ?></strong><span>предупреждений</span></div>
            <div class="bp2-metric"><strong><?= (int)($summary['critical'] ?? 0) ?></strong><span>критичных</span></div>
            <div class="bp2-metric"><strong><?= (int)($summary['pending_notifications'] ?? 0) ?></strong><span>уведомлений</span></div>
        </div>
        <div class="bp2-actions">
            <form method="post"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)$csrf_token, ENT_QUOTES, 'UTF-8') ?>"><input type="hidden" name="business_pack2_action" value="scan_all"><button class="btn btn-primary" type="submit">Проверить все</button></form>
            <form method="post"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)$csrf_token, ENT_QUOTES, 'UTF-8') ?>"><input type="hidden" name="business_pack2_action" value="enqueue_digest"><button class="btn btn-secondary" type="submit">Сформировать дайджест</button></form>
            <form method="post"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)$csrf_token, ENT_QUOTES, 'UTF-8') ?>"><input type="hidden" name="business_pack2_action" value="json_report"><button class="btn btn-secondary" type="submit">JSON-отчёт</button></form>
        </div>
    </section>
    <aside class="bp2-card bp2-card-pad">
        <h3 style="margin-top:0">Последние события</h3>
        <div class="bp2-events">
        <?php foreach ((array)($summary['last_events'] ?? []) as $event): ?>
            <div class="bp2-event"><strong><?= htmlspecialchars((string)($event['title'] ?? ''), ENT_QUOTES, 'UTF-8') ?></strong><br><small><?= htmlspecialchars((string)($event['vertical_key'] ?? ''), ENT_QUOTES, 'UTF-8') ?> · <?= htmlspecialchars((string)($event['severity'] ?? ''), ENT_QUOTES, 'UTF-8') ?> · <?= htmlspecialchars((string)($event['created_at'] ?? ''), ENT_QUOTES, 'UTF-8') ?></small></div>
        <?php endforeach; ?>
        <?php if (empty($summary['last_events'])): ?><p class="bp2-muted">Событий пока нет. Нажмите «Проверить все», чтобы записать первый health scan.</p><?php endif; ?>
        </div>
    </aside>
</div>

<div class="bp2-grid">
<?php foreach ($verticals as $key => $vertical): ?>
    <?php $status = (string)($vertical['status'] ?? 'stable'); ?>
    <section class="bp2-card">
        <div class="bp2-head">
            <div style="display:flex;align-items:flex-start;justify-content:space-between;gap:12px">
                <div>
                    <h3><?= htmlspecialchars((string)($vertical['title'] ?? $key), ENT_QUOTES, 'UTF-8') ?></h3>
                    <p class="bp2-muted" style="margin:0"><?= htmlspecialchars((string)($vertical['purpose'] ?? ''), ENT_QUOTES, 'UTF-8') ?></p>
                </div>
                <span class="bp2-score <?= $status === 'stable' ? '' : htmlspecialchars($status, ENT_QUOTES, 'UTF-8') ?>"><?= (int)($vertical['score'] ?? 0) ?>%</span>
            </div>
        </div>
        <div class="bp2-body">
            <div class="bp2-metrics">
            <?php foreach ((array)($vertical['metrics'] ?? []) as $label => $value): ?>
                <div class="bp2-mini"><b><?= htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8') ?></b><span><?= htmlspecialchars((string)$label, ENT_QUOTES, 'UTF-8') ?></span></div>
            <?php endforeach; ?>
            </div>
            <div class="bp2-warnings">
            <?php foreach ((array)($vertical['warnings'] ?? []) as $warn): ?>
                <?php $level = (string)($warn['level'] ?? 'info'); ?>
                <div class="bp2-warning <?= htmlspecialchars($level, ENT_QUOTES, 'UTF-8') ?>"><span class="bp2-chip"><?= htmlspecialchars($level, ENT_QUOTES, 'UTF-8') ?></span><?= htmlspecialchars((string)($warn['message'] ?? ''), ENT_QUOTES, 'UTF-8') ?></div>
            <?php endforeach; ?>
            <?php if (empty($vertical['warnings'])): ?><div class="bp2-warning info">Критичных предупреждений нет.</div><?php endif; ?>
            </div>
            <strong>Рекомендуемые действия</strong>
            <ul class="bp2-list">
            <?php foreach ((array)($vertical['actions'] ?? []) as $actionText): ?><li><?= htmlspecialchars((string)$actionText, ENT_QUOTES, 'UTF-8') ?></li><?php endforeach; ?>
            </ul>
        </div>
        <div class="bp2-footer">
            <form method="post"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)$csrf_token, ENT_QUOTES, 'UTF-8') ?>"><input type="hidden" name="business_pack2_action" value="scan_vertical"><input type="hidden" name="vertical" value="<?= htmlspecialchars((string)$key, ENT_QUOTES, 'UTF-8') ?>"><button class="btn btn-primary" type="submit">Проверить</button></form>
            <form method="post"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)$csrf_token, ENT_QUOTES, 'UTF-8') ?>"><input type="hidden" name="business_pack2_action" value="enqueue_digest"><input type="hidden" name="vertical" value="<?= htmlspecialchars((string)$key, ENT_QUOTES, 'UTF-8') ?>"><button class="btn btn-secondary" type="submit">Дайджест</button></form>
            <?php if (!empty($vertical['page'])): ?><a class="btn btn-secondary" href="?page=<?= urlencode((string)$vertical['page']) ?>">Админка</a><?php endif; ?>
            <?php if (!empty($vertical['public_url'])): ?><a class="btn btn-secondary" href="<?= htmlspecialchars((string)$vertical['public_url'], ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener">Сайт</a><?php endif; ?>
        </div>
    </section>
<?php endforeach; ?>
</div>

<?php if ($reports): ?>
<div class="admin-card" style="margin-top:18px">
    <h3 style="margin-top:0">Последние JSON-отчёты</h3>
    <div class="bp2-reports">
    <?php foreach ($reports as $file): ?>
        <div class="bp2-report"><div><strong><?= htmlspecialchars((string)($file['filename'] ?? ''), ENT_QUOTES, 'UTF-8') ?></strong><br><small><?= htmlspecialchars((string)($file['created_at'] ?? ''), ENT_QUOTES, 'UTF-8') ?> · <?= number_format(((int)($file['size'] ?? 0)) / 1024, 1, ',', ' ') ?> КБ</small></div><a class="btn btn-secondary" href="<?= htmlspecialchars((string)($file['url'] ?? '#'), ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener">Скачать</a></div>
    <?php endforeach; ?>
    </div>
</div>
<?php endif; ?>
