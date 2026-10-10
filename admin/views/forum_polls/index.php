<?php $polls = $polls ?? []; ?>

<?php if (isset($_GET['saved'])): ?><div class="alert alert-success">Опросы форума обновлены.</div><?php endif; ?>

<div class="card">
    <div class="table-wrapper"><table class="data-table"><thead><tr><th>ID</th><th>Опрос</th><th>Варианты</th><th>Голоса</th><th>Настройки</th><th></th></tr></thead><tbody>
        <?php if (empty($polls)): ?><tr><td colspan="6" style="text-align:center;color:#6b7280;">Опросов нет.</td></tr><?php endif; ?>
        <?php foreach ($polls as $poll): ?><tr>
            <td><?= (int)$poll['id'] ?></td>
            <td>
                <form method="post" style="display:grid;gap:6px;">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">
                    <input type="hidden" name="forum_poll_action" value="save_poll">
                    <input type="hidden" name="poll_id" value="<?= (int)$poll['id'] ?>">
                    <input class="form-control" name="question" value="<?= htmlspecialchars((string)$poll['question']) ?>">
                    <small><?= htmlspecialchars((string)($poll['topic_title'] ?? '')) ?></small>
            </td>
            <td>
                <?php foreach ((array)$poll['options'] as $option): ?>
                <div style="display:flex;gap:6px;align-items:center;margin-bottom:4px;">
                    <span><?= htmlspecialchars((string)$option['option_text']) ?> (<?= (int)$option['votes_count'] ?>)</span>
                    <button class="btn btn-sm btn-secondary" type="submit" name="forum_poll_action" value="delete_option" formaction="?page=forum_polls" onclick="this.form.option_id.value='<?= (int)$option['id'] ?>'">x</button>
                </div>
                <?php endforeach; ?>
                <input type="hidden" name="option_id" value="0">
                <div style="display:flex;gap:6px;"><input class="form-control" name="option_text" placeholder="Новый вариант"><button class="btn btn-sm btn-secondary" name="forum_poll_action" value="add_option">+</button></div>
            </td>
            <td><?= (int)$poll['votes_count'] ?></td>
            <td>
                <label><input type="checkbox" name="allow_multiple" value="1" <?= !empty($poll['allow_multiple']) ? 'checked' : '' ?>> Несколько</label><br>
                <label><input type="checkbox" name="is_public" value="1" <?= !empty($poll['is_public']) ? 'checked' : '' ?>> Публичный</label><br>
                <label><input type="checkbox" name="is_closed" value="1" <?= !empty($poll['is_closed']) ? 'checked' : '' ?>> Закрыт</label>
                <input class="form-control" name="closes_at" value="<?= htmlspecialchars((string)($poll['closes_at'] ?? '')) ?>" placeholder="YYYY-MM-DD HH:MM:SS">
            </td>
            <td style="display:flex;gap:6px;flex-wrap:wrap;">
                    <button class="btn btn-sm btn-primary" type="submit">Сохранить</button>
                    <button class="btn btn-sm btn-secondary" type="submit" name="forum_poll_action" value="delete_poll" onclick="return confirm('Удалить опрос?')">Удалить</button>
                </form>
            </td>
        </tr><?php endforeach; ?>
    </tbody></table></div>
</div>
