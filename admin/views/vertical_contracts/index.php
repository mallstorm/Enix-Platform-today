<?php
$contracts = is_array($contracts ?? null) ? $contracts : [];
$summary = is_array($summary ?? null) ? $summary : [];
$h = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
?>

<div class="alert alert-info">
    Это аудит профильных вертикалей без демо-данных. Демо-записи не входят в контракт готовности: вертикаль должна запускаться на чистой базе, а данные добавляются администратором вручную или через импорт.
</div>

<div class="stats-grid" style="grid-template-columns:repeat(4,minmax(0,1fr));margin-bottom:18px;">
    <div class="stat-card"><div class="stat-info"><h4><?= (int)($summary['total'] ?? 0) ?></h4><p>Профильных вертикалей</p></div></div>
    <div class="stat-card"><div class="stat-info"><h4><?= (int)($summary['average_score'] ?? 0) ?>%</h4><p>Средняя готовность</p></div></div>
    <div class="stat-card"><div class="stat-info"><h4><?= (int)($summary['ready_90'] ?? 0) ?></h4><p>Почти готовы</p></div></div>
    <div class="stat-card"><div class="stat-info"><h4>Нет</h4><p>Демо-данные в контракте</p></div></div>
</div>

<div class="vertical-contract-grid">
<?php foreach ($contracts as $slug => $contract): ?>
    <?php
    $score = (int)($contract['score'] ?? 0);
    $labels = (array)($contract['labels'] ?? []);
    $missing = (array)($contract['missing'] ?? []);
    $present = (array)($contract['present'] ?? []);
    $details = (array)($contract['details'] ?? []);
    ?>
    <section class="vertical-contract-card">
        <header>
            <div>
                <h3><?= $h($contract['title'] ?? $slug) ?></h3>
                <code><?= $h($slug) ?></code>
            </div>
            <strong><?= $score ?>%</strong>
        </header>
        <div class="contract-bar"><i style="width:<?= max(0, min(100, $score)) ?>%"></i></div>
        <p class="contract-status"><?= $h($contract['status'] ?? '') ?></p>

        <?php if (!empty($missing)): ?>
        <div class="contract-list contract-list--missing">
            <b>Доработать:</b>
            <span><?= $h(implode(', ', array_map(static fn($key) => $labels[$key] ?? $key, array_slice($missing, 0, 6)))) ?></span>
        </div>
        <?php else: ?>
        <div class="contract-list contract-list--ok"><b>Контракт закрыт.</b></div>
        <?php endif; ?>

        <details>
            <summary>Показать контракт</summary>
            <div class="contract-columns">
                <div>
                    <b>Есть</b>
                    <ul>
                        <?php foreach ($present as $key): ?><li><?= $h($labels[$key] ?? $key) ?></li><?php endforeach; ?>
                    </ul>
                </div>
                <div>
                    <b>Сущности</b>
                    <ul>
                        <?php foreach (array_slice((array)($details['entities'] ?? []), 0, 12) as $entity): ?><li><?= $h($entity) ?></li><?php endforeach; ?>
                    </ul>
                </div>
                <div>
                    <b>Публичные маршруты</b>
                    <ul>
                        <?php foreach (array_slice((array)($details['public_routes'] ?? []), 0, 8) as $route): ?><li><code><?= $h($route) ?></code></li><?php endforeach; ?>
                    </ul>
                </div>
            </div>
            <p class="demo-note"><?= $h($contract['demo_data_note'] ?? 'Демо-данные не используются.') ?></p>
        </details>
    </section>
<?php endforeach; ?>
</div>

<style>
.vertical-contract-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(300px,1fr));gap:14px}.vertical-contract-card{background:#fff;border:1px solid #e5e9f2;border-radius:14px;padding:14px;box-shadow:0 8px 22px rgba(15,23,42,.06)}.vertical-contract-card header{display:flex;align-items:flex-start;justify-content:space-between;gap:12px}.vertical-contract-card h3{margin:0 0 4px;font-size:1rem}.vertical-contract-card header strong{font-size:1.35rem;color:#1e3c72}.contract-bar{height:9px;border-radius:999px;background:#e2e8f0;overflow:hidden;margin:12px 0}.contract-bar i{display:block;height:100%;border-radius:inherit;background:linear-gradient(90deg,#2563eb,#22c55e)}.contract-status{margin:0 0 10px;color:#475569}.contract-list{display:grid;gap:4px;border-radius:10px;padding:9px 10px;font-size:.88rem}.contract-list--missing{background:#fff7ed;color:#9a3412}.contract-list--ok{background:#ecfdf5;color:#047857}.vertical-contract-card details{margin-top:10px}.vertical-contract-card summary{cursor:pointer;font-weight:700;color:#1e3c72}.contract-columns{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12px;margin-top:12px}.contract-columns ul{margin:6px 0 0;padding-left:18px;color:#475569}.demo-note{margin:10px 0 0;color:#64748b;font-size:.86rem}@media(max-width:800px){.stats-grid,.contract-columns{grid-template-columns:1fr!important}.vertical-contract-grid{grid-template-columns:1fr}}
</style>
