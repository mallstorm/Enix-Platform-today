<?php
$settings = is_array($marketplace_settings ?? null) ? $marketplace_settings : [];
$products = is_array($marketplace_products ?? null) ? $marketplace_products : [];
$categories = is_array($marketplace_categories ?? null) ? $marketplace_categories : [];
$flash = is_array($flash ?? null) ? $flash : [];
$tab = (string)($marketplace_seller_tab ?? 'dashboard');
$activeTab = ['order_detail' => 'orders', 'review_detail' => 'reviews', 'question_detail' => 'support'][$tab] ?? $tab;
$stats = is_array($marketplace_seller_stats ?? null) ? $marketplace_seller_stats : [];
$orders = is_array($marketplace_seller_orders ?? null) ? $marketplace_seller_orders : [];
$reviews = is_array($marketplace_seller_reviews ?? null) ? $marketplace_seller_reviews : [];
$questions = is_array($marketplace_seller_questions ?? null) ? $marketplace_seller_questions : [];
$finance = is_array($marketplace_seller_finance ?? null) ? $marketplace_seller_finance : [];
$payouts = is_array($marketplace_seller_payouts ?? null) ? $marketplace_seller_payouts : [];
$coupons = is_array($marketplace_seller_coupons ?? null) ? $marketplace_seller_coupons : [];
$bundles = is_array($marketplace_seller_bundles ?? null) ? $marketplace_seller_bundles : [];
$publicStorefrontUrl = (string)($marketplace_seller_public_url ?? '');
$selectedOrder = is_array($marketplace_seller_selected_order ?? null) ? $marketplace_seller_selected_order : [];
$selectedOrderItems = is_array($marketplace_seller_selected_order_items ?? null) ? $marketplace_seller_selected_order_items : [];
$selectedOrderEvents = is_array($marketplace_seller_selected_order_events ?? null) ? $marketplace_seller_selected_order_events : [];
$selectedOrderDownloads = is_array($marketplace_seller_selected_order_downloads ?? null) ? $marketplace_seller_selected_order_downloads : [];
$selectedOrderPayments = is_array($marketplace_seller_selected_order_payments ?? null) ? $marketplace_seller_selected_order_payments : [];
$selectedReview = is_array($marketplace_seller_selected_review ?? null) ? $marketplace_seller_selected_review : [];
$selectedQuestion = is_array($marketplace_seller_selected_question ?? null) ? $marketplace_seller_selected_question : [];
$fileMap = is_array($marketplace_seller_files ?? null) ? $marketplace_seller_files : [];
$imageMap = is_array($marketplace_seller_images ?? null) ? $marketplace_seller_images : [];
$versionMap = is_array($marketplace_seller_versions ?? null) ? $marketplace_seller_versions : [];
$fileChecks = is_array($marketplace_seller_file_checks ?? null) ? $marketplace_seller_file_checks : [];
$uploadLimits = is_array($marketplace_seller_upload_limits ?? null) ? $marketplace_seller_upload_limits : [];
$selectedProductId = (int)($marketplace_seller_selected_product_id ?? 0);
$profile = is_array($marketplace_seller_profile ?? null) ? $marketplace_seller_profile : [];
$currentProduct = is_array($marketplace_seller_current_product ?? null) ? $marketplace_seller_current_product : [];
$currency = (string)($settings['currency'] ?? 'RUB');
$statusLabels = [
    'draft' => 'Черновик',
    'pending' => 'На модерации',
    'published' => 'Опубликован',
    'hidden' => 'Скрыт',
    'rejected' => 'Отклонён',
    'archived' => 'Архив',
];
$statusClass = static fn(string $status): string => preg_replace('/[^a-z0-9_-]+/i', '', $status) ?: 'draft';
$money = static fn($value, string $cur = ''): string => number_format((float)$value, 2, ',', ' ') . ' ' . ($cur !== '' ? $cur : 'RUB');
$productTitleById = [];
foreach ($products as $p) { $productTitleById[(int)($p['id'] ?? 0)] = (string)($p['title'] ?? 'Товар'); }
$nav = [
    'dashboard' => ['Обзор', url('marketplace/seller')],
    'products' => ['Товары', url('marketplace/seller/products')],
    'create' => ['Новый товар', url('marketplace/seller/products/create')],
    'files' => ['Файлы и версии', url('marketplace/seller/files')],
    'orders' => ['Заказы', url('marketplace/seller/orders')],
    'reviews' => ['Отзывы', url('marketplace/seller/reviews')],
    'support' => ['Поддержка', url('marketplace/seller/support')],
    'finance' => ['Финансы', url('marketplace/seller/finance')],
    'coupons' => ['Купоны', url('marketplace/seller/coupons')],
    'bundles' => ['Наборы', url('marketplace/seller/bundles')],
    'storefront' => ['Витрина', url('marketplace/seller/storefront')],
    'settings' => ['Настройки', url('marketplace/seller/settings')],
];
?>
<section class="market-seller-center">
    <?php foreach ($flash as $item): ?>
    <div class="seller-alert seller-alert--<?= htmlspecialchars((string)($item['type'] ?? 'info')) ?>"><?= htmlspecialchars((string)($item['message'] ?? '')) ?></div>
    <?php endforeach; ?>

    <header class="seller-hero">
        <div>
            <span class="seller-eyebrow">Marketplace Seller Center</span>
            <h1>Кабинет продавца</h1>
            <p>Товары, модерация, продажи, отзывы и профиль продавца в одном рабочем пространстве.</p>
        </div>
        <div class="seller-hero-actions">
            <a href="<?= htmlspecialchars(url('marketplace')) ?>">В каталог</a>
            <a href="<?= htmlspecialchars(url('marketplace/account')) ?>">Мои покупки</a>
        </div>
    </header>

    <nav class="seller-tabs" aria-label="Навигация кабинета продавца">
        <?php foreach ($nav as $key => [$label, $href]): ?>
        <a class="<?= $activeTab === $key ? 'is-active' : '' ?>" href="<?= htmlspecialchars($href) ?>"><?= htmlspecialchars($label) ?></a>
        <?php endforeach; ?>
    </nav>

    <?php if ($tab === 'dashboard'): ?>
    <div class="seller-kpis">
        <article><strong><?= (int)($stats['products_total'] ?? 0) ?></strong><span>товаров всего</span></article>
        <article><strong><?= (int)(($stats['status_counts']['published'] ?? 0)) ?></strong><span>опубликовано</span></article>
        <article><strong><?= (int)(($stats['status_counts']['pending'] ?? 0)) ?></strong><span>на модерации</span></article>
        <article><strong><?= (int)($stats['orders_total'] ?? 0) ?></strong><span>заказов</span></article>
        <article><strong><?= htmlspecialchars($money($stats['revenue'] ?? 0, $currency)) ?></strong><span>выручка</span></article>
        <article><strong><?= (float)($stats['rating_avg'] ?? 0) ?></strong><span>средний рейтинг</span></article>
    </div>

    <div class="seller-dashboard-grid">
        <section class="seller-card">
            <div class="seller-card-head"><h2>Что требует внимания</h2><a href="<?= htmlspecialchars(url('marketplace/seller/products')) ?>">К товарам</a></div>
            <div class="seller-attention">
                <?php foreach ((array)($stats['needs_attention'] ?? []) as $item): ?>
                <div class="seller-attention-item"><b><?= htmlspecialchars((string)($item['text'] ?? '')) ?></b></div>
                <?php endforeach; ?>
            </div>
        </section>
        <section class="seller-card">
            <div class="seller-card-head"><h2>Доход и активность</h2><a href="<?= htmlspecialchars(url('marketplace/seller/finance')) ?>">Финансы</a></div>
            <div class="seller-mini-grid">
                <div><strong><?= htmlspecialchars($money($stats['seller_income'] ?? 0, $currency)) ?></strong><span>доход продавца</span></div>
                <div><strong><?= (int)($stats['views_count'] ?? 0) ?></strong><span>просмотры</span></div>
                <div><strong><?= (int)($stats['downloads_count'] ?? 0) ?></strong><span>скачивания</span></div>
                <div><strong><?= (int)($stats['reviews_total'] ?? 0) ?></strong><span>отзывы</span></div>
            </div>
        </section>
    </div>

    <section class="seller-card">
        <div class="seller-card-head"><h2>Последние товары</h2><a href="<?= htmlspecialchars(url('marketplace/seller/products/create')) ?>">Добавить товар</a></div>
        <?php $recentProducts = array_slice($products, 0, 5); ?>
        <?php if (empty($recentProducts)): ?>
        <div class="seller-empty"><strong>Товаров пока нет</strong><p>Создайте первый цифровой товар или сохраните черновик.</p></div>
        <?php else: ?>
        <div class="seller-products-list seller-products-list--compact">
            <?php foreach ($recentProducts as $product): $status = (string)($product['status'] ?? 'draft'); ?>
            <article>
                <div><strong><?= htmlspecialchars((string)($product['title'] ?? 'Товар')) ?></strong><span><?= htmlspecialchars((string)($product['category'] ?? '')) ?> · <?= htmlspecialchars((string)($product['version'] ?? '')) ?></span></div>
                <em class="seller-status seller-status--<?= htmlspecialchars($statusClass($status)) ?>"><?= htmlspecialchars($statusLabels[$status] ?? $status) ?></em>
                <a href="<?= htmlspecialchars(url('marketplace/seller/products/edit/' . (int)$product['id'])) ?>">Редактировать</a>
            </article>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </section>
    <?php endif; ?>

    <?php if ($tab === 'products'): ?>
    <section class="seller-card">
        <div class="seller-card-head"><div><h2>Мои товары</h2><p>Управление карточками, черновиками и статусами публикации.</p></div><a href="<?= htmlspecialchars(url('marketplace/seller/products/create')) ?>">Новый товар</a></div>
        <?php if (empty($products)): ?>
        <div class="seller-empty"><strong>Товаров пока нет</strong><p>После создания товар появится в этом списке.</p></div>
        <?php else: ?>
        <div class="seller-products-list">
            <?php foreach ($products as $product): $status = (string)($product['status'] ?? 'draft'); ?>
            <article>
                <div class="seller-product-cover"><?php if (!empty($product['cover_image']) || !empty($product['image'])): ?><img src="<?= htmlspecialchars((string)($product['cover_image'] ?? $product['image'])) ?>" alt=""><?php else: ?><span>◇</span><?php endif; ?></div>
                <div class="seller-product-main">
                    <strong><?= htmlspecialchars((string)($product['title'] ?? 'Товар')) ?></strong>
                    <span><?= htmlspecialchars((string)($product['category'] ?? 'Без категории')) ?> · v<?= htmlspecialchars((string)($product['version'] ?? '1.0.0')) ?> · <?= htmlspecialchars($money($product['price'] ?? 0, (string)($product['currency'] ?? $currency))) ?></span>
                    <?php if (!empty($product['moderation_note'])): ?><small>Причина модерации: <?= htmlspecialchars((string)$product['moderation_note']) ?></small><?php endif; ?>
                </div>
                <em class="seller-status seller-status--<?= htmlspecialchars($statusClass($status)) ?>"><?= htmlspecialchars($statusLabels[$status] ?? $status) ?></em>
                <div class="seller-product-actions">
                    <a href="<?= htmlspecialchars(url('marketplace/seller/products/edit/' . (int)$product['id'])) ?>">Редактировать</a>
                    <a href="<?= htmlspecialchars(url('marketplace/seller/files?product_id=' . (int)$product['id'])) ?>">Файлы</a>
                    <?php if (($product['status'] ?? '') === 'published'): ?><a href="<?= htmlspecialchars((string)($product['product_url'] ?? url('marketplace'))) ?>">Открыть</a><?php endif; ?>
                    <form method="post">
                        <input type="hidden" name="_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">
                        <input type="hidden" name="_seller_action" value="set_product_status">
                        <input type="hidden" name="product_id" value="<?= (int)$product['id'] ?>">
                        <input type="hidden" name="target_status" value="<?= ($product['status'] ?? '') === 'archived' ? 'draft' : 'archived' ?>">
                        <button type="submit"><?= ($product['status'] ?? '') === 'archived' ? 'Вернуть' : 'В архив' ?></button>
                    </form>
                </div>
            </article>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </section>
    <?php endif; ?>

    <?php if ($tab === 'create' || $tab === 'edit'): $p = $currentProduct; $isEdit = $tab === 'edit'; ?>
    <section class="seller-card seller-form-card">
        <div class="seller-card-head"><div><h2><?= $isEdit ? 'Редактирование товара' : 'Новый товар' ?></h2><p>Сохраните черновик или отправьте товар в Marketplace.</p></div><a href="<?= htmlspecialchars(url('marketplace/seller/products')) ?>">К списку</a></div>
        <form class="seller-product-form" method="post">
            <input type="hidden" name="_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">
            <input type="hidden" name="_seller_action" value="save_product">
            <input type="hidden" name="product_id" value="<?= (int)($p['id'] ?? 0) ?>">
            <div class="seller-form-grid">
                <label>Название товара<input name="title" value="<?= htmlspecialchars((string)($p['title'] ?? '')) ?>" required></label>
                <label>Категория<select name="category">
                    <?php foreach ($categories as $category): $name = (string)($category['name'] ?? 'Категория'); ?>
                    <option value="<?= htmlspecialchars($name) ?>" <?= ((string)($p['category'] ?? '') === $name) ? 'selected' : '' ?>><?= htmlspecialchars($name) ?></option>
                    <?php endforeach; ?>
                    <option value="Без категории">Без категории</option>
                </select></label>
                <label>Цена<input type="number" step="0.01" min="0" name="price" value="<?= htmlspecialchars((string)($p['price'] ?? '0')) ?>"></label>
                <label>Скидка, %<input type="number" step="1" min="0" max="99" name="discount_percent" value="<?= (int)($p['discount_percent'] ?? 0) ?>"></label>
                <label>Обложка / URL изображения<input name="cover_image" value="<?= htmlspecialchars((string)($p['cover_image'] ?? $p['image'] ?? '')) ?>" placeholder="/uploads/marketplace/cover.jpg"></label>
            </div>
            <?php $isPhysicalProduct = ($p['product_type'] ?? 'digital') === 'physical'; ?>
            <div class="seller-form-grid" data-digital-fields <?= $isPhysicalProduct ? 'hidden' : '' ?>>
                <label>Версия<input name="version" value="<?= htmlspecialchars((string)($p['version'] ?? '1.0.0')) ?>"></label>
                <label>Совместимость<input name="compatibility" value="<?= htmlspecialchars((string)($p['compatibility'] ?? 'Enix Platform')) ?>"></label>
                <label>Лицензия<input name="license" value="<?= htmlspecialchars((string)($p['license'] ?? 'Standard')) ?>"></label>
            </div>
            <?php require dirname(__DIR__, 2) . '/default/marketplace/_physical_fields.php'; ?>
            <label>Краткое описание<input name="short_description" value="<?= htmlspecialchars((string)($p['short_description'] ?? '')) ?>" maxlength="500"></label>
            <label>Полное описание<textarea name="description" rows="9"><?= htmlspecialchars((string)($p['description'] ?? '')) ?></textarea></label>
            <details class="seller-seo"><summary>SEO-настройки</summary><div class="seller-form-grid">
                <label>Meta title<input name="meta_title" value="<?= htmlspecialchars((string)($p['meta_title'] ?? '')) ?>"></label>
                <label>Meta description<input name="meta_description" value="<?= htmlspecialchars((string)($p['meta_description'] ?? '')) ?>"></label>
                <label>Keywords<input name="meta_keywords" value="<?= htmlspecialchars((string)($p['meta_keywords'] ?? '')) ?>"></label>
            </div></details>
            <?php if (!empty($p['moderation_note'])): ?><div class="seller-warning"><strong>Комментарий модерации:</strong> <?= htmlspecialchars((string)$p['moderation_note']) ?></div><?php endif; ?>
            <div class="seller-form-actions">
                <button type="submit" name="_seller_submit" value="draft">Сохранить черновик</button>
                <button type="submit" name="_seller_submit" value="submit">Отправить в Marketplace</button>
            </div>
        </form>
    </section>
    <?php endif; ?>


    <?php if ($tab === 'files'): ?>
    <?php
        $activeProduct = null;
        if ($selectedProductId <= 0 && !empty($products)) { $selectedProductId = (int)($products[0]['id'] ?? 0); }
        foreach ($products as $product) { if ((int)($product['id'] ?? 0) === $selectedProductId) { $activeProduct = $product; break; } }
        $activeFiles = $selectedProductId > 0 ? (array)($fileMap[$selectedProductId] ?? []) : [];
        $activeImages = $selectedProductId > 0 ? (array)($imageMap[$selectedProductId] ?? []) : [];
        $activeVersions = $selectedProductId > 0 ? (array)($versionMap[$selectedProductId] ?? []) : [];
        $fmtBytes = static function($bytes): string { $bytes = (int)$bytes; if ($bytes >= 1073741824) return round($bytes/1073741824, 2).' ГБ'; if ($bytes >= 1048576) return round($bytes/1048576, 2).' МБ'; if ($bytes >= 1024) return round($bytes/1024, 1).' КБ'; return $bytes.' Б'; };
    ?>
    <section class="seller-card">
        <div class="seller-card-head"><div><h2>Файлы, галерея и версии</h2><p>Загрузка ZIP/документации, проверка архивов, изображения товара и changelog версий.</p></div><a href="<?= htmlspecialchars(url('marketplace/seller/products')) ?>">К товарам</a></div>
        <?php if (empty($products)): ?>
        <div class="seller-empty"><strong>Сначала создайте товар</strong><p>Файлы и версии привязываются к уже созданной карточке товара.</p><a href="<?= htmlspecialchars(url('marketplace/seller/products/create')) ?>">Создать товар</a></div>
        <?php else: ?>
        <div class="seller-file-product-switch">
            <?php foreach ($products as $product): ?>
            <a class="<?= (int)$product['id'] === $selectedProductId ? 'is-active' : '' ?>" href="<?= htmlspecialchars(url('marketplace/seller/files?product_id=' . (int)$product['id'])) ?>"><?= htmlspecialchars((string)($product['title'] ?? 'Товар')) ?></a>
            <?php endforeach; ?>
        </div>
        <?php if ($activeProduct): ?>
        <div class="seller-files-grid">
            <section class="seller-subcard seller-form-card">
                <h3>Загрузить файл товара</h3>
                <p>Для модулей и шаблонов лучше загружать ZIP. Архив проверяется на защищённые пути и опасные файлы.</p>
                <form class="seller-product-form" method="post" enctype="multipart/form-data">
                    <input type="hidden" name="_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">
                    <input type="hidden" name="_seller_action" value="upload_product_file">
                    <input type="hidden" name="product_id" value="<?= (int)$selectedProductId ?>">
                    <div class="seller-form-grid">
                        <label>Название файла<input name="file_title" placeholder="Основной пакет, документация, демо"></label>
                        <label>Версия<input name="file_version" value="<?= htmlspecialchars((string)($activeProduct['version'] ?? '1.0.0')) ?>"></label>
                    </div>
                    <label>Changelog / что изменилось<textarea name="file_changelog" rows="4" placeholder="Добавлено, исправлено, совместимость..."></textarea></label>
                    <label>Файл<input type="file" name="product_file" required></label>
                    <label class="seller-check"><input type="checkbox" name="is_primary" value="1" checked> Сделать основным файлом товара</label>
                    <div class="seller-hint">Лимит: <?= (int)($uploadLimits['max_mb'] ?? 128) ?> МБ. Разрешены: <?= htmlspecialchars(implode(', ', (array)($uploadLimits['allowed_ext'] ?? []))) ?>.</div>
                    <div class="seller-form-actions"><button type="submit">Загрузить и проверить</button></div>
                </form>
            </section>
            <section class="seller-subcard seller-form-card">
                <h3>Изображение товара</h3>
                <p>Добавьте обложку или скриншоты. Можно загрузить файл или указать путь/URL.</p>
                <form class="seller-product-form" method="post" enctype="multipart/form-data">
                    <input type="hidden" name="_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">
                    <input type="hidden" name="_seller_action" value="save_product_image">
                    <input type="hidden" name="product_id" value="<?= (int)$selectedProductId ?>">
                    <label>Загрузить изображение<input type="file" name="product_image" accept="image/png,image/jpeg,image/webp,image/gif"></label>
                    <label>Или путь/URL<input name="image_path" placeholder="/uploads/marketplace/image.webp"></label>
                    <div class="seller-form-grid">
                        <label>Название<input name="image_title" placeholder="Скриншот главной"></label>
                        <label>Описание<input name="image_description" placeholder="Краткое описание изображения"></label>
                    </div>
                    <label class="seller-check"><input type="checkbox" name="is_cover" value="1"> Сделать обложкой товара</label>
                    <div class="seller-form-actions"><button type="submit">Добавить изображение</button></div>
                </form>
            </section>
        </div>
        <section class="seller-subcard">
            <div class="seller-card-head"><div><h3>Файлы товара</h3><p>Загруженные пакеты, документация и результаты проверки архивов.</p></div></div>
            <?php if (empty($activeFiles)): ?><div class="seller-empty"><strong>Файлы ещё не загружены</strong><p>Без файла покупатель не сможет скачать цифровой товар.</p></div><?php else: ?>
            <div class="seller-file-list">
                <?php foreach ($activeFiles as $file): $fileId=(int)($file['id'] ?? 0); $check=(array)($fileChecks[$fileId] ?? []); ?>
                <article>
                    <div><strong><?= htmlspecialchars((string)($file['title'] ?? $file['file_name'] ?? 'Файл')) ?></strong><span>v<?= htmlspecialchars((string)($file['version'] ?? '')) ?> · <?= htmlspecialchars($fmtBytes($file['file_size'] ?? 0)) ?> · <?= htmlspecialchars((string)($file['file_name'] ?? '')) ?></span></div>
                    <em class="seller-status <?= !empty($check['blocked']) ? 'seller-status--rejected' : (!empty($check['warnings']) ? 'seller-status--pending' : 'seller-status--published') ?>"><?= !empty($check['blocked']) ? 'Отклонён' : (!empty($check['warnings']) ? 'Есть предупреждения' : 'Проверен') ?></em>
                    <form method="post" onsubmit="return confirm('Удалить файл товара?');">
                        <input type="hidden" name="_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">
                        <input type="hidden" name="_seller_action" value="delete_product_file">
                        <input type="hidden" name="file_id" value="<?= $fileId ?>">
                        <button type="submit">Удалить</button>
                    </form>
                    <?php if (!empty($check['checksum_sha256']) || !empty($check['warnings'])): ?>
                    <details><summary>Отчёт проверки</summary>
                        <?php if (!empty($check['checksum_sha256'])): ?><code>SHA256: <?= htmlspecialchars((string)$check['checksum_sha256']) ?></code><?php endif; ?>
                        <?php if (!empty($check['warnings'])): ?><ul><?php foreach ((array)$check['warnings'] as $w): ?><li><?= htmlspecialchars((string)$w) ?></li><?php endforeach; ?></ul><?php endif; ?>
                    </details>
                    <?php endif; ?>
                </article>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
        </section>
        <section class="seller-files-grid">
            <div class="seller-subcard"><h3>Галерея</h3>
                <?php if (empty($activeImages)): ?><div class="seller-empty"><strong>Изображений пока нет</strong><p>Добавьте обложку и скриншоты товара.</p></div><?php else: ?>
                <div class="seller-image-grid"><?php foreach ($activeImages as $image): ?><article><img src="<?= htmlspecialchars((string)($image['image_path'] ?? '')) ?>" alt=""><span><?= !empty($image['is_cover']) ? 'Обложка' : 'Изображение' ?></span><form method="post"><input type="hidden" name="_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>"><input type="hidden" name="_seller_action" value="delete_product_image"><input type="hidden" name="image_id" value="<?= (int)($image['id'] ?? 0) ?>"><button type="submit">Удалить</button></form></article><?php endforeach; ?></div>
                <?php endif; ?>
            </div>
            <div class="seller-subcard"><h3>Версии</h3>
                <?php if (empty($activeVersions)): ?><div class="seller-empty"><strong>Версий пока нет</strong><p>Версия появится после загрузки первого файла.</p></div><?php else: ?>
                <div class="seller-version-list"><?php foreach ($activeVersions as $ver): ?><form method="post"><input type="hidden" name="_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>"><input type="hidden" name="_seller_action" value="update_product_version"><input type="hidden" name="version_id" value="<?= (int)($ver['id'] ?? 0) ?>"><div class="seller-form-grid"><label>Версия<input name="version_name" value="<?= htmlspecialchars((string)($ver['version'] ?? '')) ?>"></label><label>Статус<select name="version_status"><?php foreach (['draft'=>'Черновик','published'=>'Опубликована','archived'=>'Архив'] as $k=>$v): ?><option value="<?= $k ?>" <?= (string)($ver['status'] ?? '') === $k ? 'selected' : '' ?>><?= $v ?></option><?php endforeach; ?></select></label></div><label>Changelog<textarea name="version_changelog" rows="3"><?= htmlspecialchars((string)($ver['changelog'] ?? '')) ?></textarea></label><button type="submit">Сохранить версию</button></form><?php endforeach; ?></div>
                <?php endif; ?>
            </div>
        </section>
        <?php endif; ?>
        <?php endif; ?>
    </section>
    <?php endif; ?>

    <?php if ($tab === 'orders'): ?>
    <section class="seller-card"><div class="seller-card-head"><div><h2>Заказы</h2><p>Заказы по вашим товарам, доход продавца и статусы оплаты.</p></div></div>
        <?php if (empty($orders)): ?><div class="seller-empty"><strong>Заказов пока нет</strong><p>Первые продажи появятся здесь.</p></div><?php else: ?>
        <div class="seller-order-list seller-order-list--pro">
            <?php foreach ($orders as $order): ?>
            <article>
                <div><strong><?= htmlspecialchars((string)($order['order_code'] ?? ('#' . (int)$order['id']))) ?></strong><span><?= htmlspecialchars($productTitleById[(int)($order['product_id'] ?? 0)] ?? 'Товар') ?> · <?= htmlspecialchars((string)($order['customer_name'] ?? $order['customer_email'] ?? 'Покупатель')) ?></span></div>
                <em class="seller-status seller-status--<?= htmlspecialchars($statusClass((string)($order['status'] ?? ''))) ?>"><?= htmlspecialchars((string)($order['status'] ?? '')) ?></em>
                <b><?= htmlspecialchars($money($order['amount'] ?? 0, (string)($order['currency'] ?? $currency))) ?></b>
                <small>Доход: <?= htmlspecialchars($money($order['author_amount'] ?? 0, (string)($order['currency'] ?? $currency))) ?> · скачиваний: <?= (int)($order['download_count'] ?? 0) ?>/<?= (int)($order['download_limit'] ?? 0) ?></small>
                <a href="<?= htmlspecialchars(url('marketplace/seller/orders/' . (int)$order['id'])) ?>">Открыть заказ</a>
            </article>
            <?php endforeach; ?>
        </div><?php endif; ?>
    </section>
    <?php endif; ?>

    <?php if ($tab === 'order_detail' && !empty($selectedOrder)): ?>
    <?php $fulfillment = is_array($marketplace_selected_fulfillment ?? null) ? $marketplace_selected_fulfillment : []; ?>
    <section class="seller-card seller-order-detail"><div class="seller-card-head"><div><h2>Заказ <?= htmlspecialchars((string)($selectedOrder['order_code'] ?? ('#' . (int)$selectedOrder['id']))) ?></h2><p>Подробности заказа, события и управление выдачей.</p></div><a href="<?= htmlspecialchars(url('marketplace/seller/orders')) ?>">Назад к заказам</a></div>
        <div class="seller-mini-grid seller-mini-grid--wide">
            <div><strong><?= htmlspecialchars((string)($selectedOrder['status'] ?? '')) ?></strong><span>статус заказа</span></div>
            <div><strong><?= htmlspecialchars($money($selectedOrder['amount'] ?? 0, (string)($selectedOrder['currency'] ?? $currency))) ?></strong><span>сумма заказа</span></div>
            <div><strong><?= htmlspecialchars($money($selectedOrder['author_amount'] ?? 0, (string)($selectedOrder['currency'] ?? $currency))) ?></strong><span>доход продавца</span></div>
            <?php if (!$fulfillment): ?><div><strong><?= (int)($selectedOrder['download_count'] ?? 0) ?>/<?= (int)($selectedOrder['download_limit'] ?? 0) ?></strong><span>скачивания</span></div><?php endif; ?>
        </div>
        <div class="seller-detail-grid">
            <div class="seller-subcard"><h3>Покупатель</h3><p><?= htmlspecialchars((string)($selectedOrder['customer_name'] ?? '')) ?></p><code><?= htmlspecialchars((string)($selectedOrder['customer_email'] ?? '')) ?></code><p>Создан: <?= htmlspecialchars((string)($selectedOrder['created_at'] ?? '')) ?></p><p>Оплачен: <?= htmlspecialchars((string)($selectedOrder['paid_at'] ?? '—')) ?></p></div>
            <?php if ($fulfillment): ?>
            <?php require dirname(__DIR__, 2) . '/default/marketplace/_seller_fulfillment.php'; ?>
            <?php else: ?>
            <div class="seller-subcard"><h3>Доступ</h3><p>Токен скачивания скрыт, но продавец может обновить ссылку или выдать ручной доступ.</p><form method="post" class="seller-product-actions"><input type="hidden" name="_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>"><input type="hidden" name="_seller_action" value="update_order_access"><input type="hidden" name="order_id" value="<?= (int)$selectedOrder['id'] ?>"><button name="access_mode" value="regenerate_token" type="submit">Обновить ссылку</button><button name="access_mode" value="manual_access" type="submit">Выдать ручной доступ</button></form></div>
            <?php endif; ?>
        </div>
        <div class="seller-detail-grid">
            <?php if (!$fulfillment): ?><div class="seller-subcard"><h3>Товары заказа</h3><?php if (empty($selectedOrderItems)): ?><p>Состав заказа не найден.</p><?php else: ?><div class="seller-timeline"><?php foreach ($selectedOrderItems as $item): ?><article><b><?= htmlspecialchars((string)($item['product_title'] ?? 'Товар')) ?></b><span><?= htmlspecialchars((string)($item['version'] ?? '')) ?> · <?= htmlspecialchars($money($item['price'] ?? 0, (string)($item['currency'] ?? $currency))) ?></span></article><?php endforeach; ?></div><?php endif; ?></div><?php endif; ?>
            <div class="seller-subcard"><h3>Платёжные события</h3><?php if (empty($selectedOrderPayments)): ?><p>Платёжных событий нет.</p><?php else: ?><div class="seller-timeline"><?php foreach ($selectedOrderPayments as $pay): ?><article><b><?= htmlspecialchars((string)($pay['payment_system'] ?? 'payment')) ?> · <?= htmlspecialchars((string)($pay['status'] ?? '')) ?></b><span><?= htmlspecialchars((string)($pay['created_at'] ?? '')) ?></span></article><?php endforeach; ?></div><?php endif; ?></div>
        </div>
        <div class="seller-detail-grid">
            <div class="seller-subcard"><h3>История событий</h3><?php if (empty($selectedOrderEvents)): ?><p>Событий пока нет.</p><?php else: ?><div class="seller-timeline"><?php foreach ($selectedOrderEvents as $event): ?><article><b><?= htmlspecialchars((string)($event['event_key'] ?? 'event')) ?></b><span><?= htmlspecialchars((string)($event['message'] ?? '')) ?> · <?= htmlspecialchars((string)($event['created_at'] ?? '')) ?></span></article><?php endforeach; ?></div><?php endif; ?></div>
            <?php if (!$fulfillment): ?><div class="seller-subcard"><h3>Скачивания</h3><?php if (empty($selectedOrderDownloads)): ?><p>Скачиваний по заказу нет.</p><?php else: ?><div class="seller-timeline"><?php foreach ($selectedOrderDownloads as $dl): ?><article><b><?= htmlspecialchars((string)($dl['status'] ?? '')) ?></b><span>Файл #<?= (int)($dl['file_id'] ?? 0) ?> · <?= htmlspecialchars((string)($dl['created_at'] ?? '')) ?></span><?php if (!empty($dl['error_message'])): ?><small><?= htmlspecialchars((string)$dl['error_message']) ?></small><?php endif; ?></article><?php endforeach; ?></div><?php endif; ?></div><?php endif; ?>
        </div>
    </section>
    <?php endif; ?>

    <?php if ($tab === 'reviews'): ?>
    <section class="seller-card"><div class="seller-card-head"><div><h2>Отзывы</h2><p>Отзывы покупателей по вашим товарам. На каждый отзыв можно дать официальный ответ продавца.</p></div></div>
        <?php if (empty($reviews)): ?><div class="seller-empty"><strong>Отзывов пока нет</strong><p>Отзывы появятся после покупок и модерации.</p></div><?php else: ?>
        <div class="seller-review-list">
            <?php foreach ($reviews as $review): ?>
            <article><div><strong><?= htmlspecialchars($productTitleById[(int)($review['product_id'] ?? 0)] ?? 'Товар') ?></strong><span><?= str_repeat('★', max(1, min(5, (int)($review['rating'] ?? 5)))) ?> · <?= htmlspecialchars((string)($review['user_name'] ?? 'Покупатель')) ?></span></div><p><?= htmlspecialchars((string)($review['body'] ?? '')) ?></p><?php if (!empty($review['seller_reply'])): ?><p class="seller-reply">Ответ продавца: <?= htmlspecialchars((string)$review['seller_reply']) ?></p><?php endif; ?><em><?= htmlspecialchars((string)($review['status'] ?? '')) ?></em><a href="<?= htmlspecialchars(url('marketplace/seller/reviews/' . (int)$review['id'])) ?>">Ответить</a></article>
            <?php endforeach; ?>
        </div><?php endif; ?>
    </section>
    <?php endif; ?>

    <?php if ($tab === 'review_detail' && !empty($selectedReview)): ?>
    <section class="seller-card"><div class="seller-card-head"><div><h2>Ответ на отзыв</h2><p><?= htmlspecialchars($productTitleById[(int)($selectedReview['product_id'] ?? 0)] ?? 'Товар') ?> · <?= str_repeat('★', max(1, min(5, (int)($selectedReview['rating'] ?? 5)))) ?></p></div><a href="<?= htmlspecialchars(url('marketplace/seller/reviews')) ?>">Назад к отзывам</a></div>
        <div class="seller-subcard"><h3><?= htmlspecialchars((string)($selectedReview['title'] ?? 'Отзыв покупателя')) ?></h3><p><?= htmlspecialchars((string)($selectedReview['body'] ?? '')) ?></p><span><?= htmlspecialchars((string)($selectedReview['user_name'] ?? 'Покупатель')) ?> · <?= htmlspecialchars((string)($selectedReview['created_at'] ?? '')) ?></span></div>
        <form class="seller-product-form" method="post"><input type="hidden" name="_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>"><input type="hidden" name="_seller_action" value="answer_review"><input type="hidden" name="review_id" value="<?= (int)$selectedReview['id'] ?>"><label>Ответ продавца<textarea name="seller_reply" rows="6" required><?= htmlspecialchars((string)($selectedReview['seller_reply'] ?? '')) ?></textarea></label><div class="seller-form-actions"><button type="submit">Сохранить ответ</button></div></form>
    </section>
    <?php endif; ?>

    <?php if ($tab === 'support'): ?>
    <section class="seller-card"><div class="seller-card-head"><div><h2>Вопросы покупателей</h2><p>Базовый центр поддержки продавца: вопросы по товарам и заказам.</p></div></div>
        <?php if (empty($questions)): ?><div class="seller-empty"><strong>Вопросов пока нет</strong><p>Покупатели смогут обращаться по товарам, и вопросы появятся здесь.</p></div><?php else: ?>
        <div class="seller-review-list">
            <?php foreach ($questions as $question): ?>
            <article><div><strong><?= htmlspecialchars($productTitleById[(int)($question['product_id'] ?? 0)] ?? 'Товар') ?></strong><span><?= htmlspecialchars((string)($question['user_name'] ?? 'Покупатель')) ?> · <?= htmlspecialchars((string)($question['created_at'] ?? '')) ?></span></div><p><?= htmlspecialchars((string)($question['subject'] ?? $question['message'] ?? '')) ?></p><em><?= htmlspecialchars((string)($question['status'] ?? 'open')) ?></em><a href="<?= htmlspecialchars(url('marketplace/seller/questions/' . (int)$question['id'])) ?>">Открыть</a></article>
            <?php endforeach; ?>
        </div><?php endif; ?>
    </section>
    <?php endif; ?>

    <?php if ($tab === 'question_detail' && !empty($selectedQuestion)): ?>
    <section class="seller-card"><div class="seller-card-head"><div><h2>Вопрос покупателя</h2><p><?= htmlspecialchars($productTitleById[(int)($selectedQuestion['product_id'] ?? 0)] ?? 'Товар') ?></p></div><a href="<?= htmlspecialchars(url('marketplace/seller/support')) ?>">Назад к поддержке</a></div>
        <div class="seller-subcard"><h3><?= htmlspecialchars((string)($selectedQuestion['subject'] ?? 'Вопрос')) ?></h3><p><?= htmlspecialchars((string)($selectedQuestion['message'] ?? '')) ?></p><span><?= htmlspecialchars((string)($selectedQuestion['user_name'] ?? 'Покупатель')) ?> · <?= htmlspecialchars((string)($selectedQuestion['created_at'] ?? '')) ?></span></div>
        <form class="seller-product-form" method="post"><input type="hidden" name="_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>"><input type="hidden" name="_seller_action" value="answer_question"><input type="hidden" name="question_id" value="<?= (int)$selectedQuestion['id'] ?>"><label>Ответ покупателю<textarea name="answer" rows="6"><?= htmlspecialchars((string)($selectedQuestion['answer'] ?? '')) ?></textarea></label><label>Статус<select name="question_status"><?php foreach (['open'=>'Открыт','answered'=>'Отвечен','closed'=>'Закрыт'] as $k=>$v): ?><option value="<?= $k ?>" <?= (string)($selectedQuestion['status'] ?? '') === $k ? 'selected' : '' ?>><?= $v ?></option><?php endforeach; ?></select></label><div class="seller-form-actions"><button type="submit">Сохранить ответ</button></div></form>
    </section>
    <?php endif; ?>

    <?php if ($tab === 'finance'): ?>
    <section class="seller-card seller-finance-panel">
        <div class="seller-card-head"><div><h2>Финансы и выплаты</h2><p>Баланс продавца, комиссия площадки, история заявок и ручная заявка на выплату.</p></div><a href="<?= htmlspecialchars(url('marketplace/seller/orders')) ?>">К заказам</a></div>
        <div class="seller-mini-grid seller-mini-grid--wide seller-finance-grid">
            <div><strong><?= htmlspecialchars($money($finance['gross_revenue'] ?? 0, (string)($finance['currency'] ?? $currency))) ?></strong><span>выручка оплаченных заказов</span></div>
            <div><strong><?= htmlspecialchars($money($finance['commission_total'] ?? 0, (string)($finance['currency'] ?? $currency))) ?></strong><span>комиссия площадки <?= htmlspecialchars((string)($finance['commission_percent'] ?? 0)) ?>%</span></div>
            <div><strong><?= htmlspecialchars($money($finance['seller_net'] ?? 0, (string)($finance['currency'] ?? $currency))) ?></strong><span>начислено продавцу</span></div>
            <div><strong><?= htmlspecialchars($money($finance['available'] ?? 0, (string)($finance['currency'] ?? $currency))) ?></strong><span>доступно к выплате</span></div>
        </div>
        <div class="seller-detail-grid">
            <div class="seller-subcard seller-form-card">
                <h3>Запросить выплату</h3>
                <p>Заявка создаётся вручную и отправляется администратору Marketplace. Минимальная сумма: <?= htmlspecialchars($money($finance['min_payout'] ?? 0, (string)($finance['currency'] ?? $currency))) ?>.</p>
                <?php if (empty($finance['can_request_payout'])): ?>
                    <div class="seller-hint">Сейчас выплата недоступна: доступный баланс ниже минимальной суммы или уже есть ожидающие выплаты.</div>
                <?php endif; ?>
                <form class="seller-product-form" method="post">
                    <input type="hidden" name="_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">
                    <input type="hidden" name="_seller_action" value="request_payout">
                    <div class="seller-form-grid">
                        <label>Сумма<input type="number" step="0.01" min="0" max="<?= htmlspecialchars((string)($finance['available'] ?? 0)) ?>" name="amount" value="<?= htmlspecialchars((string)($finance['available'] ?? 0)) ?>"></label>
                        <label>Способ выплаты<select name="payout_method"><option value="manual">Ручная выплата</option><option value="bank">Банковский перевод</option><option value="card">Карта</option><option value="crypto">Crypto/USDT</option><option value="other">Другое</option></select></label>
                    </div>
                    <label>Реквизиты / комментарий для администратора<textarea name="payout_details" rows="4" placeholder="Куда и каким способом перечислить выплату" required></textarea></label>
                    <label>Комментарий продавца<input name="seller_comment" placeholder="Например: выплата за текущий месяц"></label>
                    <div class="seller-form-actions"><button type="submit" <?= empty($finance['can_request_payout']) ? 'disabled' : '' ?>>Создать заявку</button></div>
                </form>
            </div>
            <div class="seller-subcard">
                <h3>Сводка</h3>
                <div class="seller-mini-grid">
                    <div><strong><?= (int)($finance['paid_orders'] ?? 0) ?></strong><span>оплаченных заказов</span></div>
                    <div><strong><?= htmlspecialchars($money($finance['paid_out'] ?? 0, (string)($finance['currency'] ?? $currency))) ?></strong><span>уже выплачено</span></div>
                    <div><strong><?= htmlspecialchars($money($finance['pending_payouts'] ?? 0, (string)($finance['currency'] ?? $currency))) ?></strong><span>ожидает выплаты</span></div>
                    <div><strong><?= htmlspecialchars($money($finance['refunded'] ?? 0, (string)($finance['currency'] ?? $currency))) ?></strong><span>возвраты</span></div>
                </div>
                <h3>Последние месяцы</h3>
                <?php if (empty($finance['monthly'])): ?><p>Оплаченных начислений пока нет.</p><?php else: ?>
                <div class="seller-timeline seller-finance-months"><?php foreach ((array)$finance['monthly'] as $month => $amount): ?><article><b><?= htmlspecialchars((string)$month) ?></b><span><?= htmlspecialchars($money($amount, (string)($finance['currency'] ?? $currency))) ?></span></article><?php endforeach; ?></div>
                <?php endif; ?>
            </div>
        </div>
    </section>
    <section class="seller-card">
        <div class="seller-card-head"><div><h2>История выплат</h2><p>Только последние заявки продавца. Обработка выплаты выполняется администратором.</p></div></div>
        <?php if (empty($payouts)): ?>
        <div class="seller-empty"><strong>Заявок пока нет</strong><p>Когда появится доступный баланс, здесь можно будет запросить выплату.</p></div>
        <?php else: ?>
        <div class="seller-payout-list">
            <?php foreach ($payouts as $payout): $status = (string)($payout['status'] ?? 'pending'); ?>
            <article>
                <div><strong><?= htmlspecialchars($money($payout['amount'] ?? 0, (string)($payout['currency'] ?? $currency))) ?></strong><span><?= htmlspecialchars((string)($payout['requested_at'] ?? '')) ?> · <?= htmlspecialchars((string)($payout['payout_method'] ?? 'manual')) ?></span></div>
                <em class="seller-status seller-status--<?= htmlspecialchars($statusClass($status)) ?>"><?= htmlspecialchars($status) ?></em>
                <p><?= htmlspecialchars((string)($payout['seller_comment'] ?? $payout['payout_details'] ?? '')) ?></p>
                <?php if ($status === 'pending'): ?><form method="post"><input type="hidden" name="_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>"><input type="hidden" name="_seller_action" value="cancel_payout"><input type="hidden" name="payout_id" value="<?= (int)$payout['id'] ?>"><button type="submit">Отменить</button></form><?php endif; ?>
            </article>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </section>
    <?php endif; ?>


    <?php if ($tab === 'coupons'): ?>
    <section class="seller-card seller-pro-panel">
        <div class="seller-card-head"><div><h2>Купоны и скидки</h2><p>Промокоды продавца для всех товаров или конкретной карточки. На следующих этапах они будут подключаться к корзине и checkout.</p></div></div>
        <div class="seller-detail-grid">
            <div class="seller-subcard seller-form-card">
                <h3>Создать купон</h3>
                <form class="seller-product-form" method="post">
                    <input type="hidden" name="_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">
                    <input type="hidden" name="_seller_action" value="save_coupon">
                    <div class="seller-form-grid">
                        <label>Код купона<input name="code" placeholder="SUMMER20" required></label>
                        <label>Название<input name="title" placeholder="Летняя скидка"></label>
                        <label>Товар<select name="product_id"><option value="0">Все мои товары</option><?php foreach ($products as $product): ?><option value="<?= (int)$product['id'] ?>"><?= htmlspecialchars((string)($product['title'] ?? 'Товар')) ?></option><?php endforeach; ?></select></label>
                        <label>Тип скидки<select name="discount_type"><option value="percent">Процент</option><option value="fixed">Фиксированная сумма</option></select></label>
                        <label>Размер скидки<input type="number" step="0.01" min="0" name="discount_value" required></label>
                        <label>Лимит использований<input type="number" min="0" name="usage_limit" placeholder="0 — без лимита"></label>
                        <label>Начало<input type="datetime-local" name="starts_at"></label>
                        <label>Окончание<input type="datetime-local" name="ends_at"></label>
                    </div>
                    <label class="seller-check"><input type="checkbox" name="is_active" value="1" checked> Купон активен</label>
                    <div class="seller-form-actions"><button type="submit">Сохранить купон</button></div>
                </form>
            </div>
            <div class="seller-subcard">
                <h3>Список купонов</h3>
                <?php if (empty($coupons)): ?><p>Купонов пока нет.</p><?php else: ?>
                <div class="seller-coupon-list">
                    <?php foreach ($coupons as $coupon): $couponStatus=(string)($coupon['status'] ?? 'disabled'); ?>
                    <article>
                        <div><strong><?= htmlspecialchars((string)($coupon['code'] ?? '')) ?></strong><span><?= htmlspecialchars((string)($coupon['title'] ?? '')) ?> · <?= htmlspecialchars((string)($coupon['discount_type'] ?? 'percent')) ?> <?= htmlspecialchars((string)($coupon['discount_value'] ?? 0)) ?></span></div>
                        <em class="seller-status seller-status--<?= htmlspecialchars($statusClass($couponStatus)) ?>"><?= $couponStatus === 'active' ? 'Активен' : 'Выключен' ?></em>
                        <form method="post"><input type="hidden" name="_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>"><input type="hidden" name="_seller_action" value="toggle_coupon"><input type="hidden" name="coupon_id" value="<?= (int)$coupon['id'] ?>"><input type="hidden" name="target_status" value="<?= $couponStatus === 'active' ? 'disabled' : 'active' ?>"><button type="submit"><?= $couponStatus === 'active' ? 'Выключить' : 'Включить' ?></button></form>
                        <form method="post" onsubmit="return confirm('Удалить купон?')"><input type="hidden" name="_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>"><input type="hidden" name="_seller_action" value="delete_coupon"><input type="hidden" name="coupon_id" value="<?= (int)$coupon['id'] ?>"><button type="submit">Удалить</button></form>
                    </article>
                    <?php endforeach; ?>
                </div><?php endif; ?>
            </div>
        </div>
    </section>
    <?php endif; ?>

    <?php if ($tab === 'bundles'): ?>
    <section class="seller-card seller-pro-panel">
        <div class="seller-card-head"><div><h2>Наборы товаров</h2><p>Bundle-наборы позволяют объединять несколько решений продавца и продавать их одной карточкой или спецпредложением.</p></div></div>
        <div class="seller-detail-grid">
            <div class="seller-subcard seller-form-card">
                <h3>Создать набор</h3>
                <form class="seller-product-form" method="post">
                    <input type="hidden" name="_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">
                    <input type="hidden" name="_seller_action" value="save_bundle">
                    <div class="seller-form-grid">
                        <label>Название набора<input name="title" required></label>
                        <label>Slug<input name="slug" placeholder="auto"></label>
                        <label>Цена набора<input type="number" min="0" step="0.01" name="bundle_price" required></label>
                        <label class="seller-check"><input type="checkbox" name="is_active" value="1"> Опубликовать набор</label>
                    </div>
                    <label>Описание<textarea name="description" rows="4"></textarea></label>
                    <div class="seller-product-picker"><strong>Товары в наборе</strong><?php foreach ($products as $product): ?><label class="seller-check"><input type="checkbox" name="product_ids[]" value="<?= (int)$product['id'] ?>"> <?= htmlspecialchars((string)($product['title'] ?? 'Товар')) ?></label><?php endforeach; ?></div>
                    <div class="seller-form-actions"><button type="submit">Сохранить набор</button></div>
                </form>
            </div>
            <div class="seller-subcard">
                <h3>Мои наборы</h3>
                <?php if (empty($bundles)): ?><p>Наборов пока нет.</p><?php else: ?>
                <div class="seller-bundle-list">
                    <?php foreach ($bundles as $bundle): $bundleStatus=(string)($bundle['status'] ?? 'draft'); ?>
                    <article>
                        <div><strong><?= htmlspecialchars((string)($bundle['title'] ?? 'Набор')) ?></strong><span><?= htmlspecialchars($money($bundle['bundle_price'] ?? 0, (string)($bundle['currency'] ?? $currency))) ?></span><p><?php foreach ((array)($bundle['items'] ?? []) as $item): ?><b><?= htmlspecialchars((string)($item['product_title'] ?? 'Товар')) ?></b> <?php endforeach; ?></p></div>
                        <em class="seller-status seller-status--<?= htmlspecialchars($statusClass($bundleStatus)) ?>"><?= $bundleStatus === 'active' ? 'Активен' : 'Черновик' ?></em>
                        <form method="post"><input type="hidden" name="_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>"><input type="hidden" name="_seller_action" value="toggle_bundle"><input type="hidden" name="bundle_id" value="<?= (int)$bundle['id'] ?>"><input type="hidden" name="target_status" value="<?= $bundleStatus === 'active' ? 'draft' : 'active' ?>"><button type="submit"><?= $bundleStatus === 'active' ? 'Скрыть' : 'Активировать' ?></button></form>
                        <form method="post" onsubmit="return confirm('Удалить набор?')"><input type="hidden" name="_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>"><input type="hidden" name="_seller_action" value="delete_bundle"><input type="hidden" name="bundle_id" value="<?= (int)$bundle['id'] ?>"><button type="submit">Удалить</button></form>
                    </article>
                    <?php endforeach; ?>
                </div><?php endif; ?>
            </div>
        </div>
    </section>
    <?php endif; ?>

    <?php if ($tab === 'storefront'): ?>
    <section class="seller-card seller-pro-panel">
        <div class="seller-card-head"><div><h2>Публичная витрина продавца</h2><p>Оформление публичной страницы автора Marketplace с товарами, описанием, контактами и политикой поддержки.</p></div><?php if ($publicStorefrontUrl !== ''): ?><a href="<?= htmlspecialchars($publicStorefrontUrl) ?>" target="_blank" rel="noopener">Открыть витрину</a><?php endif; ?></div>
        <form class="seller-product-form" method="post">
            <input type="hidden" name="_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">
            <input type="hidden" name="_seller_action" value="save_storefront">
            <div class="seller-form-grid">
                <label>Название продавца<input name="seller_name" value="<?= htmlspecialchars((string)($profile['name'] ?? '')) ?>" required></label>
                <label>Slug<input name="seller_slug" value="<?= htmlspecialchars((string)($profile['slug'] ?? '')) ?>"></label>
                <label>Заголовок витрины<input name="storefront_title" value="<?= htmlspecialchars((string)($profile['storefront_title'] ?? '')) ?>"></label>
                <label>Баннер / обложка<input name="storefront_banner" value="<?= htmlspecialchars((string)($profile['storefront_banner'] ?? '')) ?>" placeholder="/uploads/... или URL"></label>
                <label>Сайт<input name="seller_website" value="<?= htmlspecialchars((string)($profile['website'] ?? '')) ?>"></label>
                <label>Аватар / логотип<input name="seller_avatar" value="<?= htmlspecialchars((string)($profile['avatar'] ?? '')) ?>"></label>
            </div>
            <label>Описание продавца<textarea name="seller_bio" rows="5"><?= htmlspecialchars((string)($profile['bio'] ?? '')) ?></textarea></label>
            <label>Публичные контакты<textarea name="public_contacts" rows="3"><?= htmlspecialchars((string)($profile['public_contacts'] ?? '')) ?></textarea></label>
            <label>Политика поддержки<textarea name="support_policy" rows="4"><?= htmlspecialchars((string)($profile['support_policy'] ?? '')) ?></textarea></label>
            <label class="seller-check"><input type="checkbox" name="storefront_public" value="1" <?= !empty($profile['storefront_public']) ? 'checked' : '' ?>> Сделать витрину публичной</label>
            <?php if ($publicStorefrontUrl !== ''): ?><div class="seller-hint">Публичная ссылка: <code><?= htmlspecialchars($publicStorefrontUrl) ?></code></div><?php endif; ?>
            <div class="seller-form-actions"><button type="submit">Сохранить витрину</button></div>
        </form>
    </section>
    <?php endif; ?>

    <?php if ($tab === 'settings'): ?>
    <?php require dirname(__DIR__,2) . '/default/marketplace/_seller_physical_payment.php'; ?>
    <section class="seller-card seller-form-card"><div class="seller-card-head"><div><h2>Профиль продавца</h2><p>Данные для публичной витрины автора Marketplace.</p></div></div>
        <form class="seller-product-form" method="post">
            <input type="hidden" name="_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">
            <input type="hidden" name="_seller_action" value="save_seller_profile">
            <div class="seller-form-grid">
                <label>Название продавца / бренда<input name="seller_name" value="<?= htmlspecialchars((string)($profile['name'] ?? '')) ?>" required></label>
                <label>Slug<input name="seller_slug" value="<?= htmlspecialchars((string)($profile['slug'] ?? '')) ?>" placeholder="brand-name"></label>
                <label>Сайт<input name="seller_website" value="<?= htmlspecialchars((string)($profile['website'] ?? '')) ?>" placeholder="https://"></label>
                <label>Аватар / логотип<input name="seller_avatar" value="<?= htmlspecialchars((string)($profile['avatar'] ?? '')) ?>" placeholder="/uploads/avatar.png"></label>
            </div>
            <label>Описание продавца<textarea name="seller_bio" rows="6"><?= htmlspecialchars((string)($profile['bio'] ?? '')) ?></textarea></label>
            <div class="seller-form-actions"><button type="submit">Сохранить профиль</button></div>
        </form>
        <div class="seller-roadmap"><h3>Дальше по этапам</h3><ul><li>Файлы и версии товара — реализовано</li><li>Проверка ZIP-архивов модулей CMS — реализована базово</li><li>Отзывы с ответами продавца</li><li>Финансы, комиссия и выплаты — реализовано</li><li>Публичная витрина продавца</li></ul></div>
    </section>
    <?php endif; ?>
</section>

<style>
.market-seller-center{display:grid;gap:18px;color:#182936}.seller-alert,.seller-hero,.seller-tabs,.seller-card,.seller-kpis article{border:1px solid rgba(167,188,204,.7);border-radius:18px;background:#fff;box-shadow:0 12px 28px rgba(24,44,58,.08)}.seller-alert{padding:12px 14px}.seller-alert--error{border-color:#f1aaaa;background:#fff4f4;color:#9b1c1c}.seller-alert--success{border-color:#9bd7ad;background:#f0fbf3;color:#166534}.seller-hero{display:flex;justify-content:space-between;gap:18px;align-items:flex-end;padding:24px;background:linear-gradient(135deg,#fff7e8,#ffe7bf 54%,#fbd5c5)}.seller-eyebrow{display:inline-block;margin-bottom:8px;color:#9a5a1f;font-weight:800;text-transform:uppercase;letter-spacing:.08em;font-size:.74rem}.seller-hero h1,.seller-card h2,.seller-card h3,.seller-hero p,.seller-card p{margin:0}.seller-hero h1{font-size:clamp(1.6rem,3vw,2.4rem)}.seller-hero p,.seller-card p{color:#5e7180;margin-top:6px}.seller-hero-actions,.seller-card-head{display:flex;align-items:center;justify-content:space-between;gap:12px}.seller-hero-actions a,.seller-card-head a,.seller-product-actions a,.seller-tabs a,.seller-product-actions button,.seller-form-actions button,.seller-product-form button{border:0;border-radius:12px;padding:10px 13px;text-decoration:none;font-weight:800;background:#fff2db;color:#8b4b17;cursor:pointer}.seller-hero-actions a:first-child,.seller-card-head a,.seller-form-actions button:last-child{background:#f97316;color:#fff}.seller-tabs{display:flex;gap:8px;flex-wrap:wrap;padding:8px}.seller-tabs a{background:#f7fafc;color:#445b6c}.seller-tabs a.is-active{background:#12213a;color:#fff}.seller-kpis{display:grid;grid-template-columns:repeat(6,minmax(0,1fr));gap:12px}.seller-kpis article{padding:16px;display:grid;gap:4px}.seller-kpis strong{font-size:1.35rem;color:#0f3e62}.seller-kpis span,.seller-mini-grid span,.seller-products-list span{color:#667982;font-size:.84rem}.seller-dashboard-grid{display:grid;grid-template-columns:1fr 1fr;gap:14px}.seller-card{padding:18px;display:grid;gap:14px}.seller-attention{display:grid;gap:8px}.seller-attention-item{padding:12px;border-radius:14px;background:#f8fbfd;border:1px solid #e5edf2}.seller-mini-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px}.seller-mini-grid div{padding:12px;border-radius:14px;background:#f8fbfd;border:1px solid #e5edf2;display:grid;gap:4px}.seller-products-list,.seller-order-list,.seller-review-list{display:grid;gap:10px}.seller-products-list article,.seller-order-list article,.seller-review-list article{display:grid;grid-template-columns:auto minmax(0,1fr) auto auto;gap:12px;align-items:center;padding:13px;border:1px solid #dce7ee;border-radius:16px;background:#fbfdff}.seller-products-list--compact article{grid-template-columns:minmax(0,1fr) auto auto}.seller-product-cover{width:64px;height:52px;border-radius:12px;overflow:hidden;display:grid;place-items:center;background:linear-gradient(135deg,#f8ead3,#e8b365);color:#8b4b17;font-weight:900}.seller-product-cover img{width:100%;height:100%;object-fit:cover}.seller-product-main{display:grid;gap:4px;min-width:0}.seller-product-main strong,.seller-products-list strong{font-size:1rem}.seller-product-main small{color:#9b1c1c}.seller-status{border-radius:999px;padding:7px 10px;font-style:normal;font-weight:900;font-size:.74rem;background:#eef2f6;color:#445b6c;white-space:nowrap}.seller-status--published{background:#e8f8ee;color:#146c2e}.seller-status--pending{background:#fff4d6;color:#8a5500}.seller-status--rejected{background:#ffe5e5;color:#9b1c1c}.seller-status--hidden,.seller-status--archived{background:#edf0f3;color:#66707a}.seller-product-actions{display:flex;gap:7px;align-items:center;flex-wrap:wrap}.seller-product-actions form{margin:0}.seller-empty{padding:18px;border:1px dashed #c8d7e1;border-radius:16px;background:#f9fbfd;text-align:center}.seller-product-form{display:grid;gap:14px}.seller-form-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px}.seller-product-form label{display:grid;gap:6px;color:#23394a;font-weight:800}.seller-product-form input,.seller-product-form select,.seller-product-form textarea{border:1px solid #cfdbe0;border-radius:12px;padding:11px 12px;background:#fff;color:#182936;font:inherit;font-weight:500}.seller-product-form textarea{resize:vertical}.seller-seo{border:1px solid #e2eaf0;border-radius:14px;padding:12px;background:#fbfdff}.seller-seo summary{cursor:pointer;font-weight:900}.seller-warning{border:1px solid #f1b8b8;background:#fff6f6;color:#8c1d1d;border-radius:14px;padding:12px}.seller-form-actions{display:flex;gap:10px;justify-content:flex-end;flex-wrap:wrap}.seller-order-list article{grid-template-columns:minmax(0,1fr) auto auto auto}.seller-review-list article{grid-template-columns:minmax(0,1fr) auto}.seller-review-list p{grid-column:1/-1;margin:0;color:#3d5261}.seller-roadmap{margin-top:8px;padding:14px;border-radius:16px;background:#fff7e8;border:1px solid #f0d5a6}.seller-roadmap ul{margin:8px 0 0;padding-left:20px}.seller-file-product-switch{display:flex;gap:8px;flex-wrap:wrap}.seller-file-product-switch a{padding:9px 12px;border:1px solid #d9e3ea;border-radius:999px;text-decoration:none;color:#425567;background:#fff}.seller-file-product-switch a.is-active{background:#12213a;color:#fff;border-color:#12213a}.seller-files-grid{display:grid;grid-template-columns:1fr 1fr;gap:14px}.seller-subcard{border:1px solid #dce7ee;background:#fbfdff;border-radius:18px;padding:16px;display:grid;gap:12px}.seller-check{display:flex!important;grid-template-columns:auto 1fr!important;align-items:center;gap:8px!important}.seller-check input{width:auto}.seller-hint{padding:10px 12px;border-radius:12px;background:#fff7e8;color:#8b4b17;font-size:.9rem}.seller-file-list,.seller-version-list{display:grid;gap:10px}.seller-file-list article{display:grid;grid-template-columns:minmax(0,1fr) auto auto;gap:10px;align-items:start;border:1px solid #e3edf3;border-radius:14px;background:#fff;padding:12px}.seller-file-list details{grid-column:1/-1;background:#f8fbfd;border-radius:12px;padding:10px}.seller-file-list code{display:block;white-space:normal;word-break:break-all;font-size:.82rem;color:#445b6c}.seller-file-list ul{margin:8px 0 0;padding-left:20px}.seller-image-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:10px}.seller-image-grid article{border:1px solid #e3edf3;border-radius:14px;overflow:hidden;background:#fff;display:grid;gap:8px;padding-bottom:10px}.seller-image-grid img{width:100%;height:110px;object-fit:cover;background:#f8ead3}.seller-image-grid span{padding:0 10px;color:#667982}.seller-image-grid form{padding:0 10px}.seller-version-list form{border:1px solid #e3edf3;border-radius:14px;background:#fff;padding:12px;display:grid;gap:10px}.seller-finance-grid strong{color:#7c3f10}.seller-payout-list{display:grid;gap:10px}.seller-payout-list article{display:grid;grid-template-columns:minmax(0,1fr) auto auto;gap:12px;align-items:start;padding:13px;border:1px solid #dce7ee;border-radius:16px;background:#fbfdff}.seller-payout-list p{grid-column:1/-1;margin:0;color:#5e7180}.seller-payout-list form{margin:0}.seller-payout-list button[disabled],.seller-product-form button[disabled]{opacity:.55;cursor:not-allowed}.seller-finance-months article{grid-template-columns:1fr auto}.seller-status--approved,.seller-status--processing{background:#fff4d6;color:#8a5500}.seller-status--paid{background:#e8f8ee;color:#146c2e}.seller-status--cancelled,.seller-status--rejected{background:#ffe5e5;color:#9b1c1c}@media(max-width:1100px){.seller-files-grid{grid-template-columns:1fr}.seller-kpis{grid-template-columns:repeat(3,minmax(0,1fr))}.seller-dashboard-grid,.seller-form-grid{grid-template-columns:1fr}.seller-hero{display:grid}.seller-hero-actions{justify-content:flex-start}.seller-products-list article,.seller-order-list article{grid-template-columns:1fr}.seller-product-cover{display:none}}@media(max-width:620px){.seller-file-list article{grid-template-columns:1fr}.seller-image-grid{grid-template-columns:1fr 1fr}.seller-kpis{grid-template-columns:repeat(2,minmax(0,1fr))}.seller-tabs{overflow:visible}.seller-tabs a{font-size:.86rem;padding:8px 10px}.seller-card,.seller-hero{padding:14px}.seller-form-actions{display:grid}.seller-form-actions button{width:100%}}
.seller-order-list--pro article{grid-template-columns:minmax(0,1fr) auto auto auto auto}.seller-detail-grid{display:grid;grid-template-columns:1fr 1fr;gap:14px}.seller-mini-grid--wide{grid-template-columns:repeat(4,minmax(0,1fr))}.seller-timeline{display:grid;gap:8px}.seller-timeline article{border:1px solid #e3edf3;border-radius:12px;background:#fff;padding:10px;display:grid;gap:3px}.seller-timeline small{color:#9b1c1c}.seller-reply{border-left:4px solid #f0b35a;padding-left:10px;background:#fff7e8;border-radius:8px;color:#53381f!important}.seller-order-detail code{display:block;white-space:normal;word-break:break-word;background:#f8fbfd;border:1px solid #e3edf3;border-radius:10px;padding:8px}.seller-status--paid,.seller-status--completed,.seller-status--manual_access{background:#e8f8ee;color:#146c2e}.seller-status--pending_payment,.seller-status--new{background:#fff4d6;color:#8a5500}.seller-status--cancelled,.seller-status--failed,.seller-status--refunded,.seller-status--expired{background:#ffe5e5;color:#9b1c1c}.seller-finance-grid strong{color:#7c3f10}.seller-payout-list{display:grid;gap:10px}.seller-payout-list article{display:grid;grid-template-columns:minmax(0,1fr) auto auto;gap:12px;align-items:start;padding:13px;border:1px solid #dce7ee;border-radius:16px;background:#fbfdff}.seller-payout-list p{grid-column:1/-1;margin:0;color:#5e7180}.seller-payout-list form{margin:0}.seller-payout-list button[disabled],.seller-product-form button[disabled]{opacity:.55;cursor:not-allowed}.seller-finance-months article{grid-template-columns:1fr auto}.seller-status--approved,.seller-status--processing{background:#fff4d6;color:#8a5500}.seller-status--paid{background:#e8f8ee;color:#146c2e}.seller-status--cancelled,.seller-status--rejected{background:#ffe5e5;color:#9b1c1c}@media(max-width:1100px){.seller-detail-grid,.seller-mini-grid--wide{grid-template-columns:1fr}.seller-order-list--pro article,.seller-payout-list article{grid-template-columns:1fr}}
.seller-coupon-list,.seller-bundle-list{display:grid;gap:10px}.seller-coupon-list article,.seller-bundle-list article{display:grid;grid-template-columns:minmax(0,1fr) auto auto auto;gap:10px;align-items:start;border:1px solid #e3edf3;border-radius:14px;background:#fff;padding:12px}.seller-coupon-list form,.seller-bundle-list form{margin:0}.seller-coupon-list button,.seller-bundle-list button{border:0;border-radius:10px;background:#fff2db;color:#8b4b17;font-weight:800;padding:8px 10px;cursor:pointer}.seller-product-picker{display:grid;gap:8px;border:1px solid #e2eaf0;border-radius:14px;padding:12px;background:#fbfdff}.seller-pro-panel code{white-space:normal;word-break:break-all}.seller-status--active{background:#e8f8ee;color:#146c2e}.seller-status--disabled,.seller-status--draft{background:#edf0f3;color:#66707a}@media(max-width:1100px){.seller-coupon-list article,.seller-bundle-list article{grid-template-columns:1fr}}
.seller-product-form [data-digital-fields][hidden]{display:none}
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
