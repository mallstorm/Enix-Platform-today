<?php
$clinic=(array)($clinic??[]);$services=(array)($clinic['services']??[]);$doctors=(array)($clinic['doctors']??[]);$slots=(array)($clinic['slots']??[]);$h=static fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');$base=rtrim((string)($base_url??''),'/');

$businessHero = [
    'clinic', 'Медицинская клиника', 'Врачи и услуги клиники',
    'Выберите специалиста или услугу, чтобы найти удобное время приёма.',
    'clinic', [['Записаться на приём', $base . '/clinic#schedule'], ['Врачи клиники', '#doctors']],
];
require __DIR__ . '/../_vertical/business-hero.php';
?>
<section class="clinic-wrap" id="services"><div class="clinic-section-head"><span class="clinic-eyebrow">Направления</span><h2>Услуги клиники</h2></div><?php if(!$services):?><div class="clinic-empty">Услуги пока не опубликованы.</div><?php else:?><div class="clinic-grid"><?php foreach(array_slice($services,0,6) as $service):?><article class="clinic-card"><h3><?=$h($service['title']??'')?></h3><p><?=$h($service['short_description']??'')?></p><div class="clinic-meta"><span><?=(int)($service['duration_minutes']??0)?> мин.</span><span><?=number_format((float)($service['price']??0),2,'.',' ')?> <?=$h($service['currency']??'EUR')?></span></div></article><?php endforeach;?></div><?php endif;?></section>
<section class="clinic-wrap" id="doctors"><div class="clinic-section-head"><span class="clinic-eyebrow">Специалисты</span><h2>Врачи клиники</h2></div><?php if(!$doctors):?><div class="clinic-empty">Врачи пока не опубликованы.</div><?php else:?><div class="clinic-grid"><?php foreach(array_slice($doctors,0,4) as $doctor):?><article class="clinic-card"><h3><?=$h($doctor['display_name']??'')?></h3><p><?=$h($doctor['specialization']??'')?></p><a href="<?=$base?>/clinic/doctor/<?=$h($doctor['slug']??'')?>">Карточка врача →</a></article><?php endforeach;?></div><?php endif;?><p><a class="clinic-button" href="<?=$base?>/clinic#schedule">Выбрать свободное время</a></p></section>
