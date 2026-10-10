<?php
$loginAttempts = $loginAttempts ?? [];
$auditRows = $auditRows ?? [];
$fileActionLogs = $fileActionLogs ?? [];
$stats = $stats ?? [];
$filters = $filters ?? [];
?>

<?php if (isset($_GET['cleared'])): ?>
<div class="alert alert-success">Журналы очищены.</div>
<?php endif; ?>

<div class="stats-grid" style="grid-template-columns:repeat(5,minmax(0,1fr));">
    <div class="stat-card">
        <div class="stat-icon blue">🔐</div>
        <div class="stat-info">
            <h4><?= (int)($stats['login_total'] ?? 0) ?></h4>
            <p>Попыток входа</p>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon red">⛔</div>
        <div class="stat-info">
            <h4><?= (int)($stats['login_failed'] ?? 0) ?></h4>
            <p>Неудачных входов</p>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon green">🧾</div>
        <div class="stat-info">
            <h4><?= (int)($stats['admin_audit_total'] ?? 0) ?></h4>
            <p>Админ-аудит</p>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon orange">📄</div>
        <div class="stat-info">
            <h4><?= (int)($stats['security_audit_total'] ?? 0) ?></h4>
            <p>Security-аудит</p>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon orange">📄</div>
        <div class="stat-info">
            <h4><?= (int)($stats['actions_total'] ?? 0) ?></h4>
            <p>Строк в actions.log</p>
        </div>
    </div>
</div>

<div class="card" style="margin-top:18px;">
    <div class="card-header">
        <h3>Фильтры журнала</h3>
    </div>
    <div class="card-body">
        <form method="get" style="display:grid;grid-template-columns:repeat(5,minmax(0,1fr));gap:12px;align-items:end;">
            <input type="hidden" name="page" value="logs">
            <div class="form-group" style="margin:0;">
                <label>Логин</label>
                <input type="text" class="form-control" name="login_username" value="<?= htmlspecialchars((string)($filters['login_username'] ?? '')) ?>" placeholder="admin">
            </div>
            <div class="form-group" style="margin:0;">
                <label>IP</label>
                <input type="text" class="form-control" name="login_ip" value="<?= htmlspecialchars((string)($filters['login_ip'] ?? '')) ?>" placeholder="127.0.0.1">
            </div>
            <div class="form-group" style="margin:0;">
                <label>Результат входа</label>
                <select class="form-control" name="login_result">
                    <option value="">Любой</option>
                    <option value="success" <?= (($filters['login_result'] ?? '') === 'success') ? 'selected' : '' ?>>Успех</option>
                    <option value="failed" <?= (($filters['login_result'] ?? '') === 'failed') ? 'selected' : '' ?>>Ошибка</option>
                </select>
            </div>
            <div class="form-group" style="margin:0;">
                <label>Тип аудита</label>
                <select class="form-control" name="audit_type">
                    <option value="">Все источники</option>
                    <option value="admin" <?= (($filters['audit_type'] ?? '') === 'admin') ? 'selected' : '' ?>>Админка</option>
                    <option value="security" <?= (($filters['audit_type'] ?? '') === 'security') ? 'selected' : '' ?>>Безопасность</option>
                </select>
            </div>
            <div class="form-group" style="margin:0;">
                <label>Поиск по аудиту</label>
                <input type="text" class="form-control" name="audit_query" value="<?= htmlspecialchars((string)($filters['audit_query'] ?? '')) ?>" placeholder="OAuth, message, settings">
            </div>
            <div class="table-actions" style="grid-column:1/-1;">
                <button class="btn btn-primary">Применить</button>
                <a href="?page=logs" class="btn btn-secondary">Сбросить</a>
            </div>
        </form>
    </div>
</div>

<div class="logs-grid" style="display:grid;grid-template-columns:minmax(0,1.1fr) minmax(0,1.4fr);gap:20px;margin-top:18px;">
    <div style="display:grid;gap:20px;">
        <div class="card">
            <div class="card-header">
                <h3>Попытки входа</h3>
                <form method="post" action="?page=logs&action=clear" onsubmit="return confirm('Очистить журнал попыток входа?');">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">
                    <input type="hidden" name="source" value="login">
                    <button type="submit" class="btn btn-sm btn-secondary">Очистить</button>
                </form>
            </div>
            <div class="table-wrapper">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Дата</th>
                            <th>Логин</th>
                            <th>IP</th>
                            <th>Результат</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($loginAttempts)): ?>
                        <tr><td colspan="4" style="text-align:center;color:#667085;">Совпадений нет.</td></tr>
                        <?php endif; ?>
                        <?php foreach ($loginAttempts as $row): ?>
                        <?php $ok = !empty($row['success']); ?>
                        <tr>
                            <td><?= htmlspecialchars((string)($row['attempted_at'] ?? $row['created_at'] ?? '')) ?></td>
                            <td><?= htmlspecialchars((string)($row['username'] ?? '')) ?></td>
                            <td><?= htmlspecialchars((string)($row['ip_address'] ?? '')) ?></td>
                            <td><span class="badge badge-<?= $ok ? 'success' : 'danger' ?>"><?= $ok ? 'Успех' : 'Ошибка' ?></span></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="card">
            <div class="card-header">
                <h3>Файловый лог действий</h3>
                <form method="post" action="?page=logs&action=clear" onsubmit="return confirm('Очистить actions.log?');">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">
                    <input type="hidden" name="source" value="actions">
                    <button type="submit" class="btn btn-sm btn-secondary">Очистить</button>
                </form>
            </div>
            <div class="card-body" style="display:grid;gap:10px;">
                <?php if (empty($fileActionLogs)): ?>
                <div class="empty-state" style="padding:22px 0;">
                    <div class="icon">🗂️</div>
                    <p>actions.log пока пуст.</p>
                </div>
                <?php else: ?>
                    <?php foreach (array_slice($fileActionLogs, 0, 20) as $line): ?>
                    <div style="padding:10px 12px;border:1px solid #e5e7eb;border-radius:10px;background:#fff;font-family:Consolas,monospace;font-size:.9em;white-space:pre-wrap;word-break:break-word;"><?= htmlspecialchars((string)$line) ?></div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h3>Аудит действий</h3>
            <div class="table-actions">
                <form method="post" action="?page=logs&action=clear" onsubmit="return confirm('Очистить административный аудит?');">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">
                    <input type="hidden" name="source" value="admin_audit">
                    <button type="submit" class="btn btn-sm btn-secondary">Очистить админ-аудит</button>
                </form>
                <form method="post" action="?page=logs&action=clear" onsubmit="return confirm('Очистить аудит безопасности?');">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">
                    <input type="hidden" name="source" value="security_audit">
                    <button type="submit" class="btn btn-sm btn-secondary">Очистить security</button>
                </form>
            </div>
        </div>
        <div class="table-wrapper">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Дата</th>
                        <th>Источник</th>
                        <th>Событие</th>
                        <th>Пользователь</th>
                        <th>IP</th>
                        <th>Контекст</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($auditRows)): ?>
                    <tr><td colspan="6" style="text-align:center;color:#667085;">События аудита не найдены.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($auditRows as $row): ?>
                    <tr>
                        <td><?= htmlspecialchars((string)($row['created_at'] ?? '')) ?></td>
                        <td><span class="badge badge-<?= ($row['source'] ?? '') === 'security' ? 'warning' : 'info' ?>"><?= htmlspecialchars((string)($row['source'] ?? 'audit')) ?></span></td>
                        <td><?= htmlspecialchars((string)($row['event_title'] ?? $row['event_key'] ?? '')) ?></td>
                        <td><?= htmlspecialchars((string)($row['actor'] ?? '—')) ?></td>
                        <td><?= htmlspecialchars((string)($row['ip_address'] ?? '—')) ?></td>
                        <td style="white-space:normal;word-break:break-word;max-width:360px;"><?= htmlspecialchars((string)($row['context_preview'] ?? '')) ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<style>
@media (max-width: 1100px){
    .stats-grid{grid-template-columns:repeat(2,minmax(0,1fr)) !important;}
    .logs-grid{grid-template-columns:1fr !important;}
}
@media (max-width: 720px){
    .stats-grid{grid-template-columns:1fr !important;}
}
</style>
