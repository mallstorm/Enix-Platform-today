<?php
/** Online academy — playful face: big colourful hero with sticker shapes, level tracks, course tiles, learning path, certificate. */
$h = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$base = rtrim((string)($base_url ?? ''), '/');
$list = array_values((array)($courses ?? []));
$levels = [
    'beginner' => ['С нуля', 'lv-a'],
    'intermediate' => ['Средний', 'lv-b'],
    'advanced' => ['Продвинутый', 'lv-c'],
];
$byLevel = [];
foreach ($list as $c) { $byLevel[(string)($c['level'] ?? 'beginner')][] = $c; }
$hours = static fn($min): string => ($m = (int)$min) >= 60 ? round($m / 60) . ' ч' : $m . ' мин';
$totalLessons = array_sum(array_map(static fn($c) => (int)($c['lessons_count'] ?? 0), $list));
$emoji = ['📘', '🧪', '🎨', '💡', '🚀', '🧩', '📊', '🛠'];
$eaCatalog = !empty($eaCatalog);
?>
<?php if ($eaCatalog): ?>
<section class="ea-pagehead">
    <p class="ea-pill"><a href="<?=$h($base)?>/">Главная</a> / Каталог</p>
    <h1>Все курсы <mark><?=count($list)?></mark></h1>
    <p class="ea-lead">Выберите уровень и откройте программу — уроки, длительность и формат видны до записи.</p>
</section>
<?php else: ?>
<section class="ea-hero">
    <div class="ea-hero__text">
        <p class="ea-pill">Набор открыт · учитесь в своём темпе</p>
        <h1>Учиться — <mark>это весело</mark>, если правильно</h1>
        <p class="ea-lead">Короткие уроки, практика после каждого шага и наставник, который отвечает. В конце — сертификат с проверкой по QR.</p>
        <div class="ea-hero__btns">
            <a class="ea-btn" href="<?=$h($base)?>/academy">Выбрать курс</a>
            <a class="ea-btn ea-btn--ghost" href="<?=$h($base)?>/academy#how-it-works">Как это устроено</a>
        </div>
    </div>
    <div class="ea-hero__art" aria-hidden="true">
        <span class="ea-blob ea-blob--a"><?=count($list)?><small>курсов</small></span>
        <span class="ea-blob ea-blob--b"><?=$totalLessons?><small>уроков</small></span>
        <span class="ea-blob ea-blob--c">QR<small>сертификат</small></span>
    </div>
</section>
<?php endif; ?>

<section class="ea-tracks">
    <?php foreach ($levels as $key => [$label, $cls]): if (empty($byLevel[$key])) { continue; } ?>
        <div class="ea-track <?=$cls?>">
            <header><span><?=$h($label)?></span><em><?=count($byLevel[$key])?> курс(а)</em></header>
            <div class="ea-cards">
                <?php foreach ($byLevel[$key] as $i => $c): ?>
                    <a class="ea-card" href="<?=$h($base . '/academy/course/' . ($c['slug'] ?? ''))?>">
                        <span class="ea-card__icon"><?=$emoji[crc32((string)($c['slug'] ?? $i)) % count($emoji)]?></span>
                        <h3><?=$h($c['title'] ?? '')?></h3>
                        <p><?=$h($c['short_description'] ?? '')?></p>
                        <ul>
                            <li><b><?=(int)($c['lessons_count'] ?? 0)?></b> уроков</li>
                            <li><b><?=$h($hours($c['duration_minutes'] ?? 0))?></b> материала</li>
                            <?php if ((int)($c['students_count'] ?? 0) > 0): ?><li><b><?=(int)$c['students_count']?></b> учатся</li><?php endif; ?>
                        </ul>
                        <span class="ea-card__go">Подробнее →</span>
                    </a>
                <?php endforeach; ?>
            </div>
        </div>
    <?php endforeach; ?>
    <?php foreach ($byLevel as $key => $rows): if (isset($levels[$key])) { continue; } ?>
        <div class="ea-track lv-a"><header><span><?=$h($key)?></span></header><div class="ea-cards"><?php foreach ($rows as $c): ?><a class="ea-card" href="<?=$h($base . '/academy/course/' . ($c['slug'] ?? ''))?>"><h3><?=$h($c['title'] ?? '')?></h3><p><?=$h($c['short_description'] ?? '')?></p></a><?php endforeach; ?></div></div>
    <?php endforeach; ?>
    <?php if (!$list): ?><p class="ea-empty">Курсы появятся здесь после публикации.</p><?php endif; ?>
</section>

<section class="ea-path" id="how-it-works">
    <h2>Путь ученика</h2>
    <ol>
        <li><b>1</b><h3>Выбираете курс</h3><p>Смотрите программу и уровень — без регистрации.</p></li>
        <li><b>2</b><h3>Проходите уроки</h3><p>Видео, конспект и задание. Прогресс сохраняется.</p></li>
        <li><b>3</b><h3>Сдаёте тесты</h3><p>Короткие проверки после модулей закрепляют материал.</p></li>
        <li><b>4</b><h3>Получаете сертификат</h3><p>С уникальным кодом, который можно проверить онлайн.</p></li>
    </ol>
</section>
