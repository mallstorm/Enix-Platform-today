<?php $attachments = $attachments ?? []; $status = $status ?? ''; $cleanup = $cleanup ?? null; $attachment_types = $attachment_types ?? []; ?>

<?php if (isset($_GET['saved'])): ?><div class="alert alert-success">Вложения форума обновлены.</div><?php endif; ?>
<?php if (is_array($cleanup)): ?><div class="alert alert-info">Очистка: удалено файлов <?= (int)$cleanup['files'] ?>, строк БД <?= (int)$cleanup['rows'] ?>.</div><?php endif; ?>

<div class="card" style="margin-bottom:16px;">
    <div class="card-body" style="display:flex; justify-content:space-between; gap:12px; align-items:end; flex-wrap:wrap;">
        <form method="get" style="display:flex; gap:10px; align-items:end;">
            <input type="hidden" name="page" value="forum_attachments">
            <div class="form-group" style="margin:0;"><label>Статус</label><select class="form-control" name="status"><option value="">Все</option><?php foreach (['published'=>'Опубликованы','pending'=>'На модерации','hidden'=>'Скрыты','deleted'=>'Удалены'] as $value=>$label): ?><option value="<?= $value ?>" <?= $status === $value ? 'selected' : '' ?>><?= $label ?></option><?php endforeach; ?></select></div>
            <button class="btn btn-secondary">Фильтр</button>
        </form>
        <form method="post" onsubmit="return confirm('Очистить потерянные вложения?')">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">
            <input type="hidden" name="forum_attachment_action" value="cleanup">
            <button class="btn btn-primary" type="submit">Очистить orphan-файлы</button>
        </form>
    </div>
</div>

<div class="card" style="margin-bottom:16px;">
    <div class="card-header"><h3>Типы и лимиты вложений</h3></div>
    <div class="card-body">
        <form method="post" style="display:grid; grid-template-columns:120px 1fr 150px 110px 110px auto; gap:10px; align-items:end;">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">
            <input type="hidden" name="forum_attachment_action" value="save_type">
            <div class="form-group" style="margin:0;"><label>Расширение</label><input class="form-control" name="extension" placeholder="zip" required></div>
            <div class="form-group" style="margin:0;"><label>MIME</label><input class="form-control" name="mime_mask" placeholder="application/zip или image/*"></div>
            <div class="form-group" style="margin:0;"><label>Макс. байт</label><input class="form-control" type="number" name="max_size" min="0" value="0"></div>
            <label style="display:flex;gap:6px;align-items:center;min-height:38px;"><input type="checkbox" name="is_image" value="1"> Image</label>
            <label style="display:flex;gap:6px;align-items:center;min-height:38px;"><input type="checkbox" name="is_active" value="1" checked> Active</label>
            <button class="btn btn-primary" type="submit">Добавить</button>
        </form>
    </div>
    <div class="table-wrapper">
        <table class="data-table">
            <thead><tr><th>Ext</th><th>MIME</th><th>Лимит</th><th>Image</th><th>Статус</th><th></th></tr></thead>
            <tbody>
                <?php foreach ($attachment_types as $type): ?>
                <tr>
                    <td><code><?= htmlspecialchars((string)($type['extension'] ?? '')) ?></code></td>
                    <td><?= htmlspecialchars((string)($type['mime_mask'] ?? '')) ?></td>
                    <td><?= (int)($type['max_size'] ?? 0) ?></td>
                    <td><?= !empty($type['is_image']) ? 'yes' : 'no' ?></td>
                    <td><?= !empty($type['is_active']) ? '<span class="badge badge-success">on</span>' : '<span class="badge badge-secondary">off</span>' ?></td>
                    <td>
                        <form method="post" onsubmit="return confirm('Удалить тип вложений?');">
                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">
                            <input type="hidden" name="forum_attachment_action" value="delete_type">
                            <input type="hidden" name="id" value="<?= (int)($type['id'] ?? 0) ?>">
                            <button class="btn btn-sm btn-secondary" type="submit">Удалить</button>
                        </form>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="card">
    <div class="table-wrapper"><table class="data-table"><thead><tr><th>ID</th><th>Файл</th><th>Тема</th><th>Автор</th><th>Размер</th><th>Статус</th><th>Файл</th><th></th></tr></thead><tbody>
        <?php if (empty($attachments)): ?><tr><td colspan="8" style="text-align:center;color:#6b7280;">Вложений нет.</td></tr><?php endif; ?>
        <?php foreach ($attachments as $item): ?><tr>
            <td><?= (int)$item['id'] ?></td>
            <td><strong><?= htmlspecialchars((string)$item['original_name']) ?></strong><br><small><?= htmlspecialchars((string)$item['stored_path']) ?></small></td>
            <td><?= htmlspecialchars((string)($item['topic_title'] ?? '')) ?><br><small><?= htmlspecialchars((string)($item['section_name'] ?? '')) ?></small></td>
            <td><?= htmlspecialchars((string)($item['user_name'] ?? '')) ?></td>
            <td><?= number_format((int)($item['file_size'] ?? 0) / 1024, 1, ',', ' ') ?> KB</td>
            <td><span class="badge badge-secondary"><?= htmlspecialchars((string)$item['status']) ?></span></td>
            <td><?= !empty($item['file_exists']) ? '<span class="badge badge-success">есть</span>' : '<span class="badge badge-danger">нет</span>' ?></td>
            <td><div class="table-actions">
                <?php foreach (['publish'=>'Опубликовать','hide'=>'Скрыть','delete_soft'=>'Soft delete','restore'=>'Вернуть','hard_delete'=>'Удалить файл'] as $action=>$label): ?>
                <form method="post" onsubmit="<?= $action === 'hard_delete' ? "return confirm('Удалить вложение окончательно?')" : '' ?>"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>"><input type="hidden" name="forum_attachment_action" value="<?= $action ?>"><input type="hidden" name="id" value="<?= (int)$item['id'] ?>"><button class="btn btn-sm btn-secondary" type="submit"><?= htmlspecialchars($label) ?></button></form>
                <?php endforeach; ?>
            </div></td>
        </tr><?php endforeach; ?>
    </tbody></table></div>
</div>
