<?php
$products = is_array($marketplace_cart_products ?? null) ? $marketplace_cart_products : [];
$quote = is_array($marketplace_physical_quote ?? null) ? $marketplace_physical_quote : [];
$payments = is_array($marketplace_payments ?? null) ? $marketplace_payments : [];
$flash = is_array($flash ?? null) ? $flash : [];
$checkoutPath = 'marketplace/checkout?kind=physical&seller=' . (int)($quote['seller_id'] ?? 0);
$currency = (string)($quote['currency'] ?? 'RUB');
$canPickup = !empty($quote['pickup_allowed']);
$canDeliver = !empty($quote['delivery_allowed']);
$paymentOptions = [];
foreach ($payments as $method) {
    if (!is_array($method)) {
        continue;
    }
    $code = trim((string)($method['code'] ?? ''));
    if ($code !== '' && $code !== 'pay_on_pickup') {
        $paymentOptions[$code] = (string)($method['title'] ?? $code);
    }
}
$canDeliver = $canDeliver && $paymentOptions !== [];
$shippingAmount = (float)($quote['shipping_price'] ?? 0);
$subtotalAmount = (float)($quote['subtotal'] ?? 0);
$totalAmount = (float)($quote['total'] ?? ($subtotalAmount + $shippingAmount));
$pm = static fn(float $amount): string => htmlspecialchars(number_format($amount, 2, '.', ' ') . ' ' . $currency);
?>
<section class="physical-checkout">
    <header><div><h1>Оформление физического заказа</h1><p>Товары одного продавца, доставка или самовывоз.</p></div><a href="<?= htmlspecialchars(url('marketplace/cart')) ?>">Назад в корзину</a></header>
    <?php foreach ($flash as $item): ?><div class="physical-notice" role="status"><?= htmlspecialchars((string)($item['message'] ?? '')) ?></div><?php endforeach; ?>
    <?php if (!$products || !$quote || (!$canPickup && !$canDeliver)): ?>
    <div class="physical-notice">Оформление недоступно. Проверьте корзину и доступные способы получения и оплаты.</div>
    <?php else: ?>
    <form method="post" action="<?= htmlspecialchars((string)($marketplace_physical_checkout_url ?? url($checkoutPath))) ?>" class="physical-checkout-grid">
        <input type="hidden" name="_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">
        <div>
            <fieldset>
                <legend>1. Получение</legend>
                <?php if ($canPickup): ?><label class="physical-choice"><input type="radio" name="fulfillment_method" value="pickup" checked required> Самовывоз, бесплатно</label>
                <?php if (!empty($quote['pickup_address'])): ?><p><?= htmlspecialchars((string)$quote['pickup_address']) ?></p><?php endif; ?>
                <?php endif; ?>
                <?php if ($canDeliver): ?><label class="physical-choice"><input type="radio" name="fulfillment_method" value="delivery" <?= $canPickup ? '' : 'checked' ?> required> Доставка, <?= $pm($shippingAmount) ?></label><small>Фиксированная стоимость за выбранные позиции, не за каждую единицу.</small><?php endif; ?>
                <?php if ($canPickup && !$canDeliver && !empty($quote['delivery_allowed'])): ?><p>Доставка пока недоступна: нет доступного способа оплаты.</p><?php endif; ?>
            </fieldset>
            <fieldset>
                <legend>2. Контакты</legend>
                <label>Имя получателя<input name="recipient_name" autocomplete="name" maxlength="120" required></label>
                <label>Телефон<input type="tel" name="recipient_phone" autocomplete="tel" maxlength="60" required></label>
                <?php if ($canDeliver): ?><label data-delivery-address>Адрес доставки<input name="delivery_address" autocomplete="street-address" maxlength="500" <?= $canPickup ? '' : 'required' ?>></label><?php endif; ?>
                <label>Примечание продавцу <small>(необязательно)</small><textarea name="buyer_note" maxlength="1000" rows="3"></textarea></label>
            </fieldset>
            <fieldset>
                <legend>3. Оплата</legend>
                <?php if ($canPickup): ?><label class="physical-choice" data-pickup-payment><input type="radio" name="payment_method" value="pay_on_pickup" checked required> Оплата при самовывозе</label><?php endif; ?>
                <?php foreach ($paymentOptions as $code => $title): ?>
                <label class="physical-choice"><input type="radio" name="payment_method" value="<?= htmlspecialchars($code) ?>" <?= !$canPickup && $code === array_key_first($paymentOptions) ? 'checked' : '' ?> required> <?= htmlspecialchars($title) ?></label>
                <?php endforeach; ?>
            </fieldset>
        </div>
        <aside>
            <h2>Ваш заказ</h2>
            <?php foreach ($products as $product): $qty = max(1, (int)($product['cart_quantity'] ?? 1)); ?>
            <div class="physical-row"><span><?= htmlspecialchars((string)($product['title'] ?? 'Товар')) ?> × <?= $qty ?></span><strong><?= $pm((float)($product['price'] ?? 0) * $qty) ?></strong></div>
            <?php endforeach; ?>
            <div class="physical-row"><span>Товары</span><strong><?= $pm($subtotalAmount) ?></strong></div>
            <?php if ($canPickup): ?><div class="physical-row" data-pickup-total><span>Итого при самовывозе</span><strong><?= $pm($subtotalAmount) ?></strong></div><?php endif; ?>
            <?php if ($canDeliver): ?><div class="physical-row" data-delivery-total><span>Итого с доставкой</span><strong><?= $pm($totalAmount) ?></strong></div><?php endif; ?>
            <button type="submit">Подтвердить заказ</button>
        </aside>
    </form>
    <script>
    (() => {
        const checkout = document.currentScript.previousElementSibling;
        const refresh = () => {
            const delivery = checkout.querySelector('[name="fulfillment_method"]:checked')?.value === 'delivery';
            const toggle = (selector, hidden) => {
                const element = checkout.querySelector(selector);
                if (element) element.hidden = hidden;
                return element;
            };
            const address = toggle('[data-delivery-address]', !delivery)?.querySelector('input');
            if (address) { address.required = delivery; address.disabled = !delivery; }
            const pickupPayment = toggle('[data-pickup-payment]', delivery)?.querySelector('input');
            if (pickupPayment) {
                pickupPayment.disabled = delivery;
                if (delivery && pickupPayment.checked) checkout.querySelector('[name="payment_method"]:not(:disabled)').checked = true;
            }
            toggle('[data-pickup-total]', delivery);
            toggle('[data-delivery-total]', !delivery);
        };
        checkout.addEventListener('change', (ev) => { if (ev.target.name === 'fulfillment_method') refresh(); });
        refresh();
    })();
    </script>
    <?php endif; ?>
</section>
<style>
.physical-checkout{display:grid;gap:14px;color:#172b3a}
.physical-checkout header,.physical-checkout fieldset,.physical-checkout aside,.physical-notice{padding:16px;border:1px solid #d6e3e9;border-radius:10px;background:#fff}
.physical-checkout header,.physical-row{display:flex;justify-content:space-between;align-items:center;gap:14px}
.physical-checkout h1,.physical-checkout h2,.physical-checkout p{margin:0 0 8px}
.physical-checkout-grid{display:grid;grid-template-columns:minmax(0,1fr) minmax(245px,1fr);gap:16px;align-items:start}
.physical-checkout fieldset{min-width:0;margin:0 0 12px}
.physical-checkout legend{padding:0 5px;font-weight:750;background:#fff;color:#172b3a;border-radius:5px}
.physical-checkout label{display:grid;gap:4px;margin:0 0 10px}
.physical-checkout label.physical-choice{display:flex;align-items:center}
.physical-checkout input:not([type=radio]),.physical-checkout textarea{font:inherit;color:#172b3a;background:#fff;border:1px solid #8ba2af;border-radius:6px;padding:8px;min-width:0}
.physical-checkout input[type=radio]{margin:0 5px 0 0;accent-color:#0c6571}
.physical-row{padding:10px 0;border-top:1px solid #e1ebef}
.physical-checkout button,.physical-checkout header a{display:inline-block;background:#116370;color:#fff;border:0;border-radius:7px;padding:10px 14px;font:inherit;text-decoration:none;font-weight:750;cursor:pointer}
.physical-checkout [hidden]{display:none}
@media(max-width:715px){.physical-checkout-grid{grid-template-columns:1fr}.physical-checkout header{align-items:flex-start;flex-direction:column}}
</style>
