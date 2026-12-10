<?php
$fulfillmentLabels = [
    'payment_confirmed' => 'Подтвердить поступление оплаты', 'refund_confirmed' => 'Подтвердить выполненный возврат', 'awaiting_payment' => 'Ожидает оплаты', 'ready_pickup' => 'Готов к самовывозу', 'pending' => 'Ожидает обработки', 'new' => 'Новый', 'confirmed' => 'Подтверждён', 'processing' => 'В обработке',
    'ready' => 'Готов к выдаче', 'ready_for_pickup' => 'Готов к самовывозу', 'shipped' => 'Отправлен',
    'delivered' => 'Доставлен', 'picked_up' => 'Получен', 'fulfilled' => 'Получен', 'completed' => 'Завершён', 'cancelled' => 'Отменён',
];
$fulfillmentStatus = (string)($fulfillment['fulfillment_status'] ?? 'pending');
$fulfillmentMethod = (string)($fulfillment['method'] ?? '');
$fulfillmentMoney = static fn(string $field): string => htmlspecialchars(number_format((float)($fulfillment[$field] ?? 0), 2, '.', ' ') . ' ' . (string)($fulfillment['currency'] ?? 'RUB'));
?>
<div>
    <?php if (!empty($fulfillment['lines']) && is_array($fulfillment['lines'])): ?>
    <ul>
        <?php foreach ($fulfillment['lines'] as $line): ?>
        <li><?= htmlspecialchars((string)($line['product_title'] ?? ('Товар №' . (int)($line['product_id'] ?? 0)))) ?>: <?= (int)($line['quantity'] ?? 1) ?> <?= htmlspecialchars((string)($line['physical_unit'] ?? 'шт.')) ?> × <?= htmlspecialchars(number_format((float)($line['unit_price'] ?? 0), 2, '.', ' ') . ' ' . (string)($fulfillment['currency'] ?? 'RUB')) ?></li>
        <?php endforeach; ?>
    </ul>
    <?php endif; ?>
    <strong><?= $fulfillmentMethod === 'pickup' ? 'Самовывоз' : 'Доставка' ?> · <?= htmlspecialchars($fulfillmentLabels[$fulfillmentStatus] ?? $fulfillmentStatus) ?></strong>
    <span>Товары: <?= $fulfillmentMoney('subtotal') ?> · Доставка: <?= $fulfillmentMoney('shipping_amount') ?> · Итого: <?= $fulfillmentMoney('total') ?></span>
    <?php if (!empty($fulfillment['tracking_code'])): ?><p>Трек-номер: <?= htmlspecialchars((string)$fulfillment['tracking_code']) ?></p><?php endif; ?>
    <?php if ($fulfillmentMethod === 'pickup' && !empty($fulfillment['pickup_address'])): ?><p>Адрес самовывоза: <?= htmlspecialchars((string)$fulfillment['pickup_address']) ?></p><?php endif; ?>
</div>

<?php if (!empty($fulfillment['manual_payment_details'])): ?>
    <p><strong>Реквизиты для ручного перевода:</strong> <?= nl2br(htmlspecialchars((string)$fulfillment['manual_payment_details'])) ?></p>
    <?php if (!empty($fulfillment['manual_payment_comment'])): ?><p><?= htmlspecialchars((string)$fulfillment['manual_payment_comment']) ?></p><?php endif; ?>
<?php endif; ?>
