<?php
$settings = $marketplace_settings ?? [];
$product = is_array($marketplace_product ?? null) ? $marketplace_product : [];
$payments = is_array($marketplace_payments ?? null) ? $marketplace_payments : [];
$sidebar = is_array($marketplace_sidebar ?? null) ? $marketplace_sidebar : [];
$related = is_array($marketplace_related ?? null) ? $marketplace_related : [];
$files = is_array($marketplace_files ?? null) ? $marketplace_files : [];
$images = is_array($marketplace_images ?? null) ? $marketplace_images : [];
$versions = is_array($marketplace_versions ?? null) ? $marketplace_versions : [];
$reviews = is_array($marketplace_reviews ?? null) ? $marketplace_reviews : [];
$flash = is_array($flash ?? null) ? $flash : [];
$isFavorite = !empty($marketplace_is_favorite);
$hasAccess = !empty($marketplace_user_has_access);
$userOrders = is_array($marketplace_user_orders ?? null) ? $marketplace_user_orders : [];
$productId = (int)($product['id'] ?? 0);
$physical = ($product['product_type'] ?? 'digital') === 'physical';
$downloadOrder = null;
foreach ($userOrders as $orderRow) {
    if ((int)($orderRow['product_id'] ?? 0) === $productId && in_array((string)($orderRow['status'] ?? ''), ['paid', 'completed'], true)) {
        $downloadOrder = $orderRow;
        break;
    }
}

$siteUrl = rtrim((string)($config['site_url'] ?? ''), '/') . '/';
$imageSrc = (string)($product['image'] ?? $product['cover_image'] ?? '');
if ($imageSrc !== '' && !preg_match('#^https?://#i', $imageSrc)) {
    $imageSrc = rtrim($siteUrl, '/') . '/' . ltrim($imageSrc, '/');
}
$price = (float)($product['price'] ?? 0);
$priceLabel = $price <= 0 ? 'Бесплатно' : number_format($price, 2, '.', ' ') . ' ' . htmlspecialchars((string)($marketplace_preferred_currency ?? $settings['currency'] ?? 'RUB'));
?>

<article class="market-view">
    <?php foreach ($flash as $item): ?>
    <div class="market-alert market-alert--<?= htmlspecialchars((string)($item['type'] ?? 'info')) ?>"><?= htmlspecialchars((string)($item['message'] ?? '')) ?></div>
    <?php endforeach; ?>
    <a class="market-back" href="<?= htmlspecialchars(url('marketplace')) ?>">Назад в Marketplace</a>
    <div class="market-view__shell">
        <section class="market-view__media">
            <?php if ($imageSrc !== ''): ?>
            <img src="<?= htmlspecialchars($imageSrc) ?>" alt="<?= htmlspecialchars((string)($product['title'] ?? '')) ?>">
            <?php else: ?>
            <div><?= htmlspecialchars(mb_substr((string)($product['title'] ?? 'M'), 0, 1)) ?></div>
            <?php endif; ?>
        </section>

        <section class="market-view__info">
            <div class="market-view__category"><?= htmlspecialchars((string)($product['category'] ?? 'Без категории')) ?></div>
            <h1><?= htmlspecialchars((string)($product['title'] ?? 'Товар')) ?></h1>
            <p><?= htmlspecialchars((string)($product['short_description'] ?? '')) ?></p>

            <div class="market-buy">
                <strong><?= $priceLabel ?></strong>
                <div class="market-buy-actions">
                    <?php if (!$physical && !empty($user)): ?>
                    <a href="<?= htmlspecialchars(url('marketplace/checkout/' . $productId)) ?>"><?= $hasAccess ? 'Повторить заказ' : 'Купить' ?></a>
                    <?php endif; ?>
                    <?php require dirname(__DIR__, 2) . '/default/marketplace/_cart_add.php'; ?>
                    <a href="<?= htmlspecialchars(url('marketplace/cart')) ?>">Открыть корзину</a>
                </div>
            </div>

            <?php if (!empty($user) && !empty($settings['favorites_enabled'])): ?>
            <form method="post" action="<?= htmlspecialchars(url('marketplace/product/' . $productId . '/favorite')) ?>" class="market-favorite-form">
                <input type="hidden" name="_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">
                <button type="submit"><?= $isFavorite ? 'Убрать из избранного' : 'В избранное' ?></button>
            </form>
            <?php endif; ?>

            <?php if (!empty($images)): ?>
            <section>
                <h2>Галерея товара</h2>
                <div class="market-gallery">
                    <?php foreach ($images as $image): ?>
                    <?php
                        $img = (string)($image['image_path'] ?? '');
                        if ($img !== '' && !preg_match('#^https?://#i', $img)) {
                            $img = rtrim($siteUrl, '/') . '/' . ltrim($img, '/');
                        }
                    ?>
                    <?php if ($img !== ''): ?>
                    <a href="<?= htmlspecialchars($img) ?>" target="_blank" rel="noopener">
                        <img src="<?= htmlspecialchars($img) ?>" alt="<?= htmlspecialchars((string)($image['title'] ?? $product['title'] ?? '')) ?>">
                        <?php if (!empty($image['description'])): ?><span><?= htmlspecialchars((string)$image['description']) ?></span><?php endif; ?>
                    </a>
                    <?php endif; ?>
                    <?php endforeach; ?>
                </div>
            </section>
            <?php endif; ?>

            <?php if ($physical): ?>
            <?php require dirname(__DIR__, 2) . '/default/marketplace/_physical_specs.php'; ?>
            <?php else: ?>
            <dl class="market-specs">
                <div><dt>Версия</dt><dd><?= htmlspecialchars((string)($product['version'] ?? '2.1.0')) ?></dd></div>
                <div><dt>Совместимость</dt><dd><?= htmlspecialchars((string)($product['compatibility'] ?? 'Enix Platform')) ?></dd></div>
                <div><dt>Лицензия</dt><dd><?= htmlspecialchars((string)($product['license'] ?? 'Standard')) ?></dd></div>
                <div><dt>Автор</dt><dd><?= htmlspecialchars((string)($product['author_name'] ?? 'Enix Market')) ?></dd></div>
                <div><dt>Продажи</dt><dd><?= (int)($product['sales_count'] ?? 0) ?></dd></div>
                <div><dt>Скачивания</dt><dd><?= (int)($product['downloads_count'] ?? 0) ?></dd></div>
            </dl>
            <?php endif; ?>

            <?php if (!$physical && !empty($payments)): ?>
            <div class="market-pay-list">
                <?php foreach ($payments as $payment): ?>
                <span><?= htmlspecialchars((string)($payment['title'] ?? 'Payment')) ?></span>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
        </section>
    </div>

    <div class="market-view__content">
        <main>
            <section>
                <h2>Описание</h2>
                <div class="market-description"><?= nl2br(htmlspecialchars((string)($product['description'] ?? ''))) ?></div>
            </section>

            <?php if (!$physical && !empty($product['changelog'])): ?>
            <section>
                <h2>Changelog</h2>
                <div class="market-description"><?= nl2br(htmlspecialchars((string)$product['changelog'])) ?></div>
            </section>
            <?php endif; ?>

            <?php if (!$physical && !empty($product['download_url'])): ?>
            <section>
                <h2>Выдача</h2>
                <div class="market-download">После покупки товар будет доступен по настроенной ссылке выдачи.</div>
            </section>
            <?php endif; ?>

            <?php if (!$physical && !empty($files)): ?>
            <section>
                <h2>Файлы и версии</h2>
                <div class="market-file-list">
                    <?php foreach ($files as $file): ?>
                    <?php
                        $fileId = (int)($file['id'] ?? 0);
                        $size = (int)($file['file_size'] ?? 0);
                        $downloadUrl = ($downloadOrder && $fileId > 0)
                            ? url('marketplace/order/' . (int)$downloadOrder['id'] . '/download/' . $fileId . '/' . (string)$downloadOrder['download_token'])
                            : '';
                    ?>
                    <div class="market-file-item">
                        <div>
                            <strong><?= htmlspecialchars((string)($file['title'] ?? $file['file_name'] ?? 'Файл')) ?></strong>
                            <span>Версия <?= htmlspecialchars((string)($file['version'] ?? '2.1.0')) ?><?= $size > 0 ? ' · ' . number_format($size / 1024 / 1024, 2, '.', ' ') . ' МБ' : '' ?></span>
                        </div>
                        <?php if ($downloadUrl !== ''): ?>
                        <a href="<?= htmlspecialchars($downloadUrl) ?>">Скачать</a>
                        <?php else: ?>
                        <span class="market-file-lock"><?= !empty($user) ? 'После покупки' : 'Требуется вход' ?></span>
                        <?php endif; ?>
                    </div>
                    <?php endforeach; ?>
                </div>
            </section>
            <?php endif; ?>

            <?php if (!$physical && !empty($versions)): ?>
            <section>
                <h2>История версий</h2>
                <div class="market-version-list">
                    <?php foreach ($versions as $version): ?>
                    <div><strong><?= htmlspecialchars((string)($version['version'] ?? '')) ?></strong><span><?= htmlspecialchars((string)($version['created_at'] ?? '')) ?></span></div>
                    <?php endforeach; ?>
                </div>
            </section>
            <?php endif; ?>

            <?php if (!empty($settings['reviews_enabled'])): ?>
            <section>
                <h2>Отзывы</h2>
                <?php if (empty($reviews)): ?>
                <p class="market-muted">Отзывов пока нет.</p>
                <?php else: ?>
                <div class="market-review-list">
                    <?php foreach ($reviews as $review): ?>
                    <article>
                        <strong><?= htmlspecialchars((string)($review['user_name'] ?? 'Пользователь')) ?></strong>
                        <span><?= (int)($review['rating'] ?? 5) ?>/5</span>
                        <?php if (!empty($review['title'])): ?><h3><?= htmlspecialchars((string)$review['title']) ?></h3><?php endif; ?>
                        <p><?= nl2br(htmlspecialchars((string)($review['body'] ?? ''))) ?></p>
                    </article>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>

                <?php if (!empty($user)): ?>
                <form method="post" action="<?= htmlspecialchars(url('marketplace/product/' . $productId . '/review')) ?>" class="market-review-form">
                    <input type="hidden" name="_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">
                    <select name="rating">
                        <option value="5">5 / 5</option>
                        <option value="4">4 / 5</option>
                        <option value="3">3 / 5</option>
                        <option value="2">2 / 5</option>
                        <option value="1">1 / 5</option>
                    </select>
                    <input type="text" name="title" placeholder="Короткий заголовок">
                    <textarea name="body" rows="4" placeholder="Ваш отзыв" required></textarea>
                    <button type="submit">Отправить отзыв</button>
                </form>
                <?php endif; ?>
            </section>
            <?php endif; ?>

            <?php if (!empty($related)): ?>
            <section>
                <h2>Похожие товары</h2>
                <div class="market-related">
                    <?php foreach ($related as $item): ?>
                    <a href="<?= htmlspecialchars((string)($item['product_url'] ?? '#')) ?>">
                        <strong><?= htmlspecialchars((string)($item['title'] ?? 'Товар')) ?></strong>
                        <span><?= htmlspecialchars((string)($item['category'] ?? '')) ?></span>
                    </a>
                    <?php endforeach; ?>
                </div>
            </section>
            <?php endif; ?>
        </main>

        <aside class="market-view__side">
            <section>
                <h2>Популярное в Marketplace</h2>
                <?php foreach ((array)($sidebar['popular_products'] ?? []) as $item): ?>
                <a href="<?= htmlspecialchars((string)($item['product_url'] ?? '#')) ?>">
                    <strong><?= htmlspecialchars((string)($item['title'] ?? 'Товар')) ?></strong>
                    <span><?= htmlspecialchars((string)($item['category'] ?? '')) ?></span>
                </a>
                <?php endforeach; ?>
            </section>
        </aside>
    </div>
</article>

<style>
.market-view { display:grid; gap:16px; }
.market-alert { border:1px solid #d9e4ea; border-radius:8px; background:#fff; padding:10px 12px; color:#173e57; }
.market-alert--error { border-color:#f3b5b5; background:#fff4f4; color:#9b1c1c; }
.market-alert--success { border-color:#b7dfc2; background:#f2fbf4; color:#166534; }
.market-back { color:#173e57; }
.market-view__shell { display:grid; grid-template-columns:minmax(280px,390px) minmax(0,1fr); gap:16px; }
.market-view__media,.market-view__info,.market-view__content main section,.market-view__side section { border:1px solid #d9e4ea; border-radius:8px; background:#fff; }
.market-view__media { min-height:330px; overflow:hidden; display:flex; align-items:center; justify-content:center; background:#eaf4f5; color:#2f6f7a; font-size:3rem; font-weight:800; }
.market-view__media img { width:100%; height:100%; object-fit:cover; }
.market-view__info { padding:16px; display:grid; gap:12px; align-content:start; }
.market-view__category { width:max-content; border-radius:999px; background:#eef7f8; color:#22606c; padding:5px 10px; font-size:.8rem; }
.market-view__info h1 { margin:0; color:#172b3a; font-size:1.55rem; }
.market-view__info p { margin:0; color:#62747d; }
.market-buy { display:flex; justify-content:space-between; gap:12px; align-items:center; border:1px solid #cfe0e5; border-radius:8px; padding:12px; background:#f8fbfc; }
.market-buy strong { color:#0f5f6b; font-size:1.15rem; }
.market-buy form { margin:0; }
.market-buy button,.market-buy-actions a,.market-review-form button,.market-favorite-form button,.market-login { border:0; border-radius:6px; background:#173e57; color:#fff; min-height:36px; padding:0 14px; cursor:pointer; display:inline-flex; align-items:center; justify-content:center; text-decoration:none; }
.market-buy-actions { display:flex; flex-wrap:wrap; gap:8px; justify-content:flex-end; }
.market-buy-actions form { margin:0; }
.market-buy-actions button { background:#fff; color:#173e57; border:1px solid #cfe0e5; }
.market-favorite-form { margin:0; }
.market-favorite-form button { width:100%; background:#f8fbfc; color:#173e57; border:1px solid #cfe0e5; }
.market-specs { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:8px; margin:0; }
.market-specs div { border:1px solid #edf2f4; border-radius:6px; padding:8px; }
.market-specs dt { color:#72828a; font-size:.75rem; }
.market-specs dd { margin:3px 0 0; color:#172b3a; font-weight:600; }
.market-pay-list { display:flex; flex-wrap:wrap; gap:6px; }
.market-pay-list span { border:1px solid #cfe0e5; border-radius:999px; padding:5px 9px; font-size:.78rem; }
.market-view__content { display:grid; grid-template-columns:minmax(0,1fr) 280px; gap:16px; align-items:start; }
.market-view__content main { display:grid; gap:14px; }
.market-view__content section,.market-view__side section { padding:14px; display:grid; gap:10px; }
.market-view__content h2,.market-view__side h2 { margin:0; color:#172b3a; font-size:1rem; }
.market-description { color:#4f626b; line-height:1.6; }
.market-download { border:1px dashed #cbdce1; border-radius:6px; padding:10px; color:#52656e; background:#f8fbfc; }
.market-muted { margin:0; color:#687982; }
.market-file-list,.market-version-list,.market-review-list { display:grid; gap:8px; }
.market-file-item { display:flex; justify-content:space-between; gap:10px; align-items:center; border:1px solid #edf2f4; border-radius:6px; padding:10px; }
.market-file-item div,.market-version-list div { display:grid; gap:3px; }
.market-file-item span,.market-version-list span,.market-file-lock { color:#667982; font-size:.8rem; }
.market-file-item a { border-radius:6px; background:#173e57; color:#fff; padding:7px 10px; }
.market-review-list article { border:1px solid #edf2f4; border-radius:6px; padding:10px; display:grid; gap:5px; }
.market-review-list article span { color:#0f5f6b; font-size:.8rem; }
.market-review-list h3,.market-review-list p { margin:0; }
.market-review-form { display:grid; gap:8px; margin-top:10px; }
.market-review-form select,.market-review-form input,.market-review-form textarea { border:1px solid #cfdbe0; border-radius:6px; padding:9px 10px; background:#fff; }
.market-related { display:grid; grid-template-columns:repeat(auto-fit,minmax(180px,1fr)); gap:8px; }
.market-gallery { display:grid; grid-template-columns:repeat(auto-fit,minmax(150px,1fr)); gap:10px; }
.market-gallery a { border:1px solid #edf2f4; border-radius:8px; overflow:hidden; background:#fff; display:grid; text-decoration:none; color:#4f626b; }
.market-gallery img { width:100%; aspect-ratio:16/10; object-fit:cover; display:block; }
.market-gallery span { padding:8px; font-size:.82rem; }
.market-related a,.market-view__side a { border-top:1px solid #edf2f4; padding:8px 0; display:grid; gap:3px; }
.market-related a { border:1px solid #edf2f4; border-radius:6px; padding:10px; }
.market-related strong,.market-view__side strong { color:#172b3a; }
.market-related span,.market-view__side span { color:#667982; font-size:.78rem; }
.market-view { color:#182936; }
.market-back { width:max-content; border:1px solid #dfe8ee; border-radius:999px; background:#fff; padding:7px 12px; font-weight:700; }
.market-view__shell { border:1px solid #ffd1a7; border-radius:8px; padding:14px; background:linear-gradient(135deg,#fff8ea,#fff1d7 45%,#ffe7ee); box-shadow:0 14px 36px rgba(185,92,25,.12); }
.market-view__media,.market-view__info,.market-view__content main section,.market-view__side section { border-color:#dce8ef; box-shadow:0 10px 26px rgba(24,44,58,.07); }
.market-view__media { background:linear-gradient(135deg,#eaf4f5,#fff0cf); }
.market-view__category { background:#fff1d6; color:#835115; font-weight:700; }
.market-view__info h1 { color:#301b10; }
.market-buy { border-color:#ffc16f; background:#fff8ea; }
.market-buy strong { color:#0f5f6b; font-size:1.28rem; }
.market-buy button,.market-buy-actions a,.market-login { background:#f97316; box-shadow:0 8px 18px rgba(249,115,22,.24); font-weight:800; }
.market-favorite-form button { background:#fff; border-color:#ffc16f; color:#8a4f19; font-weight:700; }
.market-specs div { background:#fbfdfe; }
.market-file-item,.market-review-list article,.market-related a { background:#fff; box-shadow:0 5px 16px rgba(24,44,58,.04); }
.market-file-item a { background:#173e57; font-weight:700; }
@media (max-width: 900px) {
    .market-view__shell,.market-view__content { grid-template-columns:1fr; }
    .market-specs { grid-template-columns:1fr; }
}
.market-buy-actions{flex-wrap:wrap}</style>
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
