<?php
$csrf_token = $csrf_token ?? "";
$settings = $marketplace_settings ?? [];
$products = is_array($marketplace_products ?? null) ? $marketplace_products : [];
$categories = is_array($marketplace_categories ?? null) ? $marketplace_categories : [];
$activeCategory = (string)($marketplace_active_category ?? '');
$query = (string)($marketplace_query ?? '');
$sort = (string)($marketplace_sort ?? 'popular');
$payments = is_array($marketplace_payments ?? null) ? $marketplace_payments : [];
$sidebar = is_array($marketplace_sidebar ?? null) ? $marketplace_sidebar : [];
$featured = is_array($marketplace_featured ?? null) ? $marketplace_featured : [];
$favoriteIds = is_array($marketplace_favorite_ids ?? null) ? array_map('intval', $marketplace_favorite_ids) : [];
$flash = is_array($flash ?? null) ? $flash : [];
$preferredCurrency = (string)($marketplace_preferred_currency ?? $settings['currency'] ?? 'RUB');

$money = static function (array $product) use ($settings, $preferredCurrency): string {
    $price = (float)($product['price'] ?? 0);
    if ($price <= 0) {
        return 'Бесплатно';
    }
    return number_format($price, 2, '.', ' ') . ' ' . htmlspecialchars($preferredCurrency);
};

$image = static function (array $product) use ($config): string {
    $src = (string)($product['image'] ?? $product['cover_image'] ?? '');
    if ($src === '') {
        return '';
    }
    if (preg_match('#^https?://#i', $src)) {
        return $src;
    }
    return rtrim((string)($config['site_url'] ?? ''), '/') . '/' . ltrim($src, '/');
};

$renderProduct = static function (array $product, string $mode = 'card') use ($money, $image, $favoriteIds, $csrf_token): void {
    $url = (string)($product['product_url'] ?? url('marketplace/product/' . (int)($product['id'] ?? 0)));
    $img = $image($product);
    $physical = ($product['product_type'] ?? 'digital') === 'physical';
    $discount = (int)($product['discount_percent'] ?? 0);
    $isFavorite = in_array((int)($product['id'] ?? 0), $favoriteIds, true);
    ?>
    <article class="market-product market-product--<?= htmlspecialchars($mode) ?>">
        <a class="market-product__media" href="<?= htmlspecialchars($url) ?>">
            <?php if ($img !== ''): ?>
            <img src="<?= htmlspecialchars($img) ?>" alt="<?= htmlspecialchars((string)($product['title'] ?? '')) ?>">
            <?php else: ?>
            <span><?= htmlspecialchars(mb_substr((string)($product['title'] ?? 'M'), 0, 1)) ?></span>
            <?php endif; ?>
            <?php if ($discount > 0): ?><b>-<?= $discount ?>%</b><?php endif; ?>
        </a>
        <div class="market-product__body">
            <div class="market-product__meta">
                <span><?= htmlspecialchars((string)($product['category'] ?? 'Без категории')) ?></span>
                <span><?= $physical ? 'Физический товар' : htmlspecialchars((string)($product['version'] ?? '2.1.0')) ?></span>
                <?php if ($isFavorite): ?><span>В избранном</span><?php endif; ?>
            </div>
            <h3><a href="<?= htmlspecialchars($url) ?>"><?= htmlspecialchars((string)($product['title'] ?? 'Товар')) ?></a></h3>
            <p><?= htmlspecialchars((string)($product['short_description'] ?? '')) ?></p>
            <div class="market-product__stats">
                <span><?= number_format((int)($product['sales_count'] ?? 0), 0, '.', ' ') ?> продаж</span>
                <?php if (!$physical): ?><span><?= number_format((int)($product['downloads_count'] ?? 0), 0, '.', ' ') ?> скачиваний</span><?php endif; ?>
                <span><?= number_format((float)($product['rating_avg'] ?? 0), 1, '.', ' ') ?> / 5</span>
            </div>
            <div class="market-product__foot">
                <strong><?= $money($product) ?></strong>
                <?php require dirname(__DIR__, 2) . '/default/marketplace/_cart_add.php'; ?>
                <a href="<?= htmlspecialchars($url) ?>">Открыть</a>
            </div>
        </div>
    </article>
    <?php
};
?>

<section class="marketplace-app">
    <?php foreach ($flash as $item): ?>
    <div class="market-alert market-alert--<?= htmlspecialchars((string)($item['type'] ?? 'info')) ?>"><?= htmlspecialchars((string)($item['message'] ?? '')) ?></div>
    <?php endforeach; ?>
    <header class="marketplace-head">
        <div class="marketplace-head__copy">
            <h1><?= htmlspecialchars((string)($settings['catalog_title'] ?? 'Marketplace')) ?></h1>
            <p><?= htmlspecialchars((string)($settings['catalog_subtitle'] ?? 'Физические и цифровые товары')) ?></p>
            <div class="marketplace-head__stats">
                <span><?= count($products) ?> товаров</span>
                <span><?= count($categories) ?> категорий</span>
                <span><?= count($featured) ?> в подборке</span>
            </div>
        </div>
        <div class="marketplace-head__side">
        <?php if (!empty($payments)): ?>
        <div class="marketplace-payments">
            <?php foreach ($payments as $payment): ?>
            <span><?= htmlspecialchars((string)($payment['title'] ?? 'Payment')) ?></span>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
        <a class="market-account-link" href="<?= htmlspecialchars(url('marketplace/cart')) ?>">Корзина</a>
        <?php if (!empty($user)): ?>
        <a class="market-account-link" href="<?= htmlspecialchars(url('marketplace/account')) ?>">Мои покупки</a>
        <?php endif; ?>
        </div>
    </header>

    <?php if (!empty($categories)): ?>
    <nav class="market-category-strip" aria-label="Marketplace categories">
        <a class="<?= $activeCategory === '' ? 'is-active' : '' ?>" href="<?= htmlspecialchars(url('marketplace')) ?>">Все</a>
        <?php foreach (array_slice($categories, 0, 10) as $cat): ?>
        <a class="<?= $activeCategory === (string)($cat['slug'] ?? '') ? 'is-active' : '' ?>" href="<?= htmlspecialchars(url('marketplace/category/' . (string)($cat['slug'] ?? ''))) ?>">
            <span style="background:<?= htmlspecialchars((string)($cat['color'] ?? '#2f8fa3')) ?>"></span>
            <?= htmlspecialchars((string)($cat['name'] ?? 'Категория')) ?>
        </a>
        <?php endforeach; ?>
    </nav>
    <?php endif; ?>

    <form method="get" action="<?= htmlspecialchars(url('marketplace')) ?>" class="marketplace-toolbar">
        <input type="search" name="q" value="<?= htmlspecialchars($query) ?>" placeholder="Поиск по товарам">
        <select name="category">
            <option value="">Все категории</option>
            <?php foreach ($categories as $cat): ?>
            <option value="<?= htmlspecialchars((string)($cat['slug'] ?? '')) ?>" <?= $activeCategory === (string)($cat['slug'] ?? '') ? 'selected' : '' ?>>
                <?= htmlspecialchars((string)($cat['name'] ?? 'Категория')) ?>
            </option>
            <?php endforeach; ?>
        </select>
        <select name="sort">
            <option value="popular" <?= $sort === 'popular' ? 'selected' : '' ?>>Популярные</option>
            <option value="new" <?= $sort === 'new' ? 'selected' : '' ?>>Новые</option>
            <option value="rating" <?= $sort === 'rating' ? 'selected' : '' ?>>Рейтинг</option>
            <option value="price_asc" <?= $sort === 'price_asc' ? 'selected' : '' ?>>Цена ↑</option>
            <option value="price_desc" <?= $sort === 'price_desc' ? 'selected' : '' ?>>Цена ↓</option>
        </select>
        <button type="submit">Найти</button>
    </form>

    <div class="marketplace-shell">
        <main class="marketplace-main">
            <?php if (!empty($featured)): ?>
            <section class="marketplace-section">
                <h2>Рекомендуемое</h2>
                <div class="marketplace-featured">
                    <?php foreach ($featured as $product): ?>
                        <?php $renderProduct($product, 'featured'); ?>
                    <?php endforeach; ?>
                </div>
            </section>
            <?php endif; ?>

            <section class="marketplace-section">
                <h2><?= $activeCategory !== '' ? 'Товары категории' : 'Каталог' ?></h2>
                <?php if (empty($products)): ?>
                <div class="marketplace-empty">
                    <h3>Товары не найдены</h3>
                    <p>Измените фильтры или добавьте товары в админке Marketplace.</p>
                </div>
                <?php else: ?>
                <div class="marketplace-grid">
                    <?php foreach ($products as $product): ?>
                        <?php $renderProduct($product); ?>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
            </section>
        </main>

        <aside class="marketplace-side">
            <section>
                <h2>Популярное в Marketplace</h2>
                <?php foreach ((array)($sidebar['popular_products'] ?? []) as $product): ?>
                <a class="market-side-item" href="<?= htmlspecialchars((string)($product['product_url'] ?? '#')) ?>">
                    <strong><?= htmlspecialchars((string)($product['title'] ?? 'Товар')) ?></strong>
                    <span><?= $money($product) ?></span>
                </a>
                <?php endforeach; ?>
            </section>

            <section>
                <h2>Категории</h2>
                <div class="market-category-list">
                    <?php foreach ($categories as $cat): ?>
                    <a href="<?= htmlspecialchars(url('marketplace/category/' . (string)($cat['slug'] ?? ''))) ?>">
                        <span style="background:<?= htmlspecialchars((string)($cat['color'] ?? '#2f8fa3')) ?>"></span>
                        <?= htmlspecialchars((string)($cat['name'] ?? 'Категория')) ?>
                        <b><?= (int)($cat['count'] ?? 0) ?></b>
                    </a>
                    <?php endforeach; ?>
                </div>
            </section>

            <?php if (!empty($sidebar['discount_products'])): ?>
            <section>
                <h2>Скидки</h2>
                <?php foreach ((array)$sidebar['discount_products'] as $product): ?>
                <a class="market-side-item" href="<?= htmlspecialchars((string)($product['product_url'] ?? '#')) ?>">
                    <strong><?= htmlspecialchars((string)($product['title'] ?? 'Товар')) ?></strong>
                    <span>-<?= (int)($product['discount_percent'] ?? 0) ?>%</span>
                </a>
                <?php endforeach; ?>
            </section>
            <?php endif; ?>

            <section>
                <h2>Авторы</h2>
                <?php foreach ((array)($sidebar['top_authors'] ?? []) as $author): ?>
                <a class="market-side-item" href="<?= htmlspecialchars(url('marketplace/author/' . (int)($author['id'] ?? 0))) ?>">
                    <strong><?= htmlspecialchars((string)($author['name'] ?? 'Автор')) ?></strong>
                    <span><?= (int)($author['products'] ?? 0) ?> товаров</span>
                </a>
                <?php endforeach; ?>
            </section>
        </aside>
    </div>
</section>

<style>
.marketplace-app { display:grid; gap:16px; }
.marketplace-head { display:flex; justify-content:space-between; gap:18px; align-items:flex-end; padding:18px; border:1px solid #d9e4ea; border-radius:8px; background:#fff; }
.marketplace-head h1 { margin:0; font-size:1.55rem; color:#172b3a; }
.marketplace-head p { margin:6px 0 0; color:#637381; }
.marketplace-payments { display:flex; flex-wrap:wrap; justify-content:flex-end; gap:6px; }
.marketplace-payments span { border:1px solid #cfe0e5; border-radius:999px; padding:5px 9px; font-size:.78rem; color:#34515c; background:#f6fbfc; }
.market-alert { border:1px solid #d9e4ea; border-radius:8px; background:#fff; padding:10px 12px; color:#173e57; }
.market-alert--error { border-color:#f3b5b5; background:#fff4f4; color:#9b1c1c; }
.market-alert--success { border-color:#b7dfc2; background:#f2fbf4; color:#166534; }
.market-account-link { border:1px solid #cfe0e5; border-radius:6px; padding:8px 10px; color:#173e57; background:#f8fbfc; white-space:nowrap; }
.marketplace-toolbar { display:grid; grid-template-columns:minmax(180px,1fr) 190px 150px auto; gap:8px; }
.marketplace-toolbar input,.marketplace-toolbar select,.marketplace-toolbar button { min-height:38px; border:1px solid #cfdbe0; border-radius:6px; background:#fff; padding:0 10px; }
.marketplace-toolbar button { background:#173e57; color:#fff; cursor:pointer; }
.marketplace-shell { display:grid; grid-template-columns:minmax(0,1fr) 280px; gap:16px; align-items:start; }
.marketplace-main,.marketplace-section { display:grid; gap:14px; }
.marketplace-section h2,.marketplace-side h2 { margin:0; font-size:1rem; color:#172b3a; }
.marketplace-featured,.marketplace-grid { display:grid; grid-template-columns:repeat(auto-fill,minmax(230px,1fr)); gap:12px; }
.market-product { border:1px solid #d9e4ea; border-radius:8px; background:#fff; overflow:hidden; display:flex; flex-direction:column; min-width:0; }
.market-product__media { position:relative; display:flex; align-items:center; justify-content:center; height:152px; background:#eaf4f5; color:#2f6f7a; font-size:2rem; font-weight:800; }
.market-product__media img { width:100%; height:100%; object-fit:cover; }
.market-product__media b { position:absolute; top:8px; right:8px; border-radius:999px; background:#d94b45; color:#fff; padding:4px 7px; font-size:.72rem; }
.market-product__body { padding:12px; display:grid; gap:8px; }
.market-product__meta,.market-product__stats { display:flex; flex-wrap:wrap; gap:6px; color:#687982; font-size:.74rem; }
.market-product h3 { margin:0; font-size:.98rem; line-height:1.25; }
.market-product h3 a { color:#172b3a; }
.market-product p { margin:0; color:#61727c; font-size:.84rem; min-height:40px; }
.market-product__foot { display:flex; justify-content:space-between; gap:8px; align-items:center; }
.market-product__foot strong { color:#0f5f6b; }
.market-product__foot a { border:1px solid #c8d5da; border-radius:6px; padding:6px 9px; color:#173e57; background:#f8fbfc; }
.marketplace-side { display:grid; gap:12px; }
.marketplace-side section,.marketplace-empty { border:1px solid #d9e4ea; border-radius:8px; background:#fff; padding:12px; display:grid; gap:10px; }
.market-side-item { display:grid; gap:2px; padding:8px 0; border-top:1px solid #edf2f4; }
.market-side-item:first-of-type { border-top:0; }
.market-side-item strong { color:#172b3a; font-size:.85rem; }
.market-side-item span { color:#667982; font-size:.76rem; }
.market-category-list { display:grid; gap:6px; }
.market-category-list a { display:grid; grid-template-columns:auto 1fr auto; gap:8px; align-items:center; color:#263b45; font-size:.84rem; }
.market-category-list span { width:9px; height:9px; border-radius:50%; }
.market-category-list b { color:#87969d; font-weight:600; }
.marketplace-empty h3,.marketplace-empty p { margin:0; }
.marketplace-empty p { color:#687982; }
.marketplace-app { color:#182936; }
.marketplace-head { position:relative; overflow:hidden; padding:24px; border-color:#ffd1a7; background:linear-gradient(135deg,#fff7e8 0%,#ffe1b7 42%,#ffc2d1 100%); box-shadow:0 14px 36px rgba(185,92,25,.14); }
.marketplace-head::before { content:""; position:absolute; inset:auto -80px -120px auto; width:260px; height:260px; border-radius:50%; background:rgba(255,255,255,.34); }
.marketplace-head__copy,.marketplace-head__side { position:relative; z-index:1; }
.marketplace-head__side { display:grid; gap:10px; justify-items:end; min-width:210px; }
.marketplace-head h1 { font-size:1.8rem; color:#301b10; }
.marketplace-head p { max-width:720px; color:#70422b; }
.marketplace-head__stats { display:flex; flex-wrap:wrap; gap:8px; margin-top:14px; }
.marketplace-head__stats span { border:1px solid rgba(95,51,22,.16); border-radius:999px; padding:6px 10px; background:rgba(255,255,255,.42); color:#4b2a17; font-size:.82rem; font-weight:700; }
.marketplace-payments span { border-color:rgba(255,255,255,.55); color:#512611; background:rgba(255,255,255,.5); }
.market-account-link { border-color:rgba(48,27,16,.18); color:#301b10; background:#fff; font-weight:700; }
.market-category-strip { display:flex; gap:8px; overflow:auto; padding:2px 0 4px; scrollbar-width:thin; }
.market-category-strip a { flex:0 0 auto; display:inline-flex; align-items:center; gap:7px; min-height:36px; border:1px solid #dfe8ee; border-radius:999px; background:#fff; color:#223747; padding:0 12px; font-size:.86rem; font-weight:700; box-shadow:0 6px 18px rgba(20,43,58,.05); }
.market-category-strip a.is-active { background:#173e57; border-color:#173e57; color:#fff; }
.market-category-strip span { width:9px; height:9px; border-radius:50%; }
.marketplace-toolbar input,.marketplace-toolbar select,.marketplace-toolbar button { min-height:42px; border-radius:7px; padding:0 12px; }
.marketplace-toolbar button { font-weight:700; }
.marketplace-featured,.marketplace-grid { grid-template-columns:repeat(auto-fill,minmax(220px,1fr)); gap:14px; }
.market-product { position:relative; border-color:#dce8ef; box-shadow:0 10px 26px rgba(24,44,58,.08); transition:transform .18s ease, box-shadow .18s ease, border-color .18s ease; }
.market-product:hover { transform:translateY(-3px); border-color:#ffc16f; box-shadow:0 18px 34px rgba(164,84,25,.16); }
.market-product__media { height:146px; background:linear-gradient(135deg,#eaf4f5,#fff0cf); }
.market-product__media b { background:#e11d48; box-shadow:0 6px 14px rgba(225,29,72,.3); }
.market-product__meta span { border-radius:999px; background:#f2f7fa; color:#365260; padding:4px 7px; }
.market-product__meta span:first-child { background:#fff1d6; color:#835115; }
.market-product__stats span { border:1px solid #edf2f4; border-radius:6px; padding:4px 6px; background:#fbfdfe; }
.market-product__foot strong { font-size:1.02rem; }
.market-product__foot a { border-color:#ffc16f; color:#301b10; background:#ffe5b8; font-weight:700; }
.marketplace-side section,.marketplace-empty { box-shadow:0 8px 22px rgba(24,44,58,.06); }
@media (max-width: 980px) {
    .marketplace-head,.marketplace-shell { grid-template-columns:1fr; display:grid; }
    .marketplace-head__side,.marketplace-payments { justify-content:flex-start; justify-items:start; }
    .marketplace-toolbar { grid-template-columns:1fr; }
}
.market-product__foot{flex-wrap:wrap}</style>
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
