<?php
$h = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$packs = is_array($vertical_monitor_packs ?? null) ? $vertical_monitor_packs : [];
$verticals = is_array($vertical_monitor_verticals ?? null) ? $vertical_monitor_verticals : [];
$summaryMonitor = is_array($vertical_monitor_summary ?? null) ? $vertical_monitor_summary : [];
$events = is_array($vertical_monitor_events ?? null) ? $vertical_monitor_events : [];
$reports = is_array($vertical_monitor_recent_reports ?? null) ? $vertical_monitor_recent_reports : [];
$result = is_array($vertical_center_result ?? null) ? $vertical_center_result : [];
$resultType = (string)($vertical_center_result_type ?? '');

$contracts = is_array($vertical_contracts ?? null) ? $vertical_contracts : (is_array($contracts ?? null) ? $contracts : []);
$summaryContracts = is_array($vertical_contract_summary ?? null) ? $vertical_contract_summary : (is_array($summary ?? null) ? $summary : []);
$operations = is_array($vertical_operations ?? null) ? $vertical_operations : [];
$exports = is_array($vertical_operations_exports ?? null) ? $vertical_operations_exports : [];

$notifySummary = is_array($vertical_notification_summary ?? null) ? $vertical_notification_summary : [];
$notifyPending = is_array($vertical_notification_pending ?? null) ? $vertical_notification_pending : [];
$notifyFailed = is_array($vertical_notification_failed ?? null) ? $vertical_notification_failed : [];
$notifyLogs = is_array($vertical_notification_logs ?? null) ? $vertical_notification_logs : [];
$activation = is_array($vertical_activation ?? null) ? $vertical_activation : [];
$activationSummary = is_array($activation['summary'] ?? null) ? $activation['summary'] : [];
$activationVerticals = is_array($activation['verticals'] ?? null) ? $activation['verticals'] : [];
$activeVertical = is_array($activation['active_vertical'] ?? null) ? $activation['active_vertical'] : [];
$businessReadiness = is_array($vertical_business_readiness ?? null) ? $vertical_business_readiness : [];
$businessReadinessSummary = is_array($vertical_business_readiness_summary ?? null) ? $vertical_business_readiness_summary : [];
?>

<?php if (!empty($message)): ?><div class="alert alert-success"><?= $h($message) ?></div><?php endif; ?>
<?php if (!empty($error)): ?><div class="alert alert-error"><?= $h($error) ?></div><?php endif; ?>

<?php if (!empty($result['url'])): ?>
<div class="admin-card vc-ready-file">
    <h3><?= $resultType === 'csv' ? 'CSV-файл готов' : 'Отчёт готов' ?></h3>
    <p>Файл создан в закрытом каталоге <code>data/exports/verticals/</code>.</p>
    <a class="btn btn-primary" href="<?= $h($result['url']) ?>" target="_blank" rel="noopener">Скачать файл</a>
    <span><?= $h($result['filename'] ?? '') ?></span>
</div>
<?php endif; ?>

<style>
.vc-tabs{position:sticky;top:0;z-index:20;display:flex;gap:8px;flex-wrap:wrap;padding:10px;margin:-8px -2px 18px;background:rgba(248,250,252,.92);backdrop-filter:blur(10px);border:1px solid #e5e7eb;border-radius:18px}.vc-tabs a{display:inline-flex;align-items:center;gap:8px;padding:10px 13px;border-radius:999px;background:#fff;border:1px solid #e5e7eb;color:#334155;text-decoration:none;font-weight:700;font-size:13px}.vc-tabs a:hover{border-color:#2563eb;color:#1d4ed8}.vc-hero{display:grid;grid-template-columns:1.4fr .9fr;gap:18px;margin-bottom:18px}.vc-card{border:1px solid #e5e7eb;border-radius:22px;background:#fff;box-shadow:0 16px 42px rgba(15,23,42,.06);overflow:hidden}.vc-pad{padding:22px}.vc-title{margin:0 0 8px;font-size:27px}.vc-muted{color:#64748b;line-height:1.55}.vc-ready-file{margin-bottom:18px;border-left:4px solid #2563eb}.vc-ready-file p{color:#64748b;margin:6px 0 14px}.vc-ready-file span{margin-left:10px;color:#64748b;font-size:13px}.vc-summary{display:grid;grid-template-columns:repeat(5,1fr);gap:10px;margin-top:16px}.vc-metric{padding:13px;border:1px solid #e5e7eb;border-radius:15px;background:#f8fafc}.vc-metric strong{font-size:23px;display:block;color:#0f172a}.vc-actions{display:flex;gap:8px;flex-wrap:wrap;margin-top:16px}.vc-actions form{margin:0}.vc-section{margin-top:22px;scroll-margin-top:90px}.vc-section-head{display:flex;justify-content:space-between;gap:16px;align-items:flex-end;margin:0 0 12px}.vc-section-head h2{margin:0}.vc-packs{display:grid;grid-template-columns:repeat(3,1fr);gap:14px;margin-bottom:18px}.vc-pack-head{padding:17px 18px;background:linear-gradient(135deg,#f8fafc,#eef2ff);border-bottom:1px solid #e5e7eb}.vc-pack-head h3{margin:0 0 5px}.vc-pack-body{padding:16px 18px}.vc-pack-stats{display:grid;grid-template-columns:repeat(3,1fr);gap:8px}.vc-mini{padding:10px 12px;border:1px solid #eef2f7;background:#f8fafc;border-radius:12px}.vc-mini b{display:block}.vc-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(330px,1fr));gap:16px}.vc-vhead{padding:16px 18px;display:flex;justify-content:space-between;gap:12px;background:#f8fafc;border-bottom:1px solid #eef2f7}.vc-vhead h3{margin:0 0 5px}.vc-score{display:inline-flex;align-items:center;justify-content:center;min-width:64px;height:38px;padding:6px 10px;border-radius:999px;font-weight:800;background:#dcfce7;color:#166534}.vc-score.attention{background:#fef3c7;color:#92400e}.vc-score.critical{background:#fee2e2;color:#991b1b}.vc-body{padding:16px 18px}.vc-warnings{display:grid;gap:8px;margin:12px 0}.vc-warning{border:1px solid #e5e7eb;border-radius:12px;padding:10px 12px;background:#fff}.vc-warning.critical{border-color:#fecaca;background:#fff1f2}.vc-warning.warning{border-color:#fde68a;background:#fffbeb}.vc-warning.info{border-color:#bfdbfe;background:#eff6ff}.vc-chip{display:inline-block;font-size:11px;text-transform:uppercase;letter-spacing:.04em;margin-right:6px;color:#64748b}.vc-footer{display:flex;gap:8px;flex-wrap:wrap;padding:0 18px 18px}.vc-footer form{margin:0}.vc-contract-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(300px,1fr));gap:14px}.vc-contract-card{background:#fff;border:1px solid #e5e9f2;border-radius:18px;padding:14px;box-shadow:0 8px 22px rgba(15,23,42,.05)}.vc-contract-card header{display:flex;align-items:flex-start;justify-content:space-between;gap:12px}.vc-contract-card h3{margin:0 0 4px;font-size:1rem}.vc-contract-card header strong{font-size:1.35rem;color:#1e3c72}.vc-bar{height:9px;border-radius:999px;background:#e2e8f0;overflow:hidden;margin:12px 0}.vc-bar i{display:block;height:100%;border-radius:inherit;background:linear-gradient(90deg,#2563eb,#22c55e)}.vc-contract-list{display:grid;gap:4px;border-radius:10px;padding:9px 10px;font-size:.88rem}.vc-contract-list.missing{background:#fff7ed;color:#9a3412}.vc-contract-list.ok{background:#ecfdf5;color:#047857}.vc-contract-card details{margin-top:10px}.vc-contract-card summary{cursor:pointer;font-weight:700;color:#1e3c72}.vc-columns{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12px;margin-top:12px}.vc-columns ul{margin:6px 0 0;padding-left:18px;color:#475569}.vc-op-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(330px,1fr));gap:16px;align-items:start}.vc-op-card{border:1px solid #e5e7eb;border-radius:18px;background:#fff;box-shadow:0 10px 30px rgba(15,23,42,.04);overflow:hidden}.vc-op-head{padding:18px;background:linear-gradient(135deg,#f8fafc,#eef2ff);border-bottom:1px solid #e5e7eb}.vc-op-head h3{margin:0 0 8px}.vc-op-meta{display:flex;gap:8px;flex-wrap:wrap;margin-top:12px}.vc-badge{font-size:12px;padding:5px 8px;border-radius:999px;background:#e0f2fe;color:#075985;text-decoration:none}.vc-op-body{padding:16px 18px}.vc-op-entity{border:1px solid #eef2f7;border-radius:14px;padding:12px;margin-bottom:12px;background:#fff}.vc-op-row{display:flex;align-items:center;justify-content:space-between;gap:10px;margin-bottom:10px}.vc-op-title{font-weight:700}.vc-op-count{font-size:12px;color:#64748b;white-space:nowrap}.vc-op-actions{display:grid;grid-template-columns:1fr 1fr;gap:8px}.vc-op-actions form{margin:0}.vc-op-actions .btn{width:100%;justify-content:center;text-align:center}.vc-import{grid-column:1/-1;display:grid;grid-template-columns:1fr auto;gap:8px;align-items:center}.vc-import input[type=file]{min-width:0;width:100%;border:1px solid #dbe3ef;border-radius:10px;padding:8px;background:#f8fafc}.vc-disabled{opacity:.55}.vc-list{display:grid;gap:8px}.vc-list-item{display:flex;align-items:center;justify-content:space-between;gap:12px;padding:10px 12px;border:1px solid #eef2f7;border-radius:12px;background:#f8fafc}.vc-events{display:grid;gap:8px;max-height:520px;overflow:auto}.vc-event{padding:10px 12px;border:1px solid #eef2f7;border-radius:12px;background:#f8fafc}.vc-notify-grid{display:grid;grid-template-columns:1fr 1fr;gap:16px}.vc-log{display:grid;gap:8px;max-height:360px;overflow:auto}.vc-notify-item,.vc-log-row{border:1px solid #eef2f7;border-radius:12px;background:#f8fafc;padding:10px 12px}.vc-notify-item.failed{border-color:#fecaca;background:#fff1f2}.vc-status{display:inline-flex;padding:3px 7px;border-radius:999px;font-size:11px;background:#e2e8f0;color:#475569}.vc-status.pending{background:#fef3c7;color:#92400e}.vc-status.sent{background:#dcfce7;color:#166534}.vc-status.failed{background:#fee2e2;color:#991b1b}.vc-notify-meta{color:#64748b;font-size:12px}.vc-active-box{border:1px solid #bfdbfe;background:linear-gradient(135deg,#eff6ff,#f8fafc);border-radius:18px;padding:14px}.vc-active-box h3{margin:0 0 6px}.vc-activate-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(300px,1fr));gap:14px}.vc-activate-card{border:1px solid #e5e7eb;border-radius:18px;background:#fff;box-shadow:0 10px 28px rgba(15,23,42,.04);overflow:hidden}.vc-activate-card.is-active{border-color:#2563eb;box-shadow:0 18px 42px rgba(37,99,235,.12)}.vc-activate-card.is-disabled{opacity:.72}.vc-activate-head{padding:16px 18px;background:#f8fafc;border-bottom:1px solid #eef2f7;display:flex;justify-content:space-between;gap:12px}.vc-activate-head h3{margin:0 0 5px}.vc-mode{display:inline-flex;align-items:center;white-space:nowrap;height:28px;border-radius:999px;padding:0 9px;font-size:12px;font-weight:800;background:#e2e8f0;color:#475569}.vc-mode.active{background:#dbeafe;color:#1d4ed8}.vc-mode.enabled{background:#dcfce7;color:#166534}.vc-mode.disabled{background:#fee2e2;color:#991b1b}.vc-route-list{margin:10px 0 0;padding-left:18px;color:#64748b;font-size:13px}.vc-activation-actions{display:flex;gap:8px;flex-wrap:wrap;padding:0 18px 18px}.vc-activation-actions form{margin:0}.vc-business-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(330px,1fr));gap:14px}.vc-business-card{border:1px solid #e5e7eb;border-radius:18px;background:#fff;box-shadow:0 10px 28px rgba(15,23,42,.04);overflow:hidden}.vc-business-head{display:flex;justify-content:space-between;gap:12px;padding:15px 18px;background:linear-gradient(135deg,#f8fafc,#f1f5f9);border-bottom:1px solid #e5e7eb}.vc-business-head h3{margin:0 0 4px}.vc-business-body{padding:15px 18px}.vc-business-cols{display:grid;grid-template-columns:1fr 1fr;gap:10px}.vc-business-cols ul{margin:6px 0 0;padding-left:18px}.vc-score.production_ready{background:#dcfce7;color:#166534}.vc-score.near_ready{background:#dbeafe;color:#1d4ed8}.vc-score.mvp_plus{background:#fef3c7;color:#92400e}.vc-score.mvp,.vc-score.needs_buildout{background:#fee2e2;color:#991b1b}
@media(max-width:1100px){.vc-summary{grid-template-columns:repeat(3,1fr)}.vc-packs,.vc-hero,.vc-notify-grid{grid-template-columns:1fr}}@media(max-width:720px){.vc-tabs{position:static}.vc-summary,.vc-columns,.vc-op-grid,.vc-business-cols{grid-template-columns:1fr}.vc-section-head{display:block}.vc-op-actions,.vc-import{grid-template-columns:1fr}.vc-list-item{align-items:flex-start;flex-direction:column}.vc-title{font-size:22px}}
</style>

<nav class="vc-tabs" aria-label="Разделы центра вертикалей">
    <a href="#overview">Обзор</a>
    <a href="#activation">Активация</a>
    <a href="#contracts">Контракт</a>
    <a href="#business-readiness">Бизнес-готовность</a>
    <a href="#operations">Импорт / экспорт</a>
    <a href="#events">События</a>
    <a href="#notifications">Уведомления</a>
    <a href="#reports">Отчёты</a>
</nav>

<section class="vc-hero vc-section" id="overview">
    <div class="vc-card vc-pad">
        <h1 class="vc-title">Единый центр профильных вертикалей</h1>
        <p class="vc-muted">Здесь собраны готовность, операции с реальными CSV-данными, health-scan, события, уведомления и отчёты по всем профильным вертикалям. Отдельные страницы Business Pack больше не нужны.</p>
        <div class="vc-summary">
            <div class="vc-metric"><strong><?= (int)($summaryMonitor['verticals'] ?? count($verticals)) ?></strong><span>вертикалей</span></div>
            <div class="vc-metric"><strong><?= (int)($summaryMonitor['avg_score'] ?? 0) ?>%</strong><span>здоровье</span></div>
            <div class="vc-metric"><strong><?= (int)($summaryContracts['average_score'] ?? 0) ?>%</strong><span>контракт</span></div>
            <div class="vc-metric"><strong><?= (int)($businessReadinessSummary['average_business_score'] ?? 0) ?>%</strong><span>бизнес</span></div>
            <div class="vc-metric"><strong><?= (int)($summaryMonitor['warnings'] ?? 0) ?></strong><span>предупреждений</span></div>
            <div class="vc-metric"><strong><?= (int)($notifySummary['pending'] ?? 0) ?></strong><span>уведомлений</span></div>
        </div>
        <div class="vc-actions">
            <form method="post"><input type="hidden" name="csrf_token" value="<?= $h($csrf_token) ?>"><input type="hidden" name="vertical_monitor_action" value="scan_all"><button class="btn btn-primary" type="submit">Проверить активную вертикаль</button></form>
            <form method="post"><input type="hidden" name="csrf_token" value="<?= $h($csrf_token) ?>"><input type="hidden" name="vertical_monitor_action" value="enqueue_digest"><button class="btn btn-secondary" type="submit">Создать дайджест</button></form>
            <form method="post"><input type="hidden" name="csrf_token" value="<?= $h($csrf_token) ?>"><input type="hidden" name="vertical_monitor_action" value="json_report"><button class="btn btn-secondary" type="submit">JSON-отчёт</button></form>
            <form method="post"><input type="hidden" name="csrf_token" value="<?= $h($csrf_token) ?>"><input type="hidden" name="vertical_monitor_action" value="business_readiness_report"><button class="btn btn-secondary" type="submit">Отчёт бизнес-готовности</button></form>
            <a class="btn btn-secondary" href="?page=utilities&action=final_audit">Финальный аудит 12 блоков</a>
        </div>
    </div>
    <div class="vc-card vc-pad">
        <h3 style="margin-top:0">Активный режим сайта</h3>
        <?php if ($activeVertical): ?>
            <div class="vc-active-box"><h3><?= $h($activeVertical['title'] ?? '') ?></h3><p class="vc-muted" style="margin:0">Публичный сайт сейчас работает как профильная вертикаль. Стандартный билдер колонок отключён, используется собственный профильный макет.</p></div>
        <?php else: ?>
            <div class="vc-active-box"><h3><?= $h($activation['active_template'] ?? 'default') ?></h3><p class="vc-muted" style="margin:0">Активен стандартный шаблон сайта. Runtime всех вертикалей остановлен: их маршруты, админ-модули, мониторинг и фоновые задачи не запускаются.</p></div>
        <?php endif; ?>
        <div class="vc-summary" style="grid-template-columns:repeat(2,1fr)">
            <div class="vc-metric"><strong><?= (int)($activationSummary['enabled'] ?? 0) ?></strong><span>активно</span></div>
            <div class="vc-metric"><strong><?= (int)($activationSummary['inactive'] ?? 0) ?></strong><span>неактивно</span></div>
            <div class="vc-metric"><strong><?= (int)($activationSummary['template_ready'] ?? 0) ?></strong><span>layout готов</span></div>
            <div class="vc-metric"><strong><?= (int)($notifySummary['pending'] ?? 0) ?></strong><span>уведомлений</span></div>
        </div>
        <p class="vc-muted">Управление активацией находится во вкладке <a href="#activation">Активация</a>.</p>
    </div>
</section>


<section class="vc-section" id="activation">
    <div class="vc-section-head"><div><h2>Активация и рабочий режим</h2><p class="vc-muted"><?= $h($activation['note'] ?? 'Активация меняет публичный шаблон сайта. Демо-данные не создаются.') ?></p></div><a class="btn btn-secondary" href="?page=templates">Стандартные шаблоны</a></div>
    <div class="vc-activate-grid">
    <?php foreach ($activationVerticals as $slug => $vertical): $mode = (string)($vertical['mode'] ?? 'inactive'); $isActive = !empty($vertical['is_active']); $isEnabled = !empty($vertical['is_enabled']); ?>
        <section class="vc-activate-card <?= $isActive ? 'is-active' : 'is-disabled' ?>">
            <div class="vc-activate-head"><div><h3><?= $h($vertical['title'] ?? $slug) ?></h3><code><?= $h($slug) ?></code></div><span class="vc-mode <?= $h($mode) ?>"><?= $isActive ? 'активна' : ($isEnabled ? 'включена' : 'скрыта') ?></span></div>
            <div class="vc-body">
                <p class="vc-muted" style="margin:0">Сущностей: <?= count((array)($vertical['entities'] ?? [])) ?> · Таблиц: <?= count((array)($vertical['tables'] ?? [])) ?> · Cron: <?= count((array)($vertical['cron'] ?? [])) ?></p>
                <?php if (!empty($vertical['public_routes'])): ?><ul class="vc-route-list"><?php foreach (array_slice((array)$vertical['public_routes'], 0, 4) as $route): ?><li><code><?= $h($route) ?></code></li><?php endforeach; ?></ul><?php endif; ?>
                <?php if (empty($vertical['template_ready'])): ?><div class="vc-warning warning" style="margin-top:10px">layout.php не найден, активация недоступна.</div><?php endif; ?>
            </div>
            <div class="vc-activation-actions">
                <form method="post"><input type="hidden" name="csrf_token" value="<?= $h($csrf_token) ?>"><input type="hidden" name="vertical_activation_action" value="activate_vertical"><input type="hidden" name="vertical" value="<?= $h($slug) ?>"><button class="btn btn-primary" type="submit" <?= (!empty($vertical['template_ready']) && !$isActive) ? '' : 'disabled' ?>>Активировать</button></form>
                <?php if ($isActive && !empty($vertical['admin_page'])): ?><a class="btn btn-secondary" href="?page=<?= urlencode((string)$vertical['admin_page']) ?>">Админка</a><?php endif; ?>
                <?php if ($isActive && !empty($vertical['public_url'])): ?><a class="btn btn-secondary" href="<?= $h($vertical['public_url']) ?>" target="_blank" rel="noopener">Сайт</a><?php endif; ?>
            </div>
        </section>
    <?php endforeach; ?>
    </div>
</section>

<section class="vc-section">
    <div class="vc-packs">
    <?php foreach ($packs as $packId => $pack): $ps = (array)($pack['summary'] ?? []); ?>
        <section class="vc-card">
            <div class="vc-pack-head">
                <h3><?= $h($pack['title'] ?? $packId) ?></h3>
                <p class="vc-muted" style="margin:0"><?= $h($pack['subtitle'] ?? '') ?></p>
            </div>
            <div class="vc-pack-body">
                <div class="vc-pack-stats">
                    <div class="vc-mini"><b><?= (int)($ps['verticals'] ?? count((array)($pack['verticals'] ?? []))) ?></b><span>вертикалей</span></div>
                    <div class="vc-mini"><b><?= (int)($ps['warnings'] ?? 0) ?></b><span>предупреждений</span></div>
                    <div class="vc-mini"><b><?= (int)($ps['critical'] ?? 0) ?></b><span>критичных</span></div>
                </div>
                <div class="vc-actions">
                    <form method="post"><input type="hidden" name="csrf_token" value="<?= $h($csrf_token) ?>"><input type="hidden" name="vertical_monitor_action" value="scan_pack"><input type="hidden" name="pack" value="<?= $h($packId) ?>"><button class="btn btn-primary" type="submit">Проверить активную вертикаль</button></form>
                    <form method="post"><input type="hidden" name="csrf_token" value="<?= $h($csrf_token) ?>"><input type="hidden" name="vertical_monitor_action" value="enqueue_digest"><input type="hidden" name="pack" value="<?= $h($packId) ?>"><button class="btn btn-secondary" type="submit">Дайджест</button></form>
                </div>
            </div>
        </section>
    <?php endforeach; ?>
    </div>
</section>

<section class="vc-section" id="contracts">
    <div class="vc-section-head"><div><h2>Готовность и контракты</h2><p class="vc-muted">Аудит вертикалей без демо-данных: проверяются layout, template.json, миграции, контроллеры, сервисы, маршруты, KPI, настройки, импорт/экспорт и документация.</p></div></div>
    <div class="vc-summary" style="margin-bottom:14px">
        <div class="vc-metric"><strong><?= (int)($summaryContracts['total'] ?? count($contracts)) ?></strong><span>вертикалей</span></div>
        <div class="vc-metric"><strong><?= (int)($summaryContracts['average_score'] ?? 0) ?>%</strong><span>средняя готовность</span></div>
        <div class="vc-metric"><strong><?= (int)($summaryContracts['ready_90'] ?? 0) ?></strong><span>90%+</span></div>
        <div class="vc-metric"><strong><?= (int)($summaryContracts['needs_work'] ?? 0) ?></strong><span>доработать</span></div>
        <div class="vc-metric"><strong>Нет</strong><span>демо-данных</span></div>
    </div>
    <div class="vc-contract-grid">
    <?php foreach ($contracts as $slug => $contract): $score = (int)($contract['score'] ?? 0); $labels = (array)($contract['labels'] ?? []); $missing = (array)($contract['missing'] ?? []); $present = (array)($contract['present'] ?? []); $details = (array)($contract['details'] ?? []); ?>
        <section class="vc-contract-card">
            <header><div><h3><?= $h($contract['title'] ?? $slug) ?></h3><code><?= $h($slug) ?></code></div><strong><?= $score ?>%</strong></header>
            <div class="vc-bar"><i style="width:<?= max(0, min(100, $score)) ?>%"></i></div>
            <p class="vc-muted" style="margin:0 0 10px"><?= $h($contract['status'] ?? '') ?></p>
            <?php if ($missing): ?><div class="vc-contract-list missing"><b>Доработать:</b><span><?= $h(implode(', ', array_map(static fn($key) => $labels[$key] ?? $key, array_slice($missing, 0, 6)))) ?></span></div><?php else: ?><div class="vc-contract-list ok"><b>Контракт закрыт.</b></div><?php endif; ?>
            <details><summary>Показать контракт</summary><div class="vc-columns"><div><b>Есть</b><ul><?php foreach ($present as $key): ?><li><?= $h($labels[$key] ?? $key) ?></li><?php endforeach; ?></ul></div><div><b>Сущности</b><ul><?php foreach (array_slice((array)($details['entities'] ?? []), 0, 12) as $entity): ?><li><?= $h($entity) ?></li><?php endforeach; ?></ul></div><div><b>Маршруты</b><ul><?php foreach (array_slice((array)($details['public_routes'] ?? []), 0, 8) as $route): ?><li><code><?= $h($route) ?></code></li><?php endforeach; ?></ul></div></div><p class="vc-muted"><?= $h($contract['demo_data_note'] ?? 'Демо-данные не используются.') ?></p></details>
        </section>
    <?php endforeach; ?>
    </div>
</section>


<section class="vc-section" id="business-readiness">
    <div class="vc-section-head"><div><h2>Реальная бизнес-готовность</h2><p class="vc-muted">Это отдельный показатель: он не равен техническому контракту. Контракт показывает наличие каркаса, а бизнес-готовность показывает, насколько вертикаль готова как конечный продукт для владельца сайта.</p></div></div>
    <div class="vc-summary" style="margin-bottom:14px">
        <div class="vc-metric"><strong><?= (int)($businessReadinessSummary['total'] ?? count($businessReadiness)) ?></strong><span>вертикалей</span></div>
        <div class="vc-metric"><strong><?= (int)($businessReadinessSummary['average_business_score'] ?? 0) ?>%</strong><span>средний business-score</span></div>
        <div class="vc-metric"><strong><?= (int)($businessReadinessSummary['real_90_plus'] ?? 0) ?></strong><span>реально 90%+</span></div>
        <div class="vc-metric"><strong><?= (int)($businessReadinessSummary['needs_product_work'] ?? 0) ?></strong><span>нужна доработка</span></div>
        <div class="vc-metric"><strong><?= (int)($businessReadinessSummary['critical_under_70'] ?? 0) ?></strong><span>ниже 70%</span></div>
    </div>
    <div class="vc-business-grid">
    <?php foreach ($businessReadiness as $slug => $item): $score=(int)($item['business_score'] ?? 0); $status=(string)($item['status'] ?? ''); ?>
        <section class="vc-business-card">
            <div class="vc-business-head"><div><h3><?= $h($item['title'] ?? $slug) ?></h3><p class="vc-muted" style="margin:0"><code><?= $h($slug) ?></code> · контракт <?= (int)($item['contract_score'] ?? 0) ?>%</p></div><span class="vc-score <?= $h($status) ?>"><?= $score ?>%</span></div>
            <div class="vc-business-body">
                <p class="vc-muted" style="margin-top:0">До 100%: <?= (int)($item['gap_to_100'] ?? 0) ?>%. <?= $h($item['note'] ?? '') ?></p>
                <?php if (!empty($item['services'])): ?><div class="vc-op-meta" style="margin:0 0 12px"><?php foreach ((array)$item['services'] as $service): ?><span class="vc-badge"><?= $h($service) ?></span><?php endforeach; ?></div><?php endif; ?>
                <div class="vc-business-cols">
                    <div><strong>Есть</strong><ul><?php foreach (array_slice((array)($item['implemented'] ?? []), 0, 5) as $ok): ?><li><?= $h($ok) ?></li><?php endforeach; ?></ul></div>
                    <div><strong>Доработать</strong><ul><?php foreach (array_slice((array)($item['missing'] ?? []), 0, 6) as $miss): ?><li><?= $h($miss) ?></li><?php endforeach; ?></ul></div>
                </div>
                <?php if (!empty($item['next_steps'])): ?><details style="margin-top:10px"><summary>Следующие шаги и критерии приёмки</summary><div class="vc-business-cols"><div><strong>Шаги</strong><ul><?php foreach ((array)$item['next_steps'] as $step): ?><li><?= $h($step) ?></li><?php endforeach; ?></ul></div><div><strong>Приёмка</strong><ul><?php foreach ((array)($item['acceptance'] ?? []) as $a): ?><li><?= $h($a) ?></li><?php endforeach; ?></ul></div></div></details><?php endif; ?>
            </div>
        </section>
    <?php endforeach; ?>
    </div>
</section>

<section class="vc-section" id="operations">
    <div class="vc-section-head"><div><h2>Импорт / экспорт реальных данных</h2><p class="vc-muted">Операции по всем 20 вертикалям находятся здесь. CSV-шаблон, импорт и экспорт работают только с реальными данными администратора.</p></div></div>
    <div class="vc-op-grid">
    <?php foreach ($operations as $vKey => $vertical): $entities = (array)($vertical['entities'] ?? []); ?>
        <section class="vc-op-card">
            <div class="vc-op-head">
                <h3><?= $h($vertical['title'] ?? $vKey) ?></h3>
                <p class="vc-muted" style="margin:0"><?= $h($vertical['purpose'] ?? '') ?></p>
                <div class="vc-op-meta"><span class="vc-badge">Таблицы: <?= (int)($vertical['ready_entities'] ?? 0) ?>/<?= (int)($vertical['total_entities'] ?? 0) ?></span><span class="vc-badge">Записей: <?= (int)($vertical['total_count'] ?? 0) ?></span><?php if (!empty($vertical['page'])): ?><a class="vc-badge" href="?page=<?= urlencode((string)$vertical['page']) ?>">Админка</a><?php endif; ?><?php if (!empty($vertical['public_url'])): ?><a class="vc-badge" href="<?= $h($vertical['public_url']) ?>" target="_blank" rel="noopener">Сайт</a><?php endif; ?></div>
            </div>
            <div class="vc-op-body">
            <?php foreach ($entities as $eKey => $entity): $tableReady = !empty($entity['table_ready']); $canImport = !empty($entity['can_import']); $canExport = !empty($entity['can_export']); ?>
                <div class="vc-op-entity <?= $tableReady ? '' : 'vc-disabled' ?>">
                    <div class="vc-op-row"><span class="vc-op-title"><?= $h($entity['title'] ?? $eKey) ?></span><span class="vc-op-count"><?= $tableReady ? ((int)($entity['count'] ?? 0) . ' записей') : 'таблица не найдена' ?></span></div>
                    <div class="vc-op-actions">
                        <form method="post"><input type="hidden" name="csrf_token" value="<?= $h($csrf_token) ?>"><input type="hidden" name="vertical_operation_action" value="csv_template"><input type="hidden" name="vertical" value="<?= $h($vKey) ?>"><input type="hidden" name="entity" value="<?= $h($eKey) ?>"><button class="btn btn-secondary" type="submit" <?= $canImport ? '' : 'disabled' ?>>CSV-шаблон</button></form>
                        <form method="post"><input type="hidden" name="csrf_token" value="<?= $h($csrf_token) ?>"><input type="hidden" name="vertical_operation_action" value="export_csv"><input type="hidden" name="vertical" value="<?= $h($vKey) ?>"><input type="hidden" name="entity" value="<?= $h($eKey) ?>"><button class="btn btn-primary" type="submit" <?= $canExport && $tableReady ? '' : 'disabled' ?>>Экспорт</button></form>
                        <form class="vc-import" method="post" enctype="multipart/form-data"><input type="hidden" name="csrf_token" value="<?= $h($csrf_token) ?>"><input type="hidden" name="vertical_operation_action" value="import_csv"><input type="hidden" name="vertical" value="<?= $h($vKey) ?>"><input type="hidden" name="entity" value="<?= $h($eKey) ?>"><input type="file" name="csv_file" accept=".csv,text/csv" <?= $canImport && $tableReady ? '' : 'disabled' ?>><button class="btn btn-primary" type="submit" <?= $canImport && $tableReady ? '' : 'disabled' ?>>Импорт</button></form>
                    </div>
                </div>
            <?php endforeach; ?>
            </div>
        </section>
    <?php endforeach; ?>
    </div>
</section>

<section class="vc-section" id="events">
    <div class="vc-section-head"><div><h2>Здоровье, события и вертикали</h2><p class="vc-muted">Карточки показывают текущий health-score, предупреждения и быстрые действия по каждой вертикали.</p></div></div>
    <div class="vc-grid">
    <?php foreach ($verticals as $key => $vertical): $status = (string)($vertical['status'] ?? 'stable'); ?>
        <section class="vc-card">
            <div class="vc-vhead"><div><h3><?= $h($vertical['title'] ?? $key) ?></h3><p class="vc-muted" style="margin:0"><?= $h($vertical['pack_title'] ?? '') ?> · <?= $h($vertical['purpose'] ?? '') ?></p></div><span class="vc-score <?= $status === 'stable' ? '' : $h($status) ?>"><?= (int)($vertical['score'] ?? 0) ?>%</span></div>
            <div class="vc-body"><div class="vc-warnings"><?php foreach (array_slice((array)($vertical['warnings'] ?? []), 0, 3) as $warn): $level = (string)($warn['level'] ?? 'info'); ?><div class="vc-warning <?= $h($level) ?>"><span class="vc-chip"><?= $h($level) ?></span><?= $h($warn['message'] ?? '') ?></div><?php endforeach; ?><?php if (empty($vertical['warnings'])): ?><div class="vc-warning info">Критичных предупреждений нет.</div><?php endif; ?></div></div>
            <div class="vc-footer"><form method="post"><input type="hidden" name="csrf_token" value="<?= $h($csrf_token) ?>"><input type="hidden" name="vertical_monitor_action" value="scan_vertical"><input type="hidden" name="pack" value="<?= $h($vertical['pack_id'] ?? '') ?>"><input type="hidden" name="vertical" value="<?= $h($key) ?>"><button class="btn btn-primary" type="submit">Проверить</button></form><form method="post"><input type="hidden" name="csrf_token" value="<?= $h($csrf_token) ?>"><input type="hidden" name="vertical_monitor_action" value="enqueue_digest"><input type="hidden" name="pack" value="<?= $h($vertical['pack_id'] ?? '') ?>"><input type="hidden" name="vertical" value="<?= $h($key) ?>"><button class="btn btn-secondary" type="submit">Дайджест</button></form><?php if (!empty($vertical['page'])): ?><a class="btn btn-secondary" href="?page=<?= urlencode((string)$vertical['page']) ?>">Админка</a><?php endif; ?><?php if (!empty($vertical['public_url'])): ?><a class="btn btn-secondary" href="<?= $h($vertical['public_url']) ?>" target="_blank" rel="noopener">Сайт</a><?php endif; ?></div>
        </section>
    <?php endforeach; ?>
    </div>
    <div class="vc-card vc-pad" style="margin-top:16px"><h3 style="margin-top:0">Последние бизнес-события</h3><div class="vc-events"><?php foreach ($events as $event): ?><div class="vc-event"><strong><?= $h($event['title'] ?? $event['event_type'] ?? 'Событие') ?></strong><br><span class="vc-muted"><?= $h($event['vertical_key'] ?? '') ?> · <?= $h($event['pack_title'] ?? '') ?> · <?= $h($event['created_at'] ?? '') ?></span><br><?= $h($event['message'] ?? '') ?></div><?php endforeach; ?><?php if (!$events): ?><p class="vc-muted">Событий пока нет. Запустите проверку вертикалей.</p><?php endif; ?></div></div>
</section>

<section class="vc-section" id="notifications">
    <div class="vc-section-head"><div><h2>Уведомления</h2><p class="vc-muted">Очередь уведомлений встроена в единый мониторинг. Отдельная страница больше не нужна.</p></div></div>
    <div class="vc-card vc-pad">
        <div class="vc-actions" style="margin-top:0"><form method="post"><input type="hidden" name="csrf_token" value="<?= $h($csrf_token) ?>"><input type="hidden" name="vertical_notifications_action" value="process_pending"><input type="hidden" name="limit" value="25"><button class="btn btn-primary" type="submit">Обработать 25 ожидающих</button></form><form method="post"><input type="hidden" name="csrf_token" value="<?= $h($csrf_token) ?>"><input type="hidden" name="vertical_notifications_action" value="process_pending"><input type="hidden" name="channel" value="admin_digest"><input type="hidden" name="limit" value="50"><button class="btn btn-secondary" type="submit">Только admin-digest</button></form><form method="post"><input type="hidden" name="csrf_token" value="<?= $h($csrf_token) ?>"><input type="hidden" name="vertical_notifications_action" value="retry_failed"><input type="hidden" name="limit" value="50"><button class="btn btn-secondary" type="submit">Повторить ошибки</button></form><form method="post"><input type="hidden" name="csrf_token" value="<?= $h($csrf_token) ?>"><input type="hidden" name="vertical_notifications_action" value="dismiss_sent"><input type="hidden" name="older_than_days" value="30"><button class="btn btn-secondary" type="submit">Архивировать старые</button></form></div>
        <div class="vc-notify-grid" style="margin-top:16px"><div><h4 style="margin:0 0 10px">Ожидающие</h4><div class="vc-log"><?php foreach (array_slice($notifyPending, 0, 10) as $item): ?><div class="vc-notify-item"><strong><?= $h($item['subject'] ?? '') ?></strong> <span class="vc-status pending">pending</span><br><span class="vc-notify-meta"><?= $h($item['vertical_key'] ?? '') ?> · <?= $h($item['channel'] ?? '') ?> · <?= $h($item['created_at'] ?? '') ?></span></div><?php endforeach; ?><?php if (!$notifyPending): ?><p class="vc-muted">Ожидающих уведомлений нет.</p><?php endif; ?></div></div><div><h4 style="margin:0 0 10px">Ошибки и журнал доставки</h4><div class="vc-log"><?php foreach (array_slice($notifyFailed, 0, 5) as $item): ?><div class="vc-notify-item failed"><strong><?= $h($item['subject'] ?? '') ?></strong> <span class="vc-status failed">failed</span><br><span class="vc-notify-meta"><?= $h($item['vertical_key'] ?? '') ?> · <?= $h($item['updated_at'] ?? '') ?></span></div><?php endforeach; ?><?php foreach (array_slice($notifyLogs, 0, 5) as $log): ?><div class="vc-log-row"><strong>#<?= (int)($log['queue_id'] ?? 0) ?></strong> <span class="vc-status <?= $h($log['status'] ?? '') ?>"><?= $h($log['status'] ?? '') ?></span><br><span class="vc-notify-meta"><?= $h($log['vertical_key'] ?? '') ?> · <?= $h($log['channel'] ?? '') ?> · <?= $h($log['created_at'] ?? '') ?></span></div><?php endforeach; ?><?php if (!$notifyFailed && !$notifyLogs): ?><p class="vc-muted">Ошибок и записей доставки пока нет.</p><?php endif; ?></div></div></div>
    </div>
</section>

<section class="vc-section" id="reports">
    <div class="vc-section-head"><div><h2>Отчёты и файлы</h2><p class="vc-muted">Последние JSON-отчёты мониторинга и CSV-файлы операций. Скачивание идёт через защищённый контроллер админки.</p></div></div>
    <div class="vc-card vc-pad">
        <h3 style="margin-top:0">JSON-отчёты</h3><div class="vc-list"><?php foreach (array_slice($reports, 0, 12) as $file): ?><div class="vc-list-item"><div><strong><?= $h($file['filename'] ?? '') ?></strong><br><small><?= $h($file['pack_title'] ?? '') ?> · <?= $h($file['created_at'] ?? '') ?> · <?= number_format(((int)($file['size'] ?? 0)) / 1024, 1, ',', ' ') ?> КБ</small></div><a class="btn btn-secondary" href="<?= $h($file['url'] ?? '#') ?>" target="_blank" rel="noopener">Скачать</a></div><?php endforeach; ?><?php if (!$reports): ?><p class="vc-muted">JSON-отчётов пока нет.</p><?php endif; ?></div>
        <h3>CSV-файлы</h3><div class="vc-list"><?php foreach (array_slice($exports, 0, 12) as $file): ?><div class="vc-list-item"><div><strong><?= $h($file['filename'] ?? '') ?></strong><br><small><?= $h($file['created_at'] ?? '') ?> · <?= number_format(((int)($file['size'] ?? 0)) / 1024, 1, ',', ' ') ?> КБ</small></div><a class="btn btn-secondary" href="<?= $h($file['url'] ?? '#') ?>" target="_blank" rel="noopener">Скачать</a></div><?php endforeach; ?><?php if (!$exports): ?><p class="vc-muted">CSV-файлов пока нет.</p><?php endif; ?></div>
    </div>
</section>
