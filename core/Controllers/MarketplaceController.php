<?php

namespace Enix\Controllers;

use Enix\Services\Marketplace\MarketplaceStorageService;
use Enix\Services\Marketplace\PhysicalMarketplaceService;
use DomainException;
use Enix\Services\MailService;

class MarketplaceController extends BaseController
{
    private string $settingsFile = DATA_DIR . '/marketplace_settings.php';
    private string $productsFile = DATA_DIR . '/marketplace_products.php';
    private ?MarketplaceStorageService $marketplaceStorage = null;
    private ?PhysicalMarketplaceService $physicalService = null;

    public function indexAction(): void
    {
        if (!$this->isMarketplaceEnabled()) {
            http_response_code(404);
            $this->render('404');
            return;
        }

        $settings = $this->loadSettings();
        $allProducts = $this->normalizeProducts($this->loadProducts(), $settings);
        $products = array_values(array_filter($allProducts, static fn($item) => ($item['status'] ?? 'published') === 'published'));
        $user = $this->getCurrentUser();
        $favoriteIds = $user ? $this->marketplaceStorage()->userFavoriteIds((int)$user['id']) : [];
        $requestedPath = trim((string)(parse_url((string)($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH) ?: ''), '/');
        $marketplaceRootPath = trim((string)(parse_url(url('marketplace'), PHP_URL_PATH) ?: 'marketplace'), '/');
        $showSiteBackHome = $requestedPath !== $marketplaceRootPath;

        $q = trim((string)($_GET['q'] ?? ''));
        $category = trim((string)($_GET['category'] ?? ''));
        $sort = trim((string)($_GET['sort'] ?? 'popular'));

        if ($q !== '') {
            $qLower = mb_strtolower($q);
            $products = array_values(array_filter($products, static function ($item) use ($qLower) {
                $title = mb_strtolower((string)($item['title'] ?? ''));
                $description = mb_strtolower((string)($item['description'] ?? ''));
                $categoryName = mb_strtolower((string)($item['category'] ?? ''));
                return str_contains($title, $qLower)
                    || str_contains($description, $qLower)
                    || str_contains($categoryName, $qLower);
            }));
        }

        if ($category !== '') {
            $products = array_values(array_filter($products, static fn($item) =>
                (string)($item['category_slug'] ?? '') === $category || (string)($item['category'] ?? '') === $category
            ));
        }

        $products = $this->sortProducts($products, $sort);
        $categories = $this->buildCategories($settings, $allProducts);
        $activeCategoryMeta = $this->resolveMarketplaceCategory($categories, $category);
        $preferredCurrency = $this->resolvePreferredCurrency($settings);
        $availablePayments = $this->getEnabledPayments($settings, $preferredCurrency);

        $this->addMarketplaceBreadcrumbs();
        if ($activeCategoryMeta) {
            $this->addBreadcrumb((string)($activeCategoryMeta['name'] ?? 'Категория'), '');
        } elseif ($q !== '') {
            $this->addBreadcrumb('Поиск', '');
        }

        $this->setMeta([
            'title' => (string)($settings['catalog_title'] ?? 'Marketplace'),
            'description' => (string)($settings['catalog_subtitle'] ?? 'Каталог цифровых товаров'),
            'canonical' => url('marketplace'),
            'og_type' => 'website',
            'robots' => ($q !== '' || $category !== '') ? 'noindex,follow' : 'index,follow',
        ]);

        $this->render('marketplace/index', [
            'marketplace_settings' => $settings,
            'marketplace_products' => $products,
            'marketplace_categories' => $categories,
            'marketplace_active_category' => $category,
            'marketplace_query' => $q,
            'marketplace_sort' => $sort,
            'marketplace_payments' => $availablePayments,
            'marketplace_preferred_currency' => $preferredCurrency,
            'marketplace_sidebar' => $this->buildMarketplaceSidebar($allProducts, $categories),
            'marketplace_featured' => $this->filterFeatured($allProducts),
            'marketplace_favorite_ids' => $favoriteIds,
            'flash' => $this->getFlash(),
            'current_page' => 'marketplace',
            'show_site_back_home' => $showSiteBackHome,
            'hide_sidebar' => true,
            'layout_context' => 'marketplace',
        ]);
    }

    public function categoryAction(): void
    {
        $_GET['category'] = rawurldecode((string)$this->param('slug', ''));
        $this->indexAction();
    }

    public function viewAction(): void
    {
        if (!$this->isMarketplaceEnabled()) {
            http_response_code(404);
            $this->render('404');
            return;
        }

        $id = (int)$this->param('id', 0);
        if ($id <= 0) {
            http_response_code(404);
            $this->render('404');
            return;
        }

        $settings = $this->loadSettings();
        $allProducts = $this->normalizeProducts($this->loadProducts(), $settings);
        $categories = $this->buildCategories($settings, $allProducts);
        $product = null;
        foreach ($allProducts as $row) {
            if ((int)($row['id'] ?? 0) === $id && ($row['status'] ?? 'published') === 'published') {
                $product = $row;
                break;
            }
        }

        if (!$product) {
            http_response_code(404);
            $this->render('404');
            return;
        }

        $requestedPath = trim((string)(parse_url((string)($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH) ?: ''), '/');
        $expectedPath = trim((string)(parse_url($this->productUrl($product), PHP_URL_PATH) ?: ''), '/');
        if ($expectedPath !== '' && $requestedPath !== '' && $requestedPath !== $expectedPath) {
            $slugPart = preg_match('#^marketplace/product/' . $id . '-([^/]+)$#', $requestedPath, $m) ? (string)$m[1] : '';
            if ($slugPart !== '' && $this->marketplaceStorage()->findRedirect($id, $slugPart)) {
                $this->redirect($this->productUrl($product), 301);
                return;
            }
            $this->redirect($this->productUrl($product), 301);
            return;
        }

        $this->marketplaceStorage()->incrementProductCounter($id, 'views_count');
        $productCategory = $this->resolveMarketplaceCategory(
            $categories,
            (string)($product['category_slug'] ?? ''),
            (string)($product['category'] ?? '')
        );
        $preferredCurrency = $this->resolvePreferredCurrency($settings);
        $availablePayments = $this->getEnabledPayments($settings, $preferredCurrency);

        $this->addMarketplaceBreadcrumbs();
        if ($productCategory) {
            $categorySlug = trim((string)($productCategory['slug'] ?? ''));
            $this->addBreadcrumb(
                (string)($productCategory['name'] ?? 'Категория'),
                $categorySlug !== '' ? url('marketplace/category/' . $categorySlug) : ''
            );
        }
        $this->addBreadcrumb((string)($product['title'] ?? 'Товар'), '');

        $this->setMeta([
            'title' => (string)($product['title'] ?? 'Товар'),
            'description' => generate_description((string)($product['description'] ?? ''), 180),
            'keywords' => generate_keywords((string)($product['description'] ?? ''), 10),
            'canonical' => $this->productUrl($product),
            'og_type' => 'product',
        ]);

        $this->render('marketplace/view', [
            'marketplace_settings' => $settings,
            'marketplace_product' => $product,
            'marketplace_payments' => $availablePayments,
            'marketplace_preferred_currency' => $preferredCurrency,
            'marketplace_sidebar' => $this->buildMarketplaceSidebar($allProducts, $categories, $id),
            'marketplace_related' => $this->relatedProducts($allProducts, $product),
            'marketplace_files' => $this->marketplaceStorage()->productFiles($id, true),
            'marketplace_images' => $this->marketplaceStorage()->productImages($id),
            'marketplace_versions' => $this->marketplaceStorage()->productVersions($id, true),
            'marketplace_reviews' => $this->marketplaceStorage()->productReviews($id, true),
            'marketplace_is_favorite' => $this->getCurrentUser() ? $this->marketplaceStorage()->isFavorite($id, (int)$this->getCurrentUser()['id']) : false,
            'marketplace_user_has_access' => $this->getCurrentUser() ? $this->marketplaceStorage()->userHasAccess($id, (int)$this->getCurrentUser()['id']) : false,
            'marketplace_user_orders' => $this->getCurrentUser() ? $this->marketplaceStorage()->userOrders((int)$this->getCurrentUser()['id']) : [],
            'flash' => $this->getFlash(),
            'current_page' => 'marketplace',
            'hide_sidebar' => true,
            'layout_context' => 'marketplace',
        ]);
    }

    public function buyAction(): void
    {
        if (!$this->isMarketplaceEnabled()) {
            http_response_code(404);
            $this->render('404');
            return;
        }
        $this->requireAuth();
        if (!$this->verifyMarketplaceCsrf()) {
            $this->flash('error', 'Сессия устарела. Повторите действие.');
            $this->redirect($this->currentProductRedirect());
            return;
        }

        $product = $this->findPublishedProduct((int)$this->param('id', 0));
        if (!$product) {
            http_response_code(404);
            $this->render('404');
            return;
        }

        if (($product['product_type'] ?? '') === 'physical') {
            $this->cartAddAction();
            return;
        }
        $settings = $this->loadSettings();
        $preferredCurrency = $this->resolvePreferredCurrency($settings);
        $order = $this->marketplaceStorage()->createOrder($product, $this->getCurrentUser() ?: [], trim((string)($_POST['payment_method'] ?? 'manual')), $preferredCurrency, $this->buildPaymentContext($_POST));
        $this->notifyMarketplaceOrder($order, [$product]);
        if (($order['status'] ?? '') === 'paid') {
            $this->flash('success', 'Заказ создан. Бесплатный товар доступен для скачивания.');
        } else {
            $this->flash('success', 'Заказ создан. После подтверждения оплаты файлы появятся в карточке товара.');
        }
        $this->redirect($this->productUrl($product));
    }

    public function cartAction(): void
    {
        if (!$this->isMarketplaceEnabled()) {
            http_response_code(404);
            $this->render('404');
            return;
        }

        $settings = $this->loadSettings();
        $products = $this->normalizeProducts($this->loadProducts(), $settings);
        $cart = $this->marketplaceCart();
        $cartProducts = [];
        foreach ($products as $product) {
            if (isset($cart[(int)$product['id']]) && ($product['status'] ?? '') === 'published') {
                $product['cart_quantity'] = ($product['product_type'] ?? '') === 'physical' ? (int)$cart[(int)$product['id']] : 1;
                $cartProducts[] = $product;
            }
        }
        $preferredCurrency = $this->resolvePreferredCurrency($settings);
        $availablePayments = $this->getEnabledPayments($settings, $preferredCurrency);

        $this->setMeta([
            'title' => 'Корзина Marketplace',
            'robots' => 'noindex,nofollow',
            'canonical' => url('marketplace/cart'),
        ]);

        $this->addMarketplaceBreadcrumbs();
        $this->addBreadcrumb('Корзина', '');
        $this->render('marketplace/cart', [
            'marketplace_settings' => $settings,
            'marketplace_cart_products' => $cartProducts,
            'marketplace_payments' => $availablePayments,
            'marketplace_preferred_currency' => $preferredCurrency,
            'flash' => $this->getFlash(),
            'current_page' => 'marketplace',
            'hide_sidebar' => true,
            'layout_context' => 'marketplace',
        ]);
    }

    public function cartAddAction(): void
    {
        if (!$this->isMarketplaceEnabled()) {
            http_response_code(404);
            $this->render('404');
            return;
        }
        if (!$this->verifyMarketplaceCsrf()) {
            $this->flash('error', 'Сессия устарела. Повторите действие.');
            $this->redirect($this->currentProductRedirect());
            return;
        }
        $product = $this->findPublishedProduct((int)$this->param('id', 0));
        if (($product['product_type'] ?? '')==='physical') {
            $this->physical()->expire(20);
            $product=$this->findPublishedProduct((int)$this->param('id',0));
        }
        if (!$product) {
            http_response_code(404);
            $this->render('404');
            return;
        }
        $cart=$this->marketplaceCart();
        $id=(int)$product['id'];
        try {
            if (($product['product_type'] ?? '') === 'physical') {
                $qty=PhysicalMarketplaceService::quantity($_POST['quantity'] ?? 1);
                $qty=PhysicalMarketplaceService::quantity($qty + (!empty($_POST['_cart_set'])?0:($cart[$id] ?? 0)));
                if ($qty>(int)$product['stock_quantity']) { throw new DomainException('На складе недостаточно товара.'); }
                $cart[$id]=$qty;
            } else {
                $cart[$id]=1;
            }
            $_SESSION['marketplace_cart']=$cart;
            $this->flash('success', 'Корзина обновлена.');
        } catch (DomainException $e) { $this->flash('error',$e->getMessage()); }
        $this->redirect(url('marketplace/cart'));
    }

    public function cartRemoveAction(): void
    {
        if (!$this->verifyMarketplaceCsrf()) {
            $this->flash('error', 'Сессия устарела. Повторите действие.');
            $this->redirect(url('marketplace/cart'));
            return;
        }
        $id = (int)$this->param('id', 0);
        $cart = $this->marketplaceCart();
        unset($cart[$id]);
        $_SESSION['marketplace_cart'] = $cart;
        $this->redirect(url('marketplace/cart'));
    }

    public function checkoutAction(): void
    {
        if (!$this->isMarketplaceEnabled()) {
            http_response_code(404);
            $this->render('404');
            return;
        }
        if (!$this->getCurrentUser()) {
            $return='/marketplace/checkout';
            $kind=$_GET['kind'] ?? '';
            if ($kind==='physical') {
                $return.='?kind=physical&seller='.max(0,(int)($_GET['seller'] ?? 0));
                if ((int)($_GET['only'] ?? 0)>0) { $return.='&only='.(int)$_GET['only']; }
            }
            elseif ($kind==='digital') { $return.='?kind=digital'; }
            elseif ((int)$this->param('id',0)>0) { $return.='/'.(int)$this->param('id',0); }
            $this->redirect(url('login?redirect='.rawurlencode($return)));
            return;
        }

        $settings = $this->loadSettings();
        $products = $this->normalizeProducts($this->loadProducts(), $settings);
        $cart = $this->marketplaceCart();
        if ((int)$this->param('id', 0) > 0) {
            $cart = [(int)$this->param('id', 0) => 1];
        }

        $cartProducts = [];
        foreach ($products as $product) {
            if (isset($cart[(int)$product['id']]) && ($product['status'] ?? '') === 'published') {
                $product['cart_quantity'] = ($product['product_type'] ?? '') === 'physical' ? (int)$cart[(int)$product['id']] : 1;
                $cartProducts[] = $product;
            }
        }

        $kind=$_GET['kind'] ?? '';
        if (!in_array($kind,['','physical','digital'],true)) { $this->redirect(url('marketplace/cart')); return; }
        $physical=array_values(array_filter($cartProducts,static fn($p)=>($p['product_type'] ?? '')==='physical'));
        $digital=array_values(array_filter($cartProducts,static fn($p)=>($p['product_type'] ?? '')!=='physical'));
        if ($kind==='physical' || ($kind==='' && $physical && !$digital)) {
            $sellers=array_values(array_unique(array_map(static fn($p)=>(int)$p['author_id'],$physical)));
            if (!isset($_GET['seller']) && count($sellers)!==1) {
                $this->flash('error','Выберите продавца в корзине.'); $this->redirect(url('marketplace/cart')); return;
            }
            $seller=isset($_GET['seller'])?max(0,(int)$_GET['seller']):(int)$sellers[0];
            $only=max(0,(int)($_GET['only'] ?? $this->param('id',0)));
            $chosen=array_values(array_filter($physical,static fn($p)=>(int)$p['author_id']===$seller && (!$only || (int)$p['id']===$only)));
            $this->physicalCheckout($chosen,$seller,$settings,$only);
            return;
        }
        if ($kind==='' && $physical) {
            $this->flash('error','Цифровые товары и товары с доставкой оформляются отдельно.');
            $this->redirect(url('marketplace/cart')); return;
        }
        $cartProducts=$digital;

        if (empty($cartProducts)) {
            $this->flash('error', 'Корзина пуста.');
            $this->redirect(url('marketplace/cart'));
            return;
        }

        $preferredCurrency = $this->resolvePreferredCurrency($settings);
        $availablePayments = $this->getEnabledPayments($settings, $preferredCurrency);

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            if (!$this->verifyMarketplaceCsrf()) {
                $this->flash('error', 'Сессия устарела. Повторите действие.');
                $this->redirect(url('marketplace/checkout'));
                return;
            }
            $paymentMethod = trim((string)($_POST['payment_method'] ?? 'manual')) ?: 'manual';
            if (!$this->paymentMethodAvailable($paymentMethod, $availablePayments)) {
                $this->flash('error', 'Выбранный способ оплаты недоступен для валюты ' . $preferredCurrency . '.');
                $this->redirect(url('marketplace/checkout?currency=' . rawurlencode($preferredCurrency)));
                return;
            }
            $paymentContext = $this->buildPaymentContext($_POST);
            $paymentContext['download_limit'] = (int)($settings['download_limit'] ?? 10);
            $paymentContext['download_token_lifetime_days'] = (int)($settings['download_token_lifetime_days'] ?? 30);
            $order = $this->marketplaceStorage()->createOrderFromProducts($cartProducts, $this->getCurrentUser() ?: [], $paymentMethod, $preferredCurrency, $paymentContext);
            if (!empty($order)) {
                $this->notifyMarketplaceOrder($order, $cartProducts);
                $remaining=$this->marketplaceCart();
                foreach ($cartProducts as $picked) { unset($remaining[(int)$picked['id']]); }
                $_SESSION['marketplace_cart']=$remaining;
                $paymentUrl = $this->paymentUrl($paymentMethod, $order, $cartProducts, $settings);
                if ($paymentUrl !== '' && !in_array((string)($order['status'] ?? ''), ['paid', 'completed'], true)) {
                    $this->redirect($paymentUrl);
                    return;
                }
                $this->flash('success', ((string)($order['status'] ?? '') === 'paid') ? 'Заказ оплачен автоматически. Файлы доступны в кабинете.' : 'Заказ создан и ожидает оплаты.');
                $this->redirect(url('marketplace/account'));
                return;
            }
            $this->flash('error', 'Не удалось создать заказ.');
        }

        $this->setMeta([
            'title' => 'Оформление заказа Marketplace',
            'robots' => 'noindex,nofollow',
            'canonical' => url('marketplace/checkout'),
        ]);

        $this->addMarketplaceBreadcrumbs();
        $this->addBreadcrumb('Оформление заказа', '');
        $this->render('marketplace/checkout', [
            'marketplace_settings' => $settings,
            'marketplace_cart_products' => $cartProducts,
            'marketplace_payments' => $availablePayments,
            'marketplace_preferred_currency' => $preferredCurrency,
            'flash' => $this->getFlash(),
            'current_page' => 'marketplace',
            'hide_sidebar' => true,
            'layout_context' => 'marketplace',
        ]);
    }

    private function physicalCheckout(array $products,int $seller,array $settings,int $only=0): void
    {
        $cart=[];
        foreach ($products as $product) { $cart[(int)$product['id']]=(int)$product['cart_quantity']; }
        $svc=$this->physical();
        try {
            $svc->requireWritable();
            $svc->expire(25);
            $q=$svc->quote($cart,$seller);
        } catch (\Throwable $e) {
            $this->flash('error',$e instanceof DomainException?$e->getMessage():'Не удалось проверить физический заказ.');
            $this->redirect(url('marketplace/cart')); return;
        }
        $manualDetails=$svc->sellerPayment($seller);
        if ($manualDetails!=='') {
            $payments=[['code'=>'manual_card','title'=>'Ручной перевод продавцу']];
        } else {
            $payments=array_values(array_filter($this->getEnabledPayments($settings,$q['currency']),static fn($row)=>$row['code']==='manual_card'));
            $manualDetails=trim(implode("\n",array_filter([
                (string)($settings['payments']['manual_card']['details'] ?? ''),
                (string)($settings['payments']['manual_card']['comment_hint'] ?? ''),
            ])));
        }
        $path='marketplace/checkout?kind=physical&seller='.$seller.($only?'&only='.$only:'');
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET')==='POST') {
            try {
                if (!$this->verifyMarketplaceCsrf()) { throw new DomainException('Сессия устарела. Повторите оформление.'); }
                $pay=(string)($_POST['payment_method'] ?? '');
                if ($pay!=='pay_on_pickup' && !$this->paymentMethodAvailable($pay,$payments)) { throw new DomainException('Этот способ оплаты недоступен.'); }
                $order=$svc->create($cart,$seller,$this->getCurrentUser() ?: [],$_POST,$manualDetails);
                $remaining=$this->marketplaceCart();
                foreach ($cart as $id=>$qty) { unset($remaining[$id]); }
                $_SESSION['marketplace_cart']=$remaining;
                $this->flash('success',$pay==='pay_on_pickup'?'Заказ принят. Оплата при самовывозе.':'Заказ принят и ожидает подтверждения оплаты.');
                $this->redirect(url('marketplace/account'));
                return;
            } catch (\Throwable $e) {
                $this->flash('error',$e instanceof DomainException?$e->getMessage():'Не удалось сохранить физический заказ.');
                $this->redirect(url($path)); return;
            }
        }
        $this->setMeta(['title'=>'Получение и оплата заказа','robots'=>'noindex,nofollow','canonical'=>url($path)]);
        $this->addMarketplaceBreadcrumbs();
        $this->addBreadcrumb('Получение и оплата','');
        $quoteUnit=[];
        foreach ($q['lines'] as $line) { $quoteUnit[(int)$line['product']['id']]=$line['unit']/100; }
        foreach ($products as &$product) { $product['price']=$quoteUnit[(int)$product['id']]; }
        unset($product,$q['lines']);
        $this->render('marketplace/physical_checkout',[
            'marketplace_settings'=>$settings,'marketplace_cart_products'=>$products,'marketplace_physical_quote'=>$q,
            'marketplace_payments'=>$payments,'marketplace_preferred_currency'=>$q['currency'],
            'marketplace_physical_checkout_url'=>url($path),'flash'=>$this->getFlash(),'current_page'=>'marketplace',
            'hide_sidebar'=>true,'layout_context'=>'marketplace',
        ]);
    }

    public function paymentCallbackAction(): void
    {
        if (!$this->isMarketplaceEnabled()) {
            http_response_code(404);
            echo 'NOT FOUND';
            return;
        }

        $gateway = strtolower(trim((string)$this->param('gateway', '')));
        $payload = array_merge($_GET, $_POST);
        $orderId = $this->orderIdFromSignedFields($gateway, $payload);

        $storage = $this->marketplaceStorage();
        $order = $orderId > 0 ? $storage->findOrder($orderId) : null;
        $physical = $order ? $this->physical()->order($orderId) : null;
        $methodMatches = !$physical;
        $signatureValid = $orderId > 0 && $methodMatches && $this->verifyPaymentCallback($gateway, $payload);
        $validation = $order ? $this->validatePaymentPayload($order, $payload) : ['ok' => false, 'error' => 'order_not_found'];

        if ($orderId <= 0 || !$order || !$signatureValid || empty($validation['ok'])) {
            $storage->recordPaymentLog($orderId, $gateway, $payload, $signatureValid, 'failed', (string)($validation['error'] ?? 'invalid_callback'));
            http_response_code(403);
            echo 'FORBIDDEN';
            return;
        }

        if (in_array((string)($order['status'] ?? ''), ['paid', 'completed', 'manual_access'], true)) {
            $storage->recordPaymentLog($orderId, $gateway, $payload, true, 'duplicate_success', 'Повторный callback по уже оплаченному заказу.');
            echo 'OK' . $orderId;
            return;
        }

        $storage->recordPaymentLog($orderId, $gateway, $payload, true, 'success', '');
        if ($storage->completeOrder($orderId, 'callback_' . $gateway)) {
            echo 'OK' . $orderId;
            return;
        }

        http_response_code(404);
        echo 'ORDER NOT FOUND';
    }

    public function favoriteAction(): void
    {
        if (!$this->isMarketplaceEnabled()) {
            http_response_code(404);
            $this->render('404');
            return;
        }
        $this->requireAuth();
        if (!$this->verifyMarketplaceCsrf()) {
            $this->flash('error', 'Сессия устарела. Повторите действие.');
            $this->redirect($this->currentProductRedirect());
            return;
        }

        $product = $this->findPublishedProduct((int)$this->param('id', 0));
        if (!$product) {
            http_response_code(404);
            $this->render('404');
            return;
        }

        $active = $this->marketplaceStorage()->toggleFavorite((int)$product['id'], (int)$this->getCurrentUser()['id']);
        $this->flash('success', $active ? 'Товар добавлен в избранное.' : 'Товар удален из избранного.');
        $this->redirect($this->productUrl($product));
    }

    public function reviewAction(): void
    {
        if (!$this->isMarketplaceEnabled()) {
            http_response_code(404);
            $this->render('404');
            return;
        }
        $this->requireAuth();
        if (!$this->verifyMarketplaceCsrf()) {
            $this->flash('error', 'Сессия устарела. Повторите действие.');
            $this->redirect($this->currentProductRedirect());
            return;
        }

        $user = $this->getCurrentUser();
        
        // Проверка rate limiting для отзывов (5 отзывов/час)
        $rateLimiter = new \Enix\Security\RateLimitingService($this->db);
        $reviewCheckResult = $rateLimiter->checkForumAction('marketplace_review_create', (int)$user['id']);
        if (!$reviewCheckResult['allowed']) {
            $this->flash('error', 'Слишком много отзывов. Повторите попытку через ' . $reviewCheckResult['reset_in'] . ' сек.');
            $this->redirect($this->currentProductRedirect());
            return;
        }

        $settings = $this->loadSettings();
        if (empty($settings['reviews_enabled'])) {
            $this->flash('error', 'Отзывы Marketplace отключены.');
            $this->redirect($this->currentProductRedirect());
            return;
        }

        $product = $this->findPublishedProduct((int)$this->param('id', 0));
        if (!$product) {
            http_response_code(404);
            $this->render('404');
            return;
        }

        $body = trim((string)($_POST['body'] ?? ''));
        if (mb_strlen($body) < 10) {
            $this->flash('error', 'Отзыв должен быть не короче 10 символов.');
            $this->redirect($this->productUrl($product));
            return;
        }

        $this->marketplaceStorage()->addReview(
            $product,
            $this->getCurrentUser() ?: [],
            (int)($_POST['rating'] ?? 5),
            trim((string)($_POST['title'] ?? '')),
            $body,
            !empty($settings['moderate_reviews'])
        );
        $this->flash('success', !empty($settings['moderate_reviews']) ? 'Отзыв отправлен на модерацию.' : 'Отзыв опубликован.');
        $this->redirect($this->productUrl($product));
    }

    public function downloadAction(): void
    {
        if (!$this->isMarketplaceEnabled()) {
            http_response_code(404);
            $this->render('404');
            return;
        }
        $this->requireAuth();

        $storage = $this->marketplaceStorage();
        $order = $storage->findOrder((int)$this->param('order_id', 0));
        $file = $storage->findFile((int)$this->param('file_id', 0));
        $token = (string)$this->param('token', '');
        $user = $this->getCurrentUser();

        if (!$order || !$file || !$user) {
            if ($file || $order || $user) {
                $storage->recordDownloadLog((int)($order['id'] ?? 0), (int)($file['product_id'] ?? 0), (int)($file['id'] ?? 0), (int)($user['id'] ?? 0), $token, 'denied', 'Некорректный запрос скачивания.');
            }
            http_response_code(403);
            $this->render('404');
            return;
        }

        $check = $storage->validateDownload($order, $file, $user, $token);
        if (empty($check['ok'])) {
            http_response_code(403);
            $this->render('404');
            return;
        }

        $path = (string)($file['file_path'] ?? '');
        if (preg_match('#^https?://#i', $path)) {
            $storage->recordDownload((int)$order['id'], (int)$file['id'], (int)$user['id'], $token);
            $this->redirect($path);
            return;
        }

        $local = $storage->resolveLocalPath($file);
        if ($local === '' || !is_file($local)) {
            $storage->recordDownloadLog((int)$order['id'], (int)$file['product_id'], (int)$file['id'], (int)$user['id'], $token, 'file_not_found', 'Файл отсутствует на диске.');
            http_response_code(404);
            $this->render('404');
            return;
        }

        header('Content-Type: application/octet-stream');
        header('Content-Length: ' . filesize($local));
        header('Content-Disposition: attachment; filename="' . basename((string)($file['file_name'] ?? $local)) . '"');
        header('X-Content-Type-Options: nosniff');
        $storage->recordDownload((int)$order['id'], (int)$file['id'], (int)$user['id'], $token);
        readfile($local);
        exit;
    }

    public function accountAction(): void
    {
        if (!$this->isMarketplaceEnabled()) {
            http_response_code(404);
            $this->render('404');
            return;
        }
        $this->requireAuth();

        $settings = $this->loadSettings();
        $products = $this->normalizeProducts($this->loadProducts(), $settings);
        $productMap = [];
        foreach ($products as $product) {
            $productMap[(int)$product['id']] = $product;
        }
        $favoriteIds = $this->marketplaceStorage()->userFavoriteIds((int)$this->getCurrentUser()['id']);

        $this->setMeta([
            'title' => 'Мои покупки Marketplace',
            'robots' => 'noindex,nofollow',
            'canonical' => url('marketplace/account'),
        ]);

        $this->addMarketplaceBreadcrumbs();
        $this->addBreadcrumb('Мои покупки', '');
        $orders=$this->marketplaceStorage()->userOrders((int)$this->getCurrentUser()['id']);
        $fulfillments=[];
        foreach ($orders as $order) {
            $f=$this->physical()->order((int)$order['id']);
            if ($f) {
                $info=$this->physical()->details($f);
                if ($order['payment_method']==='manual_card' && $order['status']==='pending_payment') {
                    $info['manual_payment_details']=$this->physical()->orderPaymentNote((int)$order['id'])
                        ?? (string)($settings['payments']['manual_card']['details'] ?? '');
                }
                $fulfillments[(int)$order['id']]=$info;
            }
        }
        header('Cache-Control: private, no-store');
        $this->render('marketplace/account', [
            'marketplace_settings' => $settings,
            'marketplace_orders' => $orders,
            'marketplace_fulfillments' => $fulfillments,
            'marketplace_licenses' => $this->marketplaceStorage()->licensesForUser((int)$this->getCurrentUser()['id']),
            'marketplace_favorites' => array_values(array_filter($products, static fn(array $product): bool => in_array((int)$product['id'], $favoriteIds, true))),
            'marketplace_product_map' => $productMap,
            'marketplace_seller_allowed' => $this->canUseMarketplaceSellerCabinet($this->getCurrentUser() ?: [], $settings),
            'flash' => $this->getFlash(),
            'current_page' => 'marketplace',
            'hide_sidebar' => true,
            'layout_context' => 'marketplace',
        ]);
    }

    public function sellerAction(): void
    {
        if (!$this->isMarketplaceEnabled()) {
            http_response_code(404);
            $this->render('404');
            return;
        }
        $this->requireAuth();

        $settings = $this->loadSettings();
        $user = $this->getCurrentUser() ?: [];
        if (!$this->canUseMarketplaceSellerCabinet($user, $settings)) {
            $this->flash('error', 'Кабинет продавца отключён: публикация товаров доступна только администратору.');
            $this->redirect(url('marketplace/account'));
            return;
        }

        $tab = $this->resolveSellerTab();
        $userId = (int)($user['id'] ?? 0);

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            $this->handleSellerPost($user, $settings, $tab);
            return;
        }

        $allProducts = $this->normalizeProducts($this->loadProducts(), $settings);
        $products = $this->sellerProducts($allProducts, $userId);
        $productIds = array_values(array_map(static fn(array $product): int => (int)($product['id'] ?? 0), $products));
        $orders = $this->sellerOrders($productIds);
        $reviews = $this->sellerReviews($productIds);
        $questions = $this->sellerQuestions($productIds);
        $payouts = $this->sellerPayouts($userId);
        $coupons = $this->sellerCoupons($userId);
        $bundles = $this->sellerBundlesWithItems($userId, $products);
        $finance = $this->sellerFinanceSummary($orders, $payouts, $settings);
        $profile = $this->sellerProfile($user);
        $currentProduct = null;

        if ($tab === 'edit') {
            $productId = (int)$this->param('product_id', (int)($_GET['id'] ?? 0));
            $currentProduct = $this->sellerProductById($products, $productId);
            if (!$currentProduct) {
                $this->flash('error', 'Товар не найден или не принадлежит вашему кабинету.');
                $this->redirect(url('marketplace/seller/products'));
                return;
            }
        }

        $selectedOrder = null;
        $selectedOrderItems = [];
        $selectedOrderEvents = [];
        $selectedOrderDownloads = [];
        $selectedOrderPayments = [];
        $selectedFulfillment=null; $fulfillmentActions=[];
        if ($tab === 'order_detail') {
            $orderId = (int)$this->param('order_id', (int)($_GET['id'] ?? 0));
            $selectedOrder = $this->sellerOrderById($orders, $orderId);
            if (!$selectedOrder) {
                $this->flash('error', 'Заказ не найден или не относится к вашим товарам.');
                $this->redirect(url('marketplace/seller/orders'));
                return;
            }
            $f=$this->physical()->order((int)$selectedOrder['id']);
            if ($f && (int)$f['seller_id']!==$userId) {
                $this->flash('error','Этот физический заказ относится к другому продавцу.');
                $this->redirect(url('marketplace/seller/orders')); return;
            }
            if ($f) {
                header('Cache-Control: private, no-store');
                $selectedFulfillment=$this->physical()->details($f,true);
                $fulfillmentActions=$this->physical()->writable()?$this->physical()->actions($f,$selectedOrder):[];
            }
            $selectedOrderItems = $this->sellerOrderItems((int)$selectedOrder['id']);
            $selectedOrderEvents = $this->sellerOrderEvents((int)$selectedOrder['id']);
            $selectedOrderDownloads = $this->sellerOrderDownloadLogs((int)$selectedOrder['id']);
            $selectedOrderPayments = $this->sellerOrderPaymentLogs((int)$selectedOrder['id']);
        }

        $selectedReview = null;
        if ($tab === 'review_detail') {
            $reviewId = (int)$this->param('review_id', (int)($_GET['id'] ?? 0));
            $selectedReview = $this->sellerReviewById($reviews, $reviewId);
            if (!$selectedReview) {
                $this->flash('error', 'Отзыв не найден или не относится к вашим товарам.');
                $this->redirect(url('marketplace/seller/reviews'));
                return;
            }
        }

        $selectedQuestion = null;
        if ($tab === 'question_detail') {
            $questionId = (int)$this->param('question_id', (int)($_GET['id'] ?? 0));
            $selectedQuestion = $this->sellerQuestionById($questions, $questionId);
            if (!$selectedQuestion) {
                $this->flash('error', 'Вопрос не найден или не относится к вашим товарам.');
                $this->redirect(url('marketplace/seller/support'));
                return;
            }
        }

        $this->setMeta([
            'title' => $this->sellerTabTitle($tab),
            'robots' => 'noindex,nofollow',
            'canonical' => url('marketplace/seller'),
        ]);

        $this->addMarketplaceBreadcrumbs();
        $this->addBreadcrumb('Кабинет продавца', url('marketplace/seller'));
        if ($tab !== 'dashboard') {
            $this->addBreadcrumb($this->sellerTabLabel($tab), '');
        }

        $this->render('marketplace/seller', [
            'marketplace_settings' => $settings,
            'marketplace_products' => $products,
            'marketplace_categories' => $this->buildCategories($settings, $this->loadProducts()),
            'marketplace_seller_tab' => $tab,
            'marketplace_seller_stats' => $this->buildSellerStats($products, $orders, $reviews, $questions),
            'marketplace_seller_orders' => $orders,
            'marketplace_seller_reviews' => $reviews,
            'marketplace_seller_questions' => $questions,
            'marketplace_seller_finance' => $finance,
            'marketplace_seller_payouts' => $payouts,
            'marketplace_seller_coupons' => $coupons,
            'marketplace_seller_bundles' => $bundles,
            'marketplace_seller_profile' => $profile,
            'marketplace_seller_physical_payment' => $this->physical()->sellerPayment($userId),
            'marketplace_seller_public_url' => $this->sellerPublicUrl($profile),
            'marketplace_seller_current_product' => $currentProduct,
            'marketplace_seller_files' => $this->sellerFilesByProducts($productIds),
            'marketplace_seller_images' => $this->sellerImagesByProducts($productIds),
            'marketplace_seller_versions' => $this->sellerVersionsByProducts($productIds),
            'marketplace_seller_file_checks' => $this->sellerFileCheckReports($productIds),
            'marketplace_seller_upload_limits' => $this->sellerUploadLimits($settings),
            'marketplace_seller_selected_product_id' => (int)($_GET['product_id'] ?? ($productIds[0] ?? 0)),
            'marketplace_seller_selected_order' => $selectedOrder,
            'marketplace_selected_fulfillment' => $selectedFulfillment,
            'marketplace_fulfillment_actions' => $fulfillmentActions,
            'marketplace_seller_selected_order_items' => $selectedOrderItems,
            'marketplace_seller_selected_order_events' => $selectedOrderEvents,
            'marketplace_seller_selected_order_downloads' => $selectedOrderDownloads,
            'marketplace_seller_selected_order_payments' => $selectedOrderPayments,
            'marketplace_seller_selected_review' => $selectedReview,
            'marketplace_seller_selected_question' => $selectedQuestion,
            'flash' => $this->getFlash(),
            'current_page' => 'marketplace',
            'hide_sidebar' => true,
            'layout_context' => 'marketplace',
        ]);
    }

    private function resolveSellerTab(): string
    {
        $tab = trim((string)$this->param('seller_tab', $_GET['tab'] ?? 'dashboard'));
        $tab = $tab === '' ? 'dashboard' : $tab;
        $allowed = ['dashboard', 'products', 'create', 'edit', 'files', 'orders', 'order_detail', 'reviews', 'review_detail', 'support', 'question_detail', 'finance', 'coupons', 'bundles', 'storefront', 'settings'];
        return in_array($tab, $allowed, true) ? $tab : 'dashboard';
    }

    private function sellerTabLabel(string $tab): string
    {
        return [
            'dashboard' => 'Обзор',
            'products' => 'Товары',
            'create' => 'Новый товар',
            'edit' => 'Редактирование товара',
            'files' => 'Файлы и версии',
            'orders' => 'Заказы',
            'order_detail' => 'Карточка заказа',
            'reviews' => 'Отзывы',
            'review_detail' => 'Карточка отзыва',
            'support' => 'Поддержка',
            'question_detail' => 'Вопрос покупателя',
            'finance' => 'Финансы и выплаты',
            'coupons' => 'Купоны и скидки',
            'bundles' => 'Наборы товаров',
            'storefront' => 'Витрина продавца',
            'settings' => 'Настройки продавца',
        ][$tab] ?? 'Кабинет продавца';
    }

    private function sellerTabTitle(string $tab): string
    {
        return $this->sellerTabLabel($tab) . ' Marketplace';
    }

    private function handleSellerPost(array $user, array $settings, string $tab): void
    {
        if (!$this->verifyMarketplaceCsrf()) {
            $this->flash('error', 'Сессия устарела. Повторите действие.');
            $this->redirect($this->sellerRedirectUrl($tab));
            return;
        }

        $action = trim((string)($_POST['_seller_action'] ?? 'save_product'));
        if ($action === 'save_physical_payment_settings') {
            try {
                $this->physical()->saveSellerPayment((int)$user['id'],$_POST['physical_payment_details'] ?? '');
                $this->flash('success','Настройки физического заказа сохранены.');
            } catch (\Throwable $e) {
                $this->flash('error',$e instanceof DomainException?$e->getMessage():'Не удалось сохранить способ оплаты.');
            }
            $this->redirect(url('marketplace/seller/settings')); return;
        }
        if ($action === 'update_fulfillment') {
            $id=(int)($_POST['order_id'] ?? 0);
            try { $ok=$this->physical()->changeStatus($id,(string)($_POST['fulfillment_status'] ?? ''),(int)$user['id'],(string)($_POST['tracking_code'] ?? '')); }
            catch (\Throwable $e) { $ok=false; }
            $this->flash($ok?'success':'error',$ok?'Состояние получения заказа обновлено.':'Не удалось изменить состояние получения.');
            $this->redirect(url('marketplace/seller/orders/'.$id)); return;
        }
        if ($action === 'save_seller_profile') {
            $this->saveSellerProfile($user);
            return;
        }
        if ($action === 'set_product_status') {
            $this->setSellerProductStatus($user, $settings, $tab);
            return;
        }
        if ($action === 'upload_product_file') {
            $this->uploadSellerProductFile($user, $settings);
            return;
        }
        if ($action === 'delete_product_file') {
            $this->deleteSellerProductFile($user, $settings);
            return;
        }
        if ($action === 'save_product_image') {
            $this->saveSellerProductImage($user, $settings);
            return;
        }
        if ($action === 'delete_product_image') {
            $this->deleteSellerProductImage($user, $settings);
            return;
        }
        if ($action === 'update_product_version') {
            $this->updateSellerProductVersion($user, $settings);
            return;
        }
        if ($action === 'update_order_access') {
            $this->updateSellerOrderAccess($user, $settings);
            return;
        }
        if ($action === 'answer_review') {
            $this->answerSellerReview($user, $settings);
            return;
        }
        if ($action === 'answer_question') {
            $this->answerSellerQuestion($user, $settings);
            return;
        }
        if ($action === 'request_payout') {
            $this->requestSellerPayout($user, $settings);
            return;
        }
        if ($action === 'cancel_payout') {
            $this->cancelSellerPayout($user);
            return;
        }
        if ($action === 'save_coupon') {
            $this->saveSellerCoupon($user, $settings);
            return;
        }
        if ($action === 'toggle_coupon') {
            $this->toggleSellerCoupon($user);
            return;
        }
        if ($action === 'delete_coupon') {
            $this->deleteSellerCoupon($user);
            return;
        }
        if ($action === 'save_bundle') {
            $this->saveSellerBundle($user, $settings);
            return;
        }
        if ($action === 'toggle_bundle') {
            $this->toggleSellerBundle($user);
            return;
        }
        if ($action === 'delete_bundle') {
            $this->deleteSellerBundle($user);
            return;
        }
        if ($action === 'save_storefront') {
            $this->saveSellerStorefront($user);
            return;
        }

        $this->saveSellerProduct($user, $settings, $tab);
    }

    private function saveSellerProduct(array $user, array $settings, string $tab): void
    {
        $userId = (int)($user['id'] ?? 0);
        $productId = max(0, (int)($_POST['product_id'] ?? 0));
        $existing = null;
        if ($productId > 0) {
            $existing = $this->marketplaceStorage()->findProduct($productId, $settings);
            if (!$existing || (int)($existing['author_id'] ?? 0) !== $userId) {
                $this->flash('error', 'Товар не найден или не принадлежит вашему кабинету.');
                $this->redirect(url('marketplace/seller/products'));
                return;
            }
        }

        $title = trim((string)($_POST['title'] ?? ''));
        $description = trim((string)($_POST['description'] ?? ''));
        $submitMode = trim((string)($_POST['_seller_submit'] ?? 'submit'));
        if ($title === '') {
            $this->flash('error', 'Укажите название товара.');
            $this->redirect($productId > 0 ? url('marketplace/seller/products/edit/' . $productId) : url('marketplace/seller/products/create'));
            return;
        }
        if ($submitMode !== 'draft' && $description === '') {
            $this->flash('error', 'Для отправки товара заполните полное описание.');
            $this->redirect($productId > 0 ? url('marketplace/seller/products/edit/' . $productId) : url('marketplace/seller/products/create'));
            return;
        }

        $status = $submitMode === 'draft'
            ? 'draft'
            : (!empty($settings['moderate_products']) ? 'pending' : 'published');
        $authorName = trim((string)($user['name'] ?? $user['username'] ?? $user['email'] ?? 'Продавец')) ?: 'Продавец';
        $data = [
            'id' => $productId,
            'title' => $title,
            'category' => trim((string)($_POST['category'] ?? '')),
            'short_description' => trim((string)($_POST['short_description'] ?? '')),
            'description' => $description,
            'price' => (float)str_replace(',', '.', (string)($_POST['price'] ?? 0)),
            'currency' => (string)($settings['currency'] ?? 'RUB'),
            'version' => trim((string)($_POST['version'] ?? '')) ?: '1.0.0',
            'compatibility' => trim((string)($_POST['compatibility'] ?? '')) ?: 'Enix Platform',
            'license' => trim((string)($_POST['license'] ?? '')) ?: 'Standard',
            'image' => trim((string)($_POST['image'] ?? $_POST['cover_image'] ?? '')),
            'cover_image' => trim((string)($_POST['cover_image'] ?? $_POST['image'] ?? '')),
            'discount_percent' => max(0, min(99, (int)($_POST['discount_percent'] ?? 0))),
            'meta_title' => trim((string)($_POST['meta_title'] ?? '')),
            'meta_description' => trim((string)($_POST['meta_description'] ?? '')),
            'meta_keywords' => trim((string)($_POST['meta_keywords'] ?? '')),
            'author_id' => $userId,
            'author_name' => $authorName,
            'status' => $status,
            'is_active' => $status === 'published',
        ];

        if ($existing) {
            $data = array_replace($existing, $data);
            if (($existing['status'] ?? '') === 'rejected' && $submitMode === 'draft') {
                $data['moderation_note'] = (string)($existing['moderation_note'] ?? '');
            }
        }

        $storage=$this->marketplaceStorage();
        try {
            $isPhysicalEdit=array_key_exists('product_type',$_POST) || ($productId>0 && $this->physical()->product($productId));
            if ($isPhysicalEdit) {
                $config=$this->physical()->productConfig($_POST);
                $storage->ensureSchema();
                if (!$this->db->beginTransaction()) { throw new \RuntimeException('Не удалось открыть транзакцию.'); }
                try {
                    $savedId=$storage->saveProduct($data,$settings);
                    if ($savedId>0) {
                        $expected=filter_var($_POST['expected_stock'] ?? null,FILTER_VALIDATE_INT,
                            ['options'=>['min_range'=>0,'max_range'=>1000000]]);
                        $this->physical()->saveProductConfig($savedId,$config,$expected===false?null:$expected);
                    }
                    if ($savedId<=0 || !$this->db->commit()) { throw new \RuntimeException('Не удалось сохранить карточку.'); }
                } catch (\Throwable $e) { $this->db->rollback(); throw $e; }
            } else { $savedId=$storage->saveProduct($data,$settings); }
        } catch (\Throwable $e) {
            $this->flash('error',$e instanceof DomainException?$e->getMessage():'Не удалось сохранить товар.');
            $this->redirect(url($productId>0?'marketplace/seller/products/edit/'.$productId:'marketplace/seller/products/create')); return;
        }
        if ($savedId > 0) {
            $message = $submitMode === 'draft' ? 'Черновик товара сохранён.' : 'Товар отправлен в Marketplace.';
            $this->flash('success', $message);
            $this->redirect(url('marketplace/seller/products'));
            return;
        }

        $this->flash('error', 'Не удалось сохранить товар.');
        $this->redirect($productId > 0 ? url('marketplace/seller/products/edit/' . $productId) : url('marketplace/seller/products/create'));
    }

    private function setSellerProductStatus(array $user, array $settings, string $tab): void
    {
        $userId = (int)($user['id'] ?? 0);
        $productId = max(0, (int)($_POST['product_id'] ?? 0));
        $target = trim((string)($_POST['target_status'] ?? ''));
        $allowed = ['draft', 'hidden', 'archived', 'pending', 'published'];
        if (!in_array($target, $allowed, true)) {
            $this->flash('error', 'Некорректный статус товара.');
            $this->redirect(url('marketplace/seller/products'));
            return;
        }
        if ($target === 'published' && !empty($settings['moderate_products'])) {
            $target = 'pending';
        }
        $product = $this->marketplaceStorage()->findProduct($productId, $settings);
        if (!$product || (int)($product['author_id'] ?? 0) !== $userId) {
            $this->flash('error', 'Товар не найден или не принадлежит вашему кабинету.');
            $this->redirect(url('marketplace/seller/products'));
            return;
        }

        $this->marketplaceStorage()->saveProduct(array_replace($product, [
            'id' => $productId,
            'status' => $target,
            'is_active' => $target === 'published',
        ]), $settings);
        $this->flash('success', 'Статус товара обновлён.');
        $this->redirect(url('marketplace/seller/products'));
    }

    private function saveSellerProfile(array $user): void
    {
        $profile = $this->sellerProfile($user);
        $name = trim((string)($_POST['seller_name'] ?? ''));
        if ($name === '') {
            $this->flash('error', 'Укажите название продавца или бренда.');
            $this->redirect(url('marketplace/seller/settings'));
            return;
        }
        $savedId = $this->marketplaceStorage()->saveAuthor([
            'id' => (int)($profile['id'] ?? 0),
            'user_id' => (int)($user['id'] ?? 0),
            'name' => $name,
            'slug' => trim((string)($_POST['seller_slug'] ?? '')),
            'bio' => trim((string)($_POST['seller_bio'] ?? '')),
            'website' => trim((string)($_POST['seller_website'] ?? '')),
            'avatar' => trim((string)($_POST['seller_avatar'] ?? '')),
            'status' => 'active',
        ]);
        $this->flash($savedId > 0 ? 'success' : 'error', $savedId > 0 ? 'Профиль продавца сохранён.' : 'Не удалось сохранить профиль продавца.');
        $this->redirect(url('marketplace/seller/settings'));
    }

    private function sellerRedirectUrl(string $tab): string
    {
        return match ($tab) {
            'products' => url('marketplace/seller/products'),
            'create' => url('marketplace/seller/products/create'),
            'edit' => url('marketplace/seller/products'),
            'files' => url('marketplace/seller/files'),
            'orders' => url('marketplace/seller/orders'),
            'order_detail' => url('marketplace/seller/orders'),
            'reviews' => url('marketplace/seller/reviews'),
            'review_detail' => url('marketplace/seller/reviews'),
            'support' => url('marketplace/seller/support'),
            'question_detail' => url('marketplace/seller/support'),
            'finance' => url('marketplace/seller/finance'),
            'coupons' => url('marketplace/seller/coupons'),
            'bundles' => url('marketplace/seller/bundles'),
            'storefront' => url('marketplace/seller/storefront'),
            'settings' => url('marketplace/seller/settings'),
            default => url('marketplace/seller'),
        };
    }

    private function sellerProducts(array $products, int $userId): array
    {
        $rows = array_values(array_filter($products, static fn(array $product): bool => (int)($product['author_id'] ?? 0) === $userId));
        usort($rows, static function (array $a, array $b): int {
            return strcmp((string)($b['updated_at'] ?? $b['created_at'] ?? ''), (string)($a['updated_at'] ?? $a['created_at'] ?? ''));
        });
        return $rows;
    }

    private function sellerProductById(array $products, int $productId): ?array
    {
        foreach ($products as $product) {
            if ((int)($product['id'] ?? 0) === $productId) {
                return $product;
            }
        }
        return null;
    }

    private function sellerOrders(array $productIds): array
    {
        $productIds = array_values(array_filter(array_map('intval', $productIds), static fn(int $id): bool => $id > 0));
        if (empty($productIds)) {
            return [];
        }
        try {
            $orders = $this->db->findAll('marketplace_orders', ['product_id' => $productIds], ['order' => 'id DESC', 'limit' => 250]);
        } catch (\Throwable $e) {
            return [];
        }
        return array_values(array_filter($orders, static fn(array $order): bool => in_array((int)($order['product_id'] ?? 0), $productIds, true)));
    }

    private function sellerReviews(array $productIds): array
    {
        $productIds = array_values(array_filter(array_map('intval', $productIds), static fn(int $id): bool => $id > 0));
        if (empty($productIds)) {
            return [];
        }
        try {
            $reviews = $this->db->findAll('marketplace_reviews', ['product_id' => $productIds], ['order' => 'id DESC', 'limit' => 250]);
        } catch (\Throwable $e) {
            return [];
        }
        return array_values(array_filter($reviews, static fn(array $review): bool => in_array((int)($review['product_id'] ?? 0), $productIds, true)));
    }

    private function sellerQuestions(array $productIds): array
    {
        $productIds = array_values(array_filter(array_map('intval', $productIds), static fn(int $id): bool => $id > 0));
        if (empty($productIds)) {
            return [];
        }
        try {
            $questions = $this->db->findAll('marketplace_questions', ['product_id' => $productIds], ['order' => 'id DESC', 'limit' => 100]);
        } catch (\Throwable $e) {
            return [];
        }
        return array_values(array_filter($questions, static fn(array $question): bool => in_array((int)($question['product_id'] ?? 0), $productIds, true)));
    }

    private function sellerOrderById(array $orders, int $orderId): ?array
    {
        foreach ($orders as $order) {
            if ((int)($order['id'] ?? 0) === $orderId) {
                return $order;
            }
        }
        return null;
    }

    private function sellerReviewById(array $reviews, int $reviewId): ?array
    {
        foreach ($reviews as $review) {
            if ((int)($review['id'] ?? 0) === $reviewId) {
                return $review;
            }
        }
        return null;
    }

    private function sellerQuestionById(array $questions, int $questionId): ?array
    {
        foreach ($questions as $question) {
            if ((int)($question['id'] ?? 0) === $questionId) {
                return $question;
            }
        }
        return null;
    }

    private function sellerOrderItems(int $orderId): array
    {
        if ($orderId <= 0) {
            return [];
        }
        try {
            return $this->marketplaceStorage()->orderItems($orderId);
        } catch (\Throwable $e) {
            return [];
        }
    }

    private function sellerOrderEvents(int $orderId): array
    {
        if ($orderId <= 0) {
            return [];
        }
        try {
            return $this->marketplaceStorage()->eventsForOrder($orderId);
        } catch (\Throwable $e) {
            return [];
        }
    }

    private function sellerOrderDownloadLogs(int $orderId): array
    {
        if ($orderId <= 0) {
            return [];
        }
        try {
            return $this->db->findAll('marketplace_download_logs', ['order_id' => $orderId], ['order' => 'id DESC', 'limit' => 100]);
        } catch (\Throwable $e) {
            return [];
        }
    }

    private function sellerOrderPaymentLogs(int $orderId): array
    {
        if ($orderId <= 0) {
            return [];
        }
        try {
            return $this->db->findAll('marketplace_payment_logs', ['order_id' => $orderId], ['order' => 'id DESC', 'limit' => 100]);
        } catch (\Throwable $e) {
            return [];
        }
    }


    private function sellerPayouts(int $userId): array
    {
        if ($userId <= 0) {
            return [];
        }
        try {
            return $this->db->findAll('marketplace_seller_payouts', ['seller_user_id' => $userId], ['order' => 'id DESC', 'limit' => 100]);
        } catch (\Throwable $e) {
            return [];
        }
    }

    private function sellerFinanceSummary(array $orders, array $payouts, array $settings): array
    {
        $paidStatuses = ['paid', 'completed', 'manual_access'];
        $refundStatuses = ['refunded'];
        $commissionPercent = max(0.0, min(90.0, (float)($settings['commission_percent'] ?? 5)));
        $currency = strtoupper(trim((string)($settings['currency'] ?? 'RUB'))) ?: 'RUB';
        $gross = 0.0;
        $commission = 0.0;
        $net = 0.0;
        $refunded = 0.0;
        $paidOrders = 0;
        $ordersByStatus = [];
        $monthly = [];

        foreach ($orders as $order) {
            $status = (string)($order['status'] ?? '');
            $ordersByStatus[$status] = ($ordersByStatus[$status] ?? 0) + 1;
            $amount = max(0.0, (float)($order['amount'] ?? 0));
            $orderCommission = max(0.0, (float)($order['commission_amount'] ?? 0));
            $orderNet = max(0.0, (float)($order['author_amount'] ?? 0));
            if ($orderCommission <= 0 && $orderNet <= 0 && $amount > 0) {
                $orderCommission = round($amount * $commissionPercent / 100, 2);
                $orderNet = round(max(0.0, $amount - $orderCommission), 2);
            }
            if (in_array($status, $paidStatuses, true)) {
                $paidOrders++;
                $gross += $amount;
                $commission += $orderCommission;
                $net += $orderNet;
                $month = substr((string)($order['paid_at'] ?? $order['created_at'] ?? date('Y-m')), 0, 7);
                if ($month === '') { $month = date('Y-m'); }
                $monthly[$month] = ($monthly[$month] ?? 0.0) + $orderNet;
            } elseif (in_array($status, $refundStatuses, true)) {
                $refunded += $amount;
            }
        }

        krsort($monthly);
        $monthly = array_slice($monthly, 0, 6, true);
        $paidOut = 0.0;
        $pendingPayouts = 0.0;
        $payoutsByStatus = [];
        foreach ($payouts as $payout) {
            $status = (string)($payout['status'] ?? 'pending');
            $payoutsByStatus[$status] = ($payoutsByStatus[$status] ?? 0) + 1;
            $amount = max(0.0, (float)($payout['amount'] ?? 0));
            if ($status === 'paid') {
                $paidOut += $amount;
            } elseif (in_array($status, ['pending', 'approved', 'processing'], true)) {
                $pendingPayouts += $amount;
            }
        }
        $available = max(0.0, $net - $paidOut - $pendingPayouts);
        $minPayout = max(0.0, (float)($settings['seller_min_payout_amount'] ?? $settings['min_payout_amount'] ?? 1000));

        return [
            'currency' => $currency,
            'commission_percent' => $commissionPercent,
            'gross_revenue' => round($gross, 2),
            'commission_total' => round($commission, 2),
            'seller_net' => round($net, 2),
            'paid_out' => round($paidOut, 2),
            'pending_payouts' => round($pendingPayouts, 2),
            'available' => round($available, 2),
            'refunded' => round($refunded, 2),
            'paid_orders' => $paidOrders,
            'orders_by_status' => $ordersByStatus,
            'payouts_by_status' => $payoutsByStatus,
            'monthly' => $monthly,
            'min_payout' => round($minPayout, 2),
            'can_request_payout' => $available >= $minPayout && $available > 0,
        ];
    }

    private function sellerProfile(array $user): array
    {
        $this->marketplaceStorage()->ensureSchema();
        $userId = (int)($user['id'] ?? 0);
        $profile = null;
        try {
            $profile = $this->db->findOne('marketplace_authors', ['user_id' => $userId]);
        } catch (\Throwable $e) {
            $profile = null;
        }
        if (is_array($profile) && !empty($profile)) {
            return $profile;
        }
        return [
            'id' => 0,
            'user_id' => $userId,
            'name' => trim((string)($user['name'] ?? $user['username'] ?? $user['email'] ?? 'Продавец')) ?: 'Продавец',
            'slug' => '',
            'bio' => '',
            'website' => '',
            'avatar' => '',
            'status' => 'active',
        ];
    }

    private function buildSellerStats(array $products, array $orders, array $reviews, array $questions): array
    {
        $statusCounts = ['draft' => 0, 'pending' => 0, 'published' => 0, 'hidden' => 0, 'rejected' => 0, 'archived' => 0];
        $sales = 0;
        $downloads = 0;
        $views = 0;
        $ratingSum = 0.0;
        $ratingCount = 0;
        foreach ($products as $product) {
            $status = (string)($product['status'] ?? 'draft');
            $statusCounts[$status] = ($statusCounts[$status] ?? 0) + 1;
            $sales += (int)($product['sales_count'] ?? 0);
            $downloads += (int)($product['downloads_count'] ?? 0);
            $views += (int)($product['views_count'] ?? 0);
            $rc = (int)($product['rating_count'] ?? 0);
            if ($rc > 0) {
                $ratingSum += (float)($product['rating_avg'] ?? 0) * $rc;
                $ratingCount += $rc;
            }
        }

        $paidStatuses = ['paid', 'completed', 'manual_access'];
        $revenue = 0.0;
        $sellerIncome = 0.0;
        $paidOrders = 0;
        foreach ($orders as $order) {
            if (in_array((string)($order['status'] ?? ''), $paidStatuses, true)) {
                $paidOrders++;
                $revenue += (float)($order['amount'] ?? 0);
                $sellerIncome += (float)($order['author_amount'] ?? 0);
            }
        }

        return [
            'products_total' => count($products),
            'status_counts' => $statusCounts,
            'orders_total' => count($orders),
            'paid_orders' => $paidOrders,
            'reviews_total' => count($reviews),
            'questions_open' => count(array_filter($questions, static fn(array $q): bool => (string)($q['status'] ?? 'open') === 'open')),
            'sales_count' => $sales,
            'downloads_count' => $downloads,
            'views_count' => $views,
            'revenue' => round($revenue, 2),
            'seller_income' => round($sellerIncome, 2),
            'rating_avg' => $ratingCount > 0 ? round($ratingSum / $ratingCount, 1) : 0,
            'rating_count' => $ratingCount,
            'needs_attention' => $this->sellerAttentionList($products, $reviews, $questions),
        ];
    }

    private function sellerAttentionList(array $products, array $reviews, array $questions): array
    {
        $items = [];
        $pending = count(array_filter($products, static fn(array $p): bool => (string)($p['status'] ?? '') === 'pending'));
        $rejected = count(array_filter($products, static fn(array $p): bool => (string)($p['status'] ?? '') === 'rejected'));
        $noCover = count(array_filter($products, static fn(array $p): bool => trim((string)($p['cover_image'] ?? $p['image'] ?? '')) === ''));
        $drafts = count(array_filter($products, static fn(array $p): bool => (string)($p['status'] ?? '') === 'draft'));
        $openQuestions = count(array_filter($questions, static fn(array $q): bool => (string)($q['status'] ?? 'open') === 'open'));
        $noFiles = count(array_filter($products, static fn(array $p): bool => (int)($p['id'] ?? 0) > 0 && (int)($p['files_count'] ?? 0) <= 0 && (string)($p['status'] ?? '') !== 'archived'));
        if ($pending > 0) {
            $items[] = ['type' => 'moderation', 'text' => $pending . ' товар(ов) ожидают модерации'];
        }
        if ($rejected > 0) {
            $items[] = ['type' => 'rejected', 'text' => $rejected . ' товар(ов) отклонены и требуют правки'];
        }
        if ($drafts > 0) {
            $items[] = ['type' => 'draft', 'text' => $drafts . ' черновик(ов) можно отправить в публикацию'];
        }
        if ($noCover > 0) {
            $items[] = ['type' => 'media', 'text' => $noCover . ' товар(ов) без обложки'];
        }
        if ($noFiles > 0) {
            $items[] = ['type' => 'files', 'text' => $noFiles . ' товар(ов) без загруженного файла'];
        }
        if ($openQuestions > 0) {
            $items[] = ['type' => 'support', 'text' => $openQuestions . ' открытых вопрос(ов) покупателей'];
        }
        if (empty($items)) {
            $items[] = ['type' => 'ok', 'text' => 'Срочных действий нет'];
        }
        return $items;
    }


    private function sellerFilesByProducts(array $productIds): array
    {
        $map = [];
        foreach (array_values(array_filter(array_map('intval', $productIds), static fn(int $id): bool => $id > 0)) as $productId) {
            try {
                $map[$productId] = $this->marketplaceStorage()->productFiles($productId, false);
            } catch (\Throwable $e) {
                $map[$productId] = [];
            }
        }
        return $map;
    }

    private function sellerImagesByProducts(array $productIds): array
    {
        $map = [];
        foreach (array_values(array_filter(array_map('intval', $productIds), static fn(int $id): bool => $id > 0)) as $productId) {
            try {
                $map[$productId] = $this->marketplaceStorage()->productImages($productId);
            } catch (\Throwable $e) {
                $map[$productId] = [];
            }
        }
        return $map;
    }

    private function sellerVersionsByProducts(array $productIds): array
    {
        $map = [];
        foreach (array_values(array_filter(array_map('intval', $productIds), static fn(int $id): bool => $id > 0)) as $productId) {
            try {
                $map[$productId] = $this->marketplaceStorage()->productVersions($productId, false);
            } catch (\Throwable $e) {
                $map[$productId] = [];
            }
        }
        return $map;
    }

    private function sellerFileCheckReports(array $productIds): array
    {
        $reports = [];
        $ids = array_values(array_filter(array_map('intval', $productIds), static fn(int $id): bool => $id > 0));
        foreach ($this->sellerFilesByProducts($ids) as $files) {
            foreach ($files as $file) {
                $fileId = (int)($file['id'] ?? 0);
                if ($fileId <= 0) {
                    continue;
                }
                $path = ROOT_DIR . '/data/marketplace_file_checks/file_' . $fileId . '.json';
                if (is_file($path)) {
                    $data = json_decode((string)file_get_contents($path), true);
                    if (is_array($data)) {
                        $reports[$fileId] = $data;
                    }
                }
            }
        }
        return $reports;
    }

    private function sellerUploadLimits(array $settings): array
    {
        $maxMb = max(1, (int)($settings['seller_upload_max_mb'] ?? $settings['upload_max_mb'] ?? 128));
        return [
            'max_mb' => $maxMb,
            'max_bytes' => $maxMb * 1024 * 1024,
            'allowed_ext' => ['zip', 'rar', '7z', 'tar', 'gz', 'pdf', 'txt', 'md'],
            'image_ext' => ['jpg', 'jpeg', 'png', 'webp', 'gif'],
        ];
    }

    private function sellerOwnedProduct(array $user, array $settings, int $productId): ?array
    {
        if ($productId <= 0) {
            return null;
        }
        $product = $this->marketplaceStorage()->findProduct($productId, $settings);
        if (!$product || (int)($product['author_id'] ?? 0) !== (int)($user['id'] ?? 0)) {
            return null;
        }
        return $product;
    }

    private function uploadSellerProductFile(array $user, array $settings): void
    {
        $productId = (int)($_POST['product_id'] ?? 0);
        $product = $this->sellerOwnedProduct($user, $settings, $productId);
        if (!$product) {
            $this->flash('error', 'Товар не найден или не принадлежит вашему кабинету.');
            $this->redirect(url('marketplace/seller/files'));
            return;
        }

        $upload = $_FILES['product_file'] ?? null;
        if (!is_array($upload) || (int)($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            $this->flash('error', 'Файл не загружен. Проверьте размер файла и повторите попытку.');
            $this->redirect(url('marketplace/seller/files?product_id=' . $productId));
            return;
        }

        $limits = $this->sellerUploadLimits($settings);
        $originalName = (string)($upload['name'] ?? 'marketplace-file.zip');
        $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        $size = (int)($upload['size'] ?? 0);
        if ($size <= 0 || $size > (int)$limits['max_bytes']) {
            $this->flash('error', 'Файл превышает допустимый размер: ' . (int)$limits['max_mb'] . ' МБ.');
            $this->redirect(url('marketplace/seller/files?product_id=' . $productId));
            return;
        }
        if (!in_array($ext, (array)$limits['allowed_ext'], true)) {
            $this->flash('error', 'Недопустимый тип файла. Разрешены: ' . implode(', ', (array)$limits['allowed_ext']) . '.');
            $this->redirect(url('marketplace/seller/files?product_id=' . $productId));
            return;
        }

        $safeName = $this->safeMarketplaceFileName($originalName);
        $relativeDir = '/uploads/marketplace/files/' . $productId . '/' . date('Y/m');
        $targetDir = ROOT_DIR . str_replace('/', DIRECTORY_SEPARATOR, $relativeDir);
        if (!is_dir($targetDir)) {
            @mkdir($targetDir, 0775, true);
        }
        $targetName = date('YmdHis') . '_' . bin2hex(random_bytes(4)) . '_' . $safeName;
        $targetPath = $targetDir . DIRECTORY_SEPARATOR . $targetName;
        if (!@move_uploaded_file((string)$upload['tmp_name'], $targetPath)) {
            $this->flash('error', 'Не удалось сохранить файл товара.');
            $this->redirect(url('marketplace/seller/files?product_id=' . $productId));
            return;
        }

        $scan = $this->analyzeMarketplaceUpload($targetPath, $originalName);
        if (!empty($scan['blocked'])) {
            @unlink($targetPath);
            $this->flash('error', 'Архив отклонён: ' . implode('; ', array_slice((array)$scan['blocked'], 0, 3)));
            $this->redirect(url('marketplace/seller/files?product_id=' . $productId));
            return;
        }

        $version = trim((string)($_POST['file_version'] ?? $product['version'] ?? '1.0.0')) ?: '1.0.0';
        $title = trim((string)($_POST['file_title'] ?? '')) ?: $originalName;
        $fileId = $this->marketplaceStorage()->addFile(
            $productId,
            $version,
            $title,
            $relativeDir . '/' . $targetName,
            $originalName,
            $size,
            (string)($upload['type'] ?? ''),
            !empty($_POST['is_primary'])
        );
        if ($fileId <= 0) {
            @unlink($targetPath);
            $this->flash('error', 'Не удалось записать файл в Marketplace.');
            $this->redirect(url('marketplace/seller/files?product_id=' . $productId));
            return;
        }

        $changelog = trim((string)($_POST['file_changelog'] ?? ''));
        if ($changelog !== '') {
            try {
                $this->db->update('marketplace_product_versions', ['changelog' => $changelog], ['file_id' => $fileId]);
            } catch (\Throwable $e) {}
        }
        $this->writeSellerFileCheckReport($fileId, $scan + [
            'product_id' => $productId,
            'file_name' => $originalName,
            'stored_path' => $relativeDir . '/' . $targetName,
            'uploaded_at' => date(DATE_ATOM),
        ]);

        $warningSuffix = !empty($scan['warnings']) ? ' Есть предупреждения проверки архива.' : '';
        $this->flash('success', 'Файл товара загружен и привязан к версии ' . $version . '.' . $warningSuffix);
        $this->redirect(url('marketplace/seller/files?product_id=' . $productId));
    }

    private function deleteSellerProductFile(array $user, array $settings): void
    {
        $fileId = (int)($_POST['file_id'] ?? 0);
        $file = $this->marketplaceStorage()->findFile($fileId);
        if (!$file || !$this->sellerOwnedProduct($user, $settings, (int)($file['product_id'] ?? 0))) {
            $this->flash('error', 'Файл не найден или не принадлежит вашему товару.');
            $this->redirect(url('marketplace/seller/files'));
            return;
        }
        $productId = (int)($file['product_id'] ?? 0);
        $ok = $this->marketplaceStorage()->deleteFile($fileId);
        @unlink(ROOT_DIR . '/data/marketplace_file_checks/file_' . $fileId . '.json');
        $this->flash($ok ? 'success' : 'error', $ok ? 'Файл товара удалён.' : 'Не удалось удалить файл товара.');
        $this->redirect(url('marketplace/seller/files?product_id=' . $productId));
    }

    private function saveSellerProductImage(array $user, array $settings): void
    {
        $productId = (int)($_POST['product_id'] ?? 0);
        $product = $this->sellerOwnedProduct($user, $settings, $productId);
        if (!$product) {
            $this->flash('error', 'Товар не найден или не принадлежит вашему кабинету.');
            $this->redirect(url('marketplace/seller/files'));
            return;
        }
        $imagePath = trim((string)($_POST['image_path'] ?? ''));
        $upload = $_FILES['product_image'] ?? null;
        if (is_array($upload) && (int)($upload['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
            $limits = $this->sellerUploadLimits($settings);
            $allowedMimeToExt = [
                'image/jpeg' => 'jpg',
                'image/png' => 'png',
                'image/webp' => 'webp',
                'image/gif' => 'gif',
            ];
            $validated = \Enix\Security\ImageUploadService::validateImageUpload(
                $upload,
                $allowedMimeToExt,
                (int)$limits['max_bytes'],
                [
                    'too_large' => 'Размер изображения превышает лимит ' . (int)$limits['max_mb'] . ' МБ.',
                    'invalid_type' => 'Файл не является допустимым изображением JPEG, PNG, WebP или GIF.',
                ]
            );
            if (empty($validated['success'])) {
                $this->flash('error', (string)($validated['error'] ?? 'Недопустимое изображение.'));
                $this->redirect(url('marketplace/seller/files?product_id=' . $productId));
                return;
            }
            $relativeDir = '/uploads/marketplace/images/' . $productId . '/' . date('Y/m');
            $targetDir = ROOT_DIR . str_replace('/', DIRECTORY_SEPARATOR, $relativeDir);
            if (!\Enix\Security\ImageUploadService::ensureDirectory($targetDir)) {
                $this->flash('error', 'Не удалось подготовить каталог для изображения товара.');
                $this->redirect(url('marketplace/seller/files?product_id=' . $productId));
                return;
            }
            $targetName = \Enix\Security\ImageUploadService::generateFileName('product_' . $productId, (string)$validated['extension']);
            $targetPath = $targetDir . DIRECTORY_SEPARATOR . $targetName;
            if (!\Enix\Security\ImageUploadService::moveUploadedFile((string)$validated['tmp_name'], $targetPath)) {
                $this->flash('error', 'Не удалось сохранить изображение товара.');
                $this->redirect(url('marketplace/seller/files?product_id=' . $productId));
                return;
            }
            $imagePath = $relativeDir . '/' . $targetName;
        }
        if ($imagePath === '') {
            $this->flash('error', 'Укажите ссылку на изображение или загрузите файл.');
            $this->redirect(url('marketplace/seller/files?product_id=' . $productId));
            return;
        }
        $imageId = $this->marketplaceStorage()->addProductImage(
            $productId,
            $imagePath,
            trim((string)($_POST['image_title'] ?? '')),
            trim((string)($_POST['image_description'] ?? '')),
            !empty($_POST['is_cover'])
        );
        $this->flash($imageId > 0 ? 'success' : 'error', $imageId > 0 ? 'Изображение товара добавлено.' : 'Не удалось добавить изображение.');
        $this->redirect(url('marketplace/seller/files?product_id=' . $productId));
    }

    private function deleteSellerProductImage(array $user, array $settings): void
    {
        $imageId = (int)($_POST['image_id'] ?? 0);
        $image = null;
        try {
            $image = $this->db->findOne('marketplace_product_images', ['id' => $imageId]);
        } catch (\Throwable $e) {}
        if (!$image || !$this->sellerOwnedProduct($user, $settings, (int)($image['product_id'] ?? 0))) {
            $this->flash('error', 'Изображение не найдено или не принадлежит вашему товару.');
            $this->redirect(url('marketplace/seller/files'));
            return;
        }
        $productId = (int)($image['product_id'] ?? 0);
        $path = (string)($image['image_path'] ?? '');
        $ok = $this->marketplaceStorage()->deleteProductImage($imageId);
        if ($ok && str_starts_with($path, '/uploads/marketplace/images/')) {
            @unlink(ROOT_DIR . str_replace('/', DIRECTORY_SEPARATOR, $path));
        }
        $this->flash($ok ? 'success' : 'error', $ok ? 'Изображение удалено.' : 'Не удалось удалить изображение.');
        $this->redirect(url('marketplace/seller/files?product_id=' . $productId));
    }

    private function updateSellerProductVersion(array $user, array $settings): void
    {
        $versionId = (int)($_POST['version_id'] ?? 0);
        $version = null;
        try {
            $version = $this->db->findOne('marketplace_product_versions', ['id' => $versionId]);
        } catch (\Throwable $e) {}
        if (!$version || !$this->sellerOwnedProduct($user, $settings, (int)($version['product_id'] ?? 0))) {
            $this->flash('error', 'Версия не найдена или не принадлежит вашему товару.');
            $this->redirect(url('marketplace/seller/files'));
            return;
        }
        $status = trim((string)($_POST['version_status'] ?? $version['status'] ?? 'published'));
        if (!in_array($status, ['draft', 'published', 'archived'], true)) {
            $status = 'published';
        }
        $ok = false;
        try {
            $ok = $this->db->update('marketplace_product_versions', [
                'version' => trim((string)($_POST['version_name'] ?? $version['version'] ?? '1.0.0')) ?: '1.0.0',
                'changelog' => trim((string)($_POST['version_changelog'] ?? '')),
                'status' => $status,
            ], ['id' => $versionId]) >= 0;
        } catch (\Throwable $e) {}
        $productId = (int)($version['product_id'] ?? 0);
        $this->flash($ok ? 'success' : 'error', $ok ? 'Версия обновлена.' : 'Не удалось обновить версию.');
        $this->redirect(url('marketplace/seller/files?product_id=' . $productId));
    }

    private function updateSellerOrderAccess(array $user, array $settings): void
    {
        $orderId = (int)($_POST['order_id'] ?? 0);
        $productIds = array_values(array_map(static fn(array $p): int => (int)($p['id'] ?? 0), $this->sellerProducts($this->normalizeProducts($this->loadProducts(), $settings), (int)($user['id'] ?? 0))));
        $orders = $this->sellerOrders($productIds);
        $order = $this->sellerOrderById($orders, $orderId);
        if (!$order) {
            $this->flash('error', 'Заказ не найден или не относится к вашим товарам.');
            $this->redirect(url('marketplace/seller/orders'));
            return;
        }

        if ($this->physical()->order($orderId)) {
            $this->flash('error','Физический заказ не выдаёт файлы.');
            $this->redirect(url('marketplace/seller/orders/'.$orderId)); return;
        }
        $mode = trim((string)($_POST['access_mode'] ?? 'regenerate_token'));
        if ($mode === 'manual_access') {
            $ok = false;
            try {
                $ok = $this->db->update('marketplace_orders', [
                    'status' => 'manual_access',
                    'payment_status' => 'manual_access',
                    'updated_at' => date('Y-m-d H:i:s'),
                ], ['id' => $orderId]) >= 0;
                $this->sellerLogOrderEvent($orderId, (int)($order['product_id'] ?? 0), (int)($order['user_id'] ?? 0), 'seller_manual_access', 'Продавец выдал ручной доступ к заказу.', ['seller_id' => (int)($user['id'] ?? 0)]);
            } catch (\Throwable $e) {
                $ok = false;
            }
            $this->flash($ok ? 'success' : 'error', $ok ? 'Ручной доступ по заказу выдан.' : 'Не удалось выдать ручной доступ.');
            $this->redirect(url('marketplace/seller/orders/' . $orderId));
            return;
        }

        $ok = false;
        try {
            $ok = $this->marketplaceStorage()->regenerateOrderDownloadToken($orderId, 30);
            if ($ok) {
                $this->sellerLogOrderEvent($orderId, (int)($order['product_id'] ?? 0), (int)($order['user_id'] ?? 0), 'seller_token_regenerated', 'Продавец обновил ссылку скачивания.', ['seller_id' => (int)($user['id'] ?? 0)]);
            }
        } catch (\Throwable $e) {
            $ok = false;
        }
        $this->flash($ok ? 'success' : 'error', $ok ? 'Ссылка скачивания обновлена на 30 дней.' : 'Не удалось обновить ссылку скачивания.');
        $this->redirect(url('marketplace/seller/orders/' . $orderId));
    }

    private function answerSellerReview(array $user, array $settings): void
    {
        $reviewId = (int)($_POST['review_id'] ?? 0);
        $productIds = array_values(array_map(static fn(array $p): int => (int)($p['id'] ?? 0), $this->sellerProducts($this->normalizeProducts($this->loadProducts(), $settings), (int)($user['id'] ?? 0))));
        $review = $this->sellerReviewById($this->sellerReviews($productIds), $reviewId);
        if (!$review) {
            $this->flash('error', 'Отзыв не найден или не относится к вашим товарам.');
            $this->redirect(url('marketplace/seller/reviews'));
            return;
        }
        $reply = trim((string)($_POST['seller_reply'] ?? ''));
        if ($reply === '') {
            $this->flash('error', 'Введите ответ продавца.');
            $this->redirect(url('marketplace/seller/reviews/' . $reviewId));
            return;
        }
        $ok = false;
        try {
            $ok = $this->db->update('marketplace_reviews', [
                'seller_reply' => $reply,
                'seller_reply_by' => (int)($user['id'] ?? 0),
                'seller_reply_at' => date('Y-m-d H:i:s'),
                'updated_at' => date('Y-m-d H:i:s'),
            ], ['id' => $reviewId]) >= 0;
        } catch (\Throwable $e) {
            $ok = false;
        }
        $this->flash($ok ? 'success' : 'error', $ok ? 'Ответ на отзыв сохранён.' : 'Не удалось сохранить ответ на отзыв.');
        $this->redirect(url('marketplace/seller/reviews/' . $reviewId));
    }

    private function answerSellerQuestion(array $user, array $settings): void
    {
        $questionId = (int)($_POST['question_id'] ?? 0);
        $productIds = array_values(array_map(static fn(array $p): int => (int)($p['id'] ?? 0), $this->sellerProducts($this->normalizeProducts($this->loadProducts(), $settings), (int)($user['id'] ?? 0))));
        $question = $this->sellerQuestionById($this->sellerQuestions($productIds), $questionId);
        if (!$question) {
            $this->flash('error', 'Вопрос не найден или не относится к вашим товарам.');
            $this->redirect(url('marketplace/seller/support'));
            return;
        }
        $answer = trim((string)($_POST['answer'] ?? ''));
        $status = trim((string)($_POST['question_status'] ?? 'answered'));
        if (!in_array($status, ['open', 'answered', 'closed'], true)) {
            $status = 'answered';
        }
        if ($answer === '' && $status !== 'closed') {
            $this->flash('error', 'Введите ответ покупателю или закройте вопрос.');
            $this->redirect(url('marketplace/seller/questions/' . $questionId));
            return;
        }
        $ok = false;
        try {
            $ok = $this->db->update('marketplace_questions', [
                'answer' => $answer !== '' ? $answer : (string)($question['answer'] ?? ''),
                'status' => $status,
                'answered_by' => (int)($user['id'] ?? 0),
                'answered_at' => $answer !== '' ? date('Y-m-d H:i:s') : ($question['answered_at'] ?? null),
                'updated_at' => date('Y-m-d H:i:s'),
            ], ['id' => $questionId]) >= 0;
        } catch (\Throwable $e) {
            $ok = false;
        }
        $this->flash($ok ? 'success' : 'error', $ok ? 'Вопрос покупателя обновлён.' : 'Не удалось обновить вопрос.');
        $this->redirect(url('marketplace/seller/questions/' . $questionId));
    }


    private function requestSellerPayout(array $user, array $settings): void
    {
        $userId = (int)($user['id'] ?? 0);
        $amount = round(max(0.0, (float)str_replace(',', '.', (string)($_POST['amount'] ?? 0))), 2);
        $method = trim((string)($_POST['payout_method'] ?? 'manual'));
        $details = trim((string)($_POST['payout_details'] ?? ''));
        $orders = $this->sellerOrders(array_values(array_map(static fn(array $p): int => (int)($p['id'] ?? 0), $this->sellerProducts($this->normalizeProducts($this->loadProducts(), $settings), $userId))));
        $finance = $this->sellerFinanceSummary($orders, $this->sellerPayouts($userId), $settings);

        if ($amount <= 0) {
            $this->flash('error', 'Укажите сумму выплаты.');
            $this->redirect(url('marketplace/seller/finance'));
            return;
        }
        if ($amount < (float)($finance['min_payout'] ?? 0)) {
            $this->flash('error', 'Сумма меньше минимальной выплаты.');
            $this->redirect(url('marketplace/seller/finance'));
            return;
        }
        if ($amount > (float)($finance['available'] ?? 0)) {
            $this->flash('error', 'Сумма больше доступного баланса продавца.');
            $this->redirect(url('marketplace/seller/finance'));
            return;
        }
        if ($details === '') {
            $this->flash('error', 'Укажите реквизиты или комментарий к выплате.');
            $this->redirect(url('marketplace/seller/finance'));
            return;
        }

        try {
            $this->db->insert('marketplace_seller_payouts', [
                'seller_user_id' => $userId,
                'amount' => $amount,
                'currency' => (string)($finance['currency'] ?? ($settings['currency'] ?? 'RUB')),
                'status' => 'pending',
                'payout_method' => mb_substr($method !== '' ? $method : 'manual', 0, 80),
                'payout_details' => $details,
                'seller_comment' => trim((string)($_POST['seller_comment'] ?? '')),
                'admin_comment' => '',
                'requested_at' => date('Y-m-d H:i:s'),
                'processed_at' => null,
                'updated_at' => date('Y-m-d H:i:s'),
            ]);
            $this->flash('success', 'Заявка на выплату создана и ожидает обработки администратором.');
        } catch (\Throwable $e) {
            $this->flash('error', 'Не удалось создать заявку на выплату. Проверьте миграцию 085.');
        }
        $this->redirect(url('marketplace/seller/finance'));
    }

    private function cancelSellerPayout(array $user): void
    {
        $userId = (int)($user['id'] ?? 0);
        $payoutId = (int)($_POST['payout_id'] ?? 0);
        if ($payoutId <= 0) {
            $this->flash('error', 'Заявка на выплату не найдена.');
            $this->redirect(url('marketplace/seller/finance'));
            return;
        }
        try {
            $payout = $this->db->findOne('marketplace_seller_payouts', ['id' => $payoutId, 'seller_user_id' => $userId]);
            if (!$payout || (string)($payout['status'] ?? '') !== 'pending') {
                $this->flash('error', 'Отменить можно только свою новую заявку.');
                $this->redirect(url('marketplace/seller/finance'));
                return;
            }
            $this->db->update('marketplace_seller_payouts', [
                'status' => 'cancelled',
                'updated_at' => date('Y-m-d H:i:s'),
            ], ['id' => $payoutId, 'seller_user_id' => $userId]);
            $this->flash('success', 'Заявка на выплату отменена.');
        } catch (\Throwable $e) {
            $this->flash('error', 'Не удалось отменить заявку на выплату.');
        }
        $this->redirect(url('marketplace/seller/finance'));
    }


    private function sellerCoupons(int $userId): array
    {
        try {
            return $this->db->findAll('marketplace_seller_coupons', ['seller_user_id' => $userId], ['order' => 'id DESC', 'limit' => 200]);
        } catch (\Throwable $e) {
            return [];
        }
    }

    private function sellerBundlesWithItems(int $userId, array $products): array
    {
        try {
            $bundles = $this->db->findAll('marketplace_seller_bundles', ['seller_user_id' => $userId], ['order' => 'id DESC', 'limit' => 100]);
        } catch (\Throwable $e) {
            return [];
        }
        $productTitles = [];
        foreach ($products as $product) {
            $productTitles[(int)($product['id'] ?? 0)] = (string)($product['title'] ?? 'Товар');
        }
        foreach ($bundles as &$bundle) {
            try {
                $items = $this->db->findAll('marketplace_seller_bundle_products', ['bundle_id' => (int)($bundle['id'] ?? 0)], ['order' => 'sort_order ASC, id ASC', 'limit' => 100]);
            } catch (\Throwable $e) {
                $items = [];
            }
            $bundle['items'] = array_map(static function (array $row) use ($productTitles): array {
                $pid = (int)($row['product_id'] ?? 0);
                $row['product_title'] = $productTitles[$pid] ?? ('#' . $pid);
                return $row;
            }, $items);
        }
        unset($bundle);
        return $bundles;
    }

    private function saveSellerCoupon(array $user, array $settings): void
    {
        $userId = (int)($user['id'] ?? 0);
        $couponId = (int)($_POST['coupon_id'] ?? 0);
        if ($couponId > 0) {
            try {
                if (!$this->db->findOne('marketplace_seller_coupons', ['id' => $couponId, 'seller_user_id' => $userId])) {
                    $this->flash('error', 'Купон не найден или не принадлежит вашему кабинету.');
                    $this->redirect(url('marketplace/seller/coupons'));
                    return;
                }
            } catch (\Throwable $e) {}
        }
        $code = strtoupper(preg_replace('/[^A-Z0-9_-]+/i', '', trim((string)($_POST['code'] ?? ''))));
        $title = trim((string)($_POST['title'] ?? ''));
        $discountType = trim((string)($_POST['discount_type'] ?? 'percent')) === 'fixed' ? 'fixed' : 'percent';
        $discountValue = round(max(0.0, (float)str_replace(',', '.', (string)($_POST['discount_value'] ?? 0))), 2);
        if ($code === '' || $discountValue <= 0) {
            $this->flash('error', 'Укажите код купона и размер скидки.');
            $this->redirect(url('marketplace/seller/coupons'));
            return;
        }
        if ($discountType === 'percent' && $discountValue > 99) {
            $discountValue = 99;
        }
        $productId = (int)($_POST['product_id'] ?? 0);
        if ($productId > 0 && !$this->sellerOwnedProduct($user, $settings, $productId)) {
            $this->flash('error', 'Выбранный товар не принадлежит вашему кабинету.');
            $this->redirect(url('marketplace/seller/coupons'));
            return;
        }
        $row = [
            'seller_user_id' => $userId,
            'product_id' => $productId,
            'code' => $code,
            'title' => $title !== '' ? $title : $code,
            'discount_type' => $discountType,
            'discount_value' => $discountValue,
            'currency' => (string)($settings['currency'] ?? 'RUB'),
            'usage_limit' => max(0, (int)($_POST['usage_limit'] ?? 0)),
            'starts_at' => trim((string)($_POST['starts_at'] ?? '')) ?: null,
            'ends_at' => trim((string)($_POST['ends_at'] ?? '')) ?: null,
            'status' => !empty($_POST['is_active']) ? 'active' : 'disabled',
            'updated_at' => date('Y-m-d H:i:s'),
        ];
        try {
            if ($couponId > 0) {
                $this->db->update('marketplace_seller_coupons', $row, ['id' => $couponId, 'seller_user_id' => $userId]);
            } else {
                $row['used_count'] = 0;
                $row['created_at'] = date('Y-m-d H:i:s');
                $this->db->insert('marketplace_seller_coupons', $row);
            }
            $this->flash('success', 'Купон сохранён.');
        } catch (\Throwable $e) {
            $this->flash('error', 'Не удалось сохранить купон. Проверьте миграцию 086.');
        }
        $this->redirect(url('marketplace/seller/coupons'));
    }

    private function toggleSellerCoupon(array $user): void
    {
        $userId = (int)($user['id'] ?? 0);
        $couponId = (int)($_POST['coupon_id'] ?? 0);
        $status = trim((string)($_POST['target_status'] ?? 'disabled')) === 'active' ? 'active' : 'disabled';
        try {
            $this->db->update('marketplace_seller_coupons', ['status' => $status, 'updated_at' => date('Y-m-d H:i:s')], ['id' => $couponId, 'seller_user_id' => $userId]);
            $this->flash('success', 'Статус купона обновлён.');
        } catch (\Throwable $e) {
            $this->flash('error', 'Не удалось изменить купон.');
        }
        $this->redirect(url('marketplace/seller/coupons'));
    }

    private function deleteSellerCoupon(array $user): void
    {
        $userId = (int)($user['id'] ?? 0);
        $couponId = (int)($_POST['coupon_id'] ?? 0);
        try {
            $this->db->delete('marketplace_seller_coupons', ['id' => $couponId, 'seller_user_id' => $userId]);
            $this->flash('success', 'Купон удалён.');
        } catch (\Throwable $e) {
            $this->flash('error', 'Не удалось удалить купон.');
        }
        $this->redirect(url('marketplace/seller/coupons'));
    }

    private function saveSellerBundle(array $user, array $settings): void
    {
        $userId = (int)($user['id'] ?? 0);
        $bundleId = (int)($_POST['bundle_id'] ?? 0);
        $title = trim((string)($_POST['title'] ?? ''));
        $description = trim((string)($_POST['description'] ?? ''));
        $price = round(max(0.0, (float)str_replace(',', '.', (string)($_POST['bundle_price'] ?? 0))), 2);
        $productIds = array_values(array_unique(array_filter(array_map('intval', (array)($_POST['product_ids'] ?? [])), static fn(int $id): bool => $id > 0)));
        if ($title === '' || count($productIds) < 2) {
            $this->flash('error', 'Для набора нужно название и минимум два ваших товара.');
            $this->redirect(url('marketplace/seller/bundles'));
            return;
        }
        foreach ($productIds as $productId) {
            if (!$this->sellerOwnedProduct($user, $settings, $productId)) {
                $this->flash('error', 'В набор можно добавлять только свои товары.');
                $this->redirect(url('marketplace/seller/bundles'));
                return;
            }
        }
        $row = [
            'seller_user_id' => $userId,
            'title' => $title,
            'slug' => $this->slugify(trim((string)($_POST['slug'] ?? '')) ?: $title),
            'description' => $description,
            'bundle_price' => $price,
            'currency' => (string)($settings['currency'] ?? 'RUB'),
            'status' => !empty($_POST['is_active']) ? 'active' : 'draft',
            'updated_at' => date('Y-m-d H:i:s'),
        ];
        try {
            if ($bundleId > 0) {
                if (!$this->db->findOne('marketplace_seller_bundles', ['id' => $bundleId, 'seller_user_id' => $userId])) {
                    $this->flash('error', 'Набор не найден или не принадлежит вашему кабинету.');
                    $this->redirect(url('marketplace/seller/bundles'));
                    return;
                }
                $this->db->update('marketplace_seller_bundles', $row, ['id' => $bundleId, 'seller_user_id' => $userId]);
                $this->db->delete('marketplace_seller_bundle_products', ['bundle_id' => $bundleId]);
            } else {
                $row['created_at'] = date('Y-m-d H:i:s');
                $bundleId = (int)$this->db->insert('marketplace_seller_bundles', $row);
            }
            $sort = 0;
            foreach ($productIds as $productId) {
                $this->db->insert('marketplace_seller_bundle_products', ['bundle_id' => $bundleId, 'product_id' => $productId, 'sort_order' => ++$sort]);
            }
            $this->flash('success', 'Набор товаров сохранён.');
        } catch (\Throwable $e) {
            $this->flash('error', 'Не удалось сохранить набор. Проверьте миграцию 086.');
        }
        $this->redirect(url('marketplace/seller/bundles'));
    }

    private function toggleSellerBundle(array $user): void
    {
        $userId = (int)($user['id'] ?? 0);
        $bundleId = (int)($_POST['bundle_id'] ?? 0);
        $status = trim((string)($_POST['target_status'] ?? 'draft')) === 'active' ? 'active' : 'draft';
        try {
            $this->db->update('marketplace_seller_bundles', ['status' => $status, 'updated_at' => date('Y-m-d H:i:s')], ['id' => $bundleId, 'seller_user_id' => $userId]);
            $this->flash('success', 'Статус набора обновлён.');
        } catch (\Throwable $e) {
            $this->flash('error', 'Не удалось изменить набор.');
        }
        $this->redirect(url('marketplace/seller/bundles'));
    }

    private function deleteSellerBundle(array $user): void
    {
        $userId = (int)($user['id'] ?? 0);
        $bundleId = (int)($_POST['bundle_id'] ?? 0);
        try {
            if ($this->db->findOne('marketplace_seller_bundles', ['id' => $bundleId, 'seller_user_id' => $userId])) {
                $this->db->delete('marketplace_seller_bundle_products', ['bundle_id' => $bundleId]);
                $this->db->delete('marketplace_seller_bundles', ['id' => $bundleId, 'seller_user_id' => $userId]);
                $this->flash('success', 'Набор удалён.');
            } else {
                $this->flash('error', 'Набор не найден.');
            }
        } catch (\Throwable $e) {
            $this->flash('error', 'Не удалось удалить набор.');
        }
        $this->redirect(url('marketplace/seller/bundles'));
    }

    private function saveSellerStorefront(array $user): void
    {
        $profile = $this->sellerProfile($user);
        $name = trim((string)($_POST['seller_name'] ?? $profile['name'] ?? ''));
        if ($name === '') {
            $name = trim((string)($user['name'] ?? $user['username'] ?? 'Продавец')) ?: 'Продавец';
        }
        try {
            $savedId = $this->marketplaceStorage()->saveAuthor([
                'id' => (int)($profile['id'] ?? 0),
                'user_id' => (int)($user['id'] ?? 0),
                'name' => $name,
                'slug' => $this->slugify(trim((string)($_POST['seller_slug'] ?? $profile['slug'] ?? $name))),
                'bio' => trim((string)($_POST['seller_bio'] ?? $profile['bio'] ?? '')),
                'website' => trim((string)($_POST['seller_website'] ?? $profile['website'] ?? '')),
                'avatar' => trim((string)($_POST['seller_avatar'] ?? $profile['avatar'] ?? '')),
                'status' => 'active',
            ]);
            if ($savedId > 0) {
                $this->db->update('marketplace_authors', [
                    'storefront_title' => trim((string)($_POST['storefront_title'] ?? '')),
                    'storefront_banner' => trim((string)($_POST['storefront_banner'] ?? '')),
                    'storefront_public' => !empty($_POST['storefront_public']) ? 1 : 0,
                    'support_policy' => trim((string)($_POST['support_policy'] ?? '')),
                    'public_contacts' => trim((string)($_POST['public_contacts'] ?? '')),
                    'updated_at' => date('Y-m-d H:i:s'),
                ], ['id' => $savedId]);
            }
            $this->flash('success', 'Витрина продавца сохранена.');
        } catch (\Throwable $e) {
            $this->flash('error', 'Не удалось сохранить витрину. Проверьте миграцию 086.');
        }
        $this->redirect(url('marketplace/seller/storefront'));
    }

    private function publicSellerProfile(int $authorId): ?array
    {
        try {
            $profile = $this->db->findOne('marketplace_authors', ['id' => $authorId]);
            return is_array($profile) ? $profile : null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    private function sellerPublicUrl(array $profile): string
    {
        $id = (int)($profile['id'] ?? 0);
        if ($id <= 0) {
            return '';
        }
        $slug = $this->slugify((string)($profile['slug'] ?? $profile['name'] ?? 'seller')) ?: 'seller';
        return url('marketplace/author/' . $id . '-' . $slug);
    }

    private function sellerLogOrderEvent(int $orderId, int $productId, int $userId, string $eventKey, string $message, array $payload = []): void
    {
        try {
            $this->db->insert('marketplace_order_events', [
                'order_id' => max(0, $orderId),
                'product_id' => max(0, $productId),
                'user_id' => max(0, $userId),
                'event_key' => mb_substr($eventKey, 0, 80),
                'message' => mb_substr($message, 0, 500),
                'payload' => !empty($payload) ? json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null,
                'created_at' => date('Y-m-d H:i:s'),
            ]);
        } catch (\Throwable $e) {
            // Журнал событий не должен блокировать основное действие продавца.
        }
    }

    private function analyzeMarketplaceUpload(string $localPath, string $originalName): array
    {
        $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        $report = [
            'ok' => true,
            'extension' => $ext,
            'blocked' => [],
            'warnings' => [],
            'entries_checked' => 0,
            'checksum_sha256' => is_file($localPath) ? hash_file('sha256', $localPath) : '',
        ];
        if ($ext !== 'zip') {
            $report['warnings'][] = 'Глубокая проверка содержимого доступна только для ZIP. Для других архивов проверяется расширение и размер.';
            return $report;
        }
        if (!class_exists('ZipArchive')) {
            $report['warnings'][] = 'Расширение ZipArchive недоступно на сервере, содержимое ZIP не проверено.';
            return $report;
        }
        $zip = new \ZipArchive();
        if ($zip->open($localPath) !== true) {
            $report['blocked'][] = 'ZIP-архив не открывается или повреждён.';
            $report['ok'] = false;
            return $report;
        }
        $protected = ['data/config', 'data/keys', 'data/security', 'uploads/', 'data/uploads/', '.env', 'config.php'];
        $dangerExt = ['exe', 'sh', 'bat', 'cmd', 'com', 'scr', 'pif', 'msi'];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = (string)$zip->getNameIndex($i);
            $normalized = strtolower(str_replace('\\', '/', ltrim($name, '/')));
            if ($normalized === '' || str_contains($normalized, '../')) {
                $report['blocked'][] = 'Опасный путь в архиве: ' . $name;
                continue;
            }
            foreach ($protected as $frag) {
                if (str_starts_with($normalized, strtolower($frag)) || str_contains($normalized, '/' . strtolower($frag))) {
                    $report['blocked'][] = 'Запрещённый защищённый путь: ' . $name;
                    break;
                }
            }
            $entryExt = strtolower(pathinfo($normalized, PATHINFO_EXTENSION));
            if (in_array($entryExt, $dangerExt, true)) {
                $report['blocked'][] = 'Исполняемый файл в архиве: ' . $name;
            }
            if (in_array($entryExt, ['php', 'phtml', 'phar'], true)) {
                $report['warnings'][] = 'PHP-файл в архиве требует модерации: ' . $name;
            }
            if (basename($normalized) === '.htaccess') {
                $report['warnings'][] = 'Файл .htaccess требует ручной проверки: ' . $name;
            }
            $report['entries_checked']++;
        }
        $zip->close();
        $report['blocked'] = array_values(array_unique($report['blocked']));
        $report['warnings'] = array_values(array_unique(array_slice($report['warnings'], 0, 25)));
        $report['ok'] = empty($report['blocked']);
        return $report;
    }

    private function writeSellerFileCheckReport(int $fileId, array $report): void
    {
        $dir = ROOT_DIR . '/data/marketplace_file_checks';
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        @file_put_contents($dir . '/file_' . $fileId . '.json', json_encode($report, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));
    }

    private function safeMarketplaceFileName(string $name): string
    {
        $name = basename(str_replace('\\', '/', $name));
        $name = preg_replace('/[^a-zA-Z0-9а-яА-ЯёЁ._-]+/u', '-', $name) ?: 'file';
        $name = trim($name, '.-_');
        return $name !== '' ? $name : 'file';
    }


    public function authorAction(): void
    {
        if (!$this->isMarketplaceEnabled()) {
            http_response_code(404);
            $this->render('404');
            return;
        }

        $authorId = (int)$this->param('author_id', (int)$this->param('id', 0));
        if ($authorId <= 0) {
            http_response_code(404);
            $this->render('404');
            return;
        }

        $profile = $this->publicSellerProfile($authorId);
        $settings = $this->loadSettings();
        $allProducts = $this->normalizeProducts($this->loadProducts(), $settings);
        $products = [];

        if ($profile) {
            $sellerUserId = (int)($profile['user_id'] ?? 0);
            $products = array_values(array_filter($allProducts, static fn(array $item): bool =>
                (int)($item['author_id'] ?? 0) === $sellerUserId && (string)($item['status'] ?? 'published') === 'published'
            ));
        } else {
            $products = array_values(array_filter($allProducts, static fn(array $item): bool =>
                (int)($item['author_id'] ?? 0) === $authorId && (string)($item['status'] ?? 'published') === 'published'
            ));
            $profile = [
                'id' => $authorId,
                'user_id' => $authorId,
                'name' => 'Автор Marketplace',
                'slug' => 'seller',
                'bio' => 'Опубликованные решения выбранного автора Marketplace.',
                'status' => 'active',
                'storefront_public' => 1,
            ];
        }

        $slug = trim((string)$this->param('author_slug', ''));
        $expectedSlug = $this->slugify((string)($profile['slug'] ?? $profile['name'] ?? 'seller')) ?: 'seller';
        if ($slug !== '' && $slug !== $expectedSlug) {
            $this->redirect(url('marketplace/author/' . $authorId . '-' . $expectedSlug), 301);
            return;
        }

        if (empty($profile['storefront_public']) && !$this->getCurrentUser()) {
            http_response_code(404);
            $this->render('404');
            return;
        }

        $products = $this->sortProducts($products, trim((string)($_GET['sort'] ?? 'new')) ?: 'new');
        $categories = $this->buildCategories($settings, $products ?: $allProducts);

        $this->addMarketplaceBreadcrumbs();
        $this->addBreadcrumb((string)($profile['name'] ?? 'Продавец'), '');
        $this->setMeta([
            'title' => (string)($profile['storefront_title'] ?? $profile['name'] ?? 'Витрина продавца'),
            'description' => generate_description((string)($profile['bio'] ?? ''), 180),
            'canonical' => url('marketplace/author/' . $authorId . '-' . $expectedSlug),
            'robots' => !empty($profile['storefront_public']) ? 'index,follow' : 'noindex,nofollow',
        ]);

        $this->render('marketplace/seller_storefront', [
            'marketplace_settings' => $settings,
            'marketplace_products' => $products,
            'marketplace_categories' => $categories,
            'marketplace_seller_profile' => $profile,
            'marketplace_sort' => trim((string)($_GET['sort'] ?? 'new')) ?: 'new',
            'flash' => $this->getFlash(),
            'current_page' => 'marketplace',
            'hide_sidebar' => true,
            'layout_context' => 'marketplace',
        ]);
    }

    private function isMarketplaceEnabled(): bool
    {
        $modules = (array)$this->app->getConfig('modules', []);
        return (bool)($modules['marketplace']['enabled'] ?? false);
    }

    private function addMarketplaceBreadcrumbs(): void
    {
        $this->addBreadcrumb('Главная', url('marketplace'));
    }

    private function resolveMarketplaceCategory(array $categories, string $slug, string $fallbackName = ''): ?array
    {
        $slug = trim($slug);
        $fallbackName = trim($fallbackName);

        foreach ($categories as $category) {
            if (!is_array($category)) {
                continue;
            }

            $categorySlug = trim((string)($category['slug'] ?? ''));
            $categoryName = trim((string)($category['name'] ?? ''));
            if ($slug !== '' && $categorySlug === $slug) {
                return $category;
            }

            if ($slug === '' && $fallbackName !== '' && $categoryName === $fallbackName) {
                return $category;
            }
        }

        if ($slug === '' && $fallbackName === '') {
            return null;
        }

        return [
            'slug' => $slug,
            'name' => $fallbackName !== '' ? $fallbackName : $slug,
        ];
    }

    private function loadSettings(): array
    {
        $defaults = [
            'catalog_title' => 'Marketplace цифровых товаров',
            'catalog_subtitle' => 'Витрина готовых решений, модулей, тем и услуг для сайта.',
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
            'payments' => [],
        ];

        if (!file_exists($this->settingsFile)) {
            return $defaults;
        }

        $data = require $this->settingsFile;
        if (!is_array($data)) {
            return $defaults;
        }

        return array_replace_recursive($defaults, $data);
    }

    private function loadProducts(): array
    {
        $settings = $this->loadSettings();
        $legacy = [];
        if (file_exists($this->productsFile)) {
            $data = require $this->productsFile;
            $legacy = is_array($data) ? $data : [];
        }

        $storage = $this->marketplaceStorage();
        $storage->importLegacyCatalogOnce($legacy, $settings);
        return $storage->allProducts($settings);
    }

    private function normalizeProducts(array $products, array $settings): array
    {
        $normalized = [];
        $storage = $this->marketplaceStorage();
        $fulfillment=$this->physical()->catalog(array_map(static fn($row)=>(int)($row['id'] ?? 0),array_filter($products,'is_array')));
        foreach ($products as $row) {
            if (!is_array($row)) {
                continue;
            }
            $id = (int)($row['id'] ?? 0);
            if ($id <= 0) {
                continue;
            }

            $title = trim((string)($row['title'] ?? 'Товар'));
            $category = trim((string)($row['category'] ?? 'Без категории'));
            $createdAt = (string)($row['created_at'] ?? date('Y-m-d H:i:s'));
            $isActive = array_key_exists('is_active', $row)
                ? !empty($row['is_active'])
                : (($row['status'] ?? 'published') === 'published');
            $status = (string)($row['status'] ?? ($isActive ? 'published' : 'hidden'));

            $row['id'] = $id;
            $row['title'] = $title;
            $row['slug'] = trim((string)($row['slug'] ?? '')) ?: $this->slugify($title);
            $row['category'] = $category !== '' ? $category : 'Без категории';
            $row['category_slug'] = trim((string)($row['category_slug'] ?? '')) ?: $this->slugify($row['category']);
            $row['status'] = $status === 'published' && !$isActive ? 'hidden' : $status;
            $row['is_active'] = $row['status'] === 'published';
            $row['currency'] = (string)($row['currency'] ?? $settings['currency'] ?? 'RUB');
            $row['short_description'] = trim((string)($row['short_description'] ?? generate_description((string)($row['description'] ?? ''), 140)));
            $row['version'] = trim((string)($row['version'] ?? '2.1.0'));
            $row['compatibility'] = trim((string)($row['compatibility'] ?? 'Enix Platform'));
            $row['license'] = trim((string)($row['license'] ?? 'Standard'));
            $row['author_name'] = trim((string)($row['author_name'] ?? 'Enix Market'));
            $row['author_id'] = (int)($row['author_id'] ?? 0);
            $row['downloads_count'] = (int)($row['downloads_count'] ?? 0);
            $row['sales_count'] = (int)($row['sales_count'] ?? 0);
            $row['views_count'] = (int)($row['views_count'] ?? 0);
            $row['rating_avg'] = (float)($row['rating_avg'] ?? 0);
            $row['rating_count'] = (int)($row['rating_count'] ?? 0);
            $reviewSummary = $storage->reviewSummary($id);
            if ((int)$reviewSummary['rating_count'] > 0) {
                $row['rating_avg'] = (float)$reviewSummary['rating_avg'];
                $row['rating_count'] = (int)$reviewSummary['rating_count'];
            }
            $row['discount_percent'] = max(0, min(99, (int)($row['discount_percent'] ?? 0)));
            $row['is_featured'] = !empty($row['is_featured']);
            $row['created_at'] = $createdAt;
            $row['updated_at'] = (string)($row['updated_at'] ?? $createdAt);
            $row['product_url'] = $this->productUrl($row);
            $sku=$fulfillment[$id] ?? null;
            $row['product_type']=$sku?'physical':'digital';
            if ($sku) {
                unset($sku['id'],$sku['product_id']);
                $row=array_replace($row,$sku);
            }
            $normalized[] = $row;
        }

        return $normalized;
    }

    private function buildCategories(array $settings, array $products): array
    {
        $categories = [];
        foreach ($this->marketplaceStorage()->categories(true) as $cat) {
            if (!is_array($cat)) {
                continue;
            }
            $name = trim((string)($cat['name'] ?? ''));
            $slug = trim((string)($cat['slug'] ?? ''));
            if ($name === '' || $slug === '') {
                continue;
            }
            $categories[$slug] = [
                'name' => $name,
                'slug' => $slug,
                'description' => (string)($cat['description'] ?? ''),
                'color' => (string)($cat['color'] ?? '#2f8fa3'),
                'count' => 0,
            ];
        }

        foreach ($products as $product) {
            if (($product['status'] ?? 'published') !== 'published') {
                continue;
            }
            $slug = trim((string)($product['category_slug'] ?? '')) ?: 'uncategorized';
            if (!isset($categories[$slug])) {
                // Не восстанавливаем удалённую категорию из старого поля товара.
                // Аварийно показываем товар в одной служебной категории.
                $slug = 'uncategorized';
                if (!isset($categories[$slug])) {
                    $categories[$slug] = [
                        'name' => 'Без категории',
                        'slug' => $slug,
                        'description' => '',
                        'color' => '#708090',
                        'count' => 0,
                    ];
                }
            }
            $categories[$slug]['count']++;
        }

        uasort($categories, static fn($a, $b) => strcmp((string)$a['name'], (string)$b['name']));
        return array_values($categories);
    }

    private function buildMarketplaceSidebar(array $products, array $categories, int $excludeId = 0): array
    {
        $published = array_values(array_filter($products, static fn($item) =>
            ($item['status'] ?? 'published') === 'published' && (int)($item['id'] ?? 0) !== $excludeId
        ));

        return [
            'popular_products' => array_slice($this->sortProducts($published, 'popular'), 0, 5),
            'new_products' => array_slice($this->sortProducts($published, 'new'), 0, 5),
            'discount_products' => array_slice(array_values(array_filter($published, static fn($item) => (int)($item['discount_percent'] ?? 0) > 0)), 0, 5),
            'categories' => $categories,
            'top_authors' => $this->topAuthors($published),
        ];
    }

    private function sortProducts(array $products, string $sort): array
    {
        $sort = in_array($sort, ['popular', 'new', 'rating', 'price_asc', 'price_desc'], true) ? $sort : 'popular';
        usort($products, static function ($a, $b) use ($sort): int {
            return match ($sort) {
                'new' => strcmp((string)($b['created_at'] ?? ''), (string)($a['created_at'] ?? '')),
                'rating' => ((float)($b['rating_avg'] ?? 0) <=> (float)($a['rating_avg'] ?? 0)) ?: ((int)($b['rating_count'] ?? 0) <=> (int)($a['rating_count'] ?? 0)),
                'price_asc' => (float)($a['price'] ?? 0) <=> (float)($b['price'] ?? 0),
                'price_desc' => (float)($b['price'] ?? 0) <=> (float)($a['price'] ?? 0),
                default => (((int)($b['sales_count'] ?? 0) + (int)($b['downloads_count'] ?? 0) + (int)($b['views_count'] ?? 0)) <=> ((int)($a['sales_count'] ?? 0) + (int)($a['downloads_count'] ?? 0) + (int)($a['views_count'] ?? 0))) ?: ((int)($b['id'] ?? 0) <=> (int)($a['id'] ?? 0)),
            };
        });
        return $products;
    }

    private function filterFeatured(array $products): array
    {
        return array_slice(array_values(array_filter($products, static fn($item) =>
            !empty($item['is_featured']) && ($item['status'] ?? 'published') === 'published'
        )), 0, 6);
    }

    private function relatedProducts(array $products, array $product): array
    {
        $categorySlug = (string)($product['category_slug'] ?? '');
        $id = (int)($product['id'] ?? 0);
        $related = array_values(array_filter($products, static fn($item) =>
            (int)($item['id'] ?? 0) !== $id
            && ($item['status'] ?? 'published') === 'published'
            && (string)($item['category_slug'] ?? '') === $categorySlug
        ));
        return array_slice($this->sortProducts($related, 'popular'), 0, 4);
    }

    private function topAuthors(array $products): array
    {
        $authors = [];
        foreach ($products as $product) {
            $key = (string)((int)($product['author_id'] ?? 0));
            if (!isset($authors[$key])) {
                $authors[$key] = [
                    'id' => (int)($product['author_id'] ?? 0),
                    'name' => (string)($product['author_name'] ?? 'Enix Market'),
                    'products' => 0,
                    'sales' => 0,
                ];
            }
            $authors[$key]['products']++;
            $authors[$key]['sales'] += (int)($product['sales_count'] ?? 0);
        }
        usort($authors, static fn($a, $b) => ((int)$b['sales'] <=> (int)$a['sales']) ?: ((int)$b['products'] <=> (int)$a['products']));
        return array_slice($authors, 0, 5);
    }

    private function getEnabledPayments(array $settings, string $currency = ''): array
    {
        $titleMap = [
            'robokassa' => 'ROBOKASSA',
            'yookassa' => 'YooKassa',
            'yandexpay' => 'Yandex Pay',
            'mirpay' => 'Mir Pay',
            'sbp' => 'СБП',
            'tbank' => 'T-Bank',
            'webmoney' => 'WebMoney',
            'volet' => 'Volet',
            'yoomoney' => 'ЮMoney',
            'freekassa' => 'FreeKassa',
            'unitpay' => 'UnitPay',
            'payeer' => 'Payeer',
            'perfectmoney' => 'Perfect Money',
            'cryptocloud' => 'CryptoCloud',
            'cryptomus' => 'Cryptomus',
            'cloudpayments' => 'CloudPayments',
            'manual_card' => 'Перевод на карту',
            'manual_crypto' => 'Crypto / USDT',
        ];

        $currency = $this->normalizeMarketplaceCurrency($currency !== '' ? $currency : (string)($settings['currency'] ?? 'RUB'));
        $enabled = [];
        foreach ((array)($settings['payments'] ?? []) as $key => $row) {
            if (!empty($row['enabled']) && $this->paymentSupportsCurrency((string)$key, (array)$row, $currency)) {
                $enabled[] = [
                    'code' => $key,
                    'title' => $titleMap[$key] ?? strtoupper((string)$key),
                    'currencies' => $this->paymentCurrencies((string)$key, (array)$row),
                    'is_crypto' => $this->isCryptoPayment((string)$key),
                    'wallet_connect' => $this->isCryptoPayment((string)$key),
                ];
            }
        }

        return $enabled;
    }

    private function supportedMarketplaceCurrencies(): array
    {
        return ['RUB', 'USD'];
    }

    private function normalizeMarketplaceCurrency(string $currency): string
    {
        $currency = strtoupper(trim($currency));
        return in_array($currency, $this->supportedMarketplaceCurrencies(), true) ? $currency : 'RUB';
    }

    private function resolvePreferredCurrency(array $settings): string
    {
        $currency = (string)($_POST['preferred_currency'] ?? $_GET['currency'] ?? $_SESSION['marketplace_preferred_currency'] ?? $settings['currency'] ?? 'RUB');
        $currency = $this->normalizeMarketplaceCurrency($currency);
        $_SESSION['marketplace_preferred_currency'] = $currency;
        return $currency;
    }

    private function defaultPaymentCurrencies(string $code): array
    {
        return match ($code) {
            'yookassa', 'yandexpay', 'mirpay', 'sbp', 'tbank', 'yoomoney', 'manual_card' => ['RUB'],
            'perfectmoney', 'payeer', 'volet' => ['USD'],
            'webmoney', 'freekassa', 'unitpay', 'cloudpayments' => ['RUB', 'USD'],
            'cryptocloud', 'cryptomus', 'manual_crypto' => ['USD'],
            'robokassa' => ['RUB'],
            default => ['RUB'],
        };
    }

    private function paymentCurrencies(string $code, array $row): array
    {
        $raw = $row['currencies'] ?? $this->defaultPaymentCurrencies($code);
        if (is_string($raw)) {
            $raw = preg_split('/[\s,;|]+/', $raw, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        }
        $allowed = [];
        foreach ((array)$raw as $currency) {
            $currency = strtoupper(trim((string)$currency));
            if (in_array($currency, $this->supportedMarketplaceCurrencies(), true)) {
                $allowed[] = $currency;
            }
        }
        $allowed = array_values(array_unique($allowed));
        return $allowed ?: $this->defaultPaymentCurrencies($code);
    }

    private function paymentSupportsCurrency(string $code, array $row, string $currency): bool
    {
        return in_array($this->normalizeMarketplaceCurrency($currency), $this->paymentCurrencies($code, $row), true);
    }

    private function isCryptoPayment(string $code): bool
    {
        return in_array($code, ['cryptocloud', 'cryptomus', 'manual_crypto'], true);
    }

    private function paymentMethodAvailable(string $paymentMethod, array $availablePayments): bool
    {
        foreach ($availablePayments as $payment) {
            if ((string)($payment['code'] ?? '') === $paymentMethod) {
                return true;
            }
        }
        return false;
    }

    private function buildPaymentContext(array $post): array
    {
        $walletAddress = trim((string)($post['wallet_address'] ?? ''));
        $walletProvider = trim((string)($post['wallet_provider'] ?? ''));
        $context = [];
        if ($walletAddress !== '') {
            $context['wallet_address'] = preg_replace('/[^a-zA-Z0-9:_\-.]/', '', $walletAddress) ?: $walletAddress;
        }
        if ($walletProvider !== '') {
            $context['wallet_provider'] = mb_substr(strip_tags($walletProvider), 0, 80);
        }
        return $context;
    }

    private function paymentUrl(string $gateway, array $order, array $products, array $settings): string
    {
        $gateway = strtolower(trim($gateway));
        $gatewaySettings = (array)($settings['payments'][$gateway] ?? []);
        if ($gateway === '' || $gateway === 'manual' || empty($gatewaySettings['enabled'])) {
            return '';
        }

        $orderId = (int)($order['id'] ?? 0);
        $orderCode = (string)($order['order_code'] ?? ('MP-' . $orderId));
        $amount = number_format((float)($order['amount'] ?? 0), 2, '.', '');
        $currency = strtoupper((string)($order['currency'] ?? $settings['currency'] ?? 'RUB'));
        $description = 'Marketplace order ' . $orderCode;
        $callback = url('marketplace/payment/' . $gateway . '/callback');
        $success = url('marketplace/account?payment=success&order=' . $orderId);
        $fail = url('marketplace/account?payment=fail&order=' . $orderId);

        return match ($gateway) {
            'robokassa' => $this->robokassaPaymentUrl($gatewaySettings, $orderId, $amount, $description, $success, $fail),
            'webmoney' => $this->queryPaymentUrl('https://merchant.webmoney.ru/lmi/payment.asp', [
                'LMI_PAYMENT_AMOUNT' => $amount,
                'LMI_PAYMENT_DESC_BASE64' => base64_encode($description),
                'LMI_PAYMENT_NO' => $orderId,
                'LMI_PAYEE_PURSE' => (string)($gatewaySettings['purse'] ?? ''),
                'LMI_SUCCESS_URL' => (string)($gatewaySettings['success_url'] ?? $success),
                'LMI_FAIL_URL' => (string)($gatewaySettings['fail_url'] ?? $fail),
            ], ['LMI_PAYEE_PURSE']),
            'yoomoney' => $this->queryPaymentUrl('https://yoomoney.ru/quickpay/confirm.xml', [
                'receiver' => (string)($gatewaySettings['receiver'] ?? ''),
                'quickpay-form' => 'shop',
                'targets' => $description,
                'paymentType' => 'AC',
                'sum' => $amount,
                'label' => trim((string)($gatewaySettings['label_prefix'] ?? 'mp')) . '-' . $orderId,
                'successURL' => $success,
            ], ['receiver']),
            'freekassa' => $this->freekassaPaymentUrl($gatewaySettings, $orderId, $amount, $currency, $description),
            'unitpay' => $this->unitpayPaymentUrl($gatewaySettings, (string)$orderId, $amount, $currency, $description),
            'payeer' => $this->payeerPaymentUrl($gatewaySettings, $orderId, $amount, $currency, $description),
            'perfectmoney' => $this->queryPaymentUrl('https://perfectmoney.is/api/step1.asp', [
                'PAYEE_ACCOUNT' => (string)($gatewaySettings['payee_account'] ?? ''),
                'PAYEE_NAME' => (string)($settings['catalog_title'] ?? 'Marketplace'),
                'PAYMENT_ID' => $orderId,
                'PAYMENT_AMOUNT' => $amount,
                'PAYMENT_UNITS' => $currency,
                'STATUS_URL' => $callback,
                'PAYMENT_URL' => $success,
                'NOPAYMENT_URL' => $fail,
                'SUGGESTED_MEMO' => $description,
            ], ['PAYEE_ACCOUNT']),
            'yookassa', 'yandexpay', 'mirpay', 'sbp', 'tbank', 'volet', 'cryptocloud', 'cryptomus' => $this->customHostedPaymentUrl($gatewaySettings, $orderId, $orderCode, $amount, $currency, $description, $callback, $success, $fail),
            'cloudpayments' => $this->queryPaymentUrl('https://widget.cloudpayments.ru/bundles/cloudpayments', [
                'publicId' => (string)($gatewaySettings['public_id'] ?? ''),
                'description' => $description,
                'amount' => $amount,
                'currency' => $currency,
                'invoiceId' => $orderId,
                'accountId' => (string)($order['customer_email'] ?? ''),
            ], ['publicId']),
            default => '',
        };
    }

    private function customHostedPaymentUrl(array $settings, int $orderId, string $orderCode, string $amount, string $currency, string $description, string $callback, string $success, string $fail): string
    {
        $url = trim((string)($settings['payment_url'] ?? ''));
        if ($url === '') {
            return '';
        }
        $separator = str_contains($url, '?') ? '&' : '?';
        return $url . $separator . http_build_query([
            'order_id' => $orderId,
            'order_code' => $orderCode,
            'amount' => $amount,
            'currency' => $currency,
            'description' => $description,
            'callback_url' => $callback,
            'success_url' => $success,
            'fail_url' => $fail,
        ]);
    }

    private function queryPaymentUrl(string $baseUrl, array $params, array $required = []): string
    {
        foreach ($required as $key) {
            if (trim((string)($params[$key] ?? '')) === '') {
                return '';
            }
        }
        return $baseUrl . '?' . http_build_query(array_filter($params, static fn($value): bool => trim((string)$value) !== ''));
    }

    private function robokassaPaymentUrl(array $settings, int $orderId, string $amount, string $description, string $success, string $fail): string
    {
        $login = trim((string)($settings['merchant_login'] ?? ''));
        $password = (string)($settings['password_1'] ?? '');
        if ($login === '' || $password === '') {
            return '';
        }
        $signature = md5($login . ':' . $amount . ':' . $orderId . ':' . $password);
        return $this->queryPaymentUrl('https://auth.robokassa.ru/Merchant/Index.aspx', [
            'MerchantLogin' => $login,
            'OutSum' => $amount,
            'InvId' => $orderId,
            'Description' => $description,
            'SignatureValue' => $signature,
            'SuccessURL' => $success,
            'FailURL' => $fail,
        ]);
    }

    private function freekassaPaymentUrl(array $settings, int $orderId, string $amount, string $currency, string $description): string
    {
        $merchantId = trim((string)($settings['merchant_id'] ?? ''));
        $secret = (string)($settings['secret_1'] ?? '');
        if ($merchantId === '' || $secret === '') {
            return '';
        }
        $signature = md5($merchantId . ':' . $amount . ':' . $secret . ':' . $currency . ':' . $orderId);
        return $this->queryPaymentUrl('https://pay.freekassa.ru/', [
            'm' => $merchantId,
            'oa' => $amount,
            'o' => $orderId,
            'currency' => $currency,
            's' => $signature,
            'us_desc' => $description,
        ]);
    }

    private function unitpayPaymentUrl(array $settings, string $orderCode, string $amount, string $currency, string $description): string
    {
        $publicKey = trim((string)($settings['public_key'] ?? ''));
        $secret = (string)($settings['secret_key'] ?? '');
        if ($publicKey === '' || $secret === '') {
            return '';
        }
        $params = [
            'account' => $orderCode,
            'currency' => $currency,
            'desc' => $description,
            'sum' => $amount,
        ];
        ksort($params);
        $signature = hash('sha256', implode('{up}', array_values($params)) . '{up}' . $secret);
        $params['signature'] = $signature;
        return 'https://unitpay.ru/pay/' . rawurlencode($publicKey) . '?' . http_build_query($params);
    }

    private function payeerPaymentUrl(array $settings, int $orderId, string $amount, string $currency, string $description): string
    {
        $shopId = trim((string)($settings['shop_id'] ?? ''));
        $secret = (string)($settings['secret_key'] ?? '');
        if ($shopId === '' || $secret === '') {
            return '';
        }
        $description64 = base64_encode($description);
        $signature = strtoupper(hash('sha256', implode(':', [$shopId, $orderId, $amount, $currency, $description64, $secret])));
        return $this->queryPaymentUrl('https://payeer.com/merchant/', [
            'm_shop' => $shopId,
            'm_orderid' => $orderId,
            'm_amount' => $amount,
            'm_curr' => $currency,
            'm_desc' => $description64,
            'm_sign' => $signature,
        ]);
    }

    private function productUrl(array $product): string
    {
        $id = (int)($product['id'] ?? 0);
        $slug = trim((string)($product['slug'] ?? ''));
        return url('marketplace/product/' . $id . ($slug !== '' ? '-' . $slug : ''));
    }

    private function slugify(string $value): string
    {
        return function_exists('slugify') ? slugify($value) : trim((string)preg_replace('/[^a-z0-9]+/i', '-', strtolower($value)), '-');
    }

    private function canUseMarketplaceSellerCabinet(array $user, array $settings): bool
    {
        $mode = (string)($settings['seller_mode'] ?? 'admin_only');
        if ($mode === 'admin_and_sellers') {
            return true;
        }

        $groupId = (int)($user['group_id'] ?? 999);
        if ($groupId > 0 && $groupId <= 3) {
            return true;
        }

        $role = strtolower((string)($user['role'] ?? $user['group'] ?? ''));
        return in_array($role, ['admin', 'administrator', 'moderator'], true) || !empty($user['is_admin']);
    }

    private function marketplaceStorage(): MarketplaceStorageService
    {
        if (!$this->marketplaceStorage instanceof MarketplaceStorageService) {
            $this->marketplaceStorage = new MarketplaceStorageService($this->db, ROOT_DIR);
            $this->marketplaceStorage->ensureSchema();
        }
        return $this->marketplaceStorage;
    }

    private function physical(): PhysicalMarketplaceService
    {
        return $this->physicalService ??= new PhysicalMarketplaceService($this->db);
    }

    private function marketplaceCart(): array
    {
        $cart = $_SESSION['marketplace_cart'] ?? [];
        if (!is_array($cart)) {
            return [];
        }
        $normalized = [];
        foreach ($cart as $id => $qty) {
            $productId = (int)$id;
            if ($productId > 0) {
                $normalized[$productId] = max(1, min(99, (int)$qty));
            }
        }
        return $normalized;
    }

    private function findPublishedProduct(int $id): ?array
    {
        if ($id <= 0) {
            return null;
        }
        $settings = $this->loadSettings();
        foreach ($this->normalizeProducts($this->loadProducts(), $settings) as $product) {
            if ((int)($product['id'] ?? 0) === $id && ($product['status'] ?? 'published') === 'published') {
                return $product;
            }
        }
        return null;
    }

    private function verifyMarketplaceCsrf(): bool
    {
        $token = (string)($_POST['_token'] ?? $_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
        return $this->app->verifyCsrfToken($token);
    }

    /**
     * Order id is taken ONLY from the field that the gateway's signature covers. Reading it from any
     * parameter would let one valid signed callback be replayed against other orders.
     */
    private function orderIdFromSignedFields(string $gateway, array $payload): int
    {
        $params = isset($payload['params']) && is_array($payload['params']) ? $payload['params'] : [];
        switch ($gateway) {
            case 'robokassa':
                return (int)($payload['InvId'] ?? 0);
            case 'webmoney':
                return (int)($payload['LMI_PAYMENT_NO'] ?? 0);
            case 'yoomoney':
                return preg_match('/(\d+)$/', (string)($payload['label'] ?? ''), $m) ? (int)$m[1] : 0;
            case 'freekassa':
                return (int)($payload['MERCHANT_ORDER_ID'] ?? 0);
            case 'payeer':
                return (int)($payload['m_orderid'] ?? 0);
            case 'perfectmoney':
                return (int)($payload['PAYMENT_ID'] ?? 0);
            case 'unitpay':
                return (int)($params['account'] ?? $payload['account'] ?? 0);
            case 'cloudpayments':
                return (int)($payload['InvoiceId'] ?? $payload['AccountId'] ?? $payload['invoiceId'] ?? 0);
            default:
                return (int)($payload['order_id'] ?? $payload['OrderId'] ?? $payload['id'] ?? 0);
        }
    }

    private function validatePaymentPayload(array $order, array $payload): array
    {
        $expectedAmount = round((float)($order['amount'] ?? 0), 2);
        $expectedCurrency = strtoupper((string)($order['currency'] ?? ''));

        $amountValue = $payload['OutSum'] ?? $payload['out_sum'] ?? $payload['amount'] ?? $payload['AMOUNT'] ?? $payload['m_amount'] ?? $payload['LMI_PAYMENT_AMOUNT'] ?? $payload['PAYMENT_AMOUNT'] ?? $payload['sum'] ?? $payload['Amount'] ?? $payload['orderSum'] ?? ($payload['params']['orderSum'] ?? null);
        if ($expectedAmount > 0 && $amountValue === null) {
            // A confirmation that does not state the paid amount can never complete a priced order.
            return ['ok' => false, 'error' => 'amount_missing'];
        }
        if ($amountValue !== null && $expectedAmount > 0) {
            $actualAmount = round((float)str_replace(',', '.', (string)$amountValue), 2);
            if (abs($actualAmount - $expectedAmount) > 0.01) {
                return ['ok' => false, 'error' => 'amount_mismatch'];
            }
        }

        $currencyValue = strtoupper((string)($payload['currency'] ?? $payload['Currency'] ?? $payload['m_curr'] ?? $payload['PAYMENT_UNITS'] ?? ''));
        if ($currencyValue !== '' && $expectedCurrency !== '' && $currencyValue !== $expectedCurrency) {
            return ['ok' => false, 'error' => 'currency_mismatch'];
        }

        $status = strtolower((string)($payload['m_status'] ?? $payload['status'] ?? $payload['Status'] ?? $payload['payment_status'] ?? $payload['operation_status'] ?? ''));
        if ($status !== '' && !in_array($status, ['success','paid','completed','confirmed','authorized','succeeded','ok'], true)) {
            return ['ok' => false, 'error' => 'payment_status_' . preg_replace('/[^a-z0-9_]/', '_', $status)];
        }

        return ['ok' => true, 'error' => ''];
    }

    private function verifyPaymentCallback(string $gateway, array $payload): bool
    {
        $settings = $this->loadSettings();
        $gatewaySettings = (array)($settings['payments'][$gateway] ?? []);
        if (empty($gatewaySettings['enabled'])) {
            return false;
        }

        if ($gateway === 'robokassa') {
            $outSum = (string)($payload['OutSum'] ?? $payload['out_sum'] ?? '');
            $invId = (string)($payload['InvId'] ?? $payload['order_id'] ?? '');
            $password = (string)($gatewaySettings['password_2'] ?? '');
            $signature = strtolower((string)($payload['SignatureValue'] ?? $payload['signature'] ?? ''));
            if ($outSum === '' || $invId === '' || $password === '' || $signature === '') {
                return false;
            }
            return hash_equals(strtolower(md5($outSum . ':' . $invId . ':' . $password)), $signature);
        }

        if ($gateway === 'webmoney') {
            $purse = (string)($gatewaySettings['purse'] ?? '');
            if ($purse === '' || (string)($payload['LMI_PAYEE_PURSE'] ?? '') !== $purse) {
                return false;
            }
            if ((string)($payload['LMI_PREREQUEST'] ?? '') === '1') {
                return true;
            }
            $secret = (string)($gatewaySettings['secret_key'] ?? '');
            $hash = strtoupper((string)($payload['LMI_HASH'] ?? ''));
            if ($secret === '' || $hash === '') {
                return false;
            }
            $base = (string)($payload['LMI_PAYEE_PURSE'] ?? '')
                . (string)($payload['LMI_PAYMENT_AMOUNT'] ?? '')
                . (string)($payload['LMI_PAYMENT_NO'] ?? '')
                . (string)($payload['LMI_MODE'] ?? '')
                . (string)($payload['LMI_SYS_INVS_NO'] ?? '')
                . (string)($payload['LMI_SYS_TRANS_NO'] ?? '')
                . (string)($payload['LMI_SYS_TRANS_DATE'] ?? '')
                . $secret
                . (string)($payload['LMI_PAYER_PURSE'] ?? '')
                . (string)($payload['LMI_PAYER_WM'] ?? '');
            return hash_equals(strtoupper(hash('sha256', $base)), $hash) || hash_equals(strtoupper(md5($base)), $hash);
        }

        if ($gateway === 'yoomoney') {
            $secret = (string)($gatewaySettings['secret_key'] ?? '');
            $sha1 = (string)($payload['sha1_hash'] ?? '');
            if ($secret === '' || $sha1 === '') {
                return false;
            }
            $base = implode('&', [
                (string)($payload['notification_type'] ?? ''),
                (string)($payload['operation_id'] ?? ''),
                (string)($payload['amount'] ?? ''),
                (string)($payload['currency'] ?? ''),
                (string)($payload['datetime'] ?? ''),
                (string)($payload['sender'] ?? ''),
                (string)($payload['codepro'] ?? ''),
                $secret,
                (string)($payload['label'] ?? ''),
            ]);
            return hash_equals(sha1($base), $sha1);
        }

        if ($gateway === 'freekassa') {
            $merchantId = (string)($gatewaySettings['merchant_id'] ?? '');
            $secret = (string)($gatewaySettings['secret_2'] ?? '');
            $sign = strtolower((string)($payload['SIGN'] ?? $payload['sign'] ?? ''));
            $amount = (string)($payload['AMOUNT'] ?? $payload['amount'] ?? '');
            $orderId = (string)($payload['MERCHANT_ORDER_ID'] ?? $payload['order_id'] ?? '');
            if ($merchantId === '' || $secret === '' || $sign === '' || $amount === '' || $orderId === '') {
                return false;
            }
            return hash_equals(strtolower(md5($merchantId . ':' . $amount . ':' . $secret . ':' . $orderId)), $sign);
        }

        if ($gateway === 'payeer') {
            $secret = (string)($gatewaySettings['secret_key'] ?? '');
            $sign = strtoupper((string)($payload['m_sign'] ?? ''));
            if ($secret === '' || $sign === '') {
                return false;
            }
            $base = [
                (string)($payload['m_operation_id'] ?? ''),
                (string)($payload['m_operation_ps'] ?? ''),
                (string)($payload['m_operation_date'] ?? ''),
                (string)($payload['m_operation_pay_date'] ?? ''),
                (string)($payload['m_shop'] ?? ''),
                (string)($payload['m_orderid'] ?? ''),
                (string)($payload['m_amount'] ?? ''),
                (string)($payload['m_curr'] ?? ''),
                (string)($payload['m_desc'] ?? ''),
                (string)($payload['m_status'] ?? ''),
                $secret,
            ];
            return (string)($payload['m_status'] ?? '') === 'success' && hash_equals(strtoupper(hash('sha256', implode(':', $base))), $sign);
        }

        if ($gateway === 'unitpay') {
            $secret = (string)($gatewaySettings['secret_key'] ?? '');
            $params = (array)($payload['params'] ?? $payload);
            $signature = (string)($params['signature'] ?? $payload['signature'] ?? '');
            unset($params['signature'], $params['sign']);
            if ($secret === '' || $signature === '') {
                return false;
            }
            ksort($params);
            return hash_equals(hash('sha256', implode('{up}', array_values($params)) . '{up}' . $secret), $signature);
        }

        if ($gateway === 'perfectmoney') {
            $secret = strtoupper(md5((string)($gatewaySettings['alternate_passphrase'] ?? '')));
            $hash = strtoupper((string)($payload['V2_HASH'] ?? ''));
            if ($secret === '' || $hash === '') {
                return false;
            }
            $base = (string)($payload['PAYMENT_ID'] ?? '')
                . ':' . (string)($payload['PAYEE_ACCOUNT'] ?? '')
                . ':' . (string)($payload['PAYMENT_AMOUNT'] ?? '')
                . ':' . (string)($payload['PAYMENT_UNITS'] ?? '')
                . ':' . (string)($payload['PAYMENT_BATCH_NUM'] ?? '')
                . ':' . (string)($payload['PAYER_ACCOUNT'] ?? '')
                . ':' . $secret
                . ':' . (string)($payload['TIMESTAMPGMT'] ?? '');
            return hash_equals(strtoupper(md5($base)), $hash);
        }

        if ($gateway === 'cloudpayments') {
            $secret = (string)($gatewaySettings['api_secret'] ?? '');
            $signature = (string)($_SERVER['HTTP_CONTENT_HMAC'] ?? $payload['Content-HMAC'] ?? '');
            if ($secret === '' || $signature === '') {
                return false;
            }
            $raw = (string)file_get_contents('php://input');
            return hash_equals(base64_encode(hash_hmac('sha256', $raw, $secret, true)), $signature);
        }

        $secret = (string)($gatewaySettings['secret_key'] ?? $gatewaySettings['api_key'] ?? $gatewaySettings['token'] ?? '');
        $signature = (string)($payload['signature'] ?? $payload['Signature'] ?? $payload['token'] ?? '');
        if ($secret === '' || $signature === '') {
            return false;
        }
        $orderId = (string)($payload['order_id'] ?? $payload['OrderId'] ?? $payload['id'] ?? '');
        $amount = (string)($payload['amount'] ?? $payload['Amount'] ?? $payload['OutSum'] ?? '');
        $expected = hash_hmac('sha256', $orderId . ':' . $amount, $secret);
        return hash_equals($expected, $signature);
    }

    private function currentProductRedirect(): string
    {
        $id = (int)$this->param('id', 0);
        $product = $this->findPublishedProduct($id);
        return $product ? $this->productUrl($product) : url('marketplace');
    }

    private function notifyMarketplaceOrder(array $order, array $products): void
    {
        if (empty($order)) {
            return;
        }
        $config = (array)$this->app->getConfig();
        $to = trim((string)($order['customer_email'] ?? ''));
        if ($to === '') {
            return;
        }
        $titleList = implode(', ', array_map(static fn(array $product): string => (string)($product['title'] ?? 'Товар'), $products));
        $status = (string)($order['status'] ?? 'pending_payment');
        $mail = new MailService($config);
        $mail->send([
            'to' => $to,
            'subject' => 'Заказ Marketplace ' . (string)($order['order_code'] ?? ''),
            'body' => "Заказ создан.\n\nТовары: {$titleList}\nСтатус: {$status}\nСумма: " . number_format((float)($order['amount'] ?? 0), 2, '.', ' ') . ' ' . (string)($order['currency'] ?? 'RUB') . "\n\nКабинет: " . url('marketplace/account'),
        ]);
    }
}
