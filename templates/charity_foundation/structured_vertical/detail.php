<?php
/** Charity foundation — campaign page: story with real progress, donation and volunteer forms, programme, reports, other campaigns. */
$verticalSlug = 'charity_foundation';
require dirname(__DIR__, 2) . '/_structured_vertical/detail-data.php';
$c = $vfRecord;
$projects = [];
foreach ((array)($vfEntities['projects'] ?? []) as $p) { $projects[(int)($p['id'] ?? 0)] = $p; }
$project = $projects[(int)($c['project_id'] ?? 0)] ?? [];
$goal = (float)($c['goal_amount'] ?? 0);
$raised = (float)($c['raised_amount'] ?? 0);
$percent = $goal > 0 ? min(100, (int)round($raised / $goal * 100)) : 0;
$cur = (string)($c['currency'] ?? 'RUB');
$deadline = strtotime((string)($c['deadline'] ?? ''));
$daysLeft = $deadline ? max(0, (int)ceil(($deadline - time()) / 86400)) : null;
$reports = array_values(array_filter((array)($vfEntities['reports'] ?? []), static fn($r) => (int)($r['project_id'] ?? 0) === (int)($c['project_id'] ?? -1)));
$others = array_values(array_filter((array)($vfEntities['campaigns'] ?? []), static fn($x) => (int)($x['id'] ?? 0) !== $vfId));
$months = ['января','февраля','марта','апреля','мая','июня','июля','августа','сентября','октября','ноября','декабря'];
$ru = static fn($ts) => $ts ? (int)date('j', $ts) . ' ' . $months[(int)date('n', $ts) - 1] . ' ' . date('Y', $ts) : '';
?>
<?php if ($vfNotFound): ?>
<section class="cf-hero"><div class="cf-hero__text"><h1>Сбор <em>завершён</em></h1><p class="cf-lead">Спасибо всем, кто помог. <a href="<?=$vfH($vfPublicPath)?>">Открытые сборы →</a></p></div></section>
<?php else: ?>
<section class="cf-hero cf-hero--story">
    <div class="cf-hero__text">
        <p class="cf-eyebrow"><a href="<?=$vfH($vfPublicPath)?>">Сборы</a> · <?=$vfH($project['title'] ?? 'Адресная помощь')?></p>
        <h1><?=$vfH($c['title'] ?? '')?></h1>
        <?php require dirname(__DIR__, 2) . '/_structured_vertical/flash.php'; ?>
        <p class="cf-lead"><?=nl2br($vfH($c['description'] ?? ''))?></p>
    </div>
    <aside class="cf-feature cf-feature--sticky">
        <p class="cf-feature__tag"><?= $daysLeft !== null ? 'Осталось ' . $daysLeft . ' дн. · до ' . $vfH($ru($deadline)) : 'Бессрочный сбор' ?></p>
        <p class="cf-feature__sum"><b><?=$vfH($vfMoney($raised, $cur))?></b> из <?=$vfH($vfMoney($goal, $cur))?></p>
        <div class="cf-bar" role="progressbar" aria-valuenow="<?=$percent?>" aria-valuemin="0" aria-valuemax="100"><i style="width:<?=$percent?>%"></i></div>
        <p class="cf-feature__pct"><?=$percent?>% собрано · ещё <?=$vfH($vfMoney(max(0, $goal - $raised), $cur))?></p>
        <a class="cf-btn" href="#donate">Помочь сейчас</a>
    </aside>
</section>
<section class="cf-campaigns" id="donate">
    <h2 class="cf-h2">Как помочь</h2>
    <div class="vf-forms cf-forms"><?php require dirname(__DIR__, 2) . '/_structured_vertical/forms.php'; ?></div>
</section>
<section class="cf-trust">
    <div>
        <h2 class="cf-h2"><?=$vfH($project['title'] ?? 'О программе')?></h2>
        <p><?=$vfH($project['description'] ?? 'Сбор проводится в рамках программы фонда.')?></p>
    </div>
    <ul class="cf-timeline">
        <?php foreach ($reports as $r): ?><li><time><?=$vfH($ru(strtotime((string)($r['published_at'] ?? ''))))?></time><b><?=$vfH($r['title'] ?? '')?></b><span><?=$vfH(mb_strimwidth((string)($r['content'] ?? ''), 0, 160, '…'))?></span></li><?php endforeach; ?>
        <?php if (!$reports): ?><li><b>Отчёт будет опубликован после закрытия сбора</b></li><?php endif; ?>
    </ul>
</section>
<?php if ($others): ?>
<section class="cf-campaigns">
    <h2 class="cf-h2">Другие сборы</h2>
    <div class="cf-cards">
        <?php foreach (array_slice($others, 0, 3) as $x): ?>
            <article class="cf-card"><p class="cf-card__project"><?=$vfH($projects[(int)($x['project_id'] ?? 0)]['title'] ?? 'Адресная помощь')?></p><h3><a href="<?=$vfH($vfPublicPath . '/' . ($x['slug'] ?? ''))?>"><?=$vfH($x['title'] ?? '')?></a></h3><p class="cf-card__sum">Цель <?=$vfH($vfMoney($x['goal_amount'] ?? 0, (string)($x['currency'] ?? 'RUB')))?></p><a class="cf-card__go" href="<?=$vfH($vfPublicPath . '/' . ($x['slug'] ?? ''))?>">Помочь →</a></article>
        <?php endforeach; ?>
    </div>
</section>
<?php endif; ?>
<?php endif; ?>
