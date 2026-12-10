<?php
$settings = is_array($marketplace_settings ?? null) ? $marketplace_settings : [];
$products = is_array($marketplace_products ?? null) ? $marketplace_products : [];
$profile = is_array($marketplace_seller_profile ?? null) ? $marketplace_seller_profile : [];
$sort = (string)($marketplace_sort ?? 'new');
$currency = (string)($settings['currency'] ?? 'RUB');
$money = static fn($value, string $cur = ''): string => number_format((float)$value, 2, ',', ' ') . ' ' . ($cur !== '' ? $cur : 'RUB');
$productUrl = static function (array $product): string {
    $id = (int)($product['id'] ?? 0);
    $slug = trim((string)($product['slug'] ?? ''));
    if ($slug === '') {
        $slug = preg_replace('/[^a-z0-9а-яё]+/iu', '-', mb_strtolower((string)($product['title'] ?? 'product')));
        $slug = trim((string)$slug, '-');
    }
    return url('marketplace/product/' . $id . ($slug !== '' ? '-' . $slug : ''));
};
?>
<section class="market-seller-storefront">
    <header class="storefront-hero">
        <?php if (!empty($profile['storefront_banner'])): ?><img class="storefront-banner" src="<?= htmlspecialchars((string)$profile['storefront_banner']) ?>" alt=""><?php endif; ?>
        <div class="storefront-profile">
            <?php if (!empty($profile['avatar'])): ?><img src="<?= htmlspecialchars((string)$profile['avatar']) ?>" alt="" class="storefront-avatar"><?php else: ?><div class="storefront-avatar storefront-avatar--empty">S</div><?php endif; ?>
            <div>
                <span class="storefront-eyebrow">Продавец Marketplace</span>
                <h1><?= htmlspecialchars((string)($profile['storefront_title'] ?? $profile['name'] ?? 'Витрина продавца')) ?></h1>
                <?php if (!empty($profile['bio'])): ?><p><?= nl2br(htmlspecialchars((string)$profile['bio'])) ?></p><?php endif; ?>
                <div class="storefront-meta">
                    <?php if (!empty($profile['website'])): ?><a href="<?= htmlspecialchars((string)$profile['website']) ?>" rel="nofollow noopener" target="_blank">Сайт продавца</a><?php endif; ?>
                    <?php if (!empty($profile['public_contacts'])): ?><span><?= nl2br(htmlspecialchars((string)$profile['public_contacts'])) ?></span><?php endif; ?>
                </div>
            </div>
        </div>
    </header>

    <?php if (!empty($profile['support_policy'])): ?>
    <section class="storefront-note"><h2>Поддержка</h2><p><?= nl2br(htmlspecialchars((string)$profile['support_policy'])) ?></p></section>
    <?php endif; ?>

    <div class="storefront-toolbar">
        <h2>Товары продавца</h2>
        <form method="get"><select name="sort" onchange="this.form.submit()"><option value="new" <?= $sort === 'new' ? 'selected' : '' ?>>Новые</option><option value="popular" <?= $sort === 'popular' ? 'selected' : '' ?>>Популярные</option><option value="price_asc" <?= $sort === 'price_asc' ? 'selected' : '' ?>>Сначала дешёвые</option><option value="price_desc" <?= $sort === 'price_desc' ? 'selected' : '' ?>>Сначала дорогие</option></select></form>
    </div>

    <?php if (empty($products)): ?>
    <div class="storefront-empty"><strong>Опубликованных товаров пока нет</strong><p>Когда продавец опубликует товары, они появятся на этой витрине.</p></div>
    <?php else: ?>
    <div class="storefront-grid">
        <?php foreach ($products as $product): ?>
        <article class="storefront-product">
            <a href="<?= htmlspecialchars($productUrl($product)) ?>" class="storefront-product-cover"><?php if (!empty($product['cover_image']) || !empty($product['image'])): ?><img src="<?= htmlspecialchars((string)($product['cover_image'] ?? $product['image'])) ?>" alt=""><?php else: ?><span>◇</span><?php endif; ?></a>
            <div class="storefront-product-body"><strong><?= htmlspecialchars((string)($product['title'] ?? 'Товар')) ?></strong><span><?= htmlspecialchars((string)($product['category'] ?? '')) ?></span><p><?= htmlspecialchars((string)($product['short_description'] ?? $product['description'] ?? '')) ?></p></div>
            <div class="storefront-product-foot"><?php require dirname(__DIR__, 2) . '/default/marketplace/_cart_add.php'; ?><b><?= htmlspecialchars($money($product['price'] ?? 0, (string)($product['currency'] ?? $currency))) ?></b><a href="<?= htmlspecialchars($productUrl($product)) ?>">Открыть</a></div>
        </article>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
</section>
<style>.market-seller-storefront{display:grid;gap:18px}.storefront-hero,.storefront-note,.storefront-empty,.storefront-product{border:1px solid #dce7ee;background:#fff;border-radius:22px;box-shadow:0 16px 40px rgba(15,35,55,.08);overflow:hidden}.storefront-banner{width:100%;max-height:260px;object-fit:cover;display:block}.storefront-profile{display:flex;gap:18px;padding:24px;align-items:flex-start}.storefront-avatar{width:88px;height:88px;border-radius:24px;object-fit:cover;background:#fff2db;display:grid;place-items:center;font-size:2rem;font-weight:900;color:#8b4b17}.storefront-eyebrow{display:inline-block;margin-bottom:8px;color:#9a5a1f;font-weight:800;text-transform:uppercase;letter-spacing:.08em;font-size:.74rem}.storefront-profile h1,.storefront-note h2,.storefront-toolbar h2{margin:0}.storefront-profile p,.storefront-note p{color:#516575;line-height:1.7}.storefront-meta{display:flex;gap:10px;flex-wrap:wrap;color:#667982}.storefront-meta a,.storefront-product-foot a{background:#f97316;color:#fff;border-radius:12px;text-decoration:none;font-weight:800;padding:9px 12px}.storefront-note{padding:18px}.storefront-toolbar{display:flex;justify-content:space-between;align-items:center;gap:12px}.storefront-toolbar select{border:1px solid #cfdbe0;border-radius:12px;padding:10px;background:#fff}.storefront-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:14px}.storefront-product{display:grid}.storefront-product-cover{height:170px;background:#fff7e8;display:grid;place-items:center;color:#8b4b17;font-size:2rem}.storefront-product-cover img{width:100%;height:100%;object-fit:cover}.storefront-product-body{padding:14px;display:grid;gap:6px}.storefront-product-body span{color:#667982;font-size:.9rem}.storefront-product-body p{margin:0;color:#405565;line-height:1.55}.storefront-product-foot{display:flex;justify-content:space-between;align-items:center;gap:10px;padding:0 14px 14px}.storefront-empty{padding:24px;text-align:center}@media(max-width:960px){.storefront-grid{grid-template-columns:1fr 1fr}.storefront-profile{display:grid}.storefront-toolbar{align-items:flex-start;display:grid}}@media(max-width:620px){.storefront-grid{grid-template-columns:1fr}.storefront-profile{padding:16px}}.storefront-product-foot{flex-wrap:wrap}</style>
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
