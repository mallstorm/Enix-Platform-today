<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

set_error_handler(static function (int $severity, string $message, string $file, int $line) {
    throw new ErrorException($message, 0, $severity, $file, $line);
});

function url(string $path = ''): string { return '/' . ltrim($path, '/'); }
function renderMarketFixture(string $theme, string $template, array $data): string
{
    $csrf_token = 'fixture-token';
    $config = ['site_url' => 'https://site.test'];
    extract($data, EXTR_SKIP);
    ob_start();
    try {
        require __DIR__ . '/../templates/' . $theme . '/marketplace/' . $template . '.php';
        return (string)ob_get_contents();
    } finally {
        ob_end_clean();
    }
}
function expectMarketFixture(string $html, string $fragment, bool $present = true): void
{
    if (str_contains($html, $fragment) !== $present) {
        throw new RuntimeException('Expected ' . ($present ? '' : 'no ') . $fragment);
    }
}

$physicalA = ['id'=>17, 'author_id'=>10, 'author_name'=>'Лавка A', 'title'=>'Мел', 'price'=>115, 'currency'=>'RUB', 'cart_quantity'=>3, 'stock_quantity'=>7, 'product_type'=>'physical', 'shipping_mode'=>'both', 'shipping_price'=>100, 'pickup_address'=>'Мира 1', 'physical_unit'=>'пакет'];
$physicalB = array_replace($physicalA, ['id'=>18, 'author_id'=>22, 'author_name'=>'Лавка B', 'title'=>'Аккумулятор', 'cart_quantity'=>1]);
$digital = ['id'=>19, 'title'=>'Лицензия', 'price'=>90, 'currency'=>'RUB'];
$fixtureOrder = ['id'=>36, 'product_id'=>17, 'amount'=>445, 'status'=>'paid'];
$fulfillment = ['method'=>'delivery','fulfillment_status'=>'shipped','currency'=>'RUB','subtotal'=>345,'shipping_amount'=>100,'total'=>445,'tracking_code'=>'RU123','lines'=>[['product_id'=>17,'product_title'=>'Мел','quantity'=>3,'unit_price'=>115,'physical_unit'=>'пакет']]];
foreach (['default','bytrade','rukopis','modern_portal','warm_stories'] as $theme) {
    $cart = renderMarketFixture($theme, 'cart', ['marketplace_cart_products'=>[$physicalA,$physicalB,$digital]]);
    foreach (['checkout?kind=physical&amp;seller=10','checkout?kind=physical&amp;seller=22','checkout?kind=digital','345.00 RUB','name="_cart_set"','fixture-token'] as $fragment) {
        expectMarketFixture($cart, $fragment);
    }
    $index = renderMarketFixture($theme, 'index', ['marketplace_products'=>[$physicalA,$digital]]);
    expectMarketFixture($index, '/marketplace/product/17/cart');
    expectMarketFixture($index, '/marketplace/product/19/cart');
    $view = renderMarketFixture($theme, 'view', ['user'=>['id'=>1],'marketplace_product'=>$physicalA,'marketplace_files'=>[['id'=>1]]]);
    expectMarketFixture($view, '/marketplace/product/17/cart');
    expectMarketFixture($view, '/marketplace/checkout/17', false);
    expectMarketFixture($view, 'Файлы и версии', false);
    $guestView = renderMarketFixture($theme, 'view', ['marketplace_product'=>$digital]);
    expectMarketFixture($guestView, '/marketplace/product/19/cart');
    $account = renderMarketFixture($theme, 'account', ['marketplace_orders'=>[$fixtureOrder],'marketplace_fulfillments'=>[36=>$fulfillment]]);
    expectMarketFixture($account, 'RU123');
    expectMarketFixture($account, 'Доставка · Отправлен');
    expectMarketFixture($account, 'Мел: 3 пакет');
    foreach (['create','edit'] as $mode) {
        $seller = renderMarketFixture($theme, 'seller', ['marketplace_seller_tab'=>$mode,'marketplace_seller_current_product'=>$physicalA]);
        foreach (['product_type','stock_quantity','shipping_mode','shipping_price','pickup_address','physical_delivery_label','physical_unit'] as $field) {
            expectMarketFixture($seller, 'name="' . $field . '"');
        }
    }
    $sellerOrder = renderMarketFixture($theme, 'seller', [
        'marketplace_seller_tab'=>'order_detail', 'marketplace_seller_selected_order'=>$fixtureOrder,
        'marketplace_selected_fulfillment'=>$fulfillment + ['recipient_name'=>'Иван <тест>'],
        'marketplace_fulfillment_actions'=>['completed','cancelled'],
    ]);
    expectMarketFixture($sellerOrder, 'update_fulfillment');
    expectMarketFixture($sellerOrder, 'Иван &lt;тест&gt;');
    expectMarketFixture($sellerOrder, 'regenerate_token', false);
}

$quote = ['subtotal'=>345, 'shipping_price'=>100, 'total'=>445, 'currency'=>'RUB','seller_id'=>10,'pickup_allowed'=>true,'delivery_allowed'=>true,'pickup_address'=>'Мира 1'];
$options = [['code'=>'manual_card','title'=>'Перевод'], ['code'=>'example_online','title'=>'Оплата онлайн']];
$checkout = renderMarketFixture('default','physical_checkout',['marketplace_cart_products'=>[$physicalA],'marketplace_physical_quote'=>$quote,'marketplace_payments'=>$options]);
foreach (['checkout?kind=physical&amp;seller=10','name="fulfillment_method" value="pickup"','name="fulfillment_method" value="delivery"','name="recipient_phone"','name="delivery_address"','value="pay_on_pickup"','value="example_online"','445.00 RUB','345.00 RUB'] as $fragment) {
    expectMarketFixture($checkout, $fragment);
}
$quote['pickup_allowed'] = false;
$deliveryOnly = renderMarketFixture('default','physical_checkout',['marketplace_cart_products'=>[$physicalA],'marketplace_physical_quote'=>$quote,'marketplace_payments'=>$options]);
expectMarketFixture($deliveryOnly, 'value="pay_on_pickup"', false);
expectMarketFixture($deliveryOnly, 'name="fulfillment_method" value="delivery"');
echo "Marketplace physical template smoke OK (5 themes, buyer/seller and checkout)\n";
