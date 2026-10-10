<?php
$tools = $tools ?? [];
?>

<div class="alert alert-info">
    Раздел служебных инструментов. Здесь собраны диагностика производительности, антивирусный сканер и операции обслуживания медиа.
</div>

<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(280px,1fr));gap:16px;">
    <?php foreach ($tools as $tool): ?>
    <section class="card">
        <div class="card-body" style="display:flex;flex-direction:column;gap:12px;min-height:210px;">
            <div style="font-size:2rem;line-height:1;"><?= htmlspecialchars((string)($tool['icon'] ?? '🧰')) ?></div>
            <div>
                <h3 style="margin:0 0 8px;"><?= htmlspecialchars((string)($tool['title'] ?? 'Инструмент')) ?></h3>
                <p style="margin:0;color:#667085;line-height:1.55;"><?= htmlspecialchars((string)($tool['description'] ?? '')) ?></p>
            </div>
            <div style="margin-top:auto;">
                <a href="<?= htmlspecialchars((string)($tool['url'] ?? '?page=utilities')) ?>" class="btn btn-primary">Открыть инструмент</a>
            </div>
        </div>
    </section>
    <?php endforeach; ?>
</div>
