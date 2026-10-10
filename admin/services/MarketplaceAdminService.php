<?php
/** Enix Platform 2.1.0 — управление Marketplace в административной панели. */
require_once __DIR__ . '/AdminToolBaseService.php';

class MarketplaceAdminService extends AdminToolBaseService
{
    private string $marketplaceSettingsFile;
    private string $marketplaceProductsFile;
    private string $uploadsDir;

    public function __construct($config)
    {
        parent::__construct($config);
        $this->marketplaceSettingsFile = $this->rootDir . '/data/marketplace_settings.php';
        $this->marketplaceProductsFile = $this->rootDir . '/data/marketplace_products.php';
        $this->uploadsDir = $this->rootDir . '/uploads/marketplace';
    }

    public function marketplace($id = null): array {
        $message = '';
        $error = '';
        $settings = $this->loadMarketplaceSettings();
        $products = $this->loadMarketplaceProducts();
        $marketStorage = $this->marketplaceStorage();
        $dbCategories = $marketStorage->categories(true);
        if ($dbCategories) {
            $settings['categories'] = $dbCategories;
        }
        $marketAdminData = $marketStorage->adminData();

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            $action = (string)($_POST['modules_action'] ?? '');

            if ($action === 'toggle_module') {
                $moduleKey = trim((string)($_POST['module_key'] ?? ''));
                $enabled = (int)($_POST['enabled'] ?? 0) === 1;
                $toggleResult = $this->toggleModule($moduleKey, $enabled);
                if ($toggleResult['success']) {
                    $message = 'Статус модуля маркетплейса обновлен.';
                } else {
                    $error = $toggleResult['error'];
                }
            } elseif ($action === 'save_marketplace_settings') {
                $settings = $this->normalizeMarketplaceSettings($_POST, $settings);
                $settings['categories'] = $marketStorage->categories(true);
                if ($this->savePhpArrayFile($this->marketplaceSettingsFile, $settings, 'Enix Platform - настройки маркетплейса')) {
                    $message = 'Настройки маркетплейса сохранены.';
                } else {
                    $error = 'Не удалось сохранить настройки маркетплейса.';
                }
            } elseif ($action === 'add_marketplace_product') {
                $add = $this->addMarketplaceProduct($_POST, $_FILES['product_image'] ?? null, $products, $settings);
                if ($add['success']) {
                    $products = $add['products'];
                    $message = 'Товар добавлен в каталог.';
                } else {
                    $error = $add['error'];
                }
            } elseif ($action === 'add_marketplace_category') {
                $category = $this->normalizeMarketplaceCategory($_POST);
                if ($category['name'] === '') {
                    $error = 'Укажите название категории.';
                } else {
                    $marketStorage->saveCategory($category);
                    $settings['categories'] = $marketStorage->categories(true);
                    if ($this->savePhpArrayFile($this->marketplaceSettingsFile, $settings, 'Enix Platform - настройки маркетплейса')) {
                        $message = 'Категория Marketplace добавлена.';
                    } else {
                        $error = 'Не удалось сохранить категорию Marketplace.';
                    }
                }
            } elseif ($action === 'delete_marketplace_category') {
                $slug = trim((string)($_POST['category_slug'] ?? ''));
                if (!$marketStorage->deleteCategory($slug)) {
                    $error = $slug === 'uncategorized'
                        ? 'Служебную категорию «Без категории» удалить нельзя.'
                        : 'Категория Marketplace не найдена или уже скрыта.';
                } else {
                    $settings['categories'] = $marketStorage->categories(true);
                    if ($this->savePhpArrayFile($this->marketplaceSettingsFile, $settings, 'Enix Platform - настройки маркетплейса')) {
                        $message = 'Категория Marketplace скрыта, связанные товары перенесены в «Без категории».';
                    } else {
                        $error = 'Категория скрыта в базе, но не удалось обновить файл совместимости настроек.';
                    }
                }
            } elseif ($action === 'delete_marketplace_product') {
                $deleteResult = $this->deleteMarketplaceProduct((int)($_POST['product_id'] ?? 0), $products);
                if ($deleteResult['success']) {
                    $products = $deleteResult['products'];
                    $message = 'Товар удален.';
                } else {
                    $error = $deleteResult['error'];
                }
            } elseif ($action === 'toggle_product_status') {
                $toggleResult = $this->toggleMarketplaceProductStatus((int)($_POST['product_id'] ?? 0), $products);
                if ($toggleResult['success']) {
                    $products = $toggleResult['products'];
                    $message = 'Статус товара изменен.';
                } else {
                    $error = $toggleResult['error'];
                }
            } elseif ($action === 'update_marketplace_product') {
                $update = $this->updateMarketplaceProduct($_POST, $_FILES['product_image'] ?? null, $products, $settings);
                if ($update['success']) {
                    $products = $update['products'];
                    $message = 'Товар Marketplace обновлен.';
                } else {
                    $error = $update['error'];
                }
            } elseif ($action === 'add_marketplace_file') {
                $fileResult = $this->addMarketplaceFile($_POST, $_FILES['marketplace_file'] ?? null, $settings);
                if ($fileResult['success']) {
                    $message = 'Файл товара добавлен.';
                } else {
                    $error = $fileResult['error'];
                }
            } elseif ($action === 'delete_marketplace_file') {
                if ($marketStorage->deleteFile((int)($_POST['file_id'] ?? 0))) {
                    $message = 'Файл Marketplace удален.';
                } else {
                    $error = 'Не удалось удалить файл Marketplace.';
                }
            } elseif ($action === 'add_marketplace_image') {
                $imageResult = $this->addMarketplaceImage($_POST, $_FILES['marketplace_image'] ?? null);
                if ($imageResult['success']) {
                    $message = 'Изображение Marketplace добавлено.';
                } else {
                    $error = $imageResult['error'];
                }
            } elseif ($action === 'delete_marketplace_image') {
                if ($marketStorage->deleteProductImage((int)($_POST['image_id'] ?? 0))) {
                    $message = 'Изображение Marketplace удалено.';
                } else {
                    $error = 'Не удалось удалить изображение Marketplace.';
                }
            } elseif ($action === 'update_marketplace_order') {
                if ($marketStorage->updateOrderStatus((int)($_POST['order_id'] ?? 0), (string)($_POST['order_status'] ?? ''))) {
                    $message = 'Статус заказа обновлен.';
                } else {
                    $error = 'Не удалось обновить заказ.';
                }
            } elseif ($action === 'regenerate_marketplace_order_token') {
                if ($marketStorage->regenerateOrderDownloadToken((int)($_POST['order_id'] ?? 0), (int)($settings['download_token_lifetime_days'] ?? 30))) {
                    $message = 'Токен скачивания пересоздан, счетчик скачиваний сброшен.';
                } else {
                    $error = 'Не удалось пересоздать токен скачивания.';
                }
            } elseif ($action === 'moderate_marketplace_review') {
                if ($marketStorage->updateReviewStatus((int)($_POST['review_id'] ?? 0), (string)($_POST['review_status'] ?? ''))) {
                    $message = 'Отзыв Marketplace обработан.';
                } else {
                    $error = 'Не удалось обработать отзыв.';
                }
            } elseif ($action === 'save_marketplace_author') {
                $authorId = $marketStorage->saveAuthor($_POST);
                if ($authorId > 0) {
                    $message = 'Автор Marketplace сохранен.';
                } else {
                    $error = 'Укажите имя автора Marketplace.';
                }
            }
            $products = $this->loadMarketplaceProducts();
            $settings['categories'] = $marketStorage->categories(true);
            $marketAdminData = $marketStorage->adminData();
        }

        usort($products, fn($a, $b) => (int)($b['id'] ?? 0) <=> (int)($a['id'] ?? 0));

        return [
            'modules' => $this->getModulesForView(),
            'marketplaceEnabled' => $this->isModuleEnabled('marketplace'),
            'marketplaceSettings' => $settings,
            'marketplaceProducts' => $products,
            'marketplaceStats' => $this->buildMarketplaceStats($products),
            'marketplaceAdminData' => $marketAdminData,
            'paymentDefinitions' => $this->getPaymentDefinitions(),
            'message' => $message,
            'error' => $error
        ];
    }

    private function loadMarketplaceSettings(): array {
        $defaults = $this->getDefaultMarketplaceSettings();
        if (!file_exists($this->marketplaceSettingsFile)) {
            return $defaults;
        }

        $loaded = require $this->marketplaceSettingsFile;
        if (!is_array($loaded)) {
            return $defaults;
        }

        $settings = array_replace_recursive($defaults, $loaded);
        foreach ($defaults['payments'] as $gateway => $def) {
            if (!isset($settings['payments'][$gateway]) || !is_array($settings['payments'][$gateway])) {
                $settings['payments'][$gateway] = $def;
                continue;
            }
            $settings['payments'][$gateway] = array_replace($def, $settings['payments'][$gateway]);
            $settings['payments'][$gateway]['enabled'] = !empty($settings['payments'][$gateway]['enabled']);
        }

        return $settings;
    }

    private function getDefaultMarketplaceSettings(): array {
        $payments = [];
        foreach ($this->getPaymentDefinitions() as $code => $gateway) {
            $payments[$code] = [
                'enabled' => false,
                'currencies' => $gateway['currencies'] ?? ['RUB'],
            ];
            foreach ($gateway['fields'] as $field => $meta) {
                $payments[$code][$field] = '';
            }
        }

        return [
            'catalog_title' => 'Цифровой маркетплейс',
            'catalog_subtitle' => 'Решения для вашего сайта: модули, темы, услуги и полезные материалы.',
            'currency' => 'RUB',
            'commission_percent' => 5,
            'allow_free_products' => true,
            'moderate_products' => false,
            'moderate_reviews' => true,
            'favorites_enabled' => true,
            'reviews_enabled' => true,
            'discounts_enabled' => true,
            'author_profiles_enabled' => true,
            'seller_mode' => 'admin_only',
            'max_file_size_mb' => 64,
            'allowed_extensions' => 'zip,rar,7z,pdf,txt,mq4,mq5,ex4,ex5',
            'download_limit' => 10,
            'download_token_lifetime_days' => 30,
            'categories' => [
                ['name' => 'Модули', 'slug' => 'modules', 'color' => '#2f8fa3'],
                ['name' => 'Темы', 'slug' => 'themes', 'color' => '#7c3aed'],
                ['name' => 'Плагины', 'slug' => 'plugins', 'color' => '#059669'],
                ['name' => 'Услуги', 'slug' => 'services', 'color' => '#d97706'],
            ],
            'payments' => $payments
        ];
    }

    private function normalizeMarketplaceSettings(array $post, array $current): array {
        $settings = $current;
        $settings['catalog_title'] = trim((string)($post['catalog_title'] ?? $current['catalog_title']));
        $settings['catalog_subtitle'] = trim((string)($post['catalog_subtitle'] ?? $current['catalog_subtitle']));
        $settings['currency'] = strtoupper(trim((string)($post['currency'] ?? $current['currency'])));
        if (!in_array($settings['currency'], ['RUB', 'USD'], true)) {
            $settings['currency'] = 'RUB';
        }

        $settings['commission_percent'] = max(0, min(99, (int)($post['commission_percent'] ?? $current['commission_percent'])));
        $settings['allow_free_products'] = !empty($post['allow_free_products']);
        $settings['moderate_products'] = !empty($post['moderate_products']);
        $settings['moderate_reviews'] = !empty($post['moderate_reviews']);
        $settings['favorites_enabled'] = !empty($post['favorites_enabled']);
        $settings['reviews_enabled'] = !empty($post['reviews_enabled']);
        $settings['discounts_enabled'] = !empty($post['discounts_enabled']);
        $settings['author_profiles_enabled'] = !empty($post['author_profiles_enabled']);
        $sellerMode = (string)($post['seller_mode'] ?? $current['seller_mode'] ?? 'admin_only');
        $settings['seller_mode'] = in_array($sellerMode, ['admin_only', 'admin_and_sellers'], true) ? $sellerMode : 'admin_only';
        $settings['max_file_size_mb'] = max(1, min(512, (int)($post['max_file_size_mb'] ?? $current['max_file_size_mb'] ?? 64)));
        $settings['allowed_extensions'] = trim((string)($post['allowed_extensions'] ?? $current['allowed_extensions'] ?? 'zip,rar,7z,pdf,txt,mq4,mq5,ex4,ex5'));
        $settings['download_limit'] = max(0, min(1000, (int)($post['download_limit'] ?? $current['download_limit'] ?? 10)));
        $settings['download_token_lifetime_days'] = max(0, min(3650, (int)($post['download_token_lifetime_days'] ?? $current['download_token_lifetime_days'] ?? 30)));
        $settings['categories'] = $this->uniqueMarketplaceCategories((array)($current['categories'] ?? []));

        $paymentsPost = (array)($post['payments'] ?? []);
        $paymentsEnabled = (array)($post['payments_enabled'] ?? []);
        foreach ($this->getPaymentDefinitions() as $code => $meta) {
            if (!isset($settings['payments'][$code]) || !is_array($settings['payments'][$code])) {
                $settings['payments'][$code] = ['enabled' => false];
            }

            $settings['payments'][$code]['enabled'] = in_array($code, $paymentsEnabled, true);
            $postedCurrencies = (array)($paymentsPost[$code]['currencies'] ?? []);
            $currencies = array_values(array_intersect(['RUB', 'USD'], array_map(static fn($item) => strtoupper(trim((string)$item)), $postedCurrencies)));
            $settings['payments'][$code]['currencies'] = !empty($currencies) ? $currencies : (array)($meta['currencies'] ?? ['RUB']);
            foreach ($meta['fields'] as $field => $fieldMeta) {
                $settings['payments'][$code][$field] = trim((string)($paymentsPost[$code][$field] ?? ''));
            }
        }

        return $settings;
    }

    private function loadMarketplaceProducts(): array {
        $settings = $this->loadMarketplaceSettings();
        $legacy = [];
        if (file_exists($this->marketplaceProductsFile)) {
            $products = require $this->marketplaceProductsFile;
            $legacy = is_array($products) ? $products : [];
        }
        $storage = $this->marketplaceStorage();
        $storage->importLegacyCatalogOnce($legacy, $settings);
        return $storage->allProducts($settings);
    }

    private function saveMarketplaceProducts(array $products): bool {
        $settings = $this->loadMarketplaceSettings();
        $storage = $this->marketplaceStorage();
        foreach ($products as $product) {
            if (is_array($product)) {
                $storage->saveProduct($product, $settings);
            }
        }
        return true;
    }

    private function addMarketplaceProduct(array $post, $uploadedImage, array $products, array $settings): array {
        $title = trim((string)($post['title'] ?? ''));
        $category = trim((string)($post['category'] ?? ''));
        $description = trim((string)($post['description'] ?? ''));
        $shortDescription = trim((string)($post['short_description'] ?? ''));
        $downloadUrl = trim((string)($post['download_url'] ?? ''));
        $imageUrlManual = trim((string)($post['image_url'] ?? ''));
        $price = (float)str_replace(',', '.', (string)($post['price'] ?? '0'));
        $isActive = !empty($post['is_active']);
        $status = $isActive ? 'published' : 'draft';

        if ($title === '') {
            return ['success' => false, 'error' => 'Укажите название товара.'];
        }
        if ($price < 0 || ($price <= 0 && empty($settings['allow_free_products']))) {
            return ['success' => false, 'error' => 'Цена товара должна быть больше нуля.'];
        }
        if ($description === '') {
            return ['success' => false, 'error' => 'Добавьте описание товара.'];
        }

        $imagePath = $imageUrlManual;
        if (is_array($uploadedImage) && !empty($uploadedImage['tmp_name']) && (int)($uploadedImage['error'] ?? 1) === UPLOAD_ERR_OK) {
            $upload = $this->storeMarketplaceImage($uploadedImage);
            if (!$upload['success']) {
                return ['success' => false, 'error' => $upload['error']];
            }
            $imagePath = $upload['path'];
        }

        $nextId = 1;
        foreach ($products as $row) {
            $rowId = (int)($row['id'] ?? 0);
            if ($rowId >= $nextId) {
                $nextId = $rowId + 1;
            }
        }

        $slug = $this->slugify($title);
        if ($slug === '') {
            $slug = 'product-' . $nextId;
        }

        $products[] = [
            'id' => $nextId,
            'slug' => $slug,
            'title' => $title,
            'category' => $category !== '' ? $category : 'Без категории',
            'category_slug' => $this->slugify($category !== '' ? $category : 'Без категории'),
            'short_description' => $shortDescription,
            'description' => $description,
            'price' => round($price, 2),
            'currency' => $settings['currency'] ?? 'RUB',
            'image' => $imagePath,
            'download_url' => $downloadUrl,
            'version' => trim((string)($post['version'] ?? '2.1.0')) ?: '2.1.0',
            'compatibility' => trim((string)($post['compatibility'] ?? 'Enix Platform')) ?: 'Enix Platform',
            'license' => trim((string)($post['license'] ?? 'Standard')) ?: 'Standard',
            'author_name' => trim((string)($post['author_name'] ?? 'Enix Market')) ?: 'Enix Market',
            'author_id' => (int)($post['author_id'] ?? 0),
            'discount_percent' => max(0, min(99, (int)($post['discount_percent'] ?? 0))),
            'is_featured' => !empty($post['is_featured']),
            'sales_count' => max(0, (int)($post['sales_count'] ?? 0)),
            'downloads_count' => max(0, (int)($post['downloads_count'] ?? 0)),
            'views_count' => max(0, (int)($post['views_count'] ?? 0)),
            'rating_avg' => max(0, min(5, (float)str_replace(',', '.', (string)($post['rating_avg'] ?? 0)))),
            'rating_count' => max(0, (int)($post['rating_count'] ?? 0)),
            'status' => $status,
            'is_active' => $isActive,
            'created_at' => date('Y-m-d H:i:s')
        ];

        if (!$this->saveMarketplaceProducts([$products[array_key_last($products)]])) {
            return ['success' => false, 'error' => 'Не удалось сохранить товар в базе данных.'];
        }

        return ['success' => true, 'products' => $this->loadMarketplaceProducts()];
    }

    private function updateMarketplaceProduct(array $post, $uploadedImage, array $products, array $settings): array {
        $productId = (int)($post['product_id'] ?? 0);
        if ($productId <= 0) {
            return ['success' => false, 'error' => 'Не указан товар Marketplace.'];
        }

        $found = false;
        $updatedProduct = null;
        foreach ($products as &$product) {
            if ((int)($product['id'] ?? 0) !== $productId) {
                continue;
            }

            $title = trim((string)($post['title'] ?? $product['title'] ?? ''));
            $category = trim((string)($post['category'] ?? $product['category'] ?? ''));
            $description = trim((string)($post['description'] ?? $product['description'] ?? ''));
            $price = (float)str_replace(',', '.', (string)($post['price'] ?? $product['price'] ?? '0'));

            if ($title === '') {
                unset($product);
                return ['success' => false, 'error' => 'Укажите название товара.'];
            }
            if ($description === '') {
                unset($product);
                return ['success' => false, 'error' => 'Добавьте описание товара.'];
            }
            if ($price < 0 || ($price <= 0 && empty($settings['allow_free_products']))) {
                unset($product);
                return ['success' => false, 'error' => 'Цена товара должна быть больше нуля.'];
            }

            $imagePath = trim((string)($post['image_url'] ?? $product['image'] ?? ''));
            if (is_array($uploadedImage) && !empty($uploadedImage['tmp_name']) && (int)($uploadedImage['error'] ?? 1) === UPLOAD_ERR_OK) {
                $upload = $this->storeMarketplaceImage($uploadedImage);
                if (!$upload['success']) {
                    unset($product);
                    return ['success' => false, 'error' => $upload['error']];
                }
                $imagePath = $upload['path'];
            }

            $slug = trim((string)($post['slug'] ?? $product['slug'] ?? ''));
            if ($slug === '') {
                $slug = $this->slugify($title) ?: ('product-' . $productId);
            }

            $product = array_replace($product, [
                'slug' => $slug,
                'title' => $title,
                'category' => $category !== '' ? $category : 'Без категории',
                'category_slug' => $this->slugify($category !== '' ? $category : 'Без категории'),
                'short_description' => trim((string)($post['short_description'] ?? $product['short_description'] ?? '')),
                'description' => $description,
                'price' => round($price, 2),
                'currency' => $settings['currency'] ?? ($product['currency'] ?? 'RUB'),
                'image' => $imagePath,
                'download_url' => trim((string)($post['download_url'] ?? $product['download_url'] ?? '')),
                'version' => trim((string)($post['version'] ?? $product['version'] ?? '2.1.0')) ?: '2.1.0',
                'compatibility' => trim((string)($post['compatibility'] ?? $product['compatibility'] ?? 'Enix Platform')) ?: 'Enix Platform',
                'license' => trim((string)($post['license'] ?? $product['license'] ?? 'Standard')) ?: 'Standard',
                'author_name' => trim((string)($post['author_name'] ?? $product['author_name'] ?? 'Enix Market')) ?: 'Enix Market',
                'author_id' => (int)($post['author_id'] ?? $product['author_id'] ?? 0),
                'discount_percent' => max(0, min(99, (int)($post['discount_percent'] ?? $product['discount_percent'] ?? 0))),
                'is_featured' => !empty($post['is_featured']),
                'status' => !empty($post['is_active']) ? 'published' : 'hidden',
                'is_active' => !empty($post['is_active']),
                'meta_title' => trim((string)($post['meta_title'] ?? $product['meta_title'] ?? '')),
                'meta_description' => trim((string)($post['meta_description'] ?? $product['meta_description'] ?? '')),
                'meta_keywords' => trim((string)($post['meta_keywords'] ?? $product['meta_keywords'] ?? '')),
                'updated_at' => date('Y-m-d H:i:s'),
            ]);
            $updatedProduct = $product;
            $found = true;
            break;
        }
        unset($product);

        if (!$found) {
            return ['success' => false, 'error' => 'Товар Marketplace не найден.'];
        }
        if (!$this->saveMarketplaceProducts([$updatedProduct])) {
            return ['success' => false, 'error' => 'Не удалось сохранить товар Marketplace.'];
        }

        return ['success' => true, 'products' => $this->loadMarketplaceProducts()];
    }

    private function addMarketplaceFile(array $post, $uploadedFile, array $settings): array {
        $productId = (int)($post['product_id'] ?? 0);
        if ($productId <= 0) {
            return ['success' => false, 'error' => 'Выберите товар для файла.'];
        }

        $externalUrl = trim((string)($post['file_url'] ?? ''));
        $version = trim((string)($post['version'] ?? '2.1.0')) ?: '2.1.0';
        $title = trim((string)($post['file_title'] ?? ''));

        if ($externalUrl !== '') {
            $name = basename((string)parse_url($externalUrl, PHP_URL_PATH)) ?: ('marketplace-' . $productId . '.zip');
            $this->marketplaceStorage()->addFile($productId, $version, $title, $externalUrl, $name, 0, '', true);
            return ['success' => true];
        }

        if (!is_array($uploadedFile) || empty($uploadedFile['tmp_name']) || (int)($uploadedFile['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            return ['success' => false, 'error' => 'Загрузите файл товара или укажите URL файла.'];
        }

        $allowed = array_filter(array_map('trim', explode(',', strtolower((string)($settings['allowed_extensions'] ?? 'zip,rar,7z,pdf,txt')))));
        $maxBytes = max(1, (int)($settings['max_file_size_mb'] ?? 64)) * 1024 * 1024;
        try {
            $stored = \Enix\Security\MediaUploadService::storeDownload(
                $uploadedFile,
                'uploads/marketplace/files',
                $allowed,
                $maxBytes,
                'product-' . $productId
            );
        } catch (\Throwable $e) {
            return ['success' => false, 'error' => $e->getMessage()];
        }

        $this->marketplaceStorage()->addFile(
            $productId,
            $version,
            $title,
            '/' . (string)$stored['path'],
            (string)$stored['file_name'],
            (int)$stored['size'],
            (string)$stored['mime_type'],
            true
        );

        return ['success' => true];
    }

    private function addMarketplaceImage(array $post, $uploadedImage): array {
        $productId = (int)($post['product_id'] ?? 0);
        if ($productId <= 0) {
            return ['success' => false, 'error' => 'Выберите товар для изображения.'];
        }

        $imageUrl = trim((string)($post['image_url'] ?? ''));
        if (is_array($uploadedImage) && !empty($uploadedImage['tmp_name']) && (int)($uploadedImage['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
            $upload = $this->storeMarketplaceImage($uploadedImage);
            if (!$upload['success']) {
                return ['success' => false, 'error' => $upload['error']];
            }
            $imageUrl = (string)$upload['path'];
        }

        if ($imageUrl === '') {
            return ['success' => false, 'error' => 'Загрузите изображение или укажите URL.'];
        }

        $imageId = $this->marketplaceStorage()->addProductImage(
            $productId,
            $imageUrl,
            trim((string)($post['image_title'] ?? '')),
            trim((string)($post['image_description'] ?? '')),
            !empty($post['is_cover'])
        );

        return ['success' => $imageId > 0, 'error' => $imageId > 0 ? '' : 'Не удалось сохранить изображение Marketplace.'];
    }

    private function deleteMarketplaceProduct(int $productId, array $products): array {
        if ($productId <= 0) {
            return ['success' => false, 'error' => 'Не указан идентификатор для удаления.'];
        }

        $filtered = [];
        $deleted = null;
        foreach ($products as $product) {
            if ((int)($product['id'] ?? 0) === $productId) {
                $deleted = $product;
                continue;
            }
            $filtered[] = $product;
        }

        if ($deleted === null) {
            return ['success' => false, 'error' => 'Товар не найден.'];
        }

        $image = (string)($deleted['image'] ?? '');
        if ($image !== '' && str_starts_with($image, '/uploads/marketplace/')) {
            $local = dirname(__DIR__, 2) . $image;
            if (is_file($local)) {
                @unlink($local);
            }
        }

        if (!$this->marketplaceStorage()->deleteProduct($productId)) {
            return ['success' => false, 'error' => 'Не удалось удалить товар из хранилища.'];
        }

        return ['success' => true, 'products' => $this->loadMarketplaceProducts()];
    }

    private function toggleMarketplaceProductStatus(int $productId, array $products): array {
        if ($productId <= 0) {
            return ['success' => false, 'error' => 'Не указан товар.'];
        }

        if (!$this->marketplaceStorage()->toggleProductStatus($productId)) {
            return ['success' => false, 'error' => 'Товар не найден.'];
        }

        return ['success' => true, 'products' => $this->loadMarketplaceProducts()];
    }

    private function normalizeMarketplaceCategory(array $post): array {
        $name = trim((string)($post['category_name'] ?? ''));
        $slug = trim((string)($post['category_slug'] ?? ''));
        if ($slug === '') {
            $slug = $this->slugify($name);
        }
        return [
            'name' => $name,
            'slug' => $slug,
            'description' => trim((string)($post['category_description'] ?? '')),
            'color' => preg_match('/^#[0-9a-f]{6}$/i', (string)($post['category_color'] ?? ''))
                ? (string)$post['category_color']
                : '#2f8fa3',
        ];
    }

    private function uniqueMarketplaceCategories(array $categories): array {
        $result = [];
        foreach ($categories as $category) {
            if (is_string($category)) {
                $category = ['name' => $category];
            }
            if (!is_array($category)) {
                continue;
            }
            $name = trim((string)($category['name'] ?? ''));
            if ($name === '') {
                continue;
            }
            $slug = trim((string)($category['slug'] ?? $this->slugify($name)));
            if ($slug === '') {
                continue;
            }
            $result[$slug] = [
                'name' => $name,
                'slug' => $slug,
                'description' => trim((string)($category['description'] ?? '')),
                'color' => preg_match('/^#[0-9a-f]{6}$/i', (string)($category['color'] ?? ''))
                    ? (string)$category['color']
                    : '#2f8fa3',
            ];
        }
        return array_values($result);
    }

    private function buildMarketplaceStats(array $products): array {
        $stats = [
            'total' => count($products),
            'published' => 0,
            'hidden' => 0,
            'sales' => 0,
            'downloads' => 0,
            'views' => 0,
        ];
        foreach ($products as $product) {
            if (!empty($product['is_active']) || (($product['status'] ?? '') === 'published')) {
                $stats['published']++;
            } else {
                $stats['hidden']++;
            }
            $stats['sales'] += (int)($product['sales_count'] ?? 0);
            $stats['downloads'] += (int)($product['downloads_count'] ?? 0);
            $stats['views'] += (int)($product['views_count'] ?? 0);
        }
        return $stats;
    }

    private function storeMarketplaceImage(array $file): array {
        $allowedMimes = [
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/gif' => 'gif',
            'image/webp' => 'webp',
        ];

        $validated = \Enix\Security\ImageUploadService::validateImageUpload(
            $file,
            $allowedMimes,
            5 * 1024 * 1024,
            [
                'missing' => 'Файл изображения не найден.',
                'empty' => 'Пустой файл изображения.',
                'too_large' => 'Размер файла не должен превышать 5 МБ.',
                'invalid_type' => 'Допускаются только изображения JPG, PNG, GIF, WEBP.',
            ]
        );
        if (empty($validated['success'])) {
            return ['success' => false, 'error' => (string)($validated['error'] ?? 'Ошибка загрузки изображения.')];
        }

        if (!\Enix\Security\ImageUploadService::ensureDirectory($this->uploadsDir)) {
            return ['success' => false, 'error' => 'Не удалось создать папку uploads/marketplace.'];
        }

        $fileName = \Enix\Security\ImageUploadService::generateFileName('product', (string)$validated['extension']);
        $targetPath = $this->uploadsDir . '/' . $fileName;
        if (!\Enix\Security\ImageUploadService::moveUploadedFile((string)$validated['tmp_name'], $targetPath)) {
            return ['success' => false, 'error' => 'Ошибка перемещения загруженного файла.'];
        }

        return ['success' => true, 'path' => '/uploads/marketplace/' . $fileName];
    }

    private function getPaymentDefinitions(): array {
        return [
            'robokassa' => [
                'title' => 'ROBOKASSA',
                'currencies' => ['RUB'],
                'fields' => [
                    'merchant_login' => ['label' => 'Merchant Login'],
                    'password_1' => ['label' => 'Пароль #1'],
                    'password_2' => ['label' => 'Пароль #2']
                ]
            ],
            'yookassa' => [
                'title' => 'YooKassa',
                'currencies' => ['RUB'],
                'fields' => [
                    'shop_id' => ['label' => 'Shop ID'],
                    'secret_key' => ['label' => 'Secret Key'],
                    'payment_url' => ['label' => 'URL платежной формы/API-прокси']
                ]
            ],
            'yandexpay' => [
                'title' => 'Yandex Pay',
                'currencies' => ['RUB'],
                'fields' => [
                    'merchant_id' => ['label' => 'Merchant ID'],
                    'api_key' => ['label' => 'API Key'],
                    'payment_url' => ['label' => 'URL платежной формы/API-прокси']
                ]
            ],
            'mirpay' => [
                'title' => 'Mir Pay',
                'currencies' => ['RUB'],
                'fields' => [
                    'merchant_id' => ['label' => 'Merchant ID'],
                    'api_key' => ['label' => 'API Key'],
                    'payment_url' => ['label' => 'URL платежной формы/API-прокси']
                ]
            ],
            'sbp' => [
                'title' => 'СБП',
                'currencies' => ['RUB'],
                'fields' => [
                    'merchant_id' => ['label' => 'Merchant ID'],
                    'token' => ['label' => 'Token'],
                    'payment_url' => ['label' => 'URL платежной формы/API-прокси']
                ]
            ],
            'tbank' => [
                'title' => 'T-Bank / Эквайринг',
                'currencies' => ['RUB'],
                'fields' => [
                    'terminal_key' => ['label' => 'Terminal Key'],
                    'secret_key' => ['label' => 'Secret Key'],
                    'payment_url' => ['label' => 'URL платежной формы/API-прокси']
                ]
            ],
            'webmoney' => [
                'title' => 'WebMoney',
                'currencies' => ['RUB', 'USD'],
                'fields' => [
                    'purse' => ['label' => 'Кошелек получателя'],
                    'secret_key' => ['label' => 'Secret Key'],
                    'success_url' => ['label' => 'Success URL'],
                    'fail_url' => ['label' => 'Fail URL']
                ]
            ],
            'volet' => [
                'title' => 'Volet',
                'currencies' => ['USD'],
                'fields' => [
                    'merchant_id' => ['label' => 'Merchant ID'],
                    'api_key' => ['label' => 'API Key / Secret'],
                    'payment_url' => ['label' => 'URL платежной формы/API-прокси']
                ]
            ],
            'yoomoney' => [
                'title' => 'ЮMoney',
                'currencies' => ['RUB'],
                'fields' => [
                    'receiver' => ['label' => 'Номер кошелька / receiver'],
                    'secret_key' => ['label' => 'Secret / notification secret'],
                    'label_prefix' => ['label' => 'Префикс label']
                ]
            ],
            'freekassa' => [
                'title' => 'FreeKassa',
                'currencies' => ['RUB', 'USD'],
                'fields' => [
                    'merchant_id' => ['label' => 'Merchant ID'],
                    'secret_1' => ['label' => 'Secret #1'],
                    'secret_2' => ['label' => 'Secret #2']
                ]
            ],
            'unitpay' => [
                'title' => 'UnitPay',
                'currencies' => ['RUB', 'USD'],
                'fields' => [
                    'public_key' => ['label' => 'Public Key'],
                    'secret_key' => ['label' => 'Secret Key']
                ]
            ],
            'payeer' => [
                'title' => 'Payeer',
                'currencies' => ['USD'],
                'fields' => [
                    'shop_id' => ['label' => 'Shop ID'],
                    'secret_key' => ['label' => 'Secret Key']
                ]
            ],
            'perfectmoney' => [
                'title' => 'Perfect Money',
                'currencies' => ['USD'],
                'fields' => [
                    'payee_account' => ['label' => 'Payee Account'],
                    'alternate_passphrase' => ['label' => 'Alternate Passphrase']
                ]
            ],
            'cryptocloud' => [
                'title' => 'CryptoCloud',
                'currencies' => ['USD'],
                'fields' => [
                    'shop_id' => ['label' => 'Shop ID'],
                    'api_key' => ['label' => 'API Key'],
                    'payment_url' => ['label' => 'URL платежной формы/API-прокси']
                ]
            ],
            'cryptomus' => [
                'title' => 'Cryptomus',
                'currencies' => ['USD'],
                'fields' => [
                    'merchant_id' => ['label' => 'Merchant ID'],
                    'api_key' => ['label' => 'API Key'],
                    'payment_url' => ['label' => 'URL платежной формы/API-прокси']
                ]
            ],
            'cloudpayments' => [
                'title' => 'CloudPayments',
                'currencies' => ['RUB', 'USD'],
                'fields' => [
                    'public_id' => ['label' => 'Public ID'],
                    'api_secret' => ['label' => 'API Secret']
                ]
            ],
            'manual_card' => [
                'title' => 'Ручной перевод на карту',
                'currencies' => ['RUB'],
                'fields' => [
                    'details' => ['label' => 'Реквизиты'],
                    'comment_hint' => ['label' => 'Комментарий к платежу']
                ]
            ],
            'manual_crypto' => [
                'title' => 'Ручной перевод crypto/USDT',
                'currencies' => ['USD'],
                'fields' => [
                    'wallet' => ['label' => 'Кошелек'],
                    'network' => ['label' => 'Сеть']
                ]
            ]
        ];
    }

}
