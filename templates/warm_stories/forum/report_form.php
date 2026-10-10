<?php
$forum_section = $forum_section ?? [];
$topic = $topic ?? [];
$post = $post ?? null;
$entity_type = (string)($entity_type ?? 'topic');
$target_title = (string)($target_title ?? 'Content');
$reasons = $reasons ?? [];
$flash = $flash ?? [];
$form_action = (string)($form_action ?? '');
$form_data = $form_data ?? [];
?>

<section class="forum-page">
    <header class="forum-section-head">
        <div>
            <h1>Report</h1>
            <p><?= htmlspecialchars($target_title) ?></p>
        </div>
    </header>

    <?php foreach ($flash as $message): ?>
    <div class="forum-alert forum-alert--<?= htmlspecialchars((string)($message['type'] ?? 'info')) ?>">
        <?= htmlspecialchars((string)($message['message'] ?? '')) ?>
    </div>
    <?php endforeach; ?>

    <form method="post" action="<?= htmlspecialchars($form_action) ?>" class="forum-form-card">
        <?= csrf_field() ?>

        <div class="form-group">
            <label for="forum-report-reason">Reason</label>
            <select id="forum-report-reason" name="reason_id" class="form-control" required>
                <option value="">Select reason</option>
                <?php foreach ($reasons as $reason): ?>
                <option value="<?= (int)($reason['id'] ?? 0) ?>" <?= (int)($form_data['reason_id'] ?? 0) === (int)($reason['id'] ?? 0) ? 'selected' : '' ?>>
                    <?= htmlspecialchars((string)($reason['title'] ?? 'Reason')) ?>
                </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="form-group">
            <label for="forum-report-custom">Custom reason</label>
            <input id="forum-report-custom" type="text" name="reason_text" class="form-control" value="<?= htmlspecialchars((string)($form_data['reason_text'] ?? '')) ?>">
        </div>

        <div class="form-group">
            <label for="forum-report-details">Details</label>
            <textarea id="forum-report-details" name="details" class="form-control" rows="8"><?= htmlspecialchars((string)($form_data['details'] ?? '')) ?></textarea>
        </div>

        <div class="forum-form-actions">
            <button type="submit" class="forum-primary-btn">Send report</button>
            <a class="forum-secondary-btn" href="<?= htmlspecialchars(forum_topic_url((array)$topic)) ?>">Cancel</a>
        </div>
    </form>
</section>

<style>
.forum-section-head h1,
.forum-section-head p {
    margin: 0;
}
.forum-section-head p {
    margin-top: 8px;
    color: #64748b;
}
.forum-form-card {
    display: grid;
    gap: 14px;
    padding: 18px;
    border-radius: 12px;
    border: 1px solid rgba(148, 163, 184, .16);
    background: rgba(255, 255, 255, .78);
}
.forum-form-actions {
    display: flex;
    flex-wrap: wrap;
    gap: 10px;
}
.forum-primary-btn,
.forum-secondary-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-height: 40px;
    padding: 0 16px;
    border-radius: 10px;
    text-decoration: none;
    border: 0;
}
.forum-primary-btn {
    background: #111827;
    color: #fff;
}
.forum-secondary-btn {
    background: rgba(15, 23, 42, .06);
    color: #111827;
}
</style>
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
