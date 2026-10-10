<?php
$section = $section ?? [];
$parents = $parents ?? [];
$groups = $groups ?? [];
$permissions = $permissions ?? [];
$isEdit = !empty($section['id']);
$error = $error ?? '';
?>

<div class="page-header">
    <h1><?= $isEdit ? 'Редактирование раздела форума' : 'Новый раздел форума' ?></h1>
    <a href="?page=forum_sections" class="btn btn-secondary">Назад к списку</a>
</div>

<?php if ($error): ?>
<div class="alert alert-error"><?= htmlspecialchars((string)$error) ?></div>
<?php endif; ?>

<form method="post">
    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">

    <div class="form-grid" style="display:grid; grid-template-columns:1fr 1fr; gap:16px;">
        <section class="card">
            <div class="card-header"><h3>Основные данные</h3></div>
            <div class="card-body">
                <div class="form-group">
                    <label for="name">Название *</label>
                    <input id="name" type="text" name="name" class="form-control" required value="<?= htmlspecialchars((string)($section['name'] ?? '')) ?>">
                </div>

                <div class="form-group">
                    <label for="slug">Slug</label>
                    <input id="slug" type="text" name="slug" class="form-control" value="<?= htmlspecialchars((string)($section['slug'] ?? '')) ?>">
                </div>

                <div class="form-group">
                    <label for="type">Тип</label>
                    <select id="type" name="type" class="form-control">
                        <?php $type = (string)($section['type'] ?? 'forum'); ?>
                        <option value="category" <?= $type === 'category' ? 'selected' : '' ?>>Категория</option>
                        <option value="forum" <?= $type === 'forum' ? 'selected' : '' ?>>Форум</option>
                        <option value="link" <?= $type === 'link' ? 'selected' : '' ?>>Внешняя ссылка</option>
                    </select>
                </div>

                <div class="form-group">
                    <label for="parent_id">Родительский раздел</label>
                    <select id="parent_id" name="parent_id" class="form-control">
                        <option value="">Верхний уровень</option>
                        <?php foreach ($parents as $parent): ?>
                        <option value="<?= (int)$parent['id'] ?>" <?= ((string)($section['parent_id'] ?? '') === (string)$parent['id']) ? 'selected' : '' ?>>
                            <?= htmlspecialchars((string)$parent['name']) ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="description">Описание</label>
                    <textarea id="description" name="description" rows="5" class="form-control"><?= htmlspecialchars((string)($section['description'] ?? '')) ?></textarea>
                </div>

                <div class="form-group">
                    <label for="external_url">URL внешней ссылки</label>
                    <input id="external_url" type="text" name="external_url" class="form-control" value="<?= htmlspecialchars((string)($section['external_url'] ?? '')) ?>">
                </div>
            </div>
        </section>

        <section class="card">
            <div class="card-header"><h3>Параметры доступа</h3></div>
            <div class="card-body">
                <div class="form-group">
                    <label for="access_level">Уровень доступа</label>
                    <?php $access = (string)($section['access_level'] ?? 'public'); ?>
                    <select id="access_level" name="access_level" class="form-control">
                        <option value="public" <?= $access === 'public' ? 'selected' : '' ?>>Публичный</option>
                        <option value="users" <?= $access === 'users' ? 'selected' : '' ?>>Только пользователи</option>
                        <option value="staff" <?= $access === 'staff' ? 'selected' : '' ?>>Только staff</option>
                    </select>
                </div>

                <div class="form-group">
                    <label for="status">Статус</label>
                    <?php $status = (string)($section['status'] ?? 'active'); ?>
                    <select id="status" name="status" class="form-control">
                        <option value="active" <?= $status === 'active' ? 'selected' : '' ?>>Активен</option>
                        <option value="hidden" <?= $status === 'hidden' ? 'selected' : '' ?>>Скрыт</option>
                        <option value="archived" <?= $status === 'archived' ? 'selected' : '' ?>>Архив</option>
                    </select>
                </div>

                <div class="form-group">
                    <label for="sort_order">Порядок сортировки</label>
                    <input id="sort_order" type="number" name="sort_order" class="form-control" min="0" value="<?= (int)($section['sort_order'] ?? 0) ?>">
                </div>

                <div class="form-group">
                    <label for="rules_title">Заголовок правил</label>
                    <input id="rules_title" type="text" name="rules_title" class="form-control" value="<?= htmlspecialchars((string)($section['rules_title'] ?? '')) ?>">
                </div>

                <div class="form-group">
                    <label for="rules_text">Текст правил</label>
                    <textarea id="rules_text" name="rules_text" rows="5" class="form-control"><?= htmlspecialchars((string)($section['rules_text'] ?? '')) ?></textarea>
                </div>

                <div class="form-group">
                    <label class="custom-checkbox">
                        <input type="checkbox" name="require_topic_prefix" value="1" <?= !empty($section['require_topic_prefix']) ? 'checked' : '' ?>>
                        <span>Обязательный префикс темы</span>
                    </label>
                </div>
            </div>
        </section>
    </div>

    <section class="card" style="margin-top:16px;">
        <div class="card-header"><h3>Матрица прав групп</h3></div>
        <div class="card-body">
            <div class="table-wrapper">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Группа</th>
                            <th>Видит раздел</th>
                            <th>Видит темы</th>
                            <th>Создает темы</th>
                            <th>Отвечает</th>
                            <th>Загружает</th>
                            <th>Скачивает</th>
                            <th>Модерирует</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($groups as $group): ?>
                        <?php
                        $groupId = (int)($group['id'] ?? 0);
                        $grant = (array)($permissions[$groupId] ?? []);
                        $defaults = [
                            'can_view' => 1,
                            'can_view_topics' => 1,
                            'can_create_topics' => $groupId > 0 && $groupId !== 5 ? 1 : 0,
                            'can_reply' => $groupId > 0 && $groupId !== 5 ? 1 : 0,
                            'can_upload' => $groupId > 0 && $groupId !== 5 ? 1 : 0,
                            'can_download' => 1,
                            'can_moderate' => $groupId <= 2 ? 1 : 0,
                        ];
                        ?>
                        <tr>
                            <td><?= htmlspecialchars((string)($group['name'] ?? ('#' . $groupId))) ?></td>
                            <?php foreach (array_keys($defaults) as $permKey): ?>
                            <?php $checked = array_key_exists($permKey, $grant) ? !empty($grant[$permKey]) : !empty($defaults[$permKey]); ?>
                            <td style="text-align:center;">
                                <input type="checkbox" name="permissions[<?= $groupId ?>][<?= $permKey ?>]" value="1" <?= $checked ? 'checked' : '' ?>>
                            </td>
                            <?php endforeach; ?>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <p style="margin:10px 0 0;color:#6b7280;">Эти права переопределяют общий уровень доступа раздела для выбранной группы.</p>
        </div>
    </section>

    <div class="form-actions" style="margin-top:14px; display:flex; gap:8px;">
        <button type="submit" class="btn btn-primary"><?= $isEdit ? 'Сохранить изменения' : 'Создать раздел' ?></button>
        <a href="?page=forum_sections" class="btn btn-secondary">Отмена</a>
    </div>
</form>
