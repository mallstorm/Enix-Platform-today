<?php
$marketplaceEnabled = !empty($marketplaceEnabled);
$marketplaceSettings = is_array($marketplaceSettings ?? null) ? $marketplaceSettings : [];
$marketplaceProducts = is_array($marketplaceProducts ?? null) ? $marketplaceProducts : [];
$marketplaceStats = is_array($marketplaceStats ?? null) ? $marketplaceStats : [];
$marketplaceAdminData = is_array($marketplaceAdminData ?? null) ? $marketplaceAdminData : [];
$marketFiles = is_array($marketplaceAdminData['files'] ?? null) ? $marketplaceAdminData['files'] : [];
$marketOrders = is_array($marketplaceAdminData['orders'] ?? null) ? $marketplaceAdminData['orders'] : [];
$marketReviews = is_array($marketplaceAdminData['reviews'] ?? null) ? $marketplaceAdminData['reviews'] : [];
$marketAuthors = is_array($marketplaceAdminData['authors'] ?? null) ? $marketplaceAdminData['authors'] : [];
$marketImages = is_array($marketplaceAdminData['images'] ?? null) ? $marketplaceAdminData['images'] : [];
$marketLicenses = is_array($marketplaceAdminData['licenses'] ?? null) ? $marketplaceAdminData['licenses'] : [];
$marketEvents = is_array($marketplaceAdminData['events'] ?? null) ? $marketplaceAdminData['events'] : [];
$marketDownloadLogs = is_array($marketplaceAdminData['download_logs'] ?? null) ? $marketplaceAdminData['download_logs'] : [];
$marketPaymentLogs = is_array($marketplaceAdminData['payment_logs'] ?? null) ? $marketplaceAdminData['payment_logs'] : [];
$paymentDefinitions = is_array($paymentDefinitions ?? null) ? $paymentDefinitions : [];
$message = $message ?? '';
$error = $error ?? '';
$siteBase = rtrim((string)($config['site_url'] ?? ''), '/');
$productTitles = [];
foreach ($marketplaceProducts as $productRow) {
    $productTitles[(int)($productRow['id'] ?? 0)] = (string)($productRow['title'] ?? ('#' . (int)($productRow['id'] ?? 0)));
}
?>

<?php if ($error): ?><div class="alert alert-error"><?= htmlspecialchars($error) ?></div><?php endif; ?>
<?php if ($message): ?><div class="alert alert-success"><?= htmlspecialchars($message) ?></div><?php endif; ?>

<div class="card" id="add-marketplace-product">
    <div class="card-header"><h3>Marketplace</h3></div>
    <div class="card-body">
        <form method="post" style="display:flex; align-items:center; gap:10px; flex-wrap:wrap;">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">
            <input type="hidden" name="modules_action" value="toggle_module">
            <input type="hidden" name="module_key" value="marketplace">
            <input type="hidden" name="enabled" value="<?= $marketplaceEnabled ? '0' : '1' ?>">
            <button type="submit" class="btn <?= $marketplaceEnabled ? 'btn-danger' : 'btn-success' ?>">
                <?= $marketplaceEnabled ? 'Выключить модуль' : 'Включить модуль' ?>
            </button>
            <span class="badge <?= $marketplaceEnabled ? 'badge-success' : 'badge-secondary' ?>">
                <?= $marketplaceEnabled ? 'Активен' : 'Отключен' ?>
            </span>
            <a class="btn btn-secondary" href="<?= htmlspecialchars($siteBase . '/marketplace') ?>" target="_blank" rel="noopener">Открыть витрину</a>
        </form>
    </div>
</div>

<?php if (!$marketplaceEnabled): ?>
<div class="alert alert-warning">Модуль отключен. Включение Marketplace управляется этим переключателем.</div>
<?php endif; ?>

<div class="marketplace-stats">
    <div><strong><?= (int)($marketplaceStats['total'] ?? 0) ?></strong><span>Товаров</span></div>
    <div><strong><?= (int)($marketplaceStats['published'] ?? 0) ?></strong><span>Опубликовано</span></div>
    <div><strong><?= (int)($marketplaceStats['hidden'] ?? 0) ?></strong><span>Скрыто</span></div>
    <div><strong><?= (int)($marketplaceStats['sales'] ?? 0) ?></strong><span>Продаж</span></div>
    <div><strong><?= (int)($marketplaceStats['downloads'] ?? 0) ?></strong><span>Скачиваний</span></div>
</div>

<div class="marketplace-grid">
    <section class="card">
        <div class="card-header"><h3>Настройки витрины</h3></div>
        <div class="card-body">
            <form method="post" class="settings-form">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">
                <input type="hidden" name="modules_action" value="save_marketplace_settings">

                <div class="form-group">
                    <label>Заголовок витрины</label>
                    <input type="text" name="catalog_title" class="form-control" value="<?= htmlspecialchars((string)($marketplaceSettings['catalog_title'] ?? 'Marketplace')) ?>">
                </div>
                <div class="form-group">
                    <label>Подзаголовок</label>
                    <textarea name="catalog_subtitle" class="form-control" rows="3"><?= htmlspecialchars((string)($marketplaceSettings['catalog_subtitle'] ?? '')) ?></textarea>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label>Валюта по умолчанию</label>
                        <select name="currency" class="form-control">
                            <?php foreach (['RUB' => 'RUB — рубль', 'USD' => 'USD — доллар'] as $curCode => $curTitle): ?>
                            <option value="<?= htmlspecialchars($curCode) ?>" <?= (string)($marketplaceSettings['currency'] ?? 'RUB') === $curCode ? 'selected' : '' ?>><?= htmlspecialchars($curTitle) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Комиссия, %</label>
                        <input type="number" name="commission_percent" class="form-control" min="0" max="99" value="<?= (int)($marketplaceSettings['commission_percent'] ?? 5) ?>">
                    </div>
                </div>
                <div class="form-group">
                    <label>Кто может продавать в Marketplace</label>
                    <select name="seller_mode" class="form-control">
                        <option value="admin_only" <?= (string)($marketplaceSettings['seller_mode'] ?? 'admin_only') === 'admin_only' ? 'selected' : '' ?>>Только админ</option>
                        <option value="admin_and_sellers" <?= (string)($marketplaceSettings['seller_mode'] ?? 'admin_only') === 'admin_and_sellers' ? 'selected' : '' ?>>Админ и другие продавцы</option>
                    </select>
                    <small>В режиме “Только админ” кабинет продавца /marketplace/seller закрыт для обычных пользователей.</small>
                </div>

                <div class="market-checks">
                    <label><input type="checkbox" name="allow_free_products" value="1" <?= !empty($marketplaceSettings['allow_free_products']) ? 'checked' : '' ?>> Бесплатные товары</label>
                    <label><input type="checkbox" name="moderate_products" value="1" <?= !empty($marketplaceSettings['moderate_products']) ? 'checked' : '' ?>> Премодерация товаров</label>
                    <label><input type="checkbox" name="moderate_reviews" value="1" <?= !empty($marketplaceSettings['moderate_reviews']) ? 'checked' : '' ?>> Премодерация отзывов</label>
                    <label><input type="checkbox" name="favorites_enabled" value="1" <?= !empty($marketplaceSettings['favorites_enabled']) ? 'checked' : '' ?>> Избранное</label>
                    <label><input type="checkbox" name="reviews_enabled" value="1" <?= !empty($marketplaceSettings['reviews_enabled']) ? 'checked' : '' ?>> Отзывы</label>
                    <label><input type="checkbox" name="discounts_enabled" value="1" <?= !empty($marketplaceSettings['discounts_enabled']) ? 'checked' : '' ?>> Скидки</label>
                    <label><input type="checkbox" name="author_profiles_enabled" value="1" <?= !empty($marketplaceSettings['author_profiles_enabled']) ? 'checked' : '' ?>> Профили авторов</label>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label>Макс. размер файла, МБ</label>
                        <input type="number" name="max_file_size_mb" min="1" max="512" class="form-control" value="<?= (int)($marketplaceSettings['max_file_size_mb'] ?? 64) ?>">
                    </div>
                    <div class="form-group">
                        <label>Разрешенные расширения</label>
                        <input type="text" name="allowed_extensions" class="form-control" value="<?= htmlspecialchars((string)($marketplaceSettings['allowed_extensions'] ?? 'zip,rar,7z,pdf,txt,mq4,mq5,ex4,ex5')) ?>">
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label>Лимит скачиваний на заказ</label>
                        <input type="number" name="download_limit" min="0" max="1000" class="form-control" value="<?= (int)($marketplaceSettings['download_limit'] ?? 10) ?>">
                        <small>0 — без ограничения.</small>
                    </div>
                    <div class="form-group">
                        <label>Срок действия токена, дней</label>
                        <input type="number" name="download_token_lifetime_days" min="0" max="3650" class="form-control" value="<?= (int)($marketplaceSettings['download_token_lifetime_days'] ?? 30) ?>">
                        <small>0 — бессрочно.</small>
                    </div>
                </div>

                <h4 class="payment-title">Платежные шлюзы</h4>
                <div class="payment-stack">
                    <?php foreach ($paymentDefinitions as $code => $gateway): ?>
                    <?php $gatewayData = $marketplaceSettings['payments'][$code] ?? []; ?>
                    <div class="payment-card">
                        <label class="payment-card-head">
                            <input type="checkbox" name="payments_enabled[]" value="<?= htmlspecialchars((string)$code) ?>" <?= !empty($gatewayData['enabled']) ? 'checked' : '' ?>>
                            <strong><?= htmlspecialchars((string)($gateway['title'] ?? $code)) ?></strong>
                        </label>
                        <?php $gatewayCurrencies = (array)($gatewayData['currencies'] ?? $gateway['currencies'] ?? ['RUB']); ?>
                        <div class="currency-switches">
                            <span>Валюты:</span>
                            <?php foreach (['RUB', 'USD'] as $cur): ?>
                            <label><input type="checkbox" name="payments[<?= htmlspecialchars((string)$code) ?>][currencies][]" value="<?= $cur ?>" <?= in_array($cur, $gatewayCurrencies, true) ? 'checked' : '' ?>> <?= $cur ?></label>
                            <?php endforeach; ?>
                        </div>
                        <div class="gateway-fields">
                            <?php foreach (($gateway['fields'] ?? []) as $field => $meta): ?>
                            <div class="form-group">
                                <label><?= htmlspecialchars((string)($meta['label'] ?? $field)) ?></label>
                                <input type="text" name="payments[<?= htmlspecialchars((string)$code) ?>][<?= htmlspecialchars((string)$field) ?>]" class="form-control" value="<?= htmlspecialchars((string)($gatewayData[$field] ?? '')) ?>">
                            </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>

                <button type="submit" class="btn btn-primary">Сохранить настройки</button>
            </form>
        </div>
    </section>

    <section class="card" id="add-marketplace-product-form">
        <div class="card-header"><h3>Добавить товар</h3></div>
        <div class="card-body">
            <form method="post" enctype="multipart/form-data">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">
                <input type="hidden" name="modules_action" value="add_marketplace_product">
                <div class="form-group">
                    <label>Название товара</label>
                    <input type="text" name="title" class="form-control" required>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label>Категория</label>
                        <select name="category" class="form-control">
                            <?php foreach ((array)($marketplaceSettings['categories'] ?? []) as $cat): ?>
                            <option value="<?= htmlspecialchars((string)($cat['name'] ?? '')) ?>"><?= htmlspecialchars((string)($cat['name'] ?? 'Категория')) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Цена</label>
                        <input type="number" name="price" step="0.01" min="0" class="form-control" required>
                    </div>
                </div>
                <div class="form-group">
                    <label>Краткое описание</label>
                    <input type="text" name="short_description" class="form-control" maxlength="180">
                </div>
                <div class="form-group">
                    <label>Описание товара</label>
                    <textarea name="description" class="form-control" rows="5" required></textarea>
                </div>
                <div class="form-row">
                    <div class="form-group"><label>Версия</label><input type="text" name="version" class="form-control" value="2.1.0"></div>
                    <div class="form-group"><label>Совместимость</label><input type="text" name="compatibility" class="form-control" value="Enix Platform"></div>
                    <div class="form-group"><label>Лицензия</label><input type="text" name="license" class="form-control" value="Standard"></div>
                </div>
                <div class="form-row">
                    <div class="form-group"><label>Автор</label><input type="text" name="author_name" class="form-control" value="Enix Market"></div>
                    <div class="form-group"><label>Скидка, %</label><input type="number" name="discount_percent" min="0" max="99" class="form-control" value="0"></div>
                </div>
                <div class="form-row">
                    <div class="form-group"><label>Изображение</label><input type="file" name="product_image" class="form-control" accept=".jpg,.jpeg,.png,.gif,.webp"></div>
                    <div class="form-group"><label>URL изображения</label><input type="text" name="image_url" class="form-control" placeholder="https://..."></div>
                </div>
                <div class="form-group">
                    <label>Ссылка выдачи товара</label>
                    <input type="text" name="download_url" class="form-control" placeholder="URL после оплаты или внутренний путь">
                </div>
                <label style="display:flex; gap:8px; margin-bottom:10px;"><input type="checkbox" name="is_active" value="1" checked> Опубликовать</label>
                <label style="display:flex; gap:8px; margin-bottom:12px;"><input type="checkbox" name="is_featured" value="1"> Рекомендовать на витрине</label>
                <button type="submit" class="btn btn-success">Добавить товар</button>
            </form>
        </div>
    </section>
</div>

<section class="card" id="marketplace-categories">
    <div class="card-header"><h3>Категории Marketplace</h3></div>
    <div class="card-body">
        <form method="post" class="category-form">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">
            <input type="hidden" name="modules_action" value="add_marketplace_category">
            <input type="text" name="category_name" class="form-control" placeholder="Название категории" required>
            <input type="text" name="category_slug" class="form-control" placeholder="slug">
            <input type="color" name="category_color" class="form-control" value="#2f8fa3">
            <button class="btn btn-secondary" type="submit">Добавить</button>
        </form>
        <div class="category-list">
            <?php foreach ((array)($marketplaceSettings['categories'] ?? []) as $cat): ?>
            <div class="category-row">
                <span style="background:<?= htmlspecialchars((string)($cat['color'] ?? '#2f8fa3')) ?>"></span>
                <strong><?= htmlspecialchars((string)($cat['name'] ?? 'Категория')) ?></strong>
                <code><?= htmlspecialchars((string)($cat['slug'] ?? '')) ?></code>
                <form method="post" onsubmit="return confirm('Удалить категорию Marketplace?');">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">
                    <input type="hidden" name="modules_action" value="delete_marketplace_category">
                    <input type="hidden" name="category_slug" value="<?= htmlspecialchars((string)($cat['slug'] ?? '')) ?>">
                    <button class="btn btn-sm btn-danger" type="submit">Удалить</button>
                </form>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<section class="card" id="marketplace-products">
    <div class="card-header"><h3>Товары в каталоге</h3></div>
    <div class="card-body">
        <?php if (empty($marketplaceProducts)): ?>
        <div class="empty-state" style="padding:20px 0;"><p>Пока нет товаров.</p></div>
        <?php else: ?>
        <div class="table-wrapper">
            <table class="data-table">
                <thead><tr><th>ID</th><th>Товар</th><th>Цена</th><th>Статус</th><th>Действия</th></tr></thead>
                <tbody>
                <?php foreach ($marketplaceProducts as $product): ?>
                <?php
                    $image = (string)($product['image'] ?? '');
                    if ($image !== '' && $siteBase !== '' && !preg_match('#^https?://#i', $image)) {
                        $image = $siteBase . '/' . ltrim($image, '/');
                    }
                ?>
                <tr>
                    <td><?= (int)($product['id'] ?? 0) ?></td>
                    <td>
                        <div style="display:flex; gap:10px; align-items:center;">
                            <?php if ($image !== ''): ?><img src="<?= htmlspecialchars($image) ?>" alt="" style="width:42px;height:42px;object-fit:cover;border-radius:8px;"><?php endif; ?>
                            <div>
                                <strong><?= htmlspecialchars((string)($product['title'] ?? '')) ?></strong><br>
                                <small><?= htmlspecialchars((string)($product['category'] ?? '')) ?> · <?= htmlspecialchars((string)($product['version'] ?? '2.1.0')) ?></small>
                            </div>
                        </div>
                    </td>
                    <td><?= number_format((float)($product['price'] ?? 0), 2, '.', ' ') ?> <?= htmlspecialchars((string)($product['currency'] ?? $marketplaceSettings['currency'] ?? 'RUB')) ?></td>
                    <td><span class="badge <?= !empty($product['is_active']) ? 'badge-success' : 'badge-secondary' ?>"><?= !empty($product['is_active']) ? 'Опубликован' : 'Скрыт' ?></span></td>
                    <td>
                        <div style="display:flex; gap:8px; flex-wrap:wrap;">
                            <form method="post">
                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">
                                <input type="hidden" name="modules_action" value="toggle_product_status">
                                <input type="hidden" name="product_id" value="<?= (int)($product['id'] ?? 0) ?>">
                                <button type="submit" class="btn btn-sm btn-secondary"><?= !empty($product['is_active']) ? 'Скрыть' : 'Опубликовать' ?></button>
                            </form>
                            <form method="post" onsubmit="return confirm('Удалить товар из каталога?');">
                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">
                                <input type="hidden" name="modules_action" value="delete_marketplace_product">
                                <input type="hidden" name="product_id" value="<?= (int)($product['id'] ?? 0) ?>">
                                <button type="submit" class="btn btn-sm btn-danger">Удалить</button>
                            </form>
                        </div>
                    </td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </div>
</section>

<section class="card">
    <div class="card-header"><h3>Редактирование товаров</h3></div>
    <div class="card-body">
        <?php if (empty($marketplaceProducts)): ?>
        <div class="empty-state" style="padding:12px 0;"><p>Товары появятся здесь после добавления.</p></div>
        <?php else: ?>
        <div class="market-edit-stack">
            <?php foreach ($marketplaceProducts as $product): ?>
            <details class="market-edit-item">
                <summary><?= htmlspecialchars((string)($product['title'] ?? 'Товар')) ?> <span>#<?= (int)($product['id'] ?? 0) ?></span></summary>
                <form method="post" enctype="multipart/form-data" class="market-edit-form">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">
                    <input type="hidden" name="modules_action" value="update_marketplace_product">
                    <input type="hidden" name="product_id" value="<?= (int)($product['id'] ?? 0) ?>">
                    <div class="form-row">
                        <div class="form-group"><label>Название</label><input type="text" name="title" class="form-control" value="<?= htmlspecialchars((string)($product['title'] ?? '')) ?>" required></div>
                        <div class="form-group"><label>Slug</label><input type="text" name="slug" class="form-control" value="<?= htmlspecialchars((string)($product['slug'] ?? '')) ?>"></div>
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label>Категория</label>
                            <select name="category" class="form-control">
                                <?php foreach ((array)($marketplaceSettings['categories'] ?? []) as $cat): ?>
                                <?php $catName = (string)($cat['name'] ?? ''); ?>
                                <option value="<?= htmlspecialchars($catName) ?>" <?= $catName === (string)($product['category'] ?? '') ? 'selected' : '' ?>><?= htmlspecialchars($catName) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group"><label>Цена</label><input type="number" name="price" step="0.01" min="0" class="form-control" value="<?= htmlspecialchars((string)($product['price'] ?? 0)) ?>"></div>
                    </div>
                    <div class="form-group"><label>Краткое описание</label><input type="text" name="short_description" class="form-control" value="<?= htmlspecialchars((string)($product['short_description'] ?? '')) ?>"></div>
                    <div class="form-group"><label>Описание</label><textarea name="description" class="form-control" rows="4"><?= htmlspecialchars((string)($product['description'] ?? '')) ?></textarea></div>
                    <div class="form-row">
                        <div class="form-group"><label>Версия</label><input type="text" name="version" class="form-control" value="<?= htmlspecialchars((string)($product['version'] ?? '2.1.0')) ?>"></div>
                        <div class="form-group"><label>Совместимость</label><input type="text" name="compatibility" class="form-control" value="<?= htmlspecialchars((string)($product['compatibility'] ?? 'Enix Platform')) ?>"></div>
                        <div class="form-group"><label>Лицензия</label><input type="text" name="license" class="form-control" value="<?= htmlspecialchars((string)($product['license'] ?? 'Standard')) ?>"></div>
                    </div>
                    <div class="form-row">
                        <div class="form-group"><label>Автор</label><input type="text" name="author_name" class="form-control" value="<?= htmlspecialchars((string)($product['author_name'] ?? 'Enix Market')) ?>"></div>
                        <div class="form-group"><label>ID автора</label><input type="number" name="author_id" min="0" class="form-control" value="<?= (int)($product['author_id'] ?? 0) ?>"></div>
                        <div class="form-group"><label>Скидка, %</label><input type="number" name="discount_percent" min="0" max="99" class="form-control" value="<?= (int)($product['discount_percent'] ?? 0) ?>"></div>
                    </div>
                    <div class="form-row">
                        <div class="form-group"><label>Изображение</label><input type="file" name="product_image" class="form-control" accept=".jpg,.jpeg,.png,.gif,.webp"></div>
                        <div class="form-group"><label>URL изображения</label><input type="text" name="image_url" class="form-control" value="<?= htmlspecialchars((string)($product['image'] ?? '')) ?>"></div>
                    </div>
                    <div class="form-group"><label>Ссылка выдачи товара</label><input type="text" name="download_url" class="form-control" value="<?= htmlspecialchars((string)($product['download_url'] ?? '')) ?>"></div>
                    <div class="form-row">
                        <div class="form-group"><label>SEO title</label><input type="text" name="meta_title" class="form-control" value="<?= htmlspecialchars((string)($product['meta_title'] ?? '')) ?>"></div>
                        <div class="form-group"><label>SEO keywords</label><input type="text" name="meta_keywords" class="form-control" value="<?= htmlspecialchars((string)($product['meta_keywords'] ?? '')) ?>"></div>
                    </div>
                    <div class="form-group"><label>SEO description</label><textarea name="meta_description" class="form-control" rows="2"><?= htmlspecialchars((string)($product['meta_description'] ?? '')) ?></textarea></div>
                    <label style="display:flex; gap:8px; margin-bottom:10px;"><input type="checkbox" name="is_active" value="1" <?= !empty($product['is_active']) ? 'checked' : '' ?>> Опубликован</label>
                    <label style="display:flex; gap:8px; margin-bottom:12px;"><input type="checkbox" name="is_featured" value="1" <?= !empty($product['is_featured']) ? 'checked' : '' ?>> Рекомендовать на витрине</label>
                    <button type="submit" class="btn btn-primary">Сохранить товар</button>
                </form>
            </details>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div>
</section>

<section class="card">
    <div class="card-header"><h3>Файлы и версии товаров</h3></div>
    <div class="card-body">
        <form method="post" enctype="multipart/form-data" class="market-files-form">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">
            <input type="hidden" name="modules_action" value="add_marketplace_file">
            <select name="product_id" class="form-control" required>
                <option value="">Выберите товар</option>
                <?php foreach ($marketplaceProducts as $product): ?><option value="<?= (int)($product['id'] ?? 0) ?>"><?= htmlspecialchars((string)($product['title'] ?? '')) ?></option><?php endforeach; ?>
            </select>
            <input type="text" name="version" class="form-control" value="2.1.0" placeholder="Версия">
            <input type="text" name="file_title" class="form-control" placeholder="Название файла">
            <input type="file" name="marketplace_file" class="form-control">
            <input type="text" name="file_url" class="form-control" placeholder="или внешний URL файла">
            <button type="submit" class="btn btn-secondary">Добавить файл</button>
        </form>
        <div class="table-wrapper" style="margin-top:12px;">
            <table class="data-table">
                <thead><tr><th>ID</th><th>Товар</th><th>Файл</th><th>Версия</th><th>Размер</th><th></th></tr></thead>
                <tbody>
                <?php if (empty($marketFiles)): ?><tr><td colspan="6" style="text-align:center;">Файлы пока не добавлены.</td></tr><?php endif; ?>
                <?php foreach ($marketFiles as $file): ?>
                <tr>
                    <td><?= (int)($file['id'] ?? 0) ?></td>
                    <td><?= htmlspecialchars($productTitles[(int)($file['product_id'] ?? 0)] ?? ('#' . (int)($file['product_id'] ?? 0))) ?></td>
                    <td><?= htmlspecialchars((string)($file['file_name'] ?? $file['title'] ?? '')) ?></td>
                    <td><?= htmlspecialchars((string)($file['version'] ?? '')) ?></td>
                    <td><?= (int)($file['file_size'] ?? 0) > 0 ? number_format((int)$file['file_size'] / 1024 / 1024, 2, '.', ' ') . ' MB' : 'URL' ?></td>
                    <td><form method="post" onsubmit="return confirm('Удалить файл Marketplace?');"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>"><input type="hidden" name="modules_action" value="delete_marketplace_file"><input type="hidden" name="file_id" value="<?= (int)($file['id'] ?? 0) ?>"><button class="btn btn-sm btn-danger">Удалить</button></form></td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</section>

<section class="card">
    <div class="card-header"><h3>Заказы Marketplace</h3></div>
    <div class="card-body">
        <div class="table-wrapper">
            <table class="data-table">
                <thead><tr><th>ID</th><th>Код</th><th>Товар</th><th>Покупатель</th><th>Сумма</th><th>Статус</th><th>Скачивания</th><th></th></tr></thead>
                <tbody>
                <?php if (empty($marketOrders)): ?><tr><td colspan="8" style="text-align:center;">Заказов пока нет.</td></tr><?php endif; ?>
                <?php foreach ($marketOrders as $order): ?>
                <tr>
                    <td><?= (int)($order['id'] ?? 0) ?></td>
                    <td><code><?= htmlspecialchars((string)($order['order_code'] ?? '')) ?></code></td>
                    <td><?= htmlspecialchars($productTitles[(int)($order['product_id'] ?? 0)] ?? ('#' . (int)($order['product_id'] ?? 0))) ?></td>
                    <td><?= htmlspecialchars((string)($order['customer_name'] ?? '')) ?><br><small><?= htmlspecialchars((string)($order['customer_email'] ?? '')) ?></small></td>
                    <td><?= number_format((float)($order['amount'] ?? 0), 2, '.', ' ') ?> <?= htmlspecialchars((string)($order['currency'] ?? 'RUB')) ?></td>
                    <td><?= htmlspecialchars((string)($order['status'] ?? '')) ?><br><small><?= htmlspecialchars((string)($order['payment_method'] ?? '')) ?> / <?= htmlspecialchars((string)($order['payment_status'] ?? '')) ?></small></td>
                    <td>
                        <?= (int)($order['download_count'] ?? 0) ?> / <?= (int)($order['download_limit'] ?? 0) === 0 ? '∞' : (int)($order['download_limit'] ?? 0) ?><br>
                        <small>до: <?= htmlspecialchars((string)($order['download_expires_at'] ?? 'бессрочно')) ?></small>
                    </td>
                    <td>
                        <form method="post" style="display:flex; gap:6px; flex-wrap:wrap; margin-bottom:6px;">
                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">
                            <input type="hidden" name="modules_action" value="update_marketplace_order">
                            <input type="hidden" name="order_id" value="<?= (int)($order['id'] ?? 0) ?>">
                            <select name="order_status" class="form-control">
                                <?php foreach (['new','pending_payment','paid','completed','manual_access','cancelled','failed','refunded','expired'] as $status): ?><option value="<?= $status ?>" <?= (string)($order['status'] ?? '') === $status ? 'selected' : '' ?>><?= $status ?></option><?php endforeach; ?>
                            </select>
                            <button class="btn btn-sm btn-secondary">OK</button>
                        </form>
                        <form method="post" onsubmit="return confirm('Пересоздать токен скачивания и сбросить счетчик?');">
                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">
                            <input type="hidden" name="modules_action" value="regenerate_marketplace_order_token">
                            <input type="hidden" name="order_id" value="<?= (int)($order['id'] ?? 0) ?>">
                            <button class="btn btn-sm btn-warning">Новый токен</button>
                        </form>
                    </td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</section>

<section class="card">
    <div class="card-header"><h3>Отзывы Marketplace</h3></div>
    <div class="card-body">
        <div class="table-wrapper">
            <table class="data-table">
                <thead><tr><th>ID</th><th>Товар</th><th>Автор</th><th>Оценка</th><th>Текст</th><th>Статус</th><th></th></tr></thead>
                <tbody>
                <?php if (empty($marketReviews)): ?><tr><td colspan="7" style="text-align:center;">Отзывов пока нет.</td></tr><?php endif; ?>
                <?php foreach ($marketReviews as $review): ?>
                <tr>
                    <td><?= (int)($review['id'] ?? 0) ?></td>
                    <td><?= htmlspecialchars($productTitles[(int)($review['product_id'] ?? 0)] ?? ('#' . (int)($review['product_id'] ?? 0))) ?></td>
                    <td><?= htmlspecialchars((string)($review['user_name'] ?? '')) ?></td>
                    <td><?= (int)($review['rating'] ?? 0) ?>/5</td>
                    <td><?= htmlspecialchars(mb_substr((string)($review['body'] ?? ''), 0, 140)) ?></td>
                    <td><?= htmlspecialchars((string)($review['status'] ?? '')) ?></td>
                    <td>
                        <form method="post" style="display:flex; gap:6px;">
                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">
                            <input type="hidden" name="modules_action" value="moderate_marketplace_review">
                            <input type="hidden" name="review_id" value="<?= (int)($review['id'] ?? 0) ?>">
                            <select name="review_status" class="form-control">
                                <?php foreach (['approved','pending','rejected','delete'] as $status): ?><option value="<?= $status ?>" <?= (string)($review['status'] ?? '') === $status ? 'selected' : '' ?>><?= $status ?></option><?php endforeach; ?>
                            </select>
                            <button class="btn btn-sm btn-secondary">OK</button>
                        </form>
                    </td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</section>

<section class="card">
    <div class="card-header"><h3>Авторы Marketplace</h3></div>
    <div class="card-body">
        <form method="post" class="market-author-form">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">
            <input type="hidden" name="modules_action" value="save_marketplace_author">
            <input type="text" name="name" class="form-control" placeholder="Имя автора" required>
            <input type="number" name="user_id" class="form-control" placeholder="ID пользователя">
            <input type="text" name="website" class="form-control" placeholder="Сайт">
            <input type="text" name="avatar" class="form-control" placeholder="Аватар URL">
            <button class="btn btn-secondary">Добавить автора</button>
        </form>
        <div class="category-list" style="margin-top:12px;">
            <?php foreach ($marketAuthors as $author): ?>
            <div class="category-row">
                <span style="background:#2f8fa3"></span>
                <strong><?= htmlspecialchars((string)($author['name'] ?? '')) ?></strong>
                <code><?= htmlspecialchars((string)($author['slug'] ?? '')) ?></code>
                <small><?= htmlspecialchars((string)($author['website'] ?? '')) ?></small>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<section class="card">
    <div class="card-header"><h3>Галерея, лицензии и события Marketplace</h3></div>
    <div class="card-body">
        <form method="post" enctype="multipart/form-data" class="market-image-form">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">
            <input type="hidden" name="modules_action" value="add_marketplace_image">
            <select name="product_id" class="form-control" required>
                <option value="">Товар</option>
                <?php foreach ($marketplaceProducts as $product): ?>
                <option value="<?= (int)($product['id'] ?? 0) ?>"><?= htmlspecialchars((string)($product['title'] ?? '')) ?></option>
                <?php endforeach; ?>
            </select>
            <input type="file" name="marketplace_image" class="form-control" accept=".jpg,.jpeg,.png,.gif,.webp">
            <input type="text" name="image_url" class="form-control" placeholder="или URL изображения">
            <input type="text" name="image_title" class="form-control" placeholder="Название">
            <input type="text" name="image_description" class="form-control" placeholder="Описание скриншота">
            <label><input type="checkbox" name="is_cover" value="1"> обложка</label>
            <button class="btn btn-secondary">Добавить скрин</button>
        </form>
        <div class="market-admin-columns">
            <div>
                <h4>Изображения товаров</h4>
                <div class="market-mini-list">
                    <?php if (empty($marketImages)): ?><p>Изображений пока нет.</p><?php endif; ?>
                    <?php foreach (array_slice($marketImages, 0, 20) as $image): ?>
                    <div>
                        <strong><?= htmlspecialchars($productTitles[(int)($image['product_id'] ?? 0)] ?? ('#' . (int)($image['product_id'] ?? 0))) ?></strong>
                        <code><?= htmlspecialchars((string)($image['image_path'] ?? '')) ?></code>
                        <form method="post">
                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">
                            <input type="hidden" name="modules_action" value="delete_marketplace_image">
                            <input type="hidden" name="image_id" value="<?= (int)($image['id'] ?? 0) ?>">
                            <button class="btn btn-sm btn-danger">Удалить</button>
                        </form>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
            <div>
                <h4>Лицензии</h4>
                <div class="market-mini-list">
                    <?php if (empty($marketLicenses)): ?><p>Лицензий пока нет.</p><?php endif; ?>
                    <?php foreach (array_slice($marketLicenses, 0, 20) as $license): ?>
                    <div>
                        <strong><?= htmlspecialchars((string)($license['license_key'] ?? '')) ?></strong>
                        <span>product #<?= (int)($license['product_id'] ?? 0) ?> · order #<?= (int)($license['order_id'] ?? 0) ?> · <?= htmlspecialchars((string)($license['status'] ?? '')) ?></span>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
            <div>
                <h4>Журнал событий</h4>
                <div class="market-mini-list">
                    <?php if (empty($marketEvents)): ?><p>Событий пока нет.</p><?php endif; ?>
                    <?php foreach (array_slice($marketEvents, 0, 20) as $event): ?>
                    <div>
                        <strong><?= htmlspecialchars((string)($event['event_key'] ?? '')) ?></strong>
                        <span>order #<?= (int)($event['order_id'] ?? 0) ?> · <?= htmlspecialchars((string)($event['created_at'] ?? '')) ?></span>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </div>
</section>

<section class="card">
    <div class="card-header"><h3>Журналы платежей и скачиваний</h3></div>
    <div class="card-body">
        <div class="market-admin-columns">
            <div>
                <h4>Платежи</h4>
                <div class="market-mini-list">
                    <?php if (empty($marketPaymentLogs)): ?><p>Логов платежей пока нет.</p><?php endif; ?>
                    <?php foreach (array_slice($marketPaymentLogs, 0, 30) as $log): ?>
                    <div>
                        <strong><?= htmlspecialchars((string)($log['payment_system'] ?? '')) ?> · <?= htmlspecialchars((string)($log['status'] ?? '')) ?></strong>
                        <span>order #<?= (int)($log['order_id'] ?? 0) ?> · <?= number_format((float)($log['amount'] ?? 0), 2, '.', ' ') ?> <?= htmlspecialchars((string)($log['currency'] ?? '')) ?> · sig: <?= !empty($log['signature_valid']) ? 'ok' : 'bad' ?></span>
                        <?php if (!empty($log['error_message'])): ?><code><?= htmlspecialchars((string)$log['error_message']) ?></code><?php endif; ?>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
            <div>
                <h4>Скачивания</h4>
                <div class="market-mini-list">
                    <?php if (empty($marketDownloadLogs)): ?><p>Логов скачиваний пока нет.</p><?php endif; ?>
                    <?php foreach (array_slice($marketDownloadLogs, 0, 30) as $log): ?>
                    <div>
                        <strong><?= htmlspecialchars((string)($log['status'] ?? '')) ?> · file #<?= (int)($log['file_id'] ?? 0) ?></strong>
                        <span>order #<?= (int)($log['order_id'] ?? 0) ?> · user #<?= (int)($log['user_id'] ?? 0) ?> · <?= htmlspecialchars((string)($log['created_at'] ?? '')) ?></span>
                        <?php if (!empty($log['error_message'])): ?><code><?= htmlspecialchars((string)$log['error_message']) ?></code><?php endif; ?>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
            <div>
                <h4>Что защищено</h4>
                <div class="market-mini-list">
                    <div><strong>Файлы</strong><span>Проверка владельца заказа, статуса оплаты, токена, срока и лимита скачиваний.</span></div>
                    <div><strong>Платежи</strong><span>Callback теперь логируется и проверяет подпись, сумму, валюту и повторные уведомления.</span></div>
                    <div><strong>Админка</strong><span>Можно выдать ручной доступ и пересоздать токен скачивания.</span></div>
                </div>
            </div>
        </div>
    </div>
</section>

<style>
.marketplace-grid { display:grid; grid-template-columns:1.15fr 1fr; gap:14px; }
.marketplace-stats { display:grid; grid-template-columns:repeat(auto-fit,minmax(150px,1fr)); gap:10px; margin:14px 0; }
.marketplace-stats div { background:#fff; border:1px solid #e2e8f2; border-radius:8px; padding:12px; }
.marketplace-stats strong { display:block; font-size:1.35rem; color:#173e57; }
.marketplace-stats span { color:#667085; font-size:.82rem; }
.market-checks { display:grid; grid-template-columns:repeat(auto-fit,minmax(190px,1fr)); gap:8px; margin:10px 0; }
.market-checks label { display:flex; gap:8px; align-items:center; }
.payment-title { margin:12px 0 8px; font-size:.95rem; line-height:1.2; }
.payment-stack { display:grid; gap:7px; margin-bottom:12px; }
.payment-card { border:1px solid #e2e8f2; border-radius:7px; padding:8px; background:#f9fbff; }
.payment-card-head { display:flex; gap:7px; align-items:center; margin:0 0 7px; min-height:24px; font-size:.88rem; line-height:1.2; }
.payment-card-head input { margin:0; }
.payment-card-head strong { font-size:.9rem; line-height:1.2; }
.currency-switches { display:flex; align-items:center; flex-wrap:wrap; gap:7px; margin:0 0 8px; font-size:.82rem; color:#4b6474; }
.currency-switches label { display:inline-flex; align-items:center; gap:4px; margin:0; padding:3px 7px; border:1px solid #dbe5ef; border-radius:999px; background:#fff; }
.currency-switches input { margin:0; }
.gateway-fields { display:grid; grid-template-columns:repeat(auto-fit,minmax(180px,1fr)); gap:7px; align-items:end; }
.gateway-fields .form-group { margin:0; min-width:0; }
.gateway-fields label { min-height:14px; margin:0 0 4px; font-size:.76rem; line-height:1.15; color:#5f6b7a; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
.gateway-fields .form-control { height:32px; min-height:32px; padding:0 9px; font-size:.82rem; line-height:32px; border-width:1px; border-radius:6px; }
.category-form { display:grid; grid-template-columns:1fr 160px 70px auto; gap:8px; align-items:center; margin-bottom:12px; }
.category-list { display:grid; gap:8px; }
.category-row { display:grid; grid-template-columns:auto minmax(150px,1fr) minmax(120px,auto) auto; gap:10px; align-items:center; border:1px solid #e2e8f2; border-radius:8px; padding:8px; }
.category-row > span { width:12px; height:12px; border-radius:50%; }
.market-edit-stack { display:grid; gap:10px; }
.market-edit-item { border:1px solid #e2e8f2; border-radius:8px; background:#fff; }
.market-edit-item summary { cursor:pointer; padding:10px 12px; font-weight:600; display:flex; justify-content:space-between; gap:10px; }
.market-edit-form { padding:0 12px 12px; }
.market-files-form,.market-author-form { display:grid; grid-template-columns:1.2fr .6fr 1fr 1fr 1fr auto; gap:8px; align-items:end; }
.market-image-form { display:grid; grid-template-columns:1fr 1fr 1fr 1fr 1fr auto auto; gap:8px; align-items:center; margin-bottom:12px; }
.market-admin-columns { display:grid; grid-template-columns:repeat(3,minmax(0,1fr)); gap:12px; }
.market-admin-columns h4 { margin:0 0 8px; }
.market-mini-list { display:grid; gap:8px; }
.market-mini-list > div,.market-mini-list p { border:1px solid #e2e8f2; border-radius:8px; padding:8px; margin:0; background:#fff; display:grid; gap:4px; overflow:hidden; }
.market-mini-list code,.market-mini-list span { color:#667085; font-size:.78rem; overflow:hidden; text-overflow:ellipsis; }
@media (max-width:1100px) {
    .marketplace-grid,.category-form,.category-row,.market-files-form,.market-author-form,.market-image-form,.market-admin-columns { grid-template-columns:1fr; }
}
</style>
