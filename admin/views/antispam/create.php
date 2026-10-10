<?php
/**
 * Enix Platform - anti-spam question form.
 */

$question = $question ?? [];
$scopeOptions = $scopeOptions ?? [];
$error = $error ?? '';
$isEdit = !empty($question['id']);
?>

<?php if ($error): ?>
<div class="alert alert-error"><?= htmlspecialchars((string)$error) ?></div>
<?php endif; ?>

<div class="card" style="max-width:900px;">
    <div class="card-body">
        <form method="post" action="?page=antispam&action=<?= $isEdit ? 'edit&id=' . (int)$question['id'] : 'create' ?>">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">

            <div class="form-group">
                <label for="question">Вопрос</label>
                <input
                    id="question"
                    type="text"
                    name="question"
                    class="form-control"
                    required
                    value="<?= htmlspecialchars((string)($question['question'] ?? '')) ?>"
                    placeholder="Например: Сколько будет два плюс два?"
                >
            </div>

            <div class="form-group">
                <label for="answers">Правильные ответы</label>
                <textarea
                    id="answers"
                    name="answers"
                    class="form-control"
                    rows="5"
                    required
                    placeholder="Укажите один или несколько ответов через точку с запятой;"
                ><?= htmlspecialchars((string)($question['answers'] ?? '')) ?></textarea>
                <small style="color:#64748b; display:block; margin-top:6px;">
                    Можно указать несколько вариантов ответа, разделив их точкой с запятой.
                </small>
            </div>

            <div style="display:grid; grid-template-columns:repeat(3, minmax(0,1fr)); gap:12px;">
                <div class="form-group">
                    <label for="scope">Область применения</label>
                    <select id="scope" name="scope" class="form-control">
                        <?php foreach ($scopeOptions as $value => $label): ?>
                        <option value="<?= htmlspecialchars((string)$value) ?>" <?= (($question['scope'] ?? 'all') === $value) ? 'selected' : '' ?>>
                            <?= htmlspecialchars((string)$label) ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="status">Статус</label>
                    <select id="status" name="status" class="form-control">
                        <option value="active" <?= (($question['status'] ?? 'active') === 'active') ? 'selected' : '' ?>>Активен</option>
                        <option value="disabled" <?= (($question['status'] ?? '') === 'disabled') ? 'selected' : '' ?>>Отключён</option>
                    </select>
                </div>
                <div class="form-group">
                    <label for="sort_order">Порядок</label>
                    <input id="sort_order" type="number" name="sort_order" class="form-control" value="<?= (int)($question['sort_order'] ?? 0) ?>">
                </div>
            </div>

            <div style="display:flex; gap:10px; margin-top:18px;">
                <button type="submit" class="btn btn-primary"><?= $isEdit ? 'Сохранить изменения' : 'Создать вопрос' ?></button>
                <a href="?page=antispam" class="btn btn-secondary">Назад</a>
            </div>
        </form>
    </div>
</div>
