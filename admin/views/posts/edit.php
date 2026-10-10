<?php
/**
 * Enix Platform - Post Edit View
 * Использует тот же шаблон, что и create.php, передавая параметр $isNew = false
 */
$isNew = false;
include __DIR__ . '/create.php';
?>
<!-- ENIX_EDITOR_POST_UX_START -->
<?php
$__enixEditorUxAdminBase = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/admin/index.php')), '/');
if ($__enixEditorUxAdminBase === '' || $__enixEditorUxAdminBase === '.') {
    $__enixEditorUxAdminBase = '/admin';
}
?>
<link rel="stylesheet" href="<?= htmlspecialchars($__enixEditorUxAdminBase . '/assets/css/enix-editor-post-ux.css?v=2.1.3-editor-post-ux-hardfix-061', ENT_QUOTES, 'UTF-8') ?>">
<script defer src="<?= htmlspecialchars($__enixEditorUxAdminBase . '/assets/js/enix-editor-post-ux.js?v=2.1.3-editor-post-ux-hardfix-061', ENT_QUOTES, 'UTF-8') ?>"></script>
<!-- ENIX_EDITOR_POST_UX_END -->
<?php

