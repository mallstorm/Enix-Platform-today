<?php
/** Job board — vacancy page: title bar with salary, conditions, description, employer card, application form, similar jobs. */
$verticalSlug = 'job_board';
require dirname(__DIR__, 2) . '/_structured_vertical/detail-data.php';
$v = $vfRecord;
$employers = [];
foreach ((array)($vfEntities['employers'] ?? []) as $e) { $employers[(int)($e['id'] ?? 0)] = $e; }
$categories = [];
foreach ($vfLookup('jobs_categories', [], 'title ASC', 50) as $r) { $categories[(int)($r['id'] ?? 0)] = (string)($r['title'] ?? ''); }
$locations = [];
foreach ($vfLookup('jobs_locations', [], 'title ASC', 50) as $r) { $locations[(int)($r['id'] ?? 0)] = (string)($r['title'] ?? ''); }
$emp = $employers[(int)($v['employer_id'] ?? 0)] ?? [];
$from = (float)($v['salary_from'] ?? 0); $to = (float)($v['salary_to'] ?? 0); $cur = (string)($v['currency'] ?? 'RUB');
$salary = $from > 0 && $to > 0 ? number_format($from, 0, ',', ' ') . ' – ' . $vfMoney($to, $cur) : ($from > 0 ? 'от ' . $vfMoney($from, $cur) : ($to > 0 ? 'до ' . $vfMoney($to, $cur) : 'по договорённости'));
$similar = array_values(array_filter((array)($vfEntities['vacancies'] ?? []), static fn($x) => (int)($x['id'] ?? 0) !== $vfId && ((int)($x['category_id'] ?? 0) === (int)($v['category_id'] ?? -1) || (int)($x['employer_id'] ?? 0) === (int)($v['employer_id'] ?? -1))));
?>
<?php if ($vfNotFound): ?>
<section class="jb-search"><div class="jb-search__in"><h1>Вакансия закрыта</h1><p><a href="<?=$vfH($vfPublicPath)?>">Смотреть открытые вакансии →</a></p></div></section>
<?php else: ?>
<section class="jb-vhead">
    <div class="jb-vhead__in">
        <p class="jb-crumbs"><a href="<?=$vfH($vfBase)?>/">Главная</a> / <a href="<?=$vfH($vfPublicPath)?>">Вакансии</a><?php if (!empty($categories[(int)($v['category_id'] ?? 0)])): ?> / <?=$vfH($categories[(int)$v['category_id']])?><?php endif; ?></p>
        <h1><?=$vfH($v['title'] ?? '')?></h1>
        <p class="jb-vhead__salary"><?=$vfH($salary)?> <small>до вычета налогов</small></p>
        <p class="jb-row__tags">
            <?php if (!empty($v['employment_type'])): ?><span><?=$vfH($v['employment_type'])?> занятость</span><?php endif; ?>
            <span><?=$vfH($locations[(int)($v['location_id'] ?? 0)] ?? 'Город не указан')?></span>
            <?php if (!empty($v['remote_allowed'])): ?><span class="is-remote">можно удалённо</span><?php endif; ?>
        </p>
        <a class="jb-apply" href="#apply">Откликнуться</a>
    </div>
</section>
<div class="jb-body jb-body--detail">
    <article class="jb-vtext">
        <?php require dirname(__DIR__, 2) . '/_structured_vertical/flash.php'; ?>
        <h2>О вакансии</h2>
        <p><?=nl2br($vfH($v['description'] ?? 'Описание появится позже.'))?></p>
        <h2>Условия</h2>
        <ul class="jb-conds">
            <li><b>Зарплата</b><span><?=$vfH($salary)?></span></li>
            <li><b>Занятость</b><span><?=$vfH($v['employment_type'] ?: 'не указана')?></span></li>
            <li><b>Город</b><span><?=$vfH($locations[(int)($v['location_id'] ?? 0)] ?? '—')?></span></li>
            <li><b>Формат</b><span><?= !empty($v['remote_allowed']) ? 'офис или удалённо' : 'офис' ?></span></li>
        </ul>
        <div id="apply" class="vf-forms jb-forms"><?php require dirname(__DIR__, 2) . '/_structured_vertical/forms.php'; ?></div>
    </article>
    <aside class="jb-side">
        <div class="jb-emp">
            <span class="jb-row__logo"><?=$vfH(mb_strtoupper(mb_substr((string)($emp['name'] ?? 'Р'), 0, 1)))?></span>
            <b><?=$vfH($emp['name'] ?? 'Работодатель')?></b>
            <p><?=$vfH($emp['description'] ?? '')?></p>
        </div>
        <?php if ($similar): ?>
            <h3>Похожие вакансии</h3>
            <?php foreach (array_slice($similar, 0, 4) as $x): ?>
                <a class="jb-mini" href="<?=$vfH($vfPublicPath . '/' . ($x['slug'] ?? ''))?>"><b><?=$vfH($x['title'] ?? '')?></b><span><?=$vfH($employers[(int)($x['employer_id'] ?? 0)]['name'] ?? '')?></span></a>
            <?php endforeach; ?>
        <?php endif; ?>
    </aside>
</div>
<?php endif; ?>
