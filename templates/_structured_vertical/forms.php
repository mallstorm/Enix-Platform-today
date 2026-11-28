<?php
/**
 * Public request forms of a structured vertical record (test drive, application, review,
 * feedback, donation, volunteering). Shared by the neutral detail page and per-vertical
 * detail pages so every face keeps the same working endpoints and CSRF protection.
 * Inputs: $page, $id, $csrf_token.
 */
$h = $h ?? static fn($value): string => htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
$page = (string)($page ?? '');
$id = (int)($id ?? 0);
?>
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
            <section class="bp-detail" id="lead-form">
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
