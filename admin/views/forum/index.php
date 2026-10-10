<?php
$stats = $stats ?? [];
$latest_topics = $latest_topics ?? [];
?>

<div class="dashboard-grid" style="display:grid; grid-template-columns:repeat(auto-fit,minmax(180px,1fr)); gap:12px; margin-bottom:16px;">
    <div class="card"><div class="card-body"><strong>Разделов</strong><div style="font-size:1.8rem; margin-top:8px;"><?= (int)($stats['sections'] ?? 0) ?></div></div></div>
    <div class="card"><div class="card-body"><strong>Тем</strong><div style="font-size:1.8rem; margin-top:8px;"><?= (int)($stats['topics'] ?? 0) ?></div></div></div>
    <div class="card"><div class="card-body"><strong>Сообщений</strong><div style="font-size:1.8rem; margin-top:8px;"><?= (int)($stats['posts'] ?? 0) ?></div></div></div>
    <div class="card"><div class="card-body"><strong>Открытых жалоб</strong><div style="font-size:1.8rem; margin-top:8px;"><?= (int)($stats['reports_open'] ?? 0) ?></div></div></div>
    <div class="card"><div class="card-body"><strong>Очередь модерации</strong><div style="font-size:1.8rem; margin-top:8px;"><?= (int)($stats['moderation_queue'] ?? 0) ?></div></div></div>
</div>

<div class="card">
    <div class="card-header"><h3>Последние темы</h3></div>
    <div class="card-body">
        <?php if (empty($latest_topics)): ?>
        <p style="margin:0; color:#6b7280;">Темы форума пока не создавались.</p>
        <?php else: ?>
        <div class="table-wrapper">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Тема</th>
                        <th>Раздел</th>
                        <th>Автор</th>
                        <th>Статус</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($latest_topics as $topic): ?>
                    <tr>
                        <td><?= (int)($topic['id'] ?? 0) ?></td>
                        <td><?= htmlspecialchars((string)($topic['title'] ?? '')) ?></td>
                        <td><?= htmlspecialchars((string)($topic['section_name'] ?? '')) ?></td>
                        <td><?= htmlspecialchars((string)($topic['author_name'] ?? '')) ?></td>
                        <td><?= htmlspecialchars((string)($topic['status'] ?? '')) ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </div>
</div>
