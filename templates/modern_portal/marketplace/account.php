<?php
$fulfillments = is_array($marketplace_fulfillments ?? null) ? $marketplace_fulfillments : [];
$orders = is_array($marketplace_orders ?? null) ? $marketplace_orders : [];
$licenses = is_array($marketplace_licenses ?? null) ? $marketplace_licenses : [];
$favorites = is_array($marketplace_favorites ?? null) ? $marketplace_favorites : [];
$productMap = is_array($marketplace_product_map ?? null) ? $marketplace_product_map : [];
$flash = is_array($flash ?? null) ? $flash : [];
$sellerAllowed = !empty($marketplace_seller_allowed);

$money = static function (array $row): string {
    return number_format((float)($row['amount'] ?? $row['price'] ?? 0), 2, '.', ' ') . ' ' . htmlspecialchars((string)($row['currency'] ?? 'RUB'));
};

$statusLabel = static function (string $status): string {
    return match ($status) {
        'paid' => 'Оплачен',
        'completed' => 'Завершен',
        'cancelled' => 'Отменен',
        'refunded' => 'Возврат',
        default => 'Ожидает оплаты',
    };
};

$statusClass = static function (string $status): string {
    return in_array($status, ['paid', 'completed'], true) ? 'is-good' : (in_array($status, ['cancelled', 'refunded'], true) ? 'is-bad' : 'is-wait');
};
?>

<section class="market-account">
    <?php foreach ($flash as $item): ?>
    <div class="market-alert market-alert--<?= htmlspecialchars((string)($item['type'] ?? 'info')) ?>"><?= htmlspecialchars((string)($item['message'] ?? '')) ?></div>
    <?php endforeach; ?>

    <header class="market-account-head">
        <div class="market-account-head__copy">
            <h1>Мои покупки Marketplace</h1>
            <p>Заказы, доступ к файлам и сохраненные товары в одном месте.</p>
            <div class="market-account-stats">
                <span><strong><?= count($orders) ?></strong> заказов</span>
                <span><strong><?= count($favorites) ?></strong> избранных</span>
                <span><strong><?= count(array_filter($orders, static fn(array $row): bool => in_array((string)($row['status'] ?? ''), ['paid', 'completed'], true))) ?></strong> доступно</span>
            </div>
        </div>
        <div class="market-account-head__actions">
            <a href="<?= htmlspecialchars(url('marketplace')) ?>">В каталог</a>
            <?php if ($sellerAllowed): ?><a href="<?= htmlspecialchars(url('marketplace/seller')) ?>">Кабинет автора</a><?php endif; ?>
        </div>
    </header>

    <div class="market-account-grid">
        <section>
            <h2>Заказы</h2>
            <?php if (empty($orders)): ?>
            <div class="market-empty">
                <strong>Покупок пока нет</strong>
                <p>Когда заказ будет создан, он появится здесь вместе со статусом и ссылкой на карточку товара.</p>
                <a href="<?= htmlspecialchars(url('marketplace')) ?>">Перейти в каталог</a>
            </div>
            <?php else: ?>
            <div class="market-list">
                <?php foreach ($orders as $order): ?>
                <?php
                    $product = $productMap[(int)($order['product_id'] ?? 0)] ?? [];
                    $status = (string)($order['status'] ?? 'pending_payment');
                    $fulfillment = $fulfillments[(int)($order['id'] ?? 0)] ?? [];
                ?>
                <article class="market-order-card">
                    <div>
                        <strong><?= htmlspecialchars((string)($product['title'] ?? ('Товар #' . (int)($order['product_id'] ?? 0)))) ?></strong>
                        <span><?= htmlspecialchars((string)($order['order_code'] ?? '')) ?> · <?= htmlspecialchars((string)($order['created_at'] ?? '')) ?></span>
                    </div>
                    <div class="market-card-row">
                        <b><?= $money($order) ?></b>
                        <em class="<?= $statusClass($status) ?>"><?= $statusLabel($status) ?></em>
                    </div>
                    <?php if ($fulfillment): require dirname(__DIR__, 2) . '/default/marketplace/_fulfillment_display.php'; endif; ?>
                    <?php if (!empty($product['product_url'])): ?><a href="<?= htmlspecialchars((string)$product['product_url']) ?>">Открыть карточку</a><?php endif; ?>
                </article>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
        </section>

        <section>
            <h2>Избранное</h2>
            <?php if (empty($favorites)): ?>
            <div class="market-empty">
                <strong>Избранное пустое</strong>
                <p>Добавляйте товары в избранное на карточке товара, чтобы быстро вернуться к ним позже.</p>
                <a href="<?= htmlspecialchars(url('marketplace')) ?>">Смотреть товары</a>
            </div>
            <?php else: ?>
            <div class="market-list">
                <?php foreach ($favorites as $product): ?>
                <article class="market-fav-card">
                    <div>
                        <strong><?= htmlspecialchars((string)($product['title'] ?? 'Товар')) ?></strong>
                        <span><?= htmlspecialchars((string)($product['category'] ?? '')) ?> · <?= htmlspecialchars((string)($product['version'] ?? '2.1.0')) ?></span>
                    </div>
                    <div class="market-card-row">
                        <b><?= number_format((float)($product['price'] ?? 0), 2, '.', ' ') ?> <?= htmlspecialchars((string)($product['currency'] ?? 'RUB')) ?></b>
                    </div>
                    <a href="<?= htmlspecialchars((string)($product['product_url'] ?? url('marketplace/product/' . (int)($product['id'] ?? 0)))) ?>">Открыть</a>
                </article>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
        </section>
    </div>

    <section class="market-account-licenses">
        <h2>Лицензии и ключи</h2>
        <?php if (empty($licenses)): ?>
        <div class="market-empty">
            <strong>Ключей пока нет</strong>
            <p>После оплаты цифрового товара ключ появится здесь автоматически.</p>
        </div>
        <?php else: ?>
        <div class="market-list">
            <?php foreach ($licenses as $license): ?>
            <article>
                <div>
                    <strong><?= htmlspecialchars((string)($license['license_key'] ?? '')) ?></strong>
                    <span>Товар #<?= (int)($license['product_id'] ?? 0) ?> · заказ #<?= (int)($license['order_id'] ?? 0) ?></span>
                </div>
                <div class="market-card-row">
                    <em class="<?= (string)($license['status'] ?? '') === 'issued' ? 'is-good' : 'is-wait' ?>"><?= htmlspecialchars((string)($license['status'] ?? 'issued')) ?></em>
                </div>
            </article>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </section>
</section>

<style>
.market-account { display:grid; gap:16px; color:#182936; }
.market-alert { border:1px solid #d9e4ea; border-radius:8px; background:#fff; padding:10px 12px; color:#173e57; }
.market-alert--error { border-color:#f3b5b5; background:#fff4f4; color:#9b1c1c; }
.market-alert--success { border-color:#b7dfc2; background:#f2fbf4; color:#166534; }
.market-account-head { position:relative; overflow:hidden; display:flex; justify-content:space-between; gap:18px; align-items:flex-end; border:1px solid #ffd1a7; border-radius:8px; background:linear-gradient(135deg,#fff7e8 0%,#ffe1b7 44%,#ffc2d1 100%); padding:24px; box-shadow:0 14px 36px rgba(185,92,25,.14); }
.market-account-head::before { content:""; position:absolute; right:-70px; bottom:-120px; width:260px; height:260px; border-radius:50%; background:rgba(255,255,255,.34); }
.market-account-head__copy,.market-account-head__actions { position:relative; z-index:1; }
.market-account-head h1,.market-account-head p,.market-account h2 { margin:0; }
.market-account-head h1 { color:#301b10; font-size:1.8rem; }
.market-account-head p { color:#70422b; margin-top:7px; }
.market-account-stats { display:flex; flex-wrap:wrap; gap:8px; margin-top:14px; }
.market-account-stats span { border:1px solid rgba(95,51,22,.16); border-radius:999px; padding:6px 10px; background:rgba(255,255,255,.42); color:#4b2a17; font-size:.82rem; font-weight:700; }
.market-account-stats strong { color:#301b10; }
.market-account-head a,.market-list a,.market-empty a { border:1px solid #ffc16f; border-radius:6px; padding:8px 11px; color:#301b10; background:#ffe5b8; font-weight:700; text-decoration:none; width:max-content; }
.market-account-grid { display:grid; grid-template-columns:1fr 1fr; gap:16px; align-items:start; }
.market-account-grid section { border:1px solid #d9e4ea; border-radius:8px; background:#fff; padding:14px; display:grid; gap:12px; box-shadow:0 10px 26px rgba(24,44,58,.08); }
.market-account-licenses { border:1px solid #d9e4ea; border-radius:8px; background:#fff; padding:14px; display:grid; gap:12px; box-shadow:0 10px 26px rgba(24,44,58,.08); }
.market-account h2 { color:#172b3a; font-size:1.06rem; }
.market-list { display:grid; gap:10px; }
.market-list article,.market-empty { border:1px solid #edf2f4; border-radius:8px; padding:12px; display:grid; gap:8px; background:#fff; box-shadow:0 5px 16px rgba(24,44,58,.04); }
.market-list strong,.market-empty strong { color:#172b3a; }
.market-list span { color:#667982; font-size:.8rem; }
.market-card-row { display:flex; align-items:center; justify-content:space-between; gap:10px; }
.market-card-row b { color:#0f5f6b; }
.market-card-row em { font-style:normal; border-radius:999px; padding:5px 8px; font-size:.76rem; font-weight:800; }
.market-card-row em.is-good { background:#dcfce7; color:#166534; }
.market-card-row em.is-wait { background:#fff1d6; color:#835115; }
.market-card-row em.is-bad { background:#fee2e2; color:#991b1b; }
.market-empty p { margin:0; color:#667982; }
@media (max-width: 900px) {
    .market-account-grid,.market-account-head { grid-template-columns:1fr; display:grid; }
}
</style>
<?php
$__mp_module_skin = __DIR__ . '/../_module_skin.php';
if (!is_file($__mp_module_skin)) {
    $__mp_module_skin = dirname(__DIR__, 2) . '/_module_skin.php';
}
if (is_file($__mp_module_skin)) {
    require $__mp_module_skin;
}
unset($__mp_module_skin);
?>
