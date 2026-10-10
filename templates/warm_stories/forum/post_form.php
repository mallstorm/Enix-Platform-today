<?php
$forum_section = $forum_section ?? [];
$topic = $topic ?? [];
$post = $post ?? [];
$flash = $flash ?? [];
$form_action = $form_action ?? forum_topic_url($topic) . '/reply';
$form_title = $form_title ?? 'Ответ в тему';
$submit_label = $submit_label ?? 'Сохранить';
$show_edit_reason = !empty($show_edit_reason);
$can_upload = !empty($can_upload);
$allow_draft = !empty($allow_draft);
$isEdit = $show_edit_reason;
$contentValue = trim((string)($post['content'] ?? ''));
$topicTitle = (string)($topic['title'] ?? 'Тема');
include __DIR__ . '/_compose_assets.php';
?>

<div class="forum-module-shell"><main class="forum-module-main">
<section class="forum-page forum-compose-page forum-compose-page--post">
    <header class="forum-compose-head">
        <div>
            <span class="forum-compose-kicker">Тема: <a href="<?= htmlspecialchars(forum_topic_url($topic)) ?>"><?= htmlspecialchars($topicTitle) ?></a></span>
            <h1><?= htmlspecialchars((string)$form_title) ?></h1>
            <p><?= $isEdit ? 'Полноценный редактор поста: внесите правки, укажите причину и быстро сохраните изменения.' : 'Напишите ответ в едином стиле форума. Перед отправкой можно открыть предпросмотр.' ?></p>
        </div>
        <a class="forum-secondary-btn" href="<?= htmlspecialchars(forum_topic_url($topic)) ?>">Вернуться в тему</a>
    </header>

    <?php foreach ($flash as $message): ?>
    <div class="forum-alert forum-alert--<?= htmlspecialchars((string)($message['type'] ?? 'info')) ?>">
        <?= htmlspecialchars((string)($message['message'] ?? '')) ?>
    </div>
    <?php endforeach; ?>

    <section class="forum-compose-panel">
        <div class="forum-compose-panel__head">
            <h2><?= $isEdit ? 'Редактирование сообщения' : 'Новый ответ' ?></h2>
            <p><?= $isEdit ? 'Форма работает как быстрый редактор форумного поста.' : 'Ответ будет опубликован в текущей теме.' ?></p>
        </div>

        <form method="post" action="<?= htmlspecialchars((string)$form_action) ?>" class="forum-compose-card" enctype="multipart/form-data">
            <?= csrf_field() ?>
            <div style="position:absolute; left:-10000px; top:auto; width:1px; height:1px; overflow:hidden;" aria-hidden="true">
                <label>Website <input type="text" name="forum_website" tabindex="-1" autocomplete="off"></label>
            </div>

            <div class="forum-compose-grid">
                <div class="forum-compose-main">
                    <div class="forum-compose-row">
                        <span class="forum-editor-label">Сообщение</span>
                        <div class="forum-editor-shell">
                            <div class="forum-editor-bar">
                                <div class="forum-editor-tabs" role="tablist">
                                    <button type="button" class="forum-editor-tab is-active" data-editor-tab="write">Редактор</button>
                                    <button type="button" class="forum-editor-tab" data-editor-tab="preview">Предпросмотр</button>
                                </div>
                                <div class="forum-editor-tools" aria-label="Форматирование сообщения">
                                    <button type="button" data-target="forum-post-content" data-editor-command="b"><strong>B</strong></button>
                                    <button type="button" data-target="forum-post-content" data-editor-command="i"><em>I</em></button>
                                    <button type="button" data-target="forum-post-content" data-editor-command="u"><u>U</u></button>
                                    <button type="button" data-target="forum-post-content" data-editor-command="s"><s>S</s></button>
                                    <button type="button" data-target="forum-post-content" data-editor-command="quote">Цитата</button>
                                    <button type="button" data-target="forum-post-content" data-editor-command="code">Код</button>
                                    <button type="button" data-target="forum-post-content" data-editor-command="url">URL</button>
                                    <button type="button" data-target="forum-post-content" data-editor-command="img">IMG</button>
                                    <button type="button" data-target="forum-post-content" data-editor-command="list">Список</button>
                                </div>
                            </div>
                            <div class="forum-editor-panel is-active" data-editor-panel="write">
                                <textarea id="forum-post-content" name="content" class="forum-rich-textarea forum-textarea" rows="18" <?= $allow_draft ? '' : 'required' ?> placeholder="Введите текст сообщения..."><?= htmlspecialchars($contentValue) ?></textarea>
                            </div>
                            <div class="forum-editor-panel" data-editor-panel="preview">
                                <div class="forum-editor-preview"></div>
                            </div>
                            <div class="forum-editor-footer">
                                <span>BBCode поддерживается. Можно быстро проверить вид через предпросмотр.</span>
                                <strong class="forum-editor-counter">0 символов</strong>
                            </div>
                        </div>
                    </div>
                </div>

                <aside class="forum-compose-aside">
                    <?php if ($show_edit_reason): ?>
                    <div class="forum-compose-aside-card">
                        <div class="forum-compose-aside-card__head">Причина правки</div>
                        <div class="forum-compose-aside-card__body">
                            <div class="forum-compose-row">
                                <label for="forum-post-edit-reason">Комментарий к редактированию</label>
                                <input id="forum-post-edit-reason" type="text" name="edit_reason" class="forum-input" value="<?= htmlspecialchars((string)($post['edit_reason'] ?? '')) ?>" placeholder="Например: исправил опечатку">
                            </div>
                            <p class="forum-compose-help">Причина поможет модератору и участникам понять, что изменилось.</p>
                        </div>
                    </div>
                    <?php endif; ?>

                    <?php if ($can_upload && !$show_edit_reason): ?>
                    <div class="forum-compose-aside-card">
                        <div class="forum-compose-aside-card__head">Вложения</div>
                        <div class="forum-compose-aside-card__body">
                            <div class="forum-compose-row forum-upload-row">
                                <label for="forum-post-attachments">Файлы</label>
                                <input id="forum-post-attachments" type="file" name="attachments[]" class="forum-input" multiple>
                                <p class="forum-upload-note">Вложения добавятся к ответу после публикации.</p>
                            </div>
                        </div>
                    </div>
                    <?php endif; ?>

                    <div class="forum-compose-aside-card">
                        <div class="forum-compose-aside-card__head">Тема</div>
                        <div class="forum-compose-aside-card__body">
                            <p class="forum-compose-help"><strong><?= htmlspecialchars($topicTitle) ?></strong></p>
                            <p class="forum-compose-help"><?= $isEdit ? 'После сохранения вы вернётесь к теме.' : 'Ответ появится последним сообщением в теме.' ?></p>
                        </div>
                    </div>
                </aside>
            </div>

            <div class="forum-compose-actions forum-compose-actions--sticky">
                <button type="submit" name="submit_mode" value="publish" class="forum-primary-btn"><?= htmlspecialchars((string)$submit_label) ?></button>
                <?php if ($allow_draft): ?>
                <button type="submit" name="submit_mode" value="draft" class="forum-secondary-btn">Сохранить черновик</button>
                <?php endif; ?>
                <a class="forum-secondary-btn" href="<?= htmlspecialchars(forum_topic_url($topic)) ?>">Отмена</a>
            </div>
        </form>
    </section>
</section>

</main>
<?php include __DIR__ . '/_active_sidebar.php'; ?>
</div>

<?php forum_compose_editor_assets(); ?>
<?php
$__mp_module_skin = __DIR__ . '/../_module_skin.php';
if (!is_file($__mp_module_skin)) {
    $__mp_module_skin = dirname(__DIR__, 2) . '/_module_skin.php';
}
if (is_file($__mp_module_skin)) {
    require $__mp_module_skin;
}
unset($__mp_module_skin);
?>
