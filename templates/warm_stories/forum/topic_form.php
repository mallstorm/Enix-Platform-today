<?php
$forum_section = $forum_section ?? [];
$topic = $topic ?? [];
$prefixes = $prefixes ?? [];
$flash = $flash ?? [];
$can_upload = !empty($can_upload);
$form_action = $form_action ?? forum_section_url($forum_section) . '/new-topic';
$form_title = $form_title ?? 'Новая тема';
$submit_label = $submit_label ?? 'Создать тему';
$sectionName = (string)($forum_section['name'] ?? 'Форум');
$contentValue = trim((string)($topic['content'] ?? ''));
$isEditTopic = !empty($topic['id']);
include __DIR__ . '/_compose_assets.php';
?>

<div class="forum-module-shell"><main class="forum-module-main">
<section class="forum-page forum-compose-page">
    <header class="forum-compose-head">
        <div>
            <span class="forum-compose-kicker">Раздел: <a href="<?= htmlspecialchars(forum_section_url($forum_section)) ?>"><?= htmlspecialchars($sectionName) ?></a></span>
            <h1><?= htmlspecialchars((string)$form_title) ?></h1>
            <p><?= $isEditTopic ? 'Отредактируйте заголовок, первое сообщение, префикс и дополнительные параметры темы.' : 'Создайте тему в стиле форума: заголовок, текст, опрос и вложения в одном аккуратном редакторе.' ?></p>
        </div>
        <a class="forum-secondary-btn" href="<?= htmlspecialchars(forum_section_url($forum_section)) ?>">Вернуться в раздел</a>
    </header>

    <?php foreach ($flash as $message): ?>
    <div class="forum-alert forum-alert--<?= htmlspecialchars((string)($message['type'] ?? 'info')) ?>">
        <?= htmlspecialchars((string)($message['message'] ?? '')) ?>
    </div>
    <?php endforeach; ?>

    <section class="forum-compose-panel">
        <div class="forum-compose-panel__head">
            <h2><?= $isEditTopic ? 'Редактирование темы' : 'Новая форумная тема' ?></h2>
            <p>Форма использует единый модульный стиль форума и не подтягивает блоки сайта.</p>
        </div>

        <form method="post" action="<?= htmlspecialchars((string)$form_action) ?>" class="forum-compose-card" enctype="multipart/form-data">
            <?= csrf_field() ?>
            <div style="position:absolute; left:-10000px; top:auto; width:1px; height:1px; overflow:hidden;" aria-hidden="true">
                <label>Website <input type="text" name="forum_website" tabindex="-1" autocomplete="off"></label>
            </div>

            <div class="forum-compose-grid">
                <div class="forum-compose-main">
                    <div class="forum-compose-row forum-compose-row--title">
                        <label for="forum-topic-title">Заголовок темы</label>
                        <input id="forum-topic-title" type="text" name="title" class="forum-input" required value="<?= htmlspecialchars((string)($topic['title'] ?? '')) ?>" placeholder="Коротко и понятно: о чём тема?">
                    </div>

                    <div class="forum-compose-row">
                        <span class="forum-editor-label">Сообщение</span>
                        <div class="forum-editor-shell">
                            <div class="forum-editor-bar">
                                <div class="forum-editor-tabs" role="tablist">
                                    <button type="button" class="forum-editor-tab is-active" data-editor-tab="write">Редактор</button>
                                    <button type="button" class="forum-editor-tab" data-editor-tab="preview">Предпросмотр</button>
                                </div>
                                <div class="forum-editor-tools" aria-label="Форматирование сообщения">
                                    <button type="button" data-target="forum-topic-content" data-editor-command="b"><strong>B</strong></button>
                                    <button type="button" data-target="forum-topic-content" data-editor-command="i"><em>I</em></button>
                                    <button type="button" data-target="forum-topic-content" data-editor-command="u"><u>U</u></button>
                                    <button type="button" data-target="forum-topic-content" data-editor-command="s"><s>S</s></button>
                                    <button type="button" data-target="forum-topic-content" data-editor-command="quote">Цитата</button>
                                    <button type="button" data-target="forum-topic-content" data-editor-command="code">Код</button>
                                    <button type="button" data-target="forum-topic-content" data-editor-command="url">URL</button>
                                    <button type="button" data-target="forum-topic-content" data-editor-command="img">IMG</button>
                                    <button type="button" data-target="forum-topic-content" data-editor-command="list">Список</button>
                                </div>
                            </div>
                            <div class="forum-editor-panel is-active" data-editor-panel="write">
                                <textarea id="forum-topic-content" name="content" class="forum-rich-textarea forum-textarea" rows="18" placeholder="Напишите первое сообщение темы..."><?= htmlspecialchars($contentValue) ?></textarea>
                            </div>
                            <div class="forum-editor-panel" data-editor-panel="preview">
                                <div class="forum-editor-preview"></div>
                            </div>
                            <div class="forum-editor-footer">
                                <span>BBCode: [b], [i], [u], [quote], [code], [url], [img], списки.</span>
                                <strong class="forum-editor-counter">0 символов</strong>
                            </div>
                        </div>
                    </div>

                    <details class="forum-compose-extra">
                        <summary>Опрос в теме</summary>
                        <div class="forum-compose-extra__body">
                            <div class="forum-compose-row">
                                <label for="forum-poll-question">Вопрос</label>
                                <input id="forum-poll-question" type="text" name="poll_question" class="forum-input" value="<?= htmlspecialchars((string)($_POST['poll_question'] ?? '')) ?>" placeholder="Например: какой вариант выбрать?">
                            </div>
                            <div class="forum-compose-row">
                                <label for="forum-poll-options">Варианты ответа</label>
                                <textarea id="forum-poll-options" name="poll_options" class="forum-textarea" rows="5" placeholder="Каждый вариант с новой строки"><?= htmlspecialchars((string)($_POST['poll_options'] ?? '')) ?></textarea>
                            </div>
                            <div class="forum-compose-grid">
                                <label class="forum-check"><input type="checkbox" name="poll_allow_multiple" value="1" <?= !empty($_POST['poll_allow_multiple']) ? 'checked' : '' ?>> Можно выбрать несколько вариантов</label>
                                <label class="forum-check"><input type="checkbox" name="poll_is_public" value="1" <?= !empty($_POST['poll_is_public']) ? 'checked' : '' ?>> Публичное голосование</label>
                                <label class="forum-days">Дней до закрытия <input type="number" name="poll_days" min="0" max="365" class="forum-input" value="<?= htmlspecialchars((string)($_POST['poll_days'] ?? '')) ?>" placeholder="0"></label>
                            </div>
                        </div>
                    </details>
                </div>

                <aside class="forum-compose-aside">
                    <?php if (!empty($prefixes)): ?>
                    <div class="forum-compose-aside-card">
                        <div class="forum-compose-aside-card__head">Префикс</div>
                        <div class="forum-compose-aside-card__body">
                            <div class="forum-compose-row">
                                <label for="forum-topic-prefix">Тип темы</label>
                                <select id="forum-topic-prefix" name="prefix_id" class="forum-input" <?= !empty($forum_section['require_topic_prefix']) ? 'required' : '' ?>>
                                    <option value="">Без префикса</option>
                                    <?php foreach ($prefixes as $prefix): ?>
                                    <option value="<?= (int)($prefix['id'] ?? 0) ?>" <?= (int)($topic['prefix_id'] ?? 0) === (int)($prefix['id'] ?? 0) ? 'selected' : '' ?>>
                                        <?= htmlspecialchars((string)($prefix['name'] ?? 'Префикс')) ?>
                                    </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <p class="forum-compose-help">Префикс помогает быстрее понять формат темы в списке раздела.</p>
                        </div>
                    </div>
                    <?php endif; ?>

                    <?php if ($can_upload): ?>
                    <div class="forum-compose-aside-card">
                        <div class="forum-compose-aside-card__head">Вложения</div>
                        <div class="forum-compose-aside-card__body">
                            <div class="forum-compose-row forum-upload-row">
                                <label for="forum-topic-attachments">Файлы</label>
                                <input id="forum-topic-attachments" type="file" name="attachments[]" class="forum-input" multiple>
                                <p class="forum-upload-note">Файлы будут прикреплены к первому сообщению темы.</p>
                            </div>
                        </div>
                    </div>
                    <?php endif; ?>

                    <div class="forum-compose-aside-card">
                        <div class="forum-compose-aside-card__head">Подсказка</div>
                        <div class="forum-compose-aside-card__body">
                            <p class="forum-compose-help">Дайте понятный заголовок, напишите детали в первом сообщении и используйте предпросмотр перед публикацией.</p>
                        </div>
                    </div>
                </aside>
            </div>

            <div class="forum-compose-actions">
                <button type="submit" name="submit_mode" value="publish" class="forum-primary-btn"><?= htmlspecialchars((string)$submit_label) ?></button>
                <button type="submit" name="submit_mode" value="draft" class="forum-secondary-btn">Сохранить черновик</button>
                <a class="forum-secondary-btn" href="<?= htmlspecialchars(forum_section_url($forum_section)) ?>">Отмена</a>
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
