<?php
$downloadSummary = is_array($downloadSummary ?? null) ? $downloadSummary : [];
$topDownloadedFiles = is_array($topDownloadedFiles ?? null) ? $topDownloadedFiles : [];
?>

<div class="media-stats-grid" style="margin-bottom:16px;">
    <div class="media-stat-card">
        <span>Всего скачиваний</span>
        <strong><?= (int)($downloadSummary['downloads'] ?? 0) ?></strong>
    </div>
    <div class="media-stat-card">
        <span>Полных скачиваний</span>
        <strong><?= (int)($downloadSummary['full_downloads'] ?? 0) ?></strong>
    </div>
    <div class="media-stat-card">
        <span>Частичных скачиваний</span>
        <strong><?= (int)($downloadSummary['partial_downloads'] ?? 0) ?></strong>
    </div>
    <div class="media-stat-card">
        <span>Передано трафика</span>
        <strong><?= htmlspecialchars((string)($downloadSummary['bytes_sent_human'] ?? '0 B')) ?></strong>
    </div>
</div>

<div class="card">
    <div class="card-header">
        <h3>Файловая аналитика</h3>
        <span class="users-muted">Отдельный центр статистики скачиваний</span>
    </div>
    <div class="card-body">
        <?php if (empty($topDownloadedFiles)): ?>
            <div class="empty-state" style="padding:32px 10px; text-align:center;">
                <h3>Статистика скачиваний пока пуста</h3>
            </div>
        <?php else: ?>
            <div class="table-wrapper">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Файл</th>
                            <th>Размер</th>
                            <th>Скачивания</th>
                            <th>Full / Partial</th>
                            <th>Трафик</th>
                            <th>Последнее скачивание</th>
                            <th>Действия</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($topDownloadedFiles as $file): ?>
                            <tr>
                                <td>
                                    <strong><?= htmlspecialchars((string)($file['name'] ?? '')) ?></strong>
                                    <div><code><?= htmlspecialchars((string)($file['relative'] ?? '')) ?></code></div>
                                </td>
                                <td><?= htmlspecialchars((string)($file['size_human'] ?? '0 B')) ?></td>
                                <td><?= (int)($file['downloads'] ?? 0) ?></td>
                                <td><?= (int)($file['full_downloads'] ?? 0) ?> / <?= (int)($file['partial_downloads'] ?? 0) ?></td>
                                <td><?= htmlspecialchars((string)($file['bytes_sent_human'] ?? '0 B')) ?></td>
                                <td><?= htmlspecialchars((string)($file['last_download_at'] ?? '—')) ?></td>
                                <td>
                                    <a class="btn btn-sm btn-secondary" href="<?= htmlspecialchars((string)($file['download_url'] ?? '')) ?>">Скачать</a>
                                    <a class="btn btn-sm btn-secondary" href="?page=media">Медиа</a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<style>
.media-stats-grid {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 12px;
}
.media-stat-card {
    background: #fff;
    border: 1px solid #e5e7eb;
    border-radius: 12px;
    padding: 14px;
    display: grid;
    gap: 6px;
}
.media-stat-card span {
    color: #64748b;
    font-size: 13px;
}
.media-stat-card strong {
    font-size: 24px;
}
@media (max-width: 1100px) {
    .media-stats-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}
@media (max-width: 640px) {
    .media-stats-grid {
        grid-template-columns: 1fr;
    }
}
</style>
