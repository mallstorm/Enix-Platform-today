<?php
/**
 * ENIX PLATFORM — unified layout constructor (schema 5).
 *
 * One editor for the whole page of a standard template: header (site-wide),
 * page body (per context) and footer (site-wide). The former "main/classic"
 * column editor and the separate "advanced" mode were merged: classic column
 * layouts are converted losslessly and keep rendering until the first
 * publish. Vertical (specialized) templates use their own constructor.
 */
?>
<link rel="stylesheet" href="assets/css/layout-composer.css?v=U5">
<?php include __DIR__ . '/builder_studio.php'; ?>
