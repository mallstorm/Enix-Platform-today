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
    <?php if ($id > 0): ?><div class="bp-form-grid">
        <?php if ($page === 'auto_dealer'): ?>
            <section class="bp-detail" id="test-drive-form">
                <h2>Запись на тест-драйв</h2>
                <form class="bp-form" method="post" action="<?=$h(url('cars/' . $id . '/test-drive'))?>">
                    <input type="hidden" name="_token" value="<?=$h($csrf_token ?? '')?>">
                    <label>Имя <input name="customer_name" required autocomplete="name"></label>
                    <label>Email <input name="email" type="email" autocomplete="email"></label>
                    <label>Телефон <input name="phone" type="tel" autocomplete="tel"></label>
                    <label>Удобные дата и время <input name="preferred_at" type="datetime-local" required></label>
                    <label>Комментарий <textarea name="comment"></textarea></label>
                    <label class="bp-check"><input type="checkbox" name="privacy_consent" value="1" required> Согласие на обработку данных</label>
                    <button type="submit" class="bp-button">Записаться</button>
                </form>
            </section>
            <section class="bp-detail">
                <h2>Заявка по автомобилю</h2>
                <form class="bp-form" method="post" action="<?=$h(url('cars/' . $id . '/lead'))?>">
                    <input type="hidden" name="_token" value="<?=$h($csrf_token ?? '')?>">
                    <label>Имя <input name="customer_name" required autocomplete="name"></label>
                    <label>Email <input name="email" type="email" autocomplete="email"></label>
                    <label>Телефон <input name="phone" type="tel" autocomplete="tel"></label>
                    <label>Комментарий <textarea name="comment"></textarea></label>
                    <label class="bp-check"><input type="checkbox" name="privacy_consent" value="1" required> Согласие на обработку данных</label>
                    <button type="submit" class="bp-button">Отправить заявку</button>
                </form>
            </section>
        <?php endif; ?>
<?php if($page==='job_board'):?><section class="bp-detail"><h2>Откликнуться</h2><form class="bp-form" method="post" action="<?=url('jobs/'.$id.'/apply')?>"><input type="hidden" name="_token" value="<?=$h($csrf_token??'')?>"><label>Имя <input name="candidate_name" required></label><label>Email <input name="email" type="email" required></label><label>Телефон <input name="phone"></label><label>Сопроводительное письмо <textarea name="cover_letter"></textarea></label><label class="bp-check"><input type="checkbox" name="privacy_consent" value="1" required> Согласие</label><button type="submit" class="bp-button">Отправить отклик</button></form></section><?php endif;?>
<?php if($page==='company_directory'):?><section class="bp-detail"><h2>Оставить отзыв</h2><form class="bp-form" method="post" action="<?=url('companies/'.$id.'/review')?>"><input type="hidden" name="_token" value="<?=$h($csrf_token??'')?>"><label>Ваше имя <input name="author_name" required></label><label>Оценка <select name="rating"><option value="5">5</option><option value="4">4</option><option value="3">3</option><option value="2">2</option><option value="1">1</option></select></label><textarea name="comment" placeholder="Комментарий" required></textarea><label class="bp-check"><input type="checkbox" name="privacy_consent" value="1" required> Согласие</label><button type="submit" class="bp-button">Отправить на модерацию</button></form></section><?php endif;?>
<?php if($page==='knowledge_base'):?><section class="bp-detail"><h2>Статья была полезна?</h2><form class="bp-form" method="post" action="<?=url('kb/'.$id.'/feedback')?>"><input type="hidden" name="_token" value="<?=$h($csrf_token??'')?>"><label class="bp-check"><input type="checkbox" name="helpful" value="1"> Да, полезна</label><label>Комментарий <textarea name="comment"></textarea></label><button type="submit" class="bp-button">Отправить оценку</button></form></section><?php endif;?>
<?php if($page==='charity_foundation'):?><section class="bp-detail"><h2>Поддержать сбор</h2><form class="bp-form" method="post" action="<?=url('charity/'.$id.'/donate')?>"><input type="hidden" name="_token" value="<?=$h($csrf_token??'')?>"><label>Имя <input name="donor_name"></label><label>Email <input name="email" type="email"></label><label>Сумма <input name="amount" type="number" min="1" required></label><label class="bp-check"><input type="checkbox" name="is_anonymous" value="1"> Анонимно</label><label class="bp-check"><input type="checkbox" name="privacy_consent" value="1" required> Согласие</label><button type="submit" class="bp-button">Зарегистрировать пожертвование</button></form></section><section class="bp-detail"><h2>Стать волонтёром</h2><form class="bp-form" method="post" action="<?=url('charity/'.$id.'/volunteer')?>"><input type="hidden" name="_token" value="<?=$h($csrf_token??'')?>"><label>Имя <input name="display_name" required></label><label>Email <input name="email" type="email" required></label><label>Телефон <input name="phone"></label><label>Чем готовы помочь <textarea name="comment"></textarea></label><label class="bp-check"><input type="checkbox" name="privacy_consent" value="1" required> Согласие</label><button type="submit" class="bp-button">Отправить заявку</button></form></section><?php endif;?>
    </div><?php endif; ?>
</div>
