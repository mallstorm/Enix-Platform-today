<?php $prefixes = $prefixes ?? []; ?>

<?php if (isset($_GET['saved'])): ?><div class="alert alert-success">Префикс сохранен.</div><?php endif; ?>
<?php if (isset($_GET['deleted'])): ?><div class="alert alert-success">Префикс удален.</div><?php endif; ?>

<div class="card">
    <div class="table-wrapper">
        <table class="data-table">
            <thead><tr><th>ID</th><th>Название</th><th>Slug</th><th>Стиль</th><th>Статус</th><th style="width:170px;">Действия</th></tr></thead>
            <tbody>
                <?php if (empty($prefixes)): ?><tr><td colspan="6" style="text-align:center; color:#6b7280;">Префиксов пока нет.</td></tr><?php endif; ?>
                <?php foreach ($prefixes as $prefix): ?>
                <tr>
                    <td><?= (int)$prefix['id'] ?></td>
                    <td><strong><?= htmlspecialchars((string)($prefix['name'] ?? '')) ?></strong></td>
                    <td><?= htmlspecialchars((string)($prefix['slug'] ?? '')) ?></td>
                    <td><?= htmlspecialchars((string)($prefix['style_token'] ?? '')) ?></td>
                    <td><?= !empty($prefix['is_active']) ? 'активен' : 'выключен' ?></td>
                    <td>
                        <div style="display:flex; gap:6px;">
                            <a class="btn btn-sm btn-secondary" href="?page=forum_prefixes&action=edit&id=<?= (int)$prefix['id'] ?>">Изменить</a>
                            <form method="post" action="?page=forum_prefixes&action=delete&id=<?= (int)$prefix['id'] ?>" style="margin:0;">
                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">
                                <button class="btn btn-sm btn-danger" type="submit">Удалить</button>
                            </form>
                        </div>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
