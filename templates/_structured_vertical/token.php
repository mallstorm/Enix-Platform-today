<?php
$h = static fn($value): string => htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
$module = (array)($structured_module ?? []);
$request = (array)($structured_private['row'] ?? []);
$profile = (string)($module['page'] ?? '');
$path = (string)($module['public_path'] ?? '');
$status = (string)($request['status'] ?? $request['confirmation_status'] ?? 'new');
$statusLabels = [
    'new' => 'Получена', 'contacted' => 'Связались с вами', 'closed' => 'Закрыта',
    'confirmed' => 'Подтверждена', 'completed' => 'Завершена', 'cancelled' => 'Отменена',
    'reviewed' => 'Рассмотрена', 'invited' => 'Приглашение отправлено',
    'rejected' => 'Отклонена', 'hired' => 'Принята', 'pending' => 'Ожидает подтверждения',
    'active' => 'Активна', 'unsubscribed' => 'Отписка оформлена',
];
?>
<link rel="stylesheet" href="<?=$h(url('assets/showcase/business/public.css'))?>?v=2.3.56">
<div class="bp bp--<?=$h($profile)?>">
    <a class="bp-text-link" href="<?=$h(url($path))?>">← <?=$h($module['title'] ?? 'На главную')?></a>
    <section class="bp-detail">
        <?php if (!empty($structured_error)): ?>
            <h1>Ссылка недоступна</h1>
            <p><?=$h($structured_error)?></p>
        <?php else: ?>
            <h1><?=$profile === 'saas_status' ? 'Статус подписки' : 'Статус заявки'?></h1>
            <dl>
                <div><dt>Статус</dt><dd><?=$h($statusLabels[$status] ?? $status)?></dd></div>
                <div><dt>Номер</dt><dd><?=(int)($request['id'] ?? 0)?></dd></div>
            </dl>
        <?php endif; ?>
    </section>
</div>
