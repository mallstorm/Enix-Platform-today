<?php
$newsletterBaseUrl = (string)($newsletterBaseUrl ?? '?page=newsletter');
$newsletterResetUrl = $newsletterBaseUrl;
?>
<?php
$groups = $groups ?? [];
$jobs = $jobs ?? [];
$logs = $logs ?? [];
$filters = $filters ?? ['job_id' => 0, 'log_status' => '', 'job_status' => ''];
$summary = $summary ?? [];
$draft = $draft ?? [];
$templates = $templates ?? [];
$preview = $preview ?? null;
$error = $error ?? '';
$jobMeta = $jobMeta ?? [];
?>

<?php if ($error): ?><div class="alert alert-error"><?= htmlspecialchars((string)$error) ?></div><?php endif; ?>
<?php if (isset($_GET['queued'])): ?><div class="alert alert-success">Задача поставлена в очередь.</div><?php endif; ?>
<?php if (isset($_GET['processed'])): ?><div class="alert alert-success">Очередь рассылки обработана.</div><?php endif; ?>
<?php if (isset($_GET['template_saved'])): ?><div class="alert alert-success">Шаблон рассылки сохранён.</div><?php endif; ?>
<?php if (isset($_GET['template_deleted'])): ?><div class="alert alert-success">Шаблон рассылки удалён.</div><?php endif; ?>
<?php if (!empty($_GET['queue_error'])): ?><div class="alert alert-error"><?= htmlspecialchars((string)$_GET['queue_error']) ?></div><?php endif; ?>
<?php if (!empty($_GET['template_error'])): ?><div class="alert alert-error"><?= htmlspecialchars((string)$_GET['template_error']) ?></div><?php endif; ?>

<div class="stats-grid" style="grid-template-columns:repeat(6,minmax(0,1fr));">
    <div class="stat-card"><div class="stat-icon blue">✉️</div><div class="stat-info"><h4><?= (int)($summary['jobs_total'] ?? 0) ?></h4><p>Задач</p></div></div>
    <div class="stat-card"><div class="stat-icon orange">⏳</div><div class="stat-info"><h4><?= (int)($summary['queued_total'] ?? 0) ?></h4><p>В очереди</p></div></div>
    <div class="stat-card"><div class="stat-icon blue">⚙️</div><div class="stat-info"><h4><?= (int)($summary['processing_total'] ?? 0) ?></h4><p>В работе</p></div></div>
    <div class="stat-card"><div class="stat-icon green">📨</div><div class="stat-info"><h4><?= (int)($summary['sent_total'] ?? 0) ?></h4><p>Отправлено</p></div></div>
    <div class="stat-card"><div class="stat-icon red">⚠️</div><div class="stat-info"><h4><?= (int)($summary['failed_total'] ?? 0) ?></h4><p>Ошибок</p></div></div>
    <div class="stat-card"><div class="stat-icon orange">🗂️</div><div class="stat-info"><h4><?= (int)($summary['templates_total'] ?? 0) ?></h4><p>Шаблонов</p></div></div>
</div>

<div class="card" style="margin-top:16px;">
    <div class="card-header">
        <h3>Новая рассылка</h3>
        <form method="post" action="<?= htmlspecialchars($newsletterBaseUrl) ?>">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">
            <input type="hidden" name="action_type" value="process_queue">
            <button class="btn btn-sm btn-secondary">Обработать следующую задачу</button>
        </form>
    </div>
    <div class="card-body">
        <form method="post" action="<?= htmlspecialchars($newsletterBaseUrl) ?>" style="display:grid;gap:14px;">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">
            <div style="display:grid;grid-template-columns:1fr 220px 220px 180px;gap:12px;">
                <div class="form-group">
                    <label>Шаблон</label>
                    <select class="form-control" name="template_key" onchange="this.form.submit()">
                        <option value="">Без шаблона</option>
                        <?php foreach ($templates as $templateName => $templateRow): ?>
                        <option value="<?= htmlspecialchars((string)$templateName) ?>" <?= ((string)($draft['template_key'] ?? '')) === (string)$templateName ? 'selected' : '' ?>>
                            <?= htmlspecialchars((string)$templateName) ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label>Группа</label>
                    <select class="form-control" name="group_id">
                        <option value="0">Все группы</option>
                        <?php foreach ($groups as $group): ?>
                        <option value="<?= (int)$group['id'] ?>" <?= (int)($draft['group_id'] ?? 0) === (int)$group['id'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars((string)($group['name'] ?? 'Группа')) ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label>Статус пользователей</label>
                    <select class="form-control" name="user_status">
                        <option value="active" <?= (($draft['user_status'] ?? 'active') === 'active') ? 'selected' : '' ?>>Активные</option>
                        <option value="pending" <?= (($draft['user_status'] ?? '') === 'pending') ? 'selected' : '' ?>>Ожидают активации</option>
                        <option value="banned" <?= (($draft['user_status'] ?? '') === 'banned') ? 'selected' : '' ?>>Заблокированные</option>
                        <option value="" <?= (($draft['user_status'] ?? '') === '') ? 'selected' : '' ?>>Любой статус</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>Batch size</label>
                    <input class="form-control" type="number" min="1" max="250" name="batch_size" value="<?= (int)($draft['batch_size'] ?? 50) ?>">
                </div>
            </div>

            <div style="display:grid;grid-template-columns:2fr 1fr;gap:12px;">
                <div class="form-group">
                    <label>Тема письма</label>
                    <input class="form-control" name="subject" value="<?= htmlspecialchars((string)($draft['subject'] ?? '')) ?>" required>
                </div>
                <div class="form-group">
                    <label>Тестовый email</label>
                    <input class="form-control" name="test_email" value="<?= htmlspecialchars((string)($draft['test_email'] ?? '')) ?>" placeholder="Если нужен только тест">
                </div>
            </div>

            <div class="form-group">
                <label>Текст письма</label>
                <textarea class="form-control" name="body" rows="10" placeholder="Доступны переменные {name}, {email}, {username}" required><?= htmlspecialchars((string)($draft['body'] ?? '')) ?></textarea>
            </div>

            <div class="table-actions">
                <button class="btn btn-primary" name="action_type" value="send">Поставить в очередь</button>
                <button class="btn btn-secondary" name="preview_mode" value="1">Предпросмотр</button>
                <input class="form-control" style="max-width:240px;" name="template_name" value="<?= htmlspecialchars((string)($draft['template_name'] ?? '')) ?>" placeholder="Имя шаблона">
                <button class="btn btn-secondary" name="action_type" value="save_template">Сохранить как шаблон</button>
                <?php if (!empty($draft['template_key'])): ?>
                <button class="btn btn-danger" name="action_type" value="delete_template" onclick="return confirm('Удалить шаблон?')">Удалить шаблон</button>
                <?php endif; ?>
            </div>
        </form>
    </div>
</div>

<?php if (!empty($preview)): ?>
<div class="card" style="margin-top:16px;">
    <div class="card-header"><h3>Предпросмотр рассылки</h3></div>
    <div class="card-body" style="display:grid;gap:12px;">
        <div><strong>Тема:</strong> <?= htmlspecialchars((string)($preview['subject'] ?? '')) ?></div>
        <div><strong>Получателей:</strong> <?= (int)($preview['recipients_count'] ?? 0) ?> · <strong>Пакет:</strong> <?= (int)($preview['batch_size'] ?? 0) ?></div>
        <div style="padding:12px 14px;border:1px solid #e2e8f0;border-radius:10px;background:#f8fafc;white-space:pre-wrap;"><?= htmlspecialchars((string)($preview['body'] ?? '')) ?></div>
        <?php if (!empty($preview['sample_recipients'])): ?>
        <div><strong>Первые получатели:</strong> <?= htmlspecialchars(implode(', ', array_map(static fn(array $row): string => (string)$row['email'], (array)$preview['sample_recipients']))) ?></div>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>

<div class="card" style="margin-top:16px;">
    <div class="card-header"><h3>Очередь задач</h3></div>
    <div class="card-body" style="padding-bottom:0;">
        <form method="get" style="display:grid;grid-template-columns:220px 220px auto;gap:10px;align-items:end;">
            <input type="hidden" name="page" value="<?= htmlspecialchars((string)($newsletterPage ?? 'newsletter')) ?>"><?php if (($newsletterPage ?? '') === 'email_center'): ?><input type="hidden" name="section" value="<?= htmlspecialchars((string)($_GET['section'] ?? 'mailings')) ?>"><?php endif; ?>
            <div class="form-group" style="margin:0;">
                <label>Статус задачи</label>
                <select name="job_status" class="form-control">
                    <option value="">Любой</option>
                    <option value="queued" <?= (($filters['job_status'] ?? '') === 'queued') ? 'selected' : '' ?>>В очереди</option>
                    <option value="processing" <?= (($filters['job_status'] ?? '') === 'processing') ? 'selected' : '' ?>>В работе</option>
                    <option value="completed" <?= (($filters['job_status'] ?? '') === 'completed') ? 'selected' : '' ?>>Завершено</option>
                    <option value="completed_with_errors" <?= (($filters['job_status'] ?? '') === 'completed_with_errors') ? 'selected' : '' ?>>С ошибками</option>
                </select>
            </div>
            <div class="form-group" style="margin:0;">
                <label>Задача</label>
                <select name="job_id" class="form-control">
                    <option value="0">Все задачи</option>
                    <?php foreach ($jobs as $job): ?>
                    <option value="<?= (int)$job['id'] ?>" <?= (int)($filters['job_id'] ?? 0) === (int)$job['id'] ? 'selected' : '' ?>>
                        #<?= (int)$job['id'] ?> · <?= htmlspecialchars((string)($job['subject'] ?? 'Без темы')) ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="table-actions">
                <button class="btn btn-secondary">Применить</button>
                <a class="btn btn-secondary" href="<?= htmlspecialchars($newsletterResetUrl) ?>">Сбросить</a>
            </div>
        </form>
    </div>
    <div class="table-wrapper">
        <table class="data-table">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Тема</th>
                    <th>Статус</th>
                    <th>Аудитория</th>
                    <th>Прогресс</th>
                    <th>Batch</th>
                    <th>Создано</th>
                    <th>Действия</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($jobs)): ?>
                <tr><td colspan="8" style="text-align:center;color:#64748b;">История задач пока пуста.</td></tr>
                <?php endif; ?>
                <?php foreach ($jobs as $job): ?>
                <?php
                $jobId = (int)($job['id'] ?? 0);
                $meta = (array)($jobMeta[$jobId] ?? []);
                $status = (string)($job['status'] ?? '');
                ?>
                <tr>
                    <td>#<?= $jobId ?></td>
                    <td>
                        <div style="font-weight:700;"><?= htmlspecialchars((string)($job['subject'] ?? 'Без темы')) ?></div>
                        <?php if (!empty($job['test_email'])): ?><div style="color:#667085;font-size:.9em;">Тестовый email: <?= htmlspecialchars((string)$job['test_email']) ?></div><?php endif; ?>
                    </td>
                    <td><span class="badge badge-<?= $status === 'completed' ? 'success' : (($status === 'completed_with_errors' || $status === 'queued') ? 'warning' : 'info') ?>"><?= htmlspecialchars($status) ?></span></td>
                    <td><?= (int)($meta['audience_total'] ?? (int)($job['audience_total'] ?? 0)) ?></td>
                    <td>
                        <div>Отправлено: <?= (int)($job['sent_count'] ?? 0) ?></div>
                        <div>Ошибок: <?= (int)($job['failed_count'] ?? 0) ?></div>
                        <div>Осталось: <?= (int)($meta['remaining'] ?? 0) ?></div>
                    </td>
                    <td><?= (int)($meta['batch_size'] ?? (int)($job['batch_size'] ?? 50)) ?></td>
                    <td><?= htmlspecialchars((string)($job['created_at'] ?? '')) ?></td>
                    <td>
                        <div class="table-actions">
                            <?php if (in_array($status, ['queued', 'processing'], true)): ?>
                            <form method="post" action="<?= htmlspecialchars($newsletterBaseUrl) ?>&amp;action=process&amp;id=<?= $jobId ?>">
                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">
                                <button class="btn btn-sm btn-primary">Обработать batch</button>
                            </form>
                            <?php endif; ?>
                            <?php if ((int)($job['failed_count'] ?? 0) > 0): ?>
                            <form method="post" action="<?= htmlspecialchars($newsletterBaseUrl) ?>&amp;action=process&amp;id=<?= $jobId ?>">
                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">
                                <input type="hidden" name="mode" value="retry_failed">
                                <button class="btn btn-sm btn-secondary">Повторить ошибки</button>
                            </form>
                            <?php endif; ?>
                            <a class="btn btn-sm btn-secondary" href="<?= htmlspecialchars($newsletterBaseUrl) ?>&amp;job_id=<?= $jobId ?>">Логи</a>
                        </div>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="card" style="margin-top:16px;">
    <div class="card-header"><h3>Логи отправки</h3></div>
    <div class="card-body" style="padding-bottom:0;">
        <form method="get" style="display:grid;grid-template-columns:220px 220px auto;gap:10px;align-items:end;">
            <input type="hidden" name="page" value="<?= htmlspecialchars((string)($newsletterPage ?? 'newsletter')) ?>"><?php if (($newsletterPage ?? '') === 'email_center'): ?><input type="hidden" name="section" value="<?= htmlspecialchars((string)($_GET['section'] ?? 'mailings')) ?>"><?php endif; ?>
            <div class="form-group" style="margin:0;">
                <label>Задача</label>
                <select name="job_id" class="form-control">
                    <option value="0">Все задачи</option>
                    <?php foreach ($jobs as $job): ?>
                    <option value="<?= (int)$job['id'] ?>" <?= (int)($filters['job_id'] ?? 0) === (int)$job['id'] ? 'selected' : '' ?>>
                        #<?= (int)$job['id'] ?> · <?= htmlspecialchars((string)($job['subject'] ?? 'Без темы')) ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group" style="margin:0;">
                <label>Статус лога</label>
                <select name="log_status" class="form-control">
                    <option value="">Любой</option>
                    <option value="sent" <?= (($filters['log_status'] ?? '') === 'sent') ? 'selected' : '' ?>>Успешно</option>
                    <option value="failed" <?= (($filters['log_status'] ?? '') === 'failed') ? 'selected' : '' ?>>Ошибка</option>
                </select>
            </div>
            <div class="table-actions">
                <button class="btn btn-secondary">Применить</button>
                <a class="btn btn-secondary" href="<?= htmlspecialchars($newsletterResetUrl) ?>">Сбросить</a>
            </div>
        </form>
    </div>
    <div class="table-wrapper">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Job</th>
                    <th>Email</th>
                    <th>Статус</th>
                    <th>Ошибка</th>
                    <th>Дата</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($logs)): ?>
                <tr><td colspan="5" style="text-align:center;color:#64748b;">Логи по текущему фильтру не найдены.</td></tr>
                <?php endif; ?>
                <?php foreach (array_slice($logs, 0, 250) as $log): ?>
                <tr>
                    <td>#<?= (int)($log['job_id'] ?? 0) ?></td>
                    <td><?= htmlspecialchars((string)($log['recipient_email'] ?? '')) ?></td>
                    <td><span class="badge badge-<?= ((string)($log['status'] ?? '')) === 'sent' ? 'success' : 'danger' ?>"><?= htmlspecialchars((string)($log['status'] ?? '')) ?></span></td>
                    <td style="white-space:normal;word-break:break-word;"><?= htmlspecialchars((string)($log['error_text'] ?? '')) ?></td>
                    <td><?= htmlspecialchars((string)($log['created_at'] ?? '')) ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<style>
@media (max-width: 1200px){
    .stats-grid{grid-template-columns:repeat(3,minmax(0,1fr)) !important;}
}
@media (max-width: 760px){
    .stats-grid{grid-template-columns:1fr !important;}
}
</style>
