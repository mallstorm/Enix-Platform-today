<?php
/** Общие хелперы независимых showcase-шаблонов Enix Platform. */
$showcaseSlug = (string)($showcaseSlug ?? 'showcase');
$showcaseSiteTitle = trim((string)($config['site_title'] ?? 'Enix Platform'));
if ($showcaseSiteTitle === '') { $showcaseSiteTitle = 'Enix Platform'; }
$showcaseSiteDescription = trim((string)($config['site_description'] ?? 'Современная CMS-платформа'));
$showcaseBase = rtrim((string)($config['site_url'] ?? ''), '/');
$showcaseUrl = static function (string $path = '') use ($showcaseBase): string {
    if ($path !== '' && preg_match('#^https?://#i', $path)) { return $path; }
    $relative = ltrim($path, '/');
    return ($showcaseBase !== '' ? $showcaseBase : '') . ($relative !== '' ? '/' . $relative : '/');
};
$showcaseE = static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
$showcaseNormalizeFilter = static function (string $value): string {
    $value = trim($value);
    if (function_exists('mb_strtolower')) { $value = mb_strtolower($value, 'UTF-8'); } else { $value = strtolower($value); }
    return trim((string)preg_replace('/\s+/u', ' ', $value));
};
$showcaseFormatDateRu = static function (string $value): string {
    $value = trim($value);
    if ($value === '') { return ''; }
    $ts = strtotime($value);
    if ($ts === false) { return $value; }
    $months = [1=>'января',2=>'февраля',3=>'марта',4=>'апреля',5=>'мая',6=>'июня',7=>'июля',8=>'августа',9=>'сентября',10=>'октября',11=>'ноября',12=>'декабря'];
    return (int)date('j',$ts) . ' ' . ($months[(int)date('n',$ts)] ?? '') . ' ' . date('Y',$ts);
};
$showcasePostUrl = static function (array $post) use ($showcaseUrl): string {
    if (function_exists('post_url')) { return (string)post_url($post); }
    return $showcaseUrl('post/' . rawurlencode((string)($post['slug'] ?? $post['id'] ?? 'article')));
};
$showcaseCategoryUrl = static function (array $category) use ($showcaseUrl): string {
    if (function_exists('category_url')) { return (string)category_url((string)($category['slug'] ?? '')); }
    return $showcaseUrl('category/' . rawurlencode((string)($category['slug'] ?? 'news')));
};
$showcaseFallbackImages = [
    'https://images.unsplash.com/photo-1511818966892-d7d671e672a2?auto=format&fit=crop&w=1400&q=85',
    'https://images.unsplash.com/photo-1518005020951-eccb494ad742?auto=format&fit=crop&w=1400&q=85',
    'https://images.unsplash.com/photo-1516979187457-637abb4f9353?auto=format&fit=crop&w=1400&q=85',
    'https://images.unsplash.com/photo-1516035069371-29a1b244cc32?auto=format&fit=crop&w=1400&q=85',
    'https://images.unsplash.com/photo-1500530855697-b586d89ba3ee?auto=format&fit=crop&w=1400&q=85',
    'https://images.unsplash.com/photo-1524758631624-e2822e304c36?auto=format&fit=crop&w=1400&q=85',
    'https://images.unsplash.com/photo-1523381210434-271e8be1f52b?auto=format&fit=crop&w=1400&q=85',
    'https://images.unsplash.com/photo-1556740749-887f6717d7e4?auto=format&fit=crop&w=1400&q=85',
    'https://images.unsplash.com/photo-1518770660439-4636190af475?auto=format&fit=crop&w=1400&q=85',
    'https://images.unsplash.com/photo-1549490349-8643362247b5?auto=format&fit=crop&w=1400&q=85',
    'https://images.unsplash.com/photo-1500534314209-a25ddb2bd4298?auto=format&fit=crop&w=1400&q=85',
    'https://images.unsplash.com/photo-1519608487953-e999c86e7455?auto=format&fit=crop&w=1400&q=85',
];
$showcaseImage = static function (array $post = [], int $index = 0) use ($showcaseFallbackImages): string {
    $src = '';
    if ($post && function_exists('post_image_url')) { $src = trim((string)post_image_url($post, 'large')); }
    if ($src === '') { $src = trim((string)($post['image'] ?? '')); }
    if ($src === '') { $src = $showcaseFallbackImages[$index % count($showcaseFallbackImages)]; }
    return $src;
};
$showcaseExcerpt = static function (array $post, int $limit = 170): string {
    $raw = (string)($post['excerpt_240'] ?? $post['short_content'] ?? $post['full_content'] ?? $post['description'] ?? '');
    $text = \Enix\Content\EditorPlaceholderSanitizer::plainText($raw);
    if ($text === '') { $text = 'Новый материал редакции: подробности, идеи и практические наблюдения.'; }
    return function_exists('mb_substr') ? mb_substr($text, 0, $limit) : substr($text, 0, $limit);
};
$showcaseAllPosts = [];
$showcaseSeen = [];
foreach ([(array)($posts ?? []), (array)($recent_posts ?? []), (array)($popular_posts ?? [])] as $group) {
    foreach ($group as $post) {
        if (!is_array($post)) { continue; }
        $key = (string)($post['id'] ?? $post['slug'] ?? md5(serialize($post)));
        if (isset($showcaseSeen[$key])) { continue; }
        $showcaseSeen[$key] = true;
        $showcaseAllPosts[] = $post;
    }
}
if (!$showcaseAllPosts) {
    for ($i = 1; $i <= 12; $i++) {
        $showcaseAllPosts[] = [
            'id' => $i,
            'slug' => 'demo-' . $i,
            'title' => 'Демонстрационный материал ' . $i,
            'short_content' => 'Заполните сайт публикациями — шаблон автоматически соберёт живую витрину из ваших материалов.',
            'views' => 1200 + $i * 317,
            'created_at' => date('Y-m-d H:i:s', time() - $i * 86400),
        ];
    }
}
$showcaseCategories = is_array($categories ?? null) ? $categories : [];
$showcaseCurrentPage = (string)($current_page ?? 'home');
$showcaseIsHome = $showcaseCurrentPage === 'home';
$showcaseYear = date('Y');
$showcaseSupportEnabled = function_exists('support_center_enabled') && support_center_enabled();

$showcaseAdminCanManage = !empty($user) && (int)($user['group_id'] ?? 999) <= 2;
$showcaseAdminUrl = static function (string $template, string $type = '') use ($showcaseUrl): string {
    $routes = [
        'photo_motion' => ['page' => 'portfolio', 'default_type' => 'portfolio_photo'],
        'video_stream' => ['page' => 'video_portal', 'default_type' => 'video'],
        'aurea_architecture' => ['page' => 'properties', 'default_type' => 'property'],
        'eco_artisan' => ['page' => 'components', 'action' => 'marketplace', 'anchor' => 'add-marketplace-product'],
        'ai_nova' => ['page' => 'saas_landing', 'default_type' => 'feature'],
        'creative_festival' => ['page' => 'festival', 'default_type' => 'speaker'],
    ];
    $route = $routes[$template] ?? ['page' => 'templates'];
    $path = 'admin/index.php?page=' . rawurlencode((string)$route['page']);
    if (!empty($route['action'])) { $path .= '&action=' . rawurlencode((string)$route['action']); }
    if ($type !== '' || !empty($route['default_type'])) {
        if (empty($route['action'])) {
            $path .= '&action=create&type=' . rawurlencode($type !== '' ? $type : (string)$route['default_type']);
        }
    }
    if (!empty($route['anchor'])) { $path .= '#' . rawurlencode((string)$route['anchor']); }
    return $showcaseUrl($path);
};
$showcaseDecodeMeta = static function (array $row): array {
    $decoded = json_decode((string)($row['meta_json'] ?? '{}'), true);
    return is_array($decoded) ? $decoded : [];
};
$showcaseLoadItems = static function (string $template, string|array $types = '', int $limit = 100) use ($showcaseDecodeMeta): array {
    $typeList = is_array($types) ? array_values(array_filter(array_map('strval', $types))) : (trim((string)$types) !== '' ? [trim((string)$types)] : []);
    try {
        global $app;
        if (!isset($app) || !is_object($app) || !method_exists($app, 'getDatabase')) {
            return [];
        }
        $db = $app->getDatabase();
        $conditions = ['template_slug' => $template, 'is_active' => 1];
        $rows = $db->findAll('showcase_items', $conditions, ['order' => 'position ASC, id DESC', 'limit' => max(1, $limit)]);
        if ($typeList) {
            $rows = array_values(array_filter($rows, static fn(array $row): bool => in_array((string)($row['item_type'] ?? ''), $typeList, true)));
        }
        foreach ($rows as &$row) {
            $row['meta'] = $showcaseDecodeMeta($row);
        }
        unset($row);
        return array_slice($rows, 0, max(1, $limit));
    } catch (Throwable $e) {
        return [];
    }
};
$showcaseItemImage = static function (array $item, int $index = 0) use ($showcaseFallbackImages, $showcaseUrl): string {
    $src = trim((string)($item['image'] ?? ''));
    if ($src === '') { return $showcaseFallbackImages[$index % count($showcaseFallbackImages)]; }
    if (preg_match('#^(?:https?:)?//#i', $src) || str_starts_with($src, 'data:')) { return $src; }
    return $showcaseUrl($src);
};

$showcaseLoadMarketplaceProducts = static function (int $limit = 24) use ($showcaseUrl): array {
    try {
        global $app;
        if (!isset($app) || !is_object($app) || !method_exists($app, 'getDatabase')) { return []; }
        $settingsFile = defined('DATA_DIR') ? DATA_DIR . '/marketplace_settings.php' : '';
        $settings = ($settingsFile !== '' && is_file($settingsFile)) ? (array)require $settingsFile : [];
        $rootDir = defined('ROOT_DIR') ? ROOT_DIR : dirname(__DIR__, 2);
        $storage = new \Enix\Services\Marketplace\MarketplaceStorageService($app->getDatabase(), $rootDir);
        $legacyFile = $rootDir . '/data/marketplace_products.php';
        $legacy = is_file($legacyFile) ? (array)require $legacyFile : [];
        $storage->importLegacyCatalogOnce($legacy, $settings);
        $products = $storage->publishedProducts($settings);
        foreach ($products as &$product) {
            $id = (int)($product['id'] ?? 0);
            $slug = trim((string)($product['slug'] ?? 'product'));
            $product['detail_url'] = function_exists('url')
                ? (string)url('marketplace/product/' . $id . '-' . rawurlencode($slug))
                : $showcaseUrl('marketplace/product/' . $id . '-' . rawurlencode($slug));
            $image = trim((string)($product['cover_image'] ?? $product['image'] ?? ''));
            if ($image !== '' && !preg_match('#^(?:https?:)?//#i', $image)) { $image = $showcaseUrl($image); }
            $product['display_image'] = $image;
        }
        unset($product);
        return array_slice($products, 0, max(1, $limit));
    } catch (Throwable $e) {
        return [];
    }
};

$showcaseDetailUrl = static function (array $item, string $fallback = '#') use ($showcaseUrl): string {
    $id = (int)($item['id'] ?? 0);
    if ($id > 0 && !empty($item['template_slug'])) {
        return function_exists('url') ? (string)url('showcase/' . $id) : $showcaseUrl('showcase/' . $id);
    }
    return $fallback;
};

$showcaseItemUrl = static function (array $item, string $fallback = '#') use ($showcaseUrl): string {
    $url = trim((string)($item['url'] ?? ''));
    if ($url !== '') {
        if (preg_match('#^https?://#i', $url)) { return $url; }
        return $showcaseUrl($url);
    }
    $id = (int)($item['id'] ?? 0);
    if ($id > 0 && !empty($item['template_slug'])) {
        return function_exists('url') ? (string)url('showcase/' . $id) : $showcaseUrl('showcase/' . $id);
    }
    return $fallback;
};

?>