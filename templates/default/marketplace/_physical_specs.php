<?php $shippingMode = (string)($product['shipping_mode'] ?? 'pickup'); ?>
<dl class="market-specs">
    <div><dt>Наличие</dt><dd><?= max(0, (int)($product['stock_quantity'] ?? 0)) ?> <?= htmlspecialchars((string)($product['physical_unit'] ?? 'шт.')) ?></dd></div>
    <?php if (in_array($shippingMode, ['pickup','both'], true)): ?>
    <div><dt>Самовывоз</dt><dd><?= htmlspecialchars((string)($product['pickup_address'] ?? '')) ?></dd></div>
    <?php endif; ?>
    <?php if (in_array($shippingMode, ['delivery','both'], true)): ?>
    <div><dt>Доставка</dt><dd><?= htmlspecialchars(trim((string)($product['physical_delivery_label'] ?? '')) ?: 'Доставка продавцом') ?> · <?= number_format((float)($product['shipping_price'] ?? 0), 2, '.', ' ') ?> <?= htmlspecialchars((string)($product['currency'] ?? $settings['currency'] ?? 'RUB')) ?></dd></div>
    <?php endif; ?>
    <div><dt>Продавец</dt><dd><?= htmlspecialchars((string)($product['author_name'] ?? 'Enix Market')) ?></dd></div>
</dl>
