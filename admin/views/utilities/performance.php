<?php
/**
 * Enix Platform - Performance analysis view
 */

$error = $error ?? '';
$report = $performanceReport ?? null;
?>

<?php if ($error): ?>
<div class="alert alert-error"><?= htmlspecialchars((string)$error) ?></div>
<?php endif; ?>

<div class="card">
    <div class="card-header"><h3>Анализ производительности</h3></div>
    <div class="card-body">
        <p style="margin-bottom:14px; color:#667085;">Экспресс-профиль замеряет CPU, файловую систему, JSON и доступ к базе данных.</p>
        <div style="display:flex; gap:10px; align-items:center; flex-wrap:wrap;">
            <a href="?page=uptime_gate" class="btn btn-primary">Открыть ENIX Uptime Gate Monitor</a>
            <span class="badge badge-info">Экспресс-профиль перенесён в системный монитор</span>
        </div>
    </div>
</div>

<?php if ($report): ?>
<div class="stats-grid" style="grid-template-columns:repeat(4,minmax(0,1fr));">
    <div class="stat-card"><div class="stat-icon blue">🏁</div><div class="stat-info"><h4><?= htmlspecialchars((string)($report['score']['value'] ?? 0)) ?></h4><p>Индекс скорости</p></div></div>
    <div class="stat-card"><div class="stat-icon green">🎓</div><div class="stat-info"><h4><?= htmlspecialchars((string)($report['score']['grade'] ?? '-')) ?></h4><p>Класс</p></div></div>
    <div class="stat-card"><div class="stat-icon orange">⏱</div><div class="stat-info"><h4><?= htmlspecialchars((string)($report['duration_ms'] ?? 0)) ?> ms</h4><p>Время анализа</p></div></div>
    <div class="stat-card"><div class="stat-icon red">📦</div><div class="stat-info"><h4><?= (int)($report['filesystem']['files'] ?? 0) ?></h4><p>Файлов проверено</p></div></div>
</div>

<div class="card"><div class="card-header"><h3>Диаграмма задержек</h3></div><div class="card-body"><canvas id="perf-chart" height="140"></canvas></div></div>
<div class="card"><div class="card-header"><h3>Подробности</h3></div><div class="card-body"><div class="table-wrapper"><table class="data-table"><tbody>
<tr><th>PHP</th><td><?= htmlspecialchars((string)($report['environment']['php_version'] ?? '')) ?></td></tr>
<tr><th>Memory limit</th><td><?= htmlspecialchars((string)($report['environment']['memory_limit'] ?? '')) ?></td></tr>
<tr><th>OPcache</th><td><?= !empty($report['environment']['opcache_enabled']) ? 'Включен' : 'Выключен' ?></td></tr>
<tr><th>База данных</th><td><?= htmlspecialchars((string)($report['database']['type'] ?? '')) ?><?= !empty($report['database']['available']) ? '' : ' (недоступна)' ?></td></tr>
<tr><th>Latency DB</th><td><?= htmlspecialchars((string)($report['database']['latency_ms'] ?? 0)) ?> ms</td></tr>
<tr><th>Размер исходников</th><td><?= htmlspecialchars((string)($report['filesystem']['size_mb'] ?? 0)) ?> MB</td></tr>
</tbody></table></div></div></div>
<div class="card"><div class="card-header"><h3>Рекомендации</h3></div><div class="card-body"><ul style="margin:0; padding-left:20px;"><?php foreach ((array)($report['recommendations'] ?? []) as $tip): ?><li style="margin-bottom:6px;"><?= htmlspecialchars((string)$tip) ?></li><?php endforeach; ?></ul></div></div>
<script>
(function () {
    const data = <?= json_encode($report['chart'] ?? [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
    const canvas = document.getElementById('perf-chart');
    if (!canvas || !canvas.getContext || !Array.isArray(data) || !data.length) return;
    const ctx = canvas.getContext('2d');
    const width = canvas.width = canvas.offsetWidth * (window.devicePixelRatio || 1);
    const height = canvas.height = 220 * (window.devicePixelRatio || 1);
    ctx.scale((window.devicePixelRatio || 1), (window.devicePixelRatio || 1));
    const drawWidth = canvas.offsetWidth;
    const drawHeight = 220;
    const pad = { left: 36, right: 18, top: 20, bottom: 44 };
    const maxVal = Math.max(1, ...data.map(item => Number(item.ms) || 0));
    const barArea = drawWidth - pad.left - pad.right;
    const barWidth = Math.max(28, Math.floor(barArea / data.length) - 16);
    const gap = (barArea - (barWidth * data.length)) / Math.max(1, data.length - 1);
    ctx.clearRect(0, 0, drawWidth, drawHeight);
    ctx.strokeStyle = '#e6ebf5';
    ctx.lineWidth = 1;
    for (let i = 0; i <= 4; i++) {
        const y = pad.top + ((drawHeight - pad.top - pad.bottom) * i / 4);
        ctx.beginPath(); ctx.moveTo(pad.left, y); ctx.lineTo(drawWidth - pad.right, y); ctx.stroke();
    }
    data.forEach((item, idx) => {
        const v = Number(item.ms) || 0;
        const h = (drawHeight - pad.top - pad.bottom) * (v / maxVal);
        const x = pad.left + idx * (barWidth + gap);
        const y = drawHeight - pad.bottom - h;
        const grad = ctx.createLinearGradient(0, y, 0, y + h);
        grad.addColorStop(0, '#667eea'); grad.addColorStop(1, '#764ba2');
        ctx.fillStyle = grad; ctx.fillRect(x, y, barWidth, h);
        ctx.fillStyle = '#334155'; ctx.font = '12px Segoe UI, sans-serif'; ctx.textAlign = 'center';
        ctx.fillText((Math.round(v * 100) / 100) + ' ms', x + barWidth / 2, y - 6);
        ctx.fillText(String(item.label || ''), x + barWidth / 2, drawHeight - 18);
    });
})();
</script>
<?php endif; ?>
