<?php
$showcaseSlug='video_stream'; require dirname(__DIR__). '/_showcase/helpers.php';
?><!doctype html><html lang="ru"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= $showcaseE((string)($meta_title ?? $showcaseSiteTitle)) ?></title><link rel="stylesheet" href="<?= $showcaseE($showcaseUrl('assets/showcase/video_stream.css?v=2.3.56')) ?>"><link rel="stylesheet" href="<?= $showcaseE($showcaseUrl('assets/showcase/vertical_forms.css?v=2.3.47b')) ?>"></head><body class="sc-video">
<header class="vs-top"><a class="vs-logo" href="<?= $showcaseE($showcaseUrl('')) ?>"><b>▶</b> <?= $showcaseE($showcaseSiteTitle) ?></a><nav><a href="<?= $showcaseE($showcaseUrl('')) ?>">Главная</a></nav></header>
<main class="vs-main"><?= $content ?? '' ?></main><footer class="vs-footer">© <?= $showcaseYear ?> <?= $showcaseE($showcaseSiteTitle) ?> · видеопортал</footer>
<?php require dirname(__DIR__). '/_showcase/support_widget.php'; ?><script src="<?= $showcaseE($showcaseUrl('assets/showcase/video_stream.js?v=2.1.0')) ?>" defer></script></body></html>
