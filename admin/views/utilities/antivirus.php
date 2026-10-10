<?php
/**
 * Enix Platform - Antivirus view
 */

$error = $error ?? '';
$success = $success ?? '';
$options = $scanOptions ?? ['include_database' => true, 'max_files' => 1500, 'max_findings' => 250];
$report = $antivirusReport ?? null;
$baselineInfo = $baselineInfo ?? ['exists' => false, 'generated_at' => '', 'files_count' => 0, 'file' => ''];
?>

<?php if ($error): ?><div class="alert alert-error"><?= htmlspecialchars((string)$error) ?></div><?php endif; ?>
<?php if ($success): ?><div class="alert alert-success"><?= htmlspecialchars((string)$success) ?></div><?php endif; ?>

<div class="card">
    <div class="card-header"><h3>Антивирус и проверка аномалий</h3></div>
    <div class="card-body">
        <p style="margin-bottom:14px; color:#667085;">Локальный эвристический скан ищет признаки обфускации, RCE, SQLi/XSS и внедренный PHP-код.</p>
        <div class="alert alert-info" style="margin-bottom:12px;"><strong>Базовый слепок:</strong> <?php if (!empty($baselineInfo['exists'])): ?>активен, файлов: <?= (int)($baselineInfo['files_count'] ?? 0) ?>, создан: <?= htmlspecialchars((string)($baselineInfo['generated_at'] ?? '')) ?>.<?php else: ?>не создан. Создайте слепок, чтобы свои неизмененные файлы не считались аномалиями.<?php endif; ?></div>
        <form method="post" style="display:grid; grid-template-columns:repeat(auto-fit,minmax(200px,1fr)); gap:12px; align-items:end;">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">
            <input type="hidden" name="antivirus_action" value="scan">
            <div class="form-group" style="margin:0;"><label for="max_files">Лимит файлов</label><input id="max_files" type="number" name="max_files" min="100" max="5000" class="form-control" value="<?= (int)($options['max_files'] ?? 1500) ?>"></div>
            <div class="form-group" style="margin:0;"><label for="max_findings">Лимит находок</label><input id="max_findings" type="number" name="max_findings" min="50" max="1000" class="form-control" value="<?= (int)($options['max_findings'] ?? 250) ?>"></div>
            <div class="form-group" style="margin:0;"><label class="custom-checkbox" style="margin-top:30px;"><input type="checkbox" name="include_database" value="1" <?= !empty($options['include_database']) ? 'checked' : '' ?>><span>Проверять базу данных</span></label></div>
            <div><button type="submit" class="btn btn-primary btn-service">Запустить антивирус</button></div>
        </form>
        <div class="service-actions" style="margin-top:12px;">
            <form method="post" style="display:inline;"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>"><input type="hidden" name="antivirus_action" value="create_baseline"><input type="hidden" name="max_files" value="<?= (int)($options['max_files'] ?? 1500) ?>"><button type="submit" class="btn btn-secondary btn-service">Создать или обновить слепок</button></form>
            <?php if (!empty($baselineInfo['exists'])): ?><form method="post" style="display:inline;" onsubmit="return confirm('Удалить базовый слепок?');"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>"><input type="hidden" name="antivirus_action" value="remove_baseline"><button type="submit" class="btn btn-warning btn-service">Удалить слепок</button></form><?php endif; ?>
        </div>
    </div>
</div>

<?php if ($report): ?>
<?php $status = (string)($report['status'] ?? 'clean'); $statusLabel = 'Чисто'; $statusClass = 'alert-success'; if ($status === 'warning') { $statusLabel = 'Обнаружены подозрения'; $statusClass = 'alert-warning'; } elseif ($status === 'critical') { $statusLabel = 'Высокий риск'; $statusClass = 'alert-error'; } ?>
<div class="alert <?= $statusClass ?>"><strong>Статус:</strong> <?= htmlspecialchars($statusLabel) ?>. <strong>Время:</strong> <?= htmlspecialchars((string)($report['duration_ms'] ?? 0)) ?> ms. <strong>Файлов:</strong> <?= (int)($report['scanned_files'] ?? 0) ?>, <strong>Пропущено по слепку:</strong> <?= (int)($report['baseline_skipped'] ?? 0) ?>, <strong>DB строк или файлов:</strong> <?= (int)($report['scanned_db_rows'] ?? 0) ?>.</div>
<div class="stats-grid" style="grid-template-columns:repeat(3,minmax(0,1fr));"><div class="stat-card"><div class="stat-icon red">⛔</div><div class="stat-info"><h4><?= (int)(($report['severity']['high'] ?? 0)) ?></h4><p>High</p></div></div><div class="stat-card"><div class="stat-icon orange">⚠</div><div class="stat-info"><h4><?= (int)(($report['severity']['medium'] ?? 0)) ?></h4><p>Medium</p></div></div><div class="stat-card"><div class="stat-icon blue">ℹ</div><div class="stat-info"><h4><?= (int)(($report['severity']['low'] ?? 0)) ?></h4><p>Low</p></div></div></div>
<div class="card"><div class="card-header"><h3>Найденные аномалии (<?= count((array)($report['findings'] ?? [])) ?>)</h3></div><div class="card-body"><?php if (empty($report['findings'])): ?><div class="empty-state" style="padding:26px 8px;"><div class="icon">✅</div><p>Подозрительных сигнатур не найдено.</p></div><?php else: ?><div class="table-wrapper"><table class="data-table"><thead><tr><th style="width:90px;">Уровень</th><th style="width:260px;">Источник</th><th style="width:210px;">Сигнатура</th><th>Фрагмент</th></tr></thead><tbody><?php foreach ((array)$report['findings'] as $finding): ?><?php $sev = (string)($finding['severity'] ?? 'low'); $badgeClass = $sev === 'high' ? 'badge-danger' : ($sev === 'medium' ? 'badge-warning' : 'badge-info'); $line = $finding['line'] ?? null; ?><tr><td><span class="badge <?= $badgeClass ?>"><?= htmlspecialchars(strtoupper($sev)) ?></span></td><td><code><?= htmlspecialchars((string)($finding['source'] ?? '')) ?></code><?php if ($line !== null): ?><div><small>line: <?= (int)$line ?></small></div><?php endif; ?></td><td><?= htmlspecialchars((string)($finding['signature'] ?? '')) ?></td><td style="white-space:normal; word-break:break-word;"><?= htmlspecialchars((string)($finding['excerpt'] ?? '')) ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?></div></div>
<?php endif; ?>
