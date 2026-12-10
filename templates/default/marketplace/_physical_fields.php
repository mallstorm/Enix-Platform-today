<?php $type = (string)($p['product_type'] ?? 'digital'); $shippingMode = (string)($p['shipping_mode'] ?? 'pickup'); ?>
<label>Тип товара<select name="product_type"><option value="digital" <?= $type !== 'physical' ? 'selected' : '' ?>>Цифровой: файл или лицензия</option><option value="physical" <?= $type === 'physical' ? 'selected' : '' ?>>Физический: доставка или самовывоз</option></select></label>
<details class="seller-seo" <?= $type === 'physical' ? 'open' : '' ?> data-physical-fields>
    <summary>Остаток и получение физического товара</summary>
    <div class="seller-form-grid">
        <?php if ($type==='physical'): ?><input type="hidden" name="expected_stock" value="<?= max(0,(int)($p['stock_quantity'] ?? 0)) ?>"><?php endif; ?>
        <label>Остаток<input type="number" name="stock_quantity" value="<?= max(0, (int)($p['stock_quantity'] ?? 0)) ?>" min="0" step="1"></label>
        <label>Единица продажи<input name="physical_unit" value="<?= htmlspecialchars((string)($p['physical_unit'] ?? '')) ?>" placeholder="шт., упаковка 500 г" maxlength="40"></label>
        <label>Как получить<select name="shipping_mode"><?php foreach (['pickup'=>'Только самовывоз','delivery'=>'Только доставка','both'=>'Самовывоз и доставка'] as $key=>$label): ?><option value="<?= $key ?>" <?= $shippingMode === $key ? 'selected' : '' ?>><?= $label ?></option><?php endforeach; ?></select></label>
        <label>Стоимость доставки<input type="number" name="shipping_price" value="<?= htmlspecialchars((string)($p['shipping_price'] ?? '0')) ?>" min="0" step="0.01"></label>
        <label>Адрес самовывоза<input name="pickup_address" value="<?= htmlspecialchars((string)($p['pickup_address'] ?? '')) ?>" maxlength="500"></label>
        <label>Условия доставки<input name="physical_delivery_label" value="<?= htmlspecialchars((string)($p['physical_delivery_label'] ?? '')) ?>" placeholder="Например: курьер по городу" maxlength="255"></label>
    </div>
    <p>Стоимость доставки берётся один раз за позицию заказа, независимо от её количества. Для самовывоза укажите адрес. Оформляйте выставляемую на продажу фасовку как отдельную позицию.</p>
</details>
<script>
(() => {
    const fields = document.currentScript.previousElementSibling;
    const typeSelect = fields.parentElement.querySelector('[name="product_type"]');
    const digitalFields = fields.parentElement.querySelector('[data-digital-fields]');
    if (typeSelect) typeSelect.addEventListener('change', () => {
        fields.open = typeSelect.value === 'physical';
        digitalFields.hidden = fields.open;
    });
})();
</script>
