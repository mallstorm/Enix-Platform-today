<?php
$showcaseSlug='photo_motion'; require dirname(__DIR__). '/_showcase/helpers.php';
?><!doctype html><html lang="ru"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= $showcaseE((string)($meta_title ?? $showcaseSiteTitle)) ?></title>
<link rel="stylesheet" href="<?= $showcaseE($showcaseUrl('assets/showcase/photo_motion.css?v=2.3.56')) ?>">
<link rel="stylesheet" href="<?= $showcaseE($showcaseUrl('assets/showcase/vertical_forms.css?v=2.3.47b')) ?>"></head><body class="sc-photo">
<header class="pm-header"><a class="pm-logo" href="<?= $showcaseE($showcaseUrl('')) ?>"><?= $showcaseE($showcaseSiteTitle) ?></a><nav><a href="<?= $showcaseE($showcaseUrl('')) ?>">Портфолио</a><a href="#contact">Контакты</a></nav></header>
<main class="pm-main"><?= $content ?? '' ?></main>
<footer class="pm-footer" id="contact"><strong><?= $showcaseE($showcaseSiteTitle) ?></strong><span>Фото-портфолио</span><small>© <?= $showcaseYear ?></small></footer>
<?php require dirname(__DIR__). '/_showcase/support_widget.php'; ?>
<script src="<?= $showcaseE($showcaseUrl('assets/showcase/photo_motion.js?v=2.1.0')) ?>" defer></script></body></html>
