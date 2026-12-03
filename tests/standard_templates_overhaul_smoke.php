<?php
declare(strict_types=1);
/**
 * Standard & extended templates overhaul: header chrome (logo, search, profile pill, section menu),
 * signature homepages, search fixes, section tree, extended templates without dead links,
 * and per-vertical inner pages.
 */
$root = dirname(__DIR__);
$fail = [];
$checks = 0;
$assert = static function (bool $ok, string $msg) use (&$fail, &$checks): void { $checks++; if (!$ok) { $fail[] = $msg; } };
$read = static fn(string $rel): string => (string)@file_get_contents($root . '/' . $rel);

// ---- header chrome
$blocks = $read('templates/_core/layout-blocks.php');
$assert(!str_contains($blocks, 'aria-label="Поиск по сайту">?</button>'), 'search button no longer shows a "?" glyph');
$assert(str_contains($blocks, 'class="search-form__icon"') && str_contains($blocks, 'type="search"') && str_contains($blocks, 'role="search"'), 'search has an SVG icon and search semantics');
$assert(str_contains($blocks, "\$token === '{site_nav}'") && str_contains($blocks, 'site-nav__sub') && str_contains($blocks, "'parent_id'"), 'site_nav block renders sections with subsections');
$assert(str_contains($blocks, 'aria-haspopup="true"') && str_contains($blocks, 'user-dropdown-head') && str_contains($blocks, 'Панель управления'), 'profile pill: ARIA, header, admin link');
$registry = $read('core/Modules/LayoutRegionRegistry.php');
$assert(str_contains($registry, "'{site_nav}'"), 'site_nav registered in the constructor library');
$engine = $read('core/Modules/LayoutCompositionEngine.php');
$assert(str_contains($engine, "['{site_nav}', '{nav_tiles}']"), 'default header includes the section menu');
$layout = $read('templates/_core/layout.php');
$assert(str_contains($layout, 'standard/chrome.css') && str_contains($layout, 'standard/chrome.js'), 'chrome assets linked by the core layout');
$assert(str_contains($layout, '--enix-header-text') && str_contains($layout, '--enix-accent:'), 'palette exposed as CSS variables');
$assert(str_contains($layout, 'searchInput.focus()') && !str_contains($layout, "searchShell.classList.add('is-open')"), 'an empty submit focuses each search field without submitting');
$assert(str_contains($layout, 'widget-list--tree') && str_contains($layout, 'is-child'), 'sidebar shows sections as a tree');
$chrome = $read('templates/_core/standard/chrome.css');
$assert(str_contains($chrome, '.header .logo{') && str_contains($chrome, 'visibility:visible'), 'logo visible in every standard template');
$assert(str_contains($chrome, '--chrome-menu-shift') && str_contains($chrome, 'user-dropdown.open .user-dropdown-menu'), 'profile menu stays inside the viewport and opens by state');
$js = $read('templates/_core/standard/chrome.js');
$assert(!preg_match('/\b(alert|confirm|prompt)\s*\(/', $js) && str_contains($js, 'site-nav__more') && str_contains($js, "'Escape'"), 'chrome JS: overflow menu, Escape, no dialogs');

// ---- search controller
$search = $read('core/Controllers/SearchController.php');
$assert(str_contains($search, "addcslashes(\$query, '%_\\\\')"), 'LIKE wildcards escaped');
$assert(str_contains($search, "getConfig('search_min_chars', 3)"), 'default minimum query length is 3');

// ---- categories
$base = $read('core/Controllers/BaseController.php');
$assert(str_contains($base, "'sort_order ASC, id ASC'") && str_contains($base, "!== 'hidden'"), 'public categories ordered and hidden ones excluded');
$cat = $read('core/Controllers/CategoryController.php');
$assert(str_contains($cat, "(string)(\$c['status'] ?? 'active') !== 'hidden'"), 'hidden subsections excluded on section pages');

// ---- signature homepages
require_once $root . '/templates/_core/standard/home-signatures.php';
$standard = ['default', 'bytrade', 'rukopis', 'blog_story', 'news_pulse', 'magazine_grid', 'market_hub', 'minimal_line', 'atelier_frame', 'silver_core', 'ocean_depth', 'ember_news'];
$signatures = [];
foreach ($standard as $tpl) {
    $sig = enix_sig_signature_for($tpl);
    $assert($sig !== '' && function_exists('enix_sig_' . $sig), "signature renderer exists: {$tpl}");
    $signatures[] = $sig;
}
$assert(count(array_unique($signatures)) === count($standard), 'every standard template has its own homepage composition');
$posts = [];
for ($i = 1; $i <= 12; $i++) {
    $posts[] = ['id' => $i, 'title' => 'Материал ' . $i, 'slug' => 'm-' . $i, 'short_content' => 'Анонс ' . $i, 'category_id' => $i % 3 + 1, 'category_name' => 'Раздел ' . ($i % 3), 'category_slug' => 'r' . ($i % 3), 'published_at' => date('Y-m-d H:i:s', time() - $i * 3600), 'views' => $i * 10, 'comments_count' => $i];
}
$shapes = [];
foreach (array_unique($signatures) as $sig) {
    $html = enix_sig_render($sig, $posts, ['config' => [], 'categories' => [], 'popular' => [], 'label' => 'L', 'title' => 'T']);
    $assert(str_contains($html, 'data-signature="' . $sig . '"') && substr_count($html, 'Материал 1') >= 1, "signature renders posts: {$sig}");
    $assert(!preg_match('/<(script|iframe)/i', $html), "signature has no scripts: {$sig}");
    $shapes[] = md5(preg_replace('/>[^<]*</', '><', $html));
}
$assert(count(array_unique($shapes)) === count(array_unique($signatures)), 'signature markups are structurally different');
$home = $read('templates/_core/standard/home.php');
foreach (['hero', 'pinned', 'quick_topics', 'news', 'categories'] as $fragment) {
    $assert(str_contains($home, "ENIX-HOME-FRAGMENT:{$fragment}:START"), "constructor fragment kept: {$fragment}");
}
$assert(str_contains($home, "\$homeNewsLayout === 'auto' ? enix_sig_signature_for"), 'explicit admin feed layout still overrides the signature');
$assert(is_file($root . '/templates/_core/standard/home-signatures.css'), 'signature stylesheet present');

// ---- extended templates
$warm = $read('templates/warm_stories/layout.php');
$assert(!str_contains($warm, "'tag/inspiration'") && !str_contains($warm, "warmUrl('page/about')") && !str_contains($warm, "warmUrl('page/privacy')"), 'warm_stories has no links to non-existent pages');
$assert(str_contains($warm, '$tile_pages') && str_contains($warm, 'category_url'), 'warm_stories navigation built from real sections and pages');

// ---- vertical inner pages
foreach (['auto_dealer', 'job_board', 'company_directory', 'knowledge_base', 'charity_foundation', 'sports_league', 'crypto_portfolio', 'saas_status'] as $v) {
    $assert(is_file($root . "/templates/{$v}/structured_vertical/index.php") && is_file($root . "/templates/{$v}/structured_vertical/detail.php"), "own catalog and record page: {$v}");
    $detail = $read("templates/{$v}/structured_vertical/detail.php");
    $assert(str_contains($detail, 'detail-data.php'), "record page uses shared data loader: {$v}");
}
$forms = $read('templates/_structured_vertical/forms.php');
foreach (["cars/' . \$id . '/test-drive", "url('jobs/'.\$id.'/apply')", "url('companies/'.\$id.'/review')", "url('kb/'.\$id.'/feedback')", "url('charity/'.\$id.'/donate')", 'name="_token"'] as $needle) {
    $assert(str_contains($forms, $needle), 'request forms keep endpoint: ' . $needle);
}
$assert(str_contains($read('templates/_structured_vertical/detail.php'), "require __DIR__ . '/forms.php'"), 'neutral detail page reuses the forms partial');
$assert(str_contains($read('templates/hotel_residence/hotel/room.php'), "url('hotel/book')") && str_contains($read('templates/hotel_residence/hotel/room.php'), 'hotel_csrf'), 'hotel booking form kept');
$rest = $read('templates/restaurant_delivery/restaurant/index.php');
$assert(str_contains($rest, "url('restaurant/order/create')") && str_contains($rest, "url('restaurant/table-book')") && str_contains($rest, 'name="items['), 'restaurant order and table forms kept');

if ($fail) {
    fwrite(STDERR, "STANDARD TEMPLATES OVERHAUL: FAIL\n- " . implode("\n- ", $fail) . "\n");
    exit(1);
}
echo "STANDARD TEMPLATES OVERHAUL: PASS ({$checks} checks)\n";
