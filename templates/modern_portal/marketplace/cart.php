<?php
$settings = is_array($marketplace_settings ?? null) ? $marketplace_settings : [];
$products = is_array($marketplace_cart_products ?? null) ? $marketplace_cart_products : [];
$flash = is_array($flash ?? null) ? $flash : [];
$currency = (string)($marketplace_preferred_currency ?? $settings['currency'] ?? 'RUB');
require dirname(__DIR__, 2) . '/default/marketplace/_cart_content.php';
?>


<style>
.market-cart { display:grid; gap:16px; color:#182936; }
.market-alert,.market-empty,.market-cart-head,.market-cart-list article,.market-cart-summary { border:1px solid #d9e4ea; border-radius:8px; background:#fff; box-shadow:0 10px 26px rgba(24,44,58,.07); }
.market-alert { padding:10px 12px; color:#173e57; }
.market-alert--error { border-color:#f3b5b5; background:#fff4f4; color:#9b1c1c; }
.market-alert--success { border-color:#b7dfc2; background:#f2fbf4; color:#166534; }
.market-cart-head { display:flex; justify-content:space-between; gap:16px; align-items:flex-end; padding:22px; background:linear-gradient(135deg,#fff7e8,#ffe1b7 48%,#ffc2d1); border-color:#ffd1a7; }
.market-cart-head h1,.market-cart-head p,.market-cart-summary h2 { margin:0; }
.market-cart-head p { margin-top:6px; color:#70422b; }
.market-cart-head a,.market-empty a,.market-cart-summary a { border-radius:6px; background:#f97316; color:#fff; padding:9px 13px; text-decoration:none; font-weight:800; }
.market-empty { padding:18px; display:grid; gap:8px; }
.market-empty p { margin:0; color:#667982; }
.market-cart-grid { display:grid; grid-template-columns:minmax(0,1fr) 260px; gap:16px; align-items:start; }
.market-cart-list { display:grid; gap:10px; }
.market-cart-list article { padding:13px; display:grid; grid-template-columns:minmax(0,1fr) auto auto; gap:12px; align-items:center; }
.market-cart-list strong { color:#172b3a; }
.market-cart-list span { display:block; margin-top:3px; color:#667982; font-size:.82rem; }
.market-cart-list b,.market-cart-summary strong { color:#0f5f6b; }
.market-cart-list form { margin:0; }
.market-cart-list button { border:1px solid #d9e4ea; border-radius:6px; background:#fff; min-height:34px; padding:0 10px; cursor:pointer; }
.market-cart-summary { padding:14px; display:grid; gap:12px; }
.market-cart-summary strong { font-size:1.35rem; }
@media (max-width: 860px) {
    .market-cart-grid,.market-cart-list article,.market-cart-head { grid-template-columns:1fr; display:grid; }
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
