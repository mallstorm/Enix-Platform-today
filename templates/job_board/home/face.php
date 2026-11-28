<?php
/** Job board — search-first face: search bar, filter sidebar, dense vacancy rows with salary on the right. */
$vacancies = array_values((array)($vfEntities['vacancies'] ?? []));
$employers = [];
foreach ((array)($vfEntities['employers'] ?? []) as $employer) { $employers[(int)($employer['id'] ?? 0)] = $employer; }
$categories = [];
foreach ($vfLookup('jobs_categories', [], 'title ASC', 50) as $row) { $categories[(int)($row['id'] ?? 0)] = (string)($row['title'] ?? ''); }
$locations = [];
foreach ($vfLookup('jobs_locations', [], 'title ASC', 50) as $row) { $locations[(int)($row['id'] ?? 0)] = (string)($row['title'] ?? ''); }
$count = static function (string $field, int $id) use ($vacancies): int {
    return count(array_filter($vacancies, static fn($v) => (int)($v[$field] ?? 0) === $id));
};
$salary = static function (array $v) use ($vfMoney): string {
    $from = (float)($v['salary_from'] ?? 0); $to = (float)($v['salary_to'] ?? 0); $cur = (string)($v['currency'] ?? 'RUB');
    if ($from > 0 && $to > 0) { return number_format($from, 0, ',', ' ') . ' – ' . $vfMoney($to, $cur); }
    if ($from > 0) { return 'от ' . $vfMoney($from, $cur); }
    if ($to > 0) { return 'до ' . $vfMoney($to, $cur); }
    return 'по договорённости';
};
$remote = count(array_filter($vacancies, static fn($v) => !empty($v['remote_allowed'])));
?>
<section class="jb-search">
    <div class="jb-search__in">
        <?php if ($vfCatalog): ?>
            <p class="jb-crumbs"><a href="<?=$vfH($vfBase)?>/">Главная</a> / Вакансии</p>
            <h1>Все вакансии <span><?=count($vacancies)?></span></h1>
            <?php require dirname(__DIR__, 2) . '/_structured_vertical/flash.php'; ?>
        <?php else: ?>
            <h1>Найдите работу, <span>которая вам подходит</span></h1>
        <?php endif; ?>
        <form class="jb-search__form" role="search" onsubmit="return false">
            <label class="jb-field"><span>Должность или навык</span><input type="search" id="jb-q" placeholder="Например, PHP-разработчик" autocomplete="off"></label>
            <label class="jb-field jb-field--city"><span>Город</span>
                <select id="jb-city"><option value="">Любой</option><?php foreach ($locations as $id => $title): ?><option value="<?=$id?>"><?=$vfH($title)?></option><?php endforeach; ?></select>
            </label>
            <button type="submit">Найти</button>
        </form>
        <p class="jb-search__stats"><b><?=count($vacancies)?></b> вакансий · <b><?=count($employers)?></b> работодателей · <b><?=$remote?></b> с удалёнкой</p>
    </div>
</section>

<div class="jb-body">
    <aside class="jb-filters" aria-label="Фильтры">
        <h2>Сфера</h2>
        <ul>
            <li><label><input type="radio" name="jb-cat" value="" checked> Все <em><?=count($vacancies)?></em></label></li>
            <?php foreach ($categories as $id => $title): ?>
                <li><label><input type="radio" name="jb-cat" value="<?=$id?>"> <?=$vfH($title)?> <em><?=$count('category_id', $id)?></em></label></li>
            <?php endforeach; ?>
        </ul>
        <h2>Формат</h2>
        <label class="jb-check"><input type="checkbox" id="jb-remote"> Можно удалённо</label>
    </aside>

    <section class="jb-list" id="jb-list">
        <header><h2><?= $vfCatalog ? 'Подходящие вакансии' : 'Свежие вакансии' ?></h2><span id="jb-found"><?=count($vacancies)?> найдено</span></header>
        <?php if ($vacancies): ?>
            <ol class="jb-rows">
                <?php foreach ($vacancies as $v): $emp = $employers[(int)($v['employer_id'] ?? 0)] ?? []; $name = (string)($emp['name'] ?? 'Работодатель'); ?>
                    <li class="jb-row" data-text="<?=$vfH(mb_strtolower(($v['title'] ?? '') . ' ' . $name . ' ' . ($v['description'] ?? '')))?>" data-cat="<?=(int)($v['category_id'] ?? 0)?>" data-city="<?=(int)($v['location_id'] ?? 0)?>" data-remote="<?=!empty($v['remote_allowed']) ? 1 : 0?>">
                        <span class="jb-row__logo" aria-hidden="true"><?=$vfH(mb_strtoupper(mb_substr($name, 0, 1)))?></span>
                        <div class="jb-row__main">
                            <a class="jb-row__title" href="<?=$vfH($vfBase . '/jobs/' . ($v['slug'] ?? ''))?>"><?=$vfH($v['title'] ?? '')?></a>
                            <p class="jb-row__emp"><?=$vfH($name)?> · <?=$vfH($locations[(int)($v['location_id'] ?? 0)] ?? 'Город не указан')?></p>
                            <p class="jb-row__tags">
                                <?php if (!empty($v['employment_type'])): ?><span><?=$vfH($v['employment_type'])?> занятость</span><?php endif; ?>
                                <?php if (!empty($categories[(int)($v['category_id'] ?? 0)])): ?><span><?=$vfH($categories[(int)$v['category_id']])?></span><?php endif; ?>
                                <?php if (!empty($v['remote_allowed'])): ?><span class="is-remote">удалённо</span><?php endif; ?>
                            </p>
                        </div>
                        <div class="jb-row__side">
                            <strong><?=$vfH($salary($v))?></strong>
                            <a href="<?=$vfH($vfBase . '/jobs/' . ($v['slug'] ?? ''))?>">Откликнуться</a>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ol>
            <p class="jb-none" id="jb-none" hidden>По этим условиям ничего не нашлось. Попробуйте изменить фильтры.</p>
        <?php else: ?>
            <p class="jb-none">Сейчас нет открытых вакансий.</p>
        <?php endif; ?>
    </section>
</div>

<?php if ($employers): ?>
<section class="jb-employers" id="jb-employers">
    <h2>Работодатели на площадке</h2>
    <div>
        <?php foreach ($employers as $id => $emp): ?>
            <span><b><?=$vfH(mb_strtoupper(mb_substr((string)($emp['name'] ?? ''), 0, 1)))?></b><?=$vfH($emp['name'] ?? '')?><small><?=$count('employer_id', $id)?> ваканс.</small></span>
        <?php endforeach; ?>
    </div>
</section>
<?php endif; ?>
<script>
(function(){var q=document.getElementById('jb-q'),c=document.getElementById('jb-city'),r=document.getElementById('jb-remote'),f=document.getElementById('jb-found'),n=document.getElementById('jb-none');
var rows=[].slice.call(document.querySelectorAll('.jb-row'));if(!rows.length||!q)return;
function run(){var t=q.value.trim().toLowerCase(),city=c.value,cat=(document.querySelector('input[name=jb-cat]:checked')||{}).value||'',rem=r.checked,k=0;
rows.forEach(function(row){var ok=(!t||row.dataset.text.indexOf(t)>-1)&&(!city||row.dataset.city===city)&&(!cat||row.dataset.cat===cat)&&(!rem||row.dataset.remote==='1');row.hidden=!ok;if(ok)k++;});
f.textContent=k+' найдено';n.hidden=k>0;}
[q,c,r].forEach(function(el){el.addEventListener('input',run);el.addEventListener('change',run);});
[].forEach.call(document.querySelectorAll('input[name=jb-cat]'),function(el){el.addEventListener('change',run);});})();
</script>
