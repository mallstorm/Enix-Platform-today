<?php
$showcaseSlug='video_stream'; require dirname(__DIR__,2). '/_showcase/helpers.php';
$videos=$showcaseLoadItems('video_stream','video',200);
$videoCategories=$showcaseLoadItems('video_stream','video_category',60);
$videoChannels=$showcaseLoadItems('video_stream','video_channel',60);
$videoPlaylists=$showcaseLoadItems('video_stream','video_playlist',60);
$categoryNames=[];
foreach($videoCategories as $row){$name=trim((string)($row['title']??''));if($name!==''&&!in_array($name,$categoryNames,true))$categoryNames[]=$name;}
foreach($videos as $row){$name=trim((string)($row['meta']['category']??''));if($name!==''&&!in_array($name,$categoryNames,true))$categoryNames[]=$name;}
?>
<section class="vs-tools">
  <form class="vs-search" data-video-search-form><input data-video-search name="q" placeholder="Поиск по видео и каналам" autocomplete="off"><button type="submit">Найти</button></form>
  <?php if($showcaseAdminCanManage): ?><a class="vs-add" href="<?= $showcaseE($showcaseAdminUrl('video_stream','video')) ?>">Добавить видео</a><?php endif; ?>
</section>
<?php if($categoryNames): ?><nav class="vs-filters" aria-label="Категории видео"><button class="is-active" type="button" data-video-category="">Все видео</button><?php foreach($categoryNames as $name): ?><button type="button" data-video-category="<?= $showcaseE($showcaseNormalizeFilter($name)) ?>"><?= $showcaseE($name) ?></button><?php endforeach; ?></nav><?php endif; ?>
<?php if($videoPlaylists): ?><section class="vs-playlists"><strong>Плейлисты</strong><?php foreach($videoPlaylists as $playlist): ?><button type="button" data-video-playlist="<?= $showcaseE(trim((string)($playlist['meta']['video_ids']??''))) ?>"><?= $showcaseE((string)($playlist['title']??'Плейлист')) ?></button><?php endforeach; ?><button type="button" data-video-playlist="">Сбросить</button></section><?php endif; ?>
<?php if($videoChannels): ?><section class="vs-channels"><strong>Каналы</strong><?php foreach($videoChannels as $channel): ?><button type="button" data-video-channel="<?= $showcaseE($showcaseNormalizeFilter((string)($channel['title']??''))) ?>"><?= $showcaseE((string)($channel['title']??'')) ?><?php if(!empty($channel['meta']['subscribers'])): ?><small><?= $showcaseE((string)$channel['meta']['subscribers']) ?></small><?php endif; ?></button><?php endforeach; ?><button type="button" data-video-channel="">Все каналы</button></section><?php endif; ?>
<?php if(!$videos): ?>
<section class="vs-empty"><h1>Видео пока не добавлены</h1><p>Загрузите локальный файл или укажите ссылку на ролик.</p><?php if($showcaseAdminCanManage): ?><a href="<?= $showcaseE($showcaseAdminUrl('video_stream','video')) ?>">Добавить первое видео</a><?php endif; ?></section>
<?php else: ?>
<section class="vs-feed" data-video-feed data-batch="12">
<?php foreach($videos as $i=>$post): $meta=(array)($post['meta']??[]); $category=(string)($meta['category']??'Без категории'); $channel=(string)($meta['channel']??'Без канала'); ?>
<article class="vs-video-card" data-video-card data-video-id="<?= (int)($post['id']??0) ?>" data-category="<?= $showcaseE($showcaseNormalizeFilter($category)) ?>" data-channel="<?= $showcaseE($showcaseNormalizeFilter($channel)) ?>" data-search="<?= $showcaseE($showcaseNormalizeFilter(((string)($post['title']??'')).' '.$channel.' '.$category.' '.((string)($meta['tags']??'')))) ?>">
<a class="vs-thumb" href="<?= $showcaseE($showcaseDetailUrl($post,'#')) ?>"><img src="<?= $showcaseE($showcaseItemImage($post,$i)) ?>" alt="<?= $showcaseE((string)($post['title']??'')) ?>" loading="lazy"><?php if(!empty($meta['duration'])): ?><b><?= $showcaseE((string)$meta['duration']) ?></b><?php endif; ?></a>
<h2><a href="<?= $showcaseE($showcaseDetailUrl($post,'#')) ?>"><?= $showcaseE((string)($post['title']??'Без названия')) ?></a></h2><p><?= $showcaseE($channel) ?></p><small><?= $showcaseE((string)($meta['views']??'')) ?><?= !empty($meta['views'])&&!empty($meta['published'])?' · ':'' ?><?= $showcaseE((string)($meta['published']??'')) ?></small>
</article>
<?php endforeach; ?>
</section><div class="vs-loader" data-video-loader></div><p class="vs-no-results" data-video-empty hidden>По заданным условиям видео не найдено.</p>
<?php endif; ?>
