<?php
/** Company directory — "yellow pages" face: rubric index, A–Я letters, dense two-column listing. */
// Public rows only: StructuredVerticalService strips phone/e-mail/address, contacts live on the company card.
$companies = array_values((array)($vfEntities['companies'] ?? []));
usort($companies, static fn($a, $b) => strcmp(mb_strtolower((string)($a['name'] ?? '')), mb_strtolower((string)($b['name'] ?? ''))));
$categories = [];
foreach ($vfLookup('directory_categories', [], 'title ASC', 60) as $row) { $categories[(int)($row['id'] ?? 0)] = (string)($row['title'] ?? ''); }
$cities = [];
foreach ($vfLookup('directory_cities', [], 'title ASC', 60) as $row) { $cities[(int)($row['id'] ?? 0)] = (string)($row['title'] ?? ''); }
$letterOf = static function (array $c): string {
    $name = ltrim(preg_replace('/^[«"\'\s]+/u', '', (string)($c['name'] ?? '')));
    return mb_strtoupper(mb_substr($name, 0, 1)) ?: '#';
};
$byLetter = [];
foreach ($companies as $c) { $byLetter[$letterOf($c)][] = $c; }
ksort($byLetter, SORT_STRING);
$alphabet = preg_split('//u', 'АБВГДЕЖЗИКЛМНОПРСТУФХЦЧШЭЮЯ', -1, PREG_SPLIT_NO_EMPTY);
$perCategory = [];
foreach ($companies as $c) { $perCategory[(int)($c['category_id'] ?? 0)] = ($perCategory[(int)($c['category_id'] ?? 0)] ?? 0) + 1; }
?>
<section class="cd-hero">
    <div class="cd-hero__in">
        <div>
            <p class="cd-hero__ed">Издание <?=date('Y')?> · <?=count($companies)?> организаций · <?=count($cities)?> городов</p>
            <?php if ($vfCatalog): ?><p class="cd-hero__ed"><a href="<?=$vfH($vfBase)?>/">Главная</a> / Полный указатель</p><?php endif; ?>
            <h1><?= $vfCatalog ? 'Полный<br>указатель' : 'Справочник<br>организаций' ?></h1>
            <?php require dirname(__DIR__, 2) . '/_structured_vertical/flash.php'; ?>
        </div>
        <form class="cd-find" role="search" onsubmit="return false">
            <label for="cd-q">Поиск по названию, рубрике, городу</label>
            <input id="cd-q" type="search" placeholder="Например: окна, юрист, Казань" autocomplete="off">
        </form>
    </div>
</section>

<nav class="cd-abc" aria-label="Алфавитный указатель">
    <?php foreach ($alphabet as $letter): ?>
        <?php if (isset($byLetter[$letter])): ?><a href="#cd-<?=$vfH($letter)?>"><?=$vfH($letter)?></a><?php else: ?><span><?=$vfH($letter)?></span><?php endif; ?>
    <?php endforeach; ?>
</nav>

<div class="cd-page">
    <aside class="cd-rubrics">
        <h2>Рубрикатор</h2>
        <ol>
            <?php foreach ($categories as $id => $title): ?>
                <li><button type="button" data-rubric="<?=$id?>"><?=$vfH($title)?><i></i><em><?=(int)($perCategory[$id] ?? 0)?></em></button></li>
            <?php endforeach; ?>
            <li><button type="button" data-rubric="" class="is-on">Все рубрики<i></i><em><?=count($companies)?></em></button></li>
        </ol>
        <?php if ($cities): ?>
            <h2>Города</h2>
            <p class="cd-cities"><?=$vfH(implode(' · ', $cities))?></p>
        <?php endif; ?>
    </aside>

    <section class="cd-listing">
        <?php if (!$companies): ?>
            <p class="cd-empty">Организации пока не добавлены.</p>
        <?php endif; ?>
        <?php foreach ($byLetter as $letter => $rows): ?>
            <div class="cd-letter" id="cd-<?=$vfH($letter)?>">
                <h3><?=$vfH($letter)?></h3>
                <?php foreach ($rows as $c): ?>
                    <article class="cd-entry" data-rubric="<?=(int)($c['category_id'] ?? 0)?>" data-text="<?=$vfH(mb_strtolower(implode(' ', [$c['name'] ?? '', $c['description'] ?? '', $categories[(int)($c['category_id'] ?? 0)] ?? '', $cities[(int)($c['city_id'] ?? 0)] ?? ''])))?>">
                        <h4><a href="<?=$vfH($vfBase . '/companies/' . ($c['slug'] ?? ''))?>"><?=$vfH($c['name'] ?? '')?></a></h4>
                        <p class="cd-entry__rubric"><?=$vfH($categories[(int)($c['category_id'] ?? 0)] ?? 'Организация')?></p>
                        <p class="cd-entry__addr"><?=$vfH($cities[(int)($c['city_id'] ?? 0)] ?? 'Город не указан')?></p>
                        <?php if (!empty($c['description'])): ?><p class="cd-entry__desc"><?=$vfH(mb_strimwidth((string)$c['description'], 0, 140, '…'))?></p><?php endif; ?>
                        <p class="cd-entry__tel"><a href="<?=$vfH($vfBase . '/companies/' . ($c['slug'] ?? ''))?>">Контакты и отзывы →</a></p>
                        <?php if (!empty($c['website'])): ?><p class="cd-entry__web"><a href="<?=$vfH($c['website'])?>" rel="nofollow noopener" target="_blank"><?=$vfH(preg_replace('#^https?://#', '', rtrim((string)$c['website'], '/')))?></a></p><?php endif; ?>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endforeach; ?>
        <p class="cd-empty" id="cd-none" hidden>Ничего не найдено. Уточните запрос или выберите другую рубрику.</p>
    </section>
</div>
<script>
(function(){var q=document.getElementById('cd-q'),none=document.getElementById('cd-none'),rub='';var items=[].slice.call(document.querySelectorAll('.cd-entry'));if(!q||!items.length)return;
function run(){var t=q.value.trim().toLowerCase(),k=0;items.forEach(function(e){var ok=(!t||e.dataset.text.indexOf(t)>-1)&&(!rub||e.dataset.rubric===rub);e.hidden=!ok;if(ok)k++;});
[].forEach.call(document.querySelectorAll('.cd-letter'),function(l){l.hidden=!l.querySelector('.cd-entry:not([hidden])');});none.hidden=k>0;}
q.addEventListener('input',run);
[].forEach.call(document.querySelectorAll('[data-rubric]'),function(b){if(b.tagName!=='BUTTON')return;b.addEventListener('click',function(){rub=b.dataset.rubric;[].forEach.call(document.querySelectorAll('.cd-rubrics button'),function(x){x.classList.toggle('is-on',x===b);});run();});});})();
</script>
