<?php
$groups = [];
foreach ($products as $product) {
    $physical = ($product['product_type'] ?? 'digital') === 'physical';
    $seller = (int)($product['author_id'] ?? 0);
    $key = $physical ? 'physical:' . $seller : 'digital';
    if (!isset($groups[$key])) {
        $groups[$key] = ['physical' => $physical, 'seller' => $seller, 'title' => $physical ? (trim((string)($product['author_name'] ?? '')) ?: ('Продавец №' . $seller)) : 'Цифровые товары', 'products' => [], 'totals' => []];
    }
    $groups[$key]['products'][] = $product;
    $lineCurrency = $physical ? (string)($product['currency'] ?? $currency) : $currency;
    $qty = $physical ? max(1, (int)($product['cart_quantity'] ?? 1)) : 1;
    $groups[$key]['totals'][$lineCurrency] = ($groups[$key]['totals'][$lineCurrency] ?? 0) + max(0, (float)($product['price'] ?? 0)) * $qty;
}
$cartMoney = static fn(float $amount, string $code): string => htmlspecialchars(number_format($amount, 2, '.', ' ') . ' ' . $code);
?>
<section class="market-cart">
    <?php foreach ($flash as $item): ?>
    <div class="market-alert market-alert--<?= htmlspecialchars((string)($item['type'] ?? 'info')) ?>"><?= htmlspecialchars((string)($item['message'] ?? '')) ?></div>
    <?php endforeach; ?>
    <header class="market-cart-head">
        <div><h1>Корзина Marketplace</h1><p>Физические товары оформляются отдельно у каждого продавца. Цифровые товары оформляются отдельным заказом.</p></div>
        <a href="<?= htmlspecialchars(url('marketplace')) ?>">В каталог</a>
    </header>
    <?php if (!$groups): ?>
    <div class="market-empty"><strong>Корзина пуста</strong><p>Добавьте товары из каталога.</p><a href="<?= htmlspecialchars(url('marketplace')) ?>">Смотреть товары</a></div>
    <?php endif; ?>
    <?php foreach ($groups as $group): ?>
    <?php $checkoutPath = $group['physical'] ? 'marketplace/checkout?kind=physical&seller=' . $group['seller'] : 'marketplace/checkout?kind=digital'; ?>
    <div class="market-cart-grid">
        <div class="market-cart-list">
            <?php foreach ($group['products'] as $product): ?>
            <?php $id = (int)($product['id'] ?? 0); $qty = $group['physical'] ? max(1, (int)($product['cart_quantity'] ?? 1)) : 1; $lineCurrency = $group['physical'] ? (string)($product['currency'] ?? $currency) : $currency; ?>
            <article>
                <div><strong><a style="color:inherit" href="<?= htmlspecialchars((string)($product['product_url'] ?? url('marketplace/product/' . $id))) ?>"><?= htmlspecialchars((string)($product['title'] ?? 'Товар')) ?></a></strong><span><?= $cartMoney((float)($product['price'] ?? 0), $lineCurrency) ?> × <?= $qty ?> <?= $group['physical'] ? htmlspecialchars((string)($product['physical_unit'] ?? 'шт.')) : '' ?></span><b><?= $cartMoney((float)($product['price'] ?? 0) * $qty, $lineCurrency) ?></b></div>
                <?php if ($group['physical'] && (int)($product['stock_quantity'] ?? 0) > 0): ?>
                <form method="post" action="<?= htmlspecialchars(url('marketplace/product/' . $id . '/cart')) ?>">
                    <input type="hidden" name="_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">
                    <input type="hidden" name="_cart_set" value="1">
                    <label><span>Количество</span><input aria-label="Количество: <?= htmlspecialchars((string)($product['title'] ?? 'товар')) ?>" type="number" name="quantity" value="<?= $qty ?>" min="1" max="<?= min(99, (int)$product['stock_quantity']) ?>" required style="max-width:5rem"></label>
                    <button type="submit">Обновить</button>
                </form>
                <?php if (count($group['products']) > 1): ?><a href="<?= htmlspecialchars(url($checkoutPath . '&only=' . $id)) ?>">Оформить отдельно</a><?php endif; ?>
                <?php endif; ?>
                <form method="post" action="<?= htmlspecialchars(url('marketplace/cart/' . $id . '/remove')) ?>">
                    <input type="hidden" name="_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">
                    <button type="submit">Убрать</button>
                </form>
            </article>
            <?php endforeach; ?>
        </div>
        <aside class="market-cart-summary">
            <h2><?= htmlspecialchars($group['title']) ?></h2>
            <?php foreach ($group['totals'] as $code => $amount): ?><strong><?= $cartMoney($amount, (string)$code) ?></strong><?php endforeach; ?>
            <?php if ($group['physical']): ?><span>Без доставки. Условия получения покажем при оформлении.</span><?php endif; ?>
            <a href="<?= htmlspecialchars(url($checkoutPath)) ?>"><?= !empty($user) ? 'Оформить заказ' : 'Войти и оформить' ?></a>
        </aside>
    </div>
    <?php endforeach; ?>
</section>
