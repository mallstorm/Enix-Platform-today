<?php
/** Charity foundation — warm editorial face: emotional serif hero, campaign cards with real progress, projects, report timeline. */
$campaigns = array_values((array)($vfEntities['campaigns'] ?? []));
$projects = [];
foreach ((array)($vfEntities['projects'] ?? []) as $p) { $projects[(int)($p['id'] ?? 0)] = $p; }
$reports = array_values((array)($vfEntities['reports'] ?? []));
usort($reports, static fn($a, $b) => strcmp((string)($b['published_at'] ?? ''), (string)($a['published_at'] ?? '')));
$raisedTotal = 0.0; $goalTotal = 0.0;
foreach ($campaigns as &$c) {
    $detail = $vfDetail((string)($c['slug'] ?? ''));
    $c['raised_amount'] = (float)($detail['raised_amount'] ?? 0);
    $goal = (float)($c['goal_amount'] ?? 0);
    $c['percent'] = $goal > 0 ? min(100, (int)round($c['raised_amount'] / $goal * 100)) : 0;
    $raisedTotal += $c['raised_amount']; $goalTotal += $goal;
}
unset($c);
$featured = $campaigns[0] ?? null;
$rest = array_slice($campaigns, 1);
$daysLeft = static function ($deadline): ?int {
    $ts = strtotime((string)$deadline);
    return $ts ? max(0, (int)ceil(($ts - time()) / 86400)) : null;
};
$ruDate = static function ($date): string {
    $ts = strtotime((string)$date);
    if (!$ts) { return ''; }
    $m = ['января','февраля','марта','апреля','мая','июня','июля','августа','сентября','октября','ноября','декабря'];
    return (int)date('j', $ts) . ' ' . $m[(int)date('n', $ts) - 1] . ' ' . date('Y', $ts);
};
?>
<section class="cf-hero">
    <div class="cf-hero__text">
        <p class="cf-eyebrow"><?= $vfCatalog ? 'Проекты и сборы' : 'Благотворительный фонд' ?></p>
        <h1><?php if ($vfCatalog): ?>Все <em>открытые</em> сборы<?php else: ?>Помощь, которая <em>доходит</em> до каждого<?php endif; ?></h1>
        <?php require dirname(__DIR__, 2) . '/_structured_vertical/flash.php'; ?>
        <p class="cf-lead">Мы собираем средства адресно: у каждого сбора есть цель, срок и публичный отчёт. Вы видите, куда пошёл каждый рубль.</p>
        <div class="cf-hero__nums">
            <div><b><?=count($campaigns)?></b><span>открытых сборов</span></div>
            <div><b><?=count($projects)?></b><span>программ фонда</span></div>
            <div><b><?=count($reports)?></b><span>опубликованных отчётов</span></div>
        </div>
    </div>
    <?php if ($featured): ?>
    <article class="cf-feature">
        <p class="cf-feature__tag">Срочный сбор<?php $d = $daysLeft($featured['deadline'] ?? ''); if ($d !== null): ?> · осталось <?=$d?> дн.<?php endif; ?></p>
        <h2><?=$vfH($featured['title'] ?? '')?></h2>
        <p><?=$vfH($featured['description'] ?? '')?></p>
        <div class="cf-bar" role="progressbar" aria-valuenow="<?=$featured['percent']?>" aria-valuemin="0" aria-valuemax="100"><i style="width:<?=$featured['percent']?>%"></i></div>
        <p class="cf-feature__sum"><b><?=$vfH($vfMoney($featured['raised_amount'], (string)($featured['currency'] ?? 'RUB')))?></b> из <?=$vfH($vfMoney($featured['goal_amount'] ?? 0, (string)($featured['currency'] ?? 'RUB')))?></p>
        <a class="cf-btn" href="<?=$vfH($vfBase . '/charity/' . ($featured['slug'] ?? ''))?>">Поддержать сбор</a>
    </article>
    <?php endif; ?>
</section>

<?php if ($rest): ?>
<section class="cf-campaigns">
    <h2 class="cf-h2">Ещё нуждаются в помощи</h2>
    <div class="cf-cards">
        <?php foreach ($rest as $c): $project = $projects[(int)($c['project_id'] ?? 0)] ?? []; $d = $daysLeft($c['deadline'] ?? ''); ?>
            <article class="cf-card">
                <p class="cf-card__project"><?=$vfH($project['title'] ?? 'Адресная помощь')?></p>
                <h3><a href="<?=$vfH($vfBase . '/charity/' . ($c['slug'] ?? ''))?>"><?=$vfH($c['title'] ?? '')?></a></h3>
                <div class="cf-bar"><i style="width:<?=$c['percent']?>%"></i></div>
                <p class="cf-card__sum"><span><?=$c['percent']?>%</span> собрано · цель <?=$vfH($vfMoney($c['goal_amount'] ?? 0, (string)($c['currency'] ?? 'RUB')))?></p>
                <p class="cf-card__days"><?= $d !== null ? 'До ' . $vfH($ruDate($c['deadline'])) : 'Бессрочный сбор' ?></p>
                <a class="cf-card__go" href="<?=$vfH($vfBase . '/charity/' . ($c['slug'] ?? ''))?>">Помочь →</a>
            </article>
        <?php endforeach; ?>
    </div>
</section>
<?php endif; ?>

<?php if (!$campaigns): ?>
<section class="cf-campaigns"><p class="cf-empty">Открытых сборов пока нет. Загляните позже или поддержите программы фонда.</p></section>
<?php endif; ?>

<?php if ($projects): ?>
<section class="cf-projects">
    <h2 class="cf-h2">Наши программы</h2>
    <ol>
        <?php foreach (array_values($projects) as $i => $p): ?>
            <li><span><?=sprintf('%02d', $i + 1)?></span><div><h3><?=$vfH($p['title'] ?? '')?></h3><p><?=$vfH($p['description'] ?? '')?></p></div></li>
        <?php endforeach; ?>
    </ol>
</section>
<?php endif; ?>

<section class="cf-trust">
    <div>
        <h2 class="cf-h2">Отчёты — открыто</h2>
        <p>После закрытия каждого сбора мы публикуем подробный отчёт: документы, чеки и фотографии.</p>
        <?php if ($goalTotal > 0): ?><p class="cf-trust__total">Сейчас собрано <b><?=$vfH($vfMoney($raisedTotal))?></b> из <?=$vfH($vfMoney($goalTotal))?> по всем сборам.</p><?php endif; ?>
    </div>
    <ul class="cf-timeline">
        <?php foreach ($reports as $r): ?>
            <li><time><?=$vfH($ruDate($r['published_at'] ?? ''))?></time><b><?=$vfH($r['title'] ?? '')?></b><span><?=$vfH($projects[(int)($r['project_id'] ?? 0)]['title'] ?? '')?></span></li>
        <?php endforeach; ?>
        <?php if (!$reports): ?><li><b>Первый отчёт появится после закрытия сбора</b></li><?php endif; ?>
    </ul>
</section>
