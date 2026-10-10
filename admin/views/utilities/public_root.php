<?php
$report = is_array($publicRootReport ?? null) ? $publicRootReport : [];
$summary = (array)($report['summary'] ?? []);
$mode = (string)($report['document_root_mode'] ?? 'unknown');
$modeLabel = [
    'public' => 'Усиленный режим /public',
    'cms_root' => 'Совместимый режим из корня CMS',
    'custom' => 'Нестандартный DocumentRoot',
    'unknown' => 'DocumentRoot не определён',
][$mode] ?? $mode;
$modeClass = $mode === 'public' ? 'success' : ($mode === 'cms_root' ? 'warning' : 'info');
?>

<div class="alert alert-<?= htmlspecialchars($modeClass) ?>">
    <strong>Public Root Doctor:</strong>
    <?= htmlspecialchars($modeLabel) ?>.
    Этот экран проверяет защитные .htaccess-файлы и готовность CMS к безопасной схеме, где сайт смотрит только в <code>/public</code>.
</div>

<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:14px;margin-bottom:18px;">
    <section class="card"><div class="card-body"><div style="color:#64748b;font-size:13px;">Оценка защиты</div><div style="font-size:30px;font-weight:900;"><?= (int)($summary['score'] ?? 0) ?>%</div></div></section>
    <section class="card"><div class="card-body"><div style="color:#64748b;font-size:13px;">Проверено</div><div style="font-size:30px;font-weight:900;"><?= (int)($summary['checked'] ?? 0) ?></div></div></section>
    <section class="card"><div class="card-body"><div style="color:#64748b;font-size:13px;">OK</div><div style="font-size:30px;font-weight:900;color:#15803d;"><?= (int)($summary['ok'] ?? 0) ?></div></div></section>
    <section class="card"><div class="card-body"><div style="color:#64748b;font-size:13px;">Нужно внимание</div><div style="font-size:30px;font-weight:900;color:#b45309;"><?= (int)(($summary['weak'] ?? 0) + ($summary['missing'] ?? 0)) ?></div></div></section>
</div>

<section class="card" style="margin-bottom:18px;">
    <div class="card-header"><h3>Режим размещения</h3></div>
    <div class="card-body">
        <div style="display:grid;grid-template-columns:170px 1fr;gap:8px 14px;align-items:start;">
            <strong>ROOT_DIR</strong><code><?= htmlspecialchars((string)($report['root'] ?? '')) ?></code>
            <strong>DOCUMENT_ROOT</strong><code><?= htmlspecialchars((string)($report['document_root'] ?? '')) ?></code>
            <strong>Папка /public</strong><code><?= htmlspecialchars((string)($report['public_dir'] ?? '')) ?></code>
        </div>
    </div>
</section>

<section class="card" style="margin-bottom:18px;">
    <div class="card-header"><h3>Защитные файлы</h3></div>
    <div class="card-body" style="overflow:auto;">
        <table class="table">
            <thead>
                <tr>
                    <th>Файл</th>
                    <th>Тип</th>
                    <th>Статус</th>
                    <th>Совпадения</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ((array)($report['items'] ?? []) as $item): ?>
                    <?php
                    $status = (string)($item['status'] ?? 'missing');
                    $badge = $status === 'ok' ? 'badge-success' : ($status === 'weak' ? 'badge-warning' : 'badge-danger');
                    $label = $status === 'ok' ? 'OK' : ($status === 'weak' ? 'Слабый' : 'Нет файла');
                    ?>
                    <tr>
                        <td><code><?= htmlspecialchars((string)($item['path'] ?? '')) ?></code></td>
                        <td><?= htmlspecialchars((string)($item['type'] ?? '')) ?></td>
                        <td><span class="badge <?= htmlspecialchars($badge) ?>"><?= htmlspecialchars($label) ?></span></td>
                        <td><?= (int)($item['score'] ?? 0) ?> / <?= (int)($item['expected'] ?? 0) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<section class="card" style="margin-bottom:18px;">
    <div class="card-header"><h3>Что должно отдавать 403 или 404 при прямом открытии</h3></div>
    <div class="card-body">
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:8px;">
            <?php foreach ((array)($report['risky_urls'] ?? []) as $url): ?>
                <code style="display:block;background:#f8fafc;border:1px solid #e5e7eb;border-radius:8px;padding:8px;">/<?= htmlspecialchars((string)$url) ?></code>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<section class="card">
    <div class="card-header"><h3>Рекомендации</h3></div>
    <div class="card-body">
        <ul style="margin:0;padding-left:20px;line-height:1.7;">
            <?php foreach ((array)($report['recommendations'] ?? []) as $rec): ?>
                <li><?= htmlspecialchars((string)$rec) ?></li>
            <?php endforeach; ?>
        </ul>
        <div class="alert alert-warning" style="margin-top:14px;">
            Не переключай DocumentRoot на <code>/public</code>, пока не проверены главная страница, админка, CSS/JS, картинки и Media Center. Текущий пакет уже усиливает совместимый режим без смены DocumentRoot.
        </div>
    </div>
</section>
