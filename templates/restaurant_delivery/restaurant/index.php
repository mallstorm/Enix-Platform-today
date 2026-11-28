<?php
/** Restaurant & delivery — menu & ordering: category tabs, board-style menu with quantity steppers, live basket, checkout and table booking. */
$h = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$menu = (array)($restaurant_menu ?? []);
$menu = isset($menu['categories']) ? (array)$menu['categories'] : $menu;
$zones = (array)($restaurant_zones ?? []);
$tables = array_values(array_filter((array)($restaurant_tables ?? []), static fn($t) => ($t['status'] ?? '') === 'active'));
$money = static fn($v): string => number_format((float)$v, 0, ',', ' ') . ' ₽';
?>
<section class="rd-pagehead">
    <p class="rd-chalk">Меню и заказ</p>
    <h1>Что приготовить <span>сегодня?</span></h1>
    <p>Отметьте блюда — сумма посчитается сразу. Доставка или самовывоз, а можно и стол в зале.</p>
</section>
<?php foreach ((array)($restaurant_flash ?? []) as $f): ?><p class="vf-flash rd-flash"><?=$h($f['message'] ?? '')?></p><?php endforeach; ?>
<?php if ($menu): ?>
<nav class="rd-tabs" aria-label="Разделы меню">
    <?php foreach ($menu as $cat): ?><a href="#cat-<?=$h($cat['slug'] ?? $cat['id'] ?? '')?>"><?=$h($cat['title'] ?? '')?></a><?php endforeach; ?>
    <a href="#table-booking">Стол в зале</a>
</nav>
<?php endif; ?>
<form class="rd-order-layout" id="menu" method="post" action="<?=$h(url('restaurant/order/create'))?>">
    <input type="hidden" name="restaurant_csrf" value="<?=$h($restaurant_csrf ?? '')?>">
    <div class="rd-board rd-board--order">
        <?php if (!$menu): ?><p class="rd-empty">Меню пока не опубликовано.</p><?php endif; ?>
        <?php foreach ($menu as $cat): ?>
            <div class="rd-cat" id="cat-<?=$h($cat['slug'] ?? $cat['id'] ?? '')?>">
                <h3><?=$h($cat['title'] ?? 'Меню')?></h3>
                <ul>
                    <?php foreach ((array)($cat['dishes'] ?? []) as $dish): $off = isset($dish['is_available']) && empty($dish['is_available']); ?>
                        <li class="rd-dish<?= $off ? ' is-off' : '' ?>">
                            <div>
                                <p class="rd-line"><b><?=$h($dish['title'] ?? '')?></b><i></i><span><?=$h($money($dish['price'] ?? 0))?></span></p>
                                <p class="rd-desc"><?=$h($dish['description'] ?? '')?><?php if (!empty($dish['weight_text'])): ?> <em><?=$h($dish['weight_text'])?></em><?php endif; ?></p>
                            </div>
                            <label class="rd-qty"><span class="rd-sr">Количество: <?=$h($dish['title'] ?? '')?></span>
                                <button type="button" data-step="-1" aria-label="Меньше">−</button>
                                <input type="number" min="0" max="50" value="0" name="items[<?=(int)$dish['id']?>]" data-price="<?=(float)($dish['price'] ?? 0)?>" data-title="<?=$h($dish['title'] ?? '')?>"<?= $off ? ' disabled' : '' ?>>
                                <button type="button" data-step="1" aria-label="Больше">+</button>
                            </label>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endforeach; ?>
    </div>
    <aside class="rd-basket">
        <h2>Ваш заказ</h2>
        <ul id="rd-basket-list"><li class="rd-basket__empty">Пока пусто — добавьте блюда из меню.</li></ul>
        <p class="rd-basket__total"><span>Итого</span><b id="rd-total">0 ₽</b></p>
        <div class="rd-checkout">
            <label><span>Имя</span><input name="customer_name" required autocomplete="name"></label>
            <label><span>Email</span><input type="email" name="email" required autocomplete="email"></label>
            <label><span>Телефон</span><input name="phone" autocomplete="tel"></label>
            <label><span>Получение</span><select name="service_type" id="rd-service"><option value="pickup">Самовывоз</option><option value="delivery">Доставка</option></select></label>
            <label class="rd-delivery"><span>Зона доставки</span><select name="delivery_zone_id"><option value="0">Для самовывоза не нужна</option><?php foreach ($zones as $z): ?><option value="<?=(int)$z['id']?>"><?=$h($z['title'] ?? '')?> · <?=$h($money($z['delivery_fee'] ?? 0))?></option><?php endforeach; ?></select></label>
            <label class="rd-delivery"><span>Адрес</span><input name="delivery_address" autocomplete="street-address"></label>
            <label><span>Комментарий</span><textarea name="comment" rows="2"></textarea></label>
            <label class="rd-consent"><input type="checkbox" name="privacy_consent" value="1" required> Согласен на обработку персональных данных для оформления заказа</label>
            <button type="submit">Оформить заказ</button>
        </div>
    </aside>
</form>
<section class="rd-table" id="table-booking">
    <div><p class="rd-chalk">Зал</p><h2>Забронировать стол</h2><p>Подтверждение придёт на почту, отменить можно по ссылке из письма.</p></div>
    <form method="post" action="<?=$h(url('restaurant/table-book'))?>">
        <input type="hidden" name="restaurant_csrf" value="<?=$h($restaurant_csrf ?? '')?>">
        <label><span>Стол</span><select name="table_id" required><?php if (!$tables): ?><option value="">Свободные столы появятся позже</option><?php endif; ?><?php foreach ($tables as $t): ?><option value="<?=(int)$t['id']?>"><?=$h($t['title'] ?? '')?> · до <?=(int)($t['capacity'] ?? 1)?> гостей</option><?php endforeach; ?></select></label>
        <label><span>Дата и время</span><input type="datetime-local" name="booking_at" required></label>
        <label><span>Гостей</span><input type="number" min="1" name="guests" value="2"></label>
        <label><span>Имя</span><input name="customer_name" required></label>
        <label><span>Email</span><input type="email" name="email" required></label>
        <label><span>Телефон</span><input name="phone"></label>
        <label class="rd-consent"><input type="checkbox" name="privacy_consent" value="1" required> Согласен на обработку персональных данных для бронирования столика</label>
        <button type="submit">Забронировать стол</button>
    </form>
</section>
<script>
(function(){var form=document.getElementById('menu');if(!form)return;var inputs=[].slice.call(form.querySelectorAll('input[data-price]')),list=document.getElementById('rd-basket-list'),total=document.getElementById('rd-total'),svc=document.getElementById('rd-service');
function fmt(n){return n.toLocaleString('ru-RU')+' ₽';}
function render(){var sum=0,items=[];inputs.forEach(function(i){var q=Math.max(0,Math.min(50,parseInt(i.value||'0',10)||0));i.value=q;if(q>0){sum+=q*parseFloat(i.dataset.price);items.push([i.dataset.title,q,q*parseFloat(i.dataset.price)]);}});
list.innerHTML='';if(!items.length){var e=document.createElement('li');e.className='rd-basket__empty';e.textContent='Пока пусто — добавьте блюда из меню.';list.appendChild(e);}
items.forEach(function(it){var li=document.createElement('li');var a=document.createElement('span');a.textContent=it[0]+' × '+it[1];var b=document.createElement('b');b.textContent=fmt(it[2]);li.appendChild(a);li.appendChild(b);list.appendChild(li);});total.textContent=fmt(sum);}
form.addEventListener('click',function(e){var b=e.target.closest('[data-step]');if(!b)return;var i=b.parentNode.querySelector('input');if(i.disabled)return;i.value=Math.max(0,(parseInt(i.value||'0',10)||0)+parseInt(b.dataset.step,10));render();});
form.addEventListener('input',render);
function toggle(){var d=svc.value==='delivery';[].forEach.call(form.querySelectorAll('.rd-delivery'),function(x){x.hidden=!d;});}
svc.addEventListener('change',toggle);toggle();render();})();
</script>
