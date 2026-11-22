<?php
$title = (string)($row['title'] ?? $row['name'] ?? $row['symbol'] ?? 'Запись');
$slug = (string)($row['slug'] ?? '');
$image = trim((string)($row['image_url'] ?? $row['logo_url'] ?? ''));
$hasImage = $image !== '' && preg_match('~^(?:https?://|/(?!/))~i', $image);
$description = trim((string)($row['summary'] ?? $row['short_description'] ?? $row['description'] ?? $row['city'] ?? ''));
$currency = (string)($row['currency'] ?? 'RUB');
$currency = $currency === 'RUB' ? '₽' : $currency;
$amount = static fn($value): string => number_format((float)$value, (float)$value === (float)(int)$value ? 0 : 2, ',', ' ');
$facts = match ($profile) {
    'auto_dealer' => array_filter([
        !empty($row['year']) ? (string)(int)$row['year'] . ' г.' : '',
        isset($row['mileage_km']) && $row['mileage_km'] !== '' ? $amount($row['mileage_km']) . ' км' : '',
        $row['transmission'] ?? '',
    ]),
    'job_board' => array_filter([$row['employment_type'] ?? '', !empty($row['remote_allowed']) ? 'Можно удалённо' : '']),
    'crypto_portfolio' => array_filter([$row['base_currency'] ?? '']),
    default => [],
};
$price = match ($profile) {
    'auto_dealer' => !empty($row['price']) ? $amount($row['price']) . ' ' . $currency : 'Цена по запросу',
    'job_board' => (!empty($row['salary_from']) || !empty($row['salary_to']))
        ? trim((!empty($row['salary_from']) ? 'от ' . $amount($row['salary_from']) . ' ' : '')
            . (!empty($row['salary_to']) ? 'до ' . $amount($row['salary_to']) . ' ' : '') . $currency) : '',
    'charity_foundation' => !empty($row['goal_amount']) ? 'Цель ' . $amount($row['goal_amount']) . ' ' . $currency : '',
    default => '',
};
?>
<article class="bp-card">
    <?php if ($profile === 'auto_dealer' || $hasImage): ?>
        <div class="bp-card__media<?= $profile === 'auto_dealer' ? '' : ' bp-card__media--logo' ?>">
            <?php if ($hasImage): ?><img src="<?=$h($image)?>" alt="" loading="lazy"><?php else: ?><span>Фото пока нет</span><?php endif; ?>
        </div>
    <?php endif; ?>
    <div class="bp-card__body">
        <h3><?=$h($title)?></h3>
        <?php if ($facts): ?><ul class="bp-facts"><?php foreach ($facts as $fact): ?><li><?=$h($fact)?></li><?php endforeach; ?></ul><?php endif; ?>
        <?php if ($description !== ''): ?><p class="bp-card__summary"><?=$h($description)?></p><?php endif; ?>
        <?php if ($profile === 'saas_status'): ?>
            <?php $state = (string)($row['current_status'] ?? ''); ?>
            <span class="bp-status" data-state="<?=$h($state)?>"><?=$h($statusLabels[$state] ?? 'Статус уточняется')?></span>
        <?php endif; ?>
        <?php if ($price !== ''): ?><strong class="bp-price"><?=$h($price)?></strong><?php endif; ?>
        <?php if ($slug !== ''): ?>
            <a class="bp-text-link" href="<?=$h($catalog . '/' . rawurlencode($slug))?>">
                <?= $profile === 'auto_dealer' ? 'Об автомобиле' : 'Подробнее' ?> <span aria-hidden="true">→</span>
            </a>
        <?php endif; ?>
    </div>
</article>
