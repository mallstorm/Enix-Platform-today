<?php
/**
 * Ручное применение Enix Platform Editor Post UX hardfix.
 *
 * Запускать из корня CMS:
 * php tools/apply_editor_post_ux_hardfix.php
 */
$root = dirname(__DIR__);
$migration = $root . '/data/migrations/061_editor_post_ux_hard_apply.php';
if (!is_file($migration)) {
    fwrite(STDERR, "Migration not found: {$migration}\n");
    exit(1);
}
$result = include $migration;
if ($result === true) {
    echo "Enix Platform Editor Post UX hardfix applied.\n";
    echo "Open admin page editor and force-refresh browser cache.\n";
    exit(0);
}
fwrite(STDERR, "Hardfix migration returned unexpected result.\n");
exit(1);
