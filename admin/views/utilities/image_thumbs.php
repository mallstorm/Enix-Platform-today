<?php
/**
 * Enix Platform - Rebuild existing image thumbs view
 */

$error = $error ?? '';
$success = $success ?? '';
$options = $thumbRebuildOptions ?? ['include_existing' => false, 'limit' => 0];
$report = $thumbRebuildReport ?? null;
?>

<?php if ($error): ?>
<div class="alert alert-error"><?= htmlspecialchars((string)$error) ?></div>
<?php endif; ?>

<?php if ($success): ?>
<div class="alert alert-success"><?= htmlspecialchars((string)$success) ?></div>
<?php endif; ?>

<div class="card">
    <div class="card-header">
        <h3>Пересборка превью существующих изображений</h3>
    </div>
    <div class="card-body">
        <p style="margin-bottom:14px; color:#667085;">
            Инструмент пересоздает варианты <code>__small</code> и <code>__medium</code> для уже загруженных изображений публикаций по текущим настройкам размеров и режима ресайза.
        </p>
        <form method="post" style="display:grid; grid-template-columns:repeat(auto-fit,minmax(220px,1fr)); gap:12px; align-items:end;">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">

            <div class="form-group" style="margin:0;">
                <label for="limit">Лимит файлов за запуск</label>
                <input id="limit" type="number" name="limit" min="0" max="10000" class="form-control" value="<?= (int)($options['limit'] ?? 0) ?>">
                <small>0 = обработать все найденные оригиналы.</small>
            </div>

            <div class="form-group" style="margin:0;">
                <label class="custom-checkbox" style="margin-top:30px;">
                    <input type="checkbox" name="include_existing" value="1" <?= !empty($options['include_existing']) ? 'checked' : '' ?>>
                    <span>Пересоздавать уже существующие превью</span>
                </label>
            </div>

            <div>
                <button type="submit" class="btn btn-primary">Запустить пересборку</button>
            </div>
        </form>
    </div>
</div>

<?php if ($report): ?>
<div class="stats-grid" style="grid-template-columns:repeat(4,minmax(0,1fr));">
    <div class="stat-card">
        <div class="stat-icon blue">🖼️</div>
        <div class="stat-info">
            <h4><?= (int)($report['found'] ?? 0) ?></h4>
            <p>Оригиналов найдено</p>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon green">✅</div>
        <div class="stat-info">
            <h4><?= (int)($report['processed'] ?? 0) ?></h4>
            <p>Файлов обработано</p>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon orange">🧩</div>
        <div class="stat-info">
            <h4><?= (int)($report['generated'] ?? 0) ?></h4>
            <p>Превью создано</p>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon red">⚠</div>
        <div class="stat-info">
            <h4><?= (int)($report['errors_count'] ?? 0) ?></h4>
            <p>Ошибок</p>
        </div>
    </div>
</div>

<div class="card">
    <div class="card-header">
        <h3>Детали</h3>
    </div>
    <div class="card-body">
        <div class="table-wrapper">
            <table class="data-table">
                <tbody>
                    <tr><th>Каталог</th><td><code><?= htmlspecialchars((string)($report['directory'] ?? 'uploads/posts')) ?></code></td></tr>
                    <tr><th>Режим</th><td><?= !empty($report['include_existing']) ? 'Полная пересборка' : 'Только отсутствующие превью' ?></td></tr>
                    <tr><th>Создано small</th><td><?= (int)($report['generated_small'] ?? 0) ?></td></tr>
                    <tr><th>Создано medium</th><td><?= (int)($report['generated_medium'] ?? 0) ?></td></tr>
                    <tr><th>Пропущено</th><td><?= (int)($report['skipped'] ?? 0) ?></td></tr>
                    <tr><th>Длительность</th><td><?= htmlspecialchars((string)($report['duration_ms'] ?? 0)) ?> ms</td></tr>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php if (!empty($report['samples'])): ?>
<div class="card">
    <div class="card-header">
        <h3>Примеры обработанных файлов</h3>
    </div>
    <div class="card-body">
        <ul style="margin:0; padding-left:18px;">
            <?php foreach ((array)$report['samples'] as $sample): ?>
            <li style="margin-bottom:6px;"><code><?= htmlspecialchars((string)$sample) ?></code></li>
            <?php endforeach; ?>
        </ul>
    </div>
</div>
<?php endif; ?>

<?php if (!empty($report['errors'])): ?>
<div class="card">
    <div class="card-header">
        <h3>Ошибки</h3>
    </div>
    <div class="card-body">
        <ul style="margin:0; padding-left:18px; color:#b42318;">
            <?php foreach ((array)$report['errors'] as $entry): ?>
            <li style="margin-bottom:6px;"><?= htmlspecialchars((string)$entry) ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
</div>
<?php endif; ?>
<?php endif; ?>
