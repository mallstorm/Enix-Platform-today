<?php
$h = static fn($value): string => htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
$module = (array)($structured_module ?? []);
$d = (array)($structured_detail ?? []);
$page = (string)($module['page'] ?? '');
$path = (string)($module['public_path'] ?? '');
$id = (int)($d['id'] ?? 0);
$title = (string)($d['title'] ?? $d['name'] ?? $d['symbol'] ?? 'Запись не найдена');
$description = (string)($d['content'] ?? $d['description'] ?? $d['summary'] ?? '');
$image = trim((string)($d['image_url'] ?? $d['logo_url'] ?? ''));
$hasImage = $image !== '' && preg_match('~^(?:https?://|/(?!/))~i', $image);
$labels = array_column($module['entities'][$module['primary'] ?? '']['fields'] ?? [], 'label', 'name');
$publicFields = match ($page) {
    'auto_dealer' => ['year', 'mileage_km', 'engine', 'transmission', 'color'],
    'job_board' => ['employment_type', 'salary_from', 'salary_to', 'currency', 'published_until'],
    'company_directory' => ['website', 'rating', 'review_count'],
    'charity_foundation' => ['goal_amount', 'currency', 'deadline'],
    'sports_league' => ['city'],
    'crypto_portfolio' => ['base_currency'],
    'saas_status' => ['current_status'],
    default => [],
};
?>
<link rel="stylesheet" href="<?=$h(url('assets/showcase/business/public.css'))?>?v=2.3.56">
<div class="bp bp--<?=$h($page)?>">
    <a class="bp-text-link" href="<?=$h(url($path))?>">← <?=$h($module['title'] ?? 'К списку')?></a>
    <?php foreach ((array)($structured_flash ?? []) as $notice): ?>
        <p class="bp-notice" role="status"><?=$h($notice['message'] ?? '')?></p>
    <?php endforeach; ?>
    <section class="bp-detail bp-detail__grid">
        <div>
            <h1><?=$h($title)?></h1>
            <?php if ($d && $page === 'auto_dealer'): ?>
                <?php $currency = (string)($d['currency'] ?? 'RUB'); ?>
                <strong class="bp-price"><?=!empty($d['price']) ? $h(number_format((float)$d['price'], 0, ',', ' ') . ' ' . ($currency === 'RUB' ? '₽' : $currency)) : 'Цена по запросу'?></strong>
                <?php if ($id): ?><a class="bp-button" href="#test-drive-form">Записаться на тест-драйв</a><?php endif; ?>
            <?php endif; ?>
            <?php if ($description !== ''): ?><p><?=nl2br($h($description))?></p><?php endif; ?>
            <?php $values = array_intersect_key($d, array_flip($publicFields)); ?>
            <?php if ($values): ?>
                <dl>
                    <?php foreach ($publicFields as $key): ?>
                        <?php if (!isset($values[$key]) || $values[$key] === '' || !is_scalar($values[$key])) { continue; } ?>
                        <div><dt><?=$h($labels[$key] ?? ['rating' => 'Рейтинг', 'review_count' => 'Отзывы'][$key] ?? '')?></dt><dd><?=$h($values[$key])?></dd></div>
                    <?php endforeach; ?>
                </dl>
            <?php endif; ?>
        </div>
        <?php if ($hasImage): ?><img src="<?=$h($image)?>" alt="<?=$h($title)?>"><?php endif; ?>
    </section>
    <?php require __DIR__ . '/forms.php'; ?>
</div>
