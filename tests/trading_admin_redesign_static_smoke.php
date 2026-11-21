<?php
$root = dirname(__DIR__);
$view = file_get_contents($root . '/admin/views/trading_portfolio/index.php');
$css = file_get_contents($root . '/admin/assets/css/trading-portfolio-admin.css');
if (strpos($view, 'trading-admin-shell') === false) { throw new RuntimeException('Trading admin shell is missing.'); }
if (strpos($view, 'trading-form-account') === false) { throw new RuntimeException('Wide account form class missing.'); }
if (strpos($view, 'style="grid-template-columns') !== false || strpos($view, '<style>.form-grid') !== false) { throw new RuntimeException('Old inline narrow grid styles still present.'); }
foreach (['trading-hero-card','trading-kpi-grid','trading-two-col','trading-table-wrap','@media(max-width:1100px)'] as $needle) {
    if (strpos($css, $needle) === false) { throw new RuntimeException('Trading admin CSS missing: ' . $needle); }
}
echo "TRADING ADMIN REDESIGN 2.1.0 STATIC: PASS\n";
