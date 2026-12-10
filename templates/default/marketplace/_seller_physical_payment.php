<div class="seller-subcard">
    <h3>Оплата физических заказов</h3>
    <p>Покупатель видит эти условия после оформления заказа. При самовывозе он может рассчитаться на месте. Для доставки укажите реквизиты и правила ручной предоплаты.</p>
    <form method="post" action="<?= htmlspecialchars(url('marketplace/seller/settings')) ?>" class="seller-product-form">
        <input type="hidden" name="_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">
        <input type="hidden" name="_seller_action" value="save_physical_payment_settings">
        <label>Инструкция покупателю<textarea name="physical_payment_details" maxlength="1000" rows="4" placeholder="Как оплатить товар и доставку; что указать в комментарии"><?= htmlspecialchars((string)($marketplace_seller_physical_payment ?? '')) ?></textarea></label>
        <p>Не вводите пароль, PIN, CVC или коды доступа. Изменение настроек не меняет уже оформленные заказы.</p>
        <button type="submit">Сохранить условия оплаты</button>
    </form>
</div>
