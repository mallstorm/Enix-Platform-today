<?php
$error = (string)($error ?? '');
$success = (string)($success ?? '');
$report = is_array($finalAuditReport ?? null) ? $finalAuditReport : null;
$blocks = is_array($report['blocks'] ?? null) ? $report['blocks'] : [];
$badge = static function (int $score): string {
    if ($score >= 96) { return 'ready'; }
    if ($score >= 75) { return 'warn'; }
    return 'bad';
};
?>

<?php if ($error): ?><div class="alert alert-error"><?= htmlspecialchars($error) ?></div><?php endif; ?>
<?php if ($success): ?><div class="alert alert-success"><?= htmlspecialchars($success) ?></div><?php endif; ?>

<div class="final-audit-page">
    <section class="card final-audit-hero">
        <div>
            <span class="final-eyebrow">ENIX PLATFORM 2.3.0</span>
            <h2>Финальный Аудит</h2>
            <p>Один прямой экран проверки CMS и активной профильной вертикали: шаблон, публичный фронт, бизнес-сценарии, Media Center, расписание, миграции, безопасность и технические контракты. Вертикаль включается выбором шаблона; отдельный раздел «Вертикали продукта» не используется.</p>
        </div>
        <div class="final-audit-actions">
            <form method="post" action="?page=final_audit">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token ?? '') ?>">
                <input type="hidden" name="final_audit_action" value="run">
                <button class="btn btn-primary" type="submit">Обновить проверку</button>
            </form>
            <form method="post" action="?page=final_audit">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token ?? '') ?>">
                <input type="hidden" name="final_audit_action" value="create_report">
                <button class="btn btn-secondary" type="submit">Создать JSON-отчёт</button>
            </form>
            <?php if (!empty($report['download_url'])): ?><a class="btn btn-secondary" href="<?= htmlspecialchars((string)$report['download_url']) ?>">Скачать отчёт</a><?php endif; ?>
        </div>
    </section>

    <?php if (!$report): ?>
        <div class="alert alert-info">Нажмите «Обновить проверку», чтобы пройти контроль вертикалей. Проверка не меняет данные сайта.</div>
    <?php else: ?>
        <section class="final-summary-grid">
            <div class="card final-stat"><strong><?= (int)($report['average_score'] ?? 0) ?>%</strong><span>средняя готовность</span></div>
            <div class="card final-stat"><strong><?= count($blocks) ?></strong><span>блоков аудита</span></div>
            <div class="card final-stat"><strong><?= (int)($report['critical'] ?? 0) ?></strong><span>критичных</span></div>
            <div class="card final-stat"><strong><?= (int)($report['warnings'] ?? 0) ?></strong><span>нужна шлифовка</span></div>
        </section>

        <?php if (!empty($report['summary'])): ?>
        <section class="card final-summary-card">
            <h3>Итог</h3>
            <ul><?php foreach ((array)$report['summary'] as $line): ?><li><?= htmlspecialchars((string)$line) ?></li><?php endforeach; ?></ul>
        </section>
        <?php endif; ?>

        <section class="final-block-grid">
            <?php foreach ($blocks as $key => $block): $score = (int)($block['score'] ?? 0); ?>
            <article class="card final-block final-block--<?= $badge($score) ?>">
                <div class="final-block-head">
                    <div>
                        <h3><?= htmlspecialchars((string)($block['title'] ?? $key)) ?></h3>
                        <p><?= htmlspecialchars((string)($block['description'] ?? '')) ?></p>
                    </div>
                    <span class="final-score"><?= $score ?>%</span>
                </div>
                <div class="final-progress"><span style="width:<?= max(0,min(100,$score)) ?>%"></span></div>
                <div class="final-meta"><?= (int)($block['ok'] ?? 0) ?> / <?= (int)($block['total'] ?? 0) ?> пунктов</div>
                <details>
                    <summary>Детали проверки</summary>
                    <pre><?= htmlspecialchars(json_encode($block['items'] ?? [], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?></pre>
                </details>
            </article>
            <?php endforeach; ?>
        </section>
    <?php endif; ?>
</div>

<style>
.final-audit-page{display:grid;gap:18px}.final-audit-hero{display:grid;grid-template-columns:minmax(0,1fr) auto;gap:18px;align-items:center;padding:22px;border:1px solid #dbeafe;background:linear-gradient(135deg,#f8fbff,#fff)}.final-eyebrow{display:inline-flex;margin-bottom:8px;color:#4f46e5;font-weight:900;font-size:.78rem;text-transform:uppercase;letter-spacing:.08em}.final-audit-hero h2{margin:0 0 8px;color:#111827}.final-audit-hero p{margin:0;color:#667085;line-height:1.55}.final-audit-actions{display:flex;gap:10px;flex-wrap:wrap;justify-content:flex-end}.final-summary-grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:14px}.final-stat{padding:18px;border:1px solid #e5e7eb}.final-stat strong{display:block;font-size:1.8rem;color:#111827}.final-stat span{color:#667085}.final-summary-card{padding:18px;border:1px solid #e5e7eb}.final-summary-card h3{margin-top:0}.final-block-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(340px,1fr));gap:14px}.final-block{padding:16px;border:1px solid #e5e7eb}.final-block-head{display:flex;justify-content:space-between;gap:14px;align-items:flex-start}.final-block h3{margin:0 0 6px;color:#111827}.final-block p{margin:0;color:#667085;line-height:1.45}.final-score{display:inline-flex;min-width:62px;justify-content:center;align-items:center;min-height:34px;border-radius:999px;background:#eef2ff;color:#4338ca;font-weight:900}.final-block--ready .final-score{background:#dcfce7;color:#15803d}.final-block--warn .final-score{background:#ffedd5;color:#c2410c}.final-block--bad .final-score{background:#fee2e2;color:#b91c1c}.final-progress{height:9px;border-radius:999px;background:#eef2f7;overflow:hidden;margin:14px 0}.final-progress span{display:block;height:100%;background:linear-gradient(90deg,#667eea,#22c55e)}.final-meta{color:#667085;font-size:.86rem;margin-bottom:10px}.final-block details{margin-top:8px}.final-block summary{cursor:pointer;font-weight:800;color:#344054}.final-block pre{white-space:pre-wrap;overflow:auto;max-height:360px;padding:12px;border-radius:12px;background:#0f172a;color:#dbeafe;font-size:.78rem}@media(max-width:900px){.final-audit-hero,.final-summary-grid{grid-template-columns:1fr}.final-audit-actions{justify-content:flex-start}.final-block-grid{grid-template-columns:1fr}}
</style>
