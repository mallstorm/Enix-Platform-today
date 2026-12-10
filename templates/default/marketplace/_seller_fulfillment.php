<div class="seller-subcard">
    <h3>Получение физического заказа</h3>
    <?php require __DIR__ . '/_fulfillment_display.php'; ?>
    <dl>
        <dt>Получатель</dt><dd><?= htmlspecialchars((string)($fulfillment['recipient_name'] ?? '')) ?></dd>
        <dt>Телефон</dt><dd><?= htmlspecialchars((string)($fulfillment['recipient_phone'] ?? '')) ?></dd>
        <?php if ($fulfillmentMethod === 'delivery'): ?><dt>Адрес доставки</dt><dd><?= htmlspecialchars((string)($fulfillment['delivery_address'] ?? '')) ?></dd><?php endif; ?>
        <?php if (!empty($fulfillment['buyer_note'])): ?><dt>Примечание покупателя</dt><dd><?= nl2br(htmlspecialchars((string)$fulfillment['buyer_note'])) ?></dd><?php endif; ?>
    </dl>
    <?php $actions = is_array($marketplace_fulfillment_actions ?? null) ? $marketplace_fulfillment_actions : []; ?>
    <?php if ($actions): ?>
    <form method="post" class="seller-product-form">
        <input type="hidden" name="_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">
        <input type="hidden" name="_seller_action" value="update_fulfillment">
        <input type="hidden" name="order_id" value="<?= (int)$selectedOrder['id'] ?>">
        <p>Отмечайте поступление оплаты или возврат только после фактической проверки. Кнопка не переводит деньги.</p>
        <label>Действие<select name="fulfillment_status" required>
            <option value="" selected>Выберите статус</option>
            <?php foreach ($actions as $status): ?><option value="<?= htmlspecialchars((string)$status) ?>"><?= htmlspecialchars($fulfillmentLabels[$status] ?? (string)$status) ?></option><?php endforeach; ?>
        </select></label>
        <?php if ($fulfillmentMethod === 'delivery'): ?><label>Трек-номер<input name="tracking_code" maxlength="120" value="<?= htmlspecialchars((string)($fulfillment['tracking_code'] ?? '')) ?>"></label><?php endif; ?>
        <div class="seller-form-actions"><button type="submit">Сохранить</button></div>
    </form>
    <?php endif; ?>
</div>
