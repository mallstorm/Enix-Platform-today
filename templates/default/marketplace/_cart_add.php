<?php if ((int)($product['id'] ?? 0) > 0): ?>
<?php if (($product['product_type'] ?? 'digital') === 'physical' && (int)($product['stock_quantity'] ?? 0) <= 0): ?>
<span>Нет в наличии</span>
<?php else: ?>
<form method="post" action="<?= htmlspecialchars(url('marketplace/product/' . (int)$product['id'] . '/cart')) ?>" style="display:inline-flex;margin:0">
    <input type="hidden" name="_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">
    <button type="submit" style="min-height:34px;padding:4px 9px;border:1px solid #a55325;border-radius:6px;background:#fff7e8;color:#783215;font:inherit;cursor:pointer">В корзину</button>
</form>
<?php endif; ?>
<?php endif; ?>
