<?php
/**
 * Enix Platform Template Core renderer.
 * Общий рендер стандартных шаблонов: builder, виджеты, профиль, auth, календарь и служебные страницы.
 * Конкретный шаблон задаёт template.json, файлы views и assets/theme.css.
 */
$siteBase = rtrim((string)($config['site_url'] ?? ''), '/');
$siteUrlFor = static function (string $path = '') use ($siteBase): string {
    $path = trim($path);
    if ($path !== '' && preg_match('#^https?://#i', $path)) {
        return $path;
    }
    $relative = ltrim($path, '/');
    $url = ($siteBase !== '' ? $siteBase : '') . ($relative !== '' ? '/' . $relative : '/');
    return preg_replace('#(?<!:)//+#', '/', $url) ?: $url;
};
$brandLogo = $siteUrlFor('assets/branding/enix-logo.png');
$faviconUrl = $siteUrlFor((string)($config['favicon_path'] ?? 'assets/branding/enix-favicon.png'));
$appleTouchIconUrl = $siteUrlFor((string)($config['apple_touch_icon_path'] ?? 'assets/branding/apple-touch-icon.png'));
$footerSealPath = trim((string)($config['footer_seal_path'] ?? 'assets/branding/enix-footer-seal.png'));
if ($footerSealPath === '') {
    $footerSealPath = 'assets/branding/enix-footer-seal.png';
}
$footerSealUrl = $siteUrlFor($footerSealPath) . '?v=2.1.0';
$currentPage = (string)($current_page ?? 'home');
$modulesConfig = (array)($config['modules'] ?? []);
$legacyModulesEnabled = (array)($config['modules_enabled'] ?? []);
$marketplaceModule = (array)($modulesConfig['marketplace'] ?? []);
$forumModule = (array)($modulesConfig['forum'] ?? []);
$marketplaceEnabled = array_key_exists('enabled', $marketplaceModule)
    ? !empty($marketplaceModule['enabled'])
    : !empty($legacyModulesEnabled['marketplace']);
$forumEnabled = array_key_exists('enabled', $forumModule)
    ? !empty($forumModule['enabled'])
    : (array_key_exists('forum', $legacyModulesEnabled) ? !empty($legacyModulesEnabled['forum']) : false);
$showSiteBackHome = !isset($show_site_back_home) ? true : (bool)$show_site_back_home;
$currentUserName = trim((string)($user['name'] ?? $user['username'] ?? ''));
if ($currentUserName === '') {
    $currentUserName = 'Пользователь';
}
$currentUserCanPublish = !empty($user) && (int)($user['group_id'] ?? 999) <= 3;
$currentUserIsAdmin = $currentUserCanPublish;
$currentUserAvatar = trim((string)($user['avatar'] ?? ''));
if ($currentUserAvatar === '' && !empty($user['social_avatar'])) {
    $currentUserAvatar = trim((string)$user['social_avatar']);
}
if ($currentUserAvatar !== '' && !preg_match('#^https?://#i', $currentUserAvatar)) {
    $avatarRelativePath = ltrim($currentUserAvatar, '/');
    $avatarFilePath = (defined('ROOT_DIR') ? ROOT_DIR : dirname(__DIR__, 2)) . '/' . $avatarRelativePath;
    $currentUserAvatar = $siteUrlFor($avatarRelativePath);
    if (is_file($avatarFilePath)) {
        $currentUserAvatar .= (str_contains($currentUserAvatar, '?') ? '&' : '?') . 'v=' . filemtime($avatarFilePath);
    }
}
$currentUserInitial = function_exists('mb_strtoupper')
    ? mb_strtoupper(mb_substr($currentUserName, 0, 1))
    : strtoupper(substr($currentUserName, 0, 1));
$footerDescription = trim((string)($config['site_description'] ?? ''));
if ($footerDescription !== '') {
    if (function_exists('mb_strimwidth')) {
        $footerDescription = mb_strimwidth($footerDescription, 0, 88, '...');
    } elseif (strlen($footerDescription) > 88) {
        $footerDescription = substr($footerDescription, 0, 85) . '...';
    }
}
$footerMetricSlots = [];
for ($metricIndex = 1; $metricIndex <= 3; $metricIndex++) {
    $metricCode = trim((string)($config['metric_slot' . $metricIndex . '_code'] ?? ''));
    if ($metricCode !== '') {
        $footerMetricSlots[] = ['code' => $metricCode, 'placeholder' => false, 'label' => 'Метрика ' . $metricIndex];
    }
}

// Backward compatibility: if old metric buttons were configured, keep rendering them.
$metricButtons = [];
if (empty($footerMetricSlots)) {
    for ($metricIndex = 1; $metricIndex <= 3; $metricIndex++) {
        $metricText = trim((string)($config['metric_btn' . $metricIndex . '_text'] ?? ''));
        $metricUrl = trim((string)($config['metric_btn' . $metricIndex . '_url'] ?? ''));
        if ($metricText !== '' && $metricUrl !== '') {
            $metricButtons[] = ['text' => $metricText, 'url' => $metricUrl];
        }
    }
}

if (empty($footerMetricSlots) && empty($metricButtons)) {
    for ($metricIndex = 1; $metricIndex <= 3; $metricIndex++) {
        $footerMetricSlots[] = ['code' => '', 'placeholder' => true, 'label' => 'Метрика ' . $metricIndex];
    }
}

$resolveDefaultLayoutColumns = static function (string $context): array {
    $context = preg_replace('/[^a-z0-9_-]/i', '', $context) ?: 'home';

    if ($context === 'post') {
        return [
            ['id' => 'main', 'title' => 'Материал', 'width' => '2fr', 'blocks' => ['{content}']],
            ['id' => 'sidebar', 'title' => 'Дополнительно', 'width' => '1fr', 'blocks' => ['{popular}', '{tags}', '{banner}', '{profile}']],
        ];
    }

    if ($context === 'page') {
        return [
            ['id' => 'main', 'title' => 'Страница', 'width' => '2fr', 'blocks' => ['{content}']],
            ['id' => 'sidebar', 'title' => 'Дополнительно', 'width' => '1fr', 'blocks' => ['{categories}', '{banner}']],
        ];
    }

    if ($context === 'category') {
        return [
            ['id' => 'main', 'title' => 'Лента', 'width' => '2fr', 'blocks' => ['{content}']],
            ['id' => 'sidebar', 'title' => 'Разделы и теги', 'width' => '1fr', 'blocks' => ['{categories}', '{popular}', '{gallery}', '{tags}']],
        ];
    }

    if ($context === 'gallery') {
        return [
            ['id' => 'main', 'title' => 'Галерея', 'width' => '3fr', 'blocks' => ['{content}']],
        ];
    }

    if ($context === 'search') {
        return [
            ['id' => 'main', 'title' => 'Выдача', 'width' => '2.5fr', 'blocks' => ['{content}']],
            ['id' => 'sidebar', 'title' => 'Навигация поиска', 'width' => '1fr', 'blocks' => ['{tags}', '{categories}', '{popular}']],
        ];
    }

    return [
        ['id' => 'main', 'title' => 'Основной контент', 'width' => '2fr', 'blocks' => ['{content}']],
        ['id' => 'sidebar', 'title' => 'Боковая колонка', 'width' => '1fr', 'blocks' => ['{categories}', '{popular}', '{gallery}', '{tags}', '{rss_widgets}', '{banner}']],
    ];
};
$defaultLayoutColumns = $resolveDefaultLayoutColumns((string)($layout_context ?? $currentPage ?? 'home'));

$builderPath = (defined('DATA_DIR') ? DATA_DIR : dirname(__DIR__, 2) . '/data') . '/template_builder.php';
$layoutColumns = $defaultLayoutColumns;
$builderMenuRow = ['enabled' => false, 'slots' => 10];
$hideSidebar = !empty($hide_sidebar);
$layoutContext = preg_replace('/[^a-z0-9_-]/i', '', (string)($layout_context ?? $currentPage ?? 'default'));
if ($layoutContext === null || $layoutContext === '') {
    $layoutContext = 'home';
}
// Admin draft preview may intentionally inspect another managed context while
// keeping the public route and content untouched. Normal visitors cannot
// override runtime context through the query string.
if (!empty($_SESSION['admin_logged_in']) && (string)($_GET['layout_preview'] ?? '') === 'draft') {
    $previewContext = preg_replace('/[^a-z0-9_-]/i', '', (string)($_GET['layout_context'] ?? ''));
    if (in_array($previewContext, ['home', 'post', 'page', 'category', 'gallery', 'search'], true)) {
        $layoutContext = $previewContext;
    }
}
$defaultLayoutColumns = $resolveDefaultLayoutColumns($layoutContext);
$layoutColumns = $defaultLayoutColumns;
$isModulePage = in_array((string)$currentPage, ['forum', 'marketplace'], true) || in_array($layoutContext, ['forum', 'marketplace'], true);
$isAuthPage = in_array((string)$currentPage, ['login', 'register'], true) || in_array($layoutContext, ['auth', 'login', 'register'], true);
$builderManagedContexts = ['home', 'post', 'page', 'category', 'gallery', 'search'];
$isHiddenSidebarStandalone = $hideSidebar && !in_array($layoutContext, $builderManagedContexts, true);
$skipLayoutBuilder = !empty($skip_layout_builder) || $isAuthPage || $isHiddenSidebarStandalone;
if ($isModulePage || $isAuthPage || $isHiddenSidebarStandalone) {
    $hideSidebar = true;
}
$isStandalonePage = $isModulePage || $isAuthPage || $isHiddenSidebarStandalone || ($hideSidebar && $skipLayoutBuilder);
$breadcrumbs = is_array($breadcrumbs ?? null) ? $breadcrumbs : [];
$activeTemplate = (string)($config['template'] ?? $config['theme'] ?? 'default');
$enixTemplateId = preg_replace('/[^a-z0-9_-]/i', '', (string)($enix_standard_template ?? $activeTemplate));
if ($enixTemplateId === null || $enixTemplateId === '') {
    $enixTemplateId = 'default';
}

$enixTemplateAssetCss = '';
$enixStandardAssetCss = '';
$enixLayoutComposerCss = '';
$enixTemplateRoot = defined('ROOT_DIR') ? ROOT_DIR : dirname(__DIR__, 2);
$enixThemeAssetRelative = 'templates/' . $enixTemplateId . '/assets/theme.css';
$enixThemeAssetPath = $enixTemplateRoot . '/' . $enixThemeAssetRelative;
if (is_file($enixThemeAssetPath)) {
    $enixTemplateAssetCss = $siteUrlFor($enixThemeAssetRelative) . '?v=' . (string)filemtime($enixThemeAssetPath);
}
$enixStandardAssetRelative = 'templates/_core/standard/standard.css';
$enixStandardAssetPath = $enixTemplateRoot . '/' . $enixStandardAssetRelative;
if (is_file($enixStandardAssetPath)) {
    $enixStandardAssetCss = $siteUrlFor($enixStandardAssetRelative) . '?v=' . (string)filemtime($enixStandardAssetPath);
}
$enixLayoutComposerRelative = 'templates/_core/layout-composer.css';
$enixLayoutComposerPath = $enixTemplateRoot . '/' . $enixLayoutComposerRelative;
if (is_file($enixLayoutComposerPath)) {
    $enixLayoutComposerCss = $siteUrlFor($enixLayoutComposerRelative) . '?v=' . (string)filemtime($enixLayoutComposerPath);
}

$enixTemplatePalettes = [
    'default' => ['bg' => '#eef4fb', 'surface' => '#ffffff', 'soft' => '#dce9f7', 'text' => '#14233d', 'muted' => '#53657d', 'accent' => '#174a8b', 'accent2' => '#2e6fb8', 'border' => '#cad8ea', 'header' => '#0b2447', 'headerText' => '#f6fbff', 'shadow' => 'rgba(11, 36, 71, .12)'],
    'bytrade' => ['bg' => '#06111f', 'surface' => '#0b1728', 'soft' => '#10243b', 'text' => '#e7f0ff', 'muted' => '#91a6c4', 'accent' => '#2e7bd9', 'accent2' => '#5bc0f8', 'border' => 'rgba(104,137,184,.32)', 'header' => '#050b14', 'headerText' => '#eef6ff', 'shadow' => 'rgba(2, 8, 20, .34)'],
    'rukopis' => ['bg' => '#f6ead0', 'surface' => '#fff8e8', 'soft' => '#f0dfbd', 'text' => '#352516', 'muted' => '#7d644d', 'accent' => '#9a6431', 'accent2' => '#c28d52', 'border' => '#d8bd8d', 'header' => '#3b2918', 'headerText' => '#fff6df', 'shadow' => 'rgba(85, 52, 23, .16)'],
    'blog_story' => ['bg' => '#f7f1e8', 'surface' => '#fffaf3', 'soft' => '#efe4d6', 'text' => '#2f2a22', 'muted' => '#73685b', 'accent' => '#20745f', 'accent2' => '#b66a37', 'border' => '#ddcfbd', 'header' => '#24372f', 'headerText' => '#fff8ef', 'shadow' => 'rgba(55, 42, 28, .12)'],
    'news_pulse' => ['bg' => '#f4f6f8', 'surface' => '#ffffff', 'soft' => '#ffe8e4', 'text' => '#1f2730', 'muted' => '#63707d', 'accent' => '#c7362f', 'accent2' => '#1f6f93', 'border' => '#dfe5ea', 'header' => '#201f23', 'headerText' => '#ffffff', 'shadow' => 'rgba(27, 35, 43, .13)'],
    'magazine_grid' => ['bg' => '#f5f2fb', 'surface' => '#ffffff', 'soft' => '#e8f7f3', 'text' => '#252332', 'muted' => '#686277', 'accent' => '#7b3fb6', 'accent2' => '#168b82', 'border' => '#dfd8eb', 'header' => '#312746', 'headerText' => '#ffffff', 'shadow' => 'rgba(50, 39, 70, .14)'],
    'market_hub' => ['bg' => '#f3f7ef', 'surface' => '#ffffff', 'soft' => '#fff0d6', 'text' => '#223025', 'muted' => '#66705f', 'accent' => '#e56f1d', 'accent2' => '#2f8c58', 'border' => '#d8e3d2', 'header' => '#263427', 'headerText' => '#fffaf2', 'shadow' => 'rgba(40, 52, 39, .13)'],
    'minimal_line' => ['bg' => '#f7f8f9', 'surface' => '#ffffff', 'soft' => '#edf1f3', 'text' => '#22272c', 'muted' => '#68717a', 'accent' => '#2f6f9f', 'accent2' => '#5b6773', 'border' => '#dce2e6', 'header' => '#19324a', 'headerText' => '#f4f8fb', 'shadow' => 'rgba(28, 36, 44, .08)'],
    'atelier_frame' => ['bg' => '#f3f0ea', 'surface' => '#fffdf8', 'soft' => '#e7f0ed', 'text' => '#252620', 'muted' => '#6d6b60', 'accent' => '#126c6f', 'accent2' => '#9a6736', 'border' => '#d7d0c3', 'header' => '#193d3f', 'headerText' => '#fffaf0', 'shadow' => 'rgba(42, 43, 35, .13)'],
    'silver_core' => ['bg' => '#f2f3f5', 'surface' => '#ffffff', 'soft' => '#e7e9ec', 'text' => '#2e3338', 'muted' => '#6f7780', 'accent' => '#717981', 'accent2' => '#aeb4bb', 'border' => '#d5d9de', 'header' => '#343a40', 'headerText' => '#f7f8f9', 'shadow' => 'rgba(45, 50, 56, .12)'],
    'ocean_depth' => ['bg' => '#eef7f8', 'surface' => '#ffffff', 'soft' => '#dff1f3', 'text' => '#1d3035', 'muted' => '#5e757c', 'accent' => '#127c8a', 'accent2' => '#cf7b36', 'border' => '#cfe1e4', 'header' => '#173f47', 'headerText' => '#f4fdff', 'shadow' => 'rgba(22, 63, 71, .12)'],
    'ember_news' => ['bg' => '#fbf4f0', 'surface' => '#ffffff', 'soft' => '#ffe1d0', 'text' => '#302622', 'muted' => '#755f56', 'accent' => '#b9442f', 'accent2' => '#d78b23', 'border' => '#ead6ca', 'header' => '#3f2520', 'headerText' => '#fff7f2', 'shadow' => 'rgba(76, 43, 34, .13)'],
];
$enixTemplateCss = '';
if (isset($enixTemplatePalettes[$enixTemplateId])) {
    $p = $enixTemplatePalettes[$enixTemplateId];
    $themeClass = 'theme-' . $enixTemplateId;
    $enixTemplateCss = <<<CSS
        body.$themeClass {
            background: {$p['bg']};
            color: {$p['text']};
            --auth-surface: {$p['surface']};
            --auth-body-bg: {$p['surface']};
            --auth-soft: {$p['soft']};
            --auth-foot-bg: {$p['soft']};
            --auth-border: {$p['border']};
            --auth-text: {$p['text']};
            --auth-muted: {$p['muted']};
            --auth-label: {$p['text']};
            --auth-accent: {$p['accent']};
            --auth-accent-2: {$p['accent2']};
            --auth-head-bg: linear-gradient(135deg, {$p['accent']} 0%, {$p['accent2']} 100%);
            --auth-head-text: #ffffff;
            --auth-button-bg: linear-gradient(135deg, {$p['accent']} 0%, {$p['accent2']} 100%);
            --auth-button-text: #ffffff;
            --auth-link: {$p['accent']};
            --auth-input-bg: {$p['surface']};
            --auth-input-border: {$p['border']};
            --auth-input-text: {$p['text']};
            --auth-placeholder: {$p['muted']};
            --auth-shadow: 0 14px 34px {$p['shadow']};
            --auth-focus-shadow: 0 0 0 3px {$p['shadow']};
        }

        body.$themeClass .publication-calendar {
            --calendar-bg: {$p['surface']};
            --calendar-soft: {$p['soft']};
            --calendar-text: {$p['text']};
            --calendar-muted: {$p['muted']};
            --calendar-accent: {$p['accent']};
            --calendar-accent-2: {$p['accent2']};
            --calendar-border: {$p['border']};
            --calendar-shadow: {$p['shadow']};
            --calendar-on-accent: #ffffff;
        }

        body.$themeClass .profile-shell,
        body.$themeClass .forum-profile {
            --profile-bg: {$p['surface']};
            --profile-soft: {$p['soft']};
            --profile-soft-2: {$p['soft']};
            --profile-text: {$p['text']};
            --profile-title: {$p['text']};
            --profile-muted: {$p['muted']};
            --profile-muted-2: {$p['muted']};
            --profile-accent: {$p['accent']};
            --profile-accent-contrast: #ffffff;
            --profile-border: {$p['border']};
            --profile-border-soft: {$p['border']};
            --profile-shadow: {$p['shadow']};
        }

        body.$themeClass .header {
            background: {$p['header']};
            color: {$p['headerText']};
        }

        body.$themeClass .header-top,
        body.$themeClass .header-top .container,
        body.$themeClass .footer-grid,
        body.$themeClass .footer-bottom {
            border-color: {$p['border']};
        }

        body.$themeClass .logo,
        body.$themeClass .header-actions > a,
        body.$themeClass .footer a,
        body.$themeClass .footer h4 {
            color: {$p['headerText']};
        }

        body.$themeClass .user-dropdown-menu,
        body.$themeClass .category-tile,
        body.$themeClass .widget,
        body.$themeClass .post-card,
        body.$themeClass .news-card,
        body.$themeClass .article-card,
        body.$themeClass .template-card,
        body.$themeClass .card,
        body.$themeClass .forum-card,
        body.$themeClass .forum-panel,
        body.$themeClass .marketplace-card,
        body.$themeClass .market-card,
        body.$themeClass .site-gallery-tile,
        body.$themeClass .profile-card,
        body.$themeClass .profile-section {
            background: {$p['surface']};
            border-color: {$p['border']};
            color: {$p['text']};
            box-shadow: 0 8px 18px {$p['shadow']};
            overflow: hidden;
        }

        body.$themeClass .content {
            background: transparent;
            border-color: transparent;
            box-shadow: none;
        }

        body.$themeClass .search-form,
        body.$themeClass .search-form.is-open {
            background: rgba(12, 18, 26, .18);
            border-color: rgba(255, 255, 255, .12);
            box-shadow: none;
        }

        body.$themeClass .search-form input {
            background: transparent;
            border: 0;
            box-shadow: none;
            color: {$p['headerText']};
        }

        body.$themeClass .search-form input::placeholder {
            color: rgba(255, 255, 255, .72);
        }

        body.$themeClass .category-tiles-row,
        body.$themeClass .breadcrumbs,
        body.$themeClass .widget-header,
        body.$themeClass .site-gallery-head,
        body.$themeClass .forum-hero,
        body.$themeClass .marketplace-hero,
        body.$themeClass .profile-hero {
            background: {$p['soft']};
            border-color: {$p['border']};
            color: {$p['text']};
        }

        body.$themeClass a,
        body.$themeClass .read-more,
        body.$themeClass .widget-list a,
        body.$themeClass .breadcrumbs a {
            color: {$p['accent']};
        }

        body.$themeClass .read-more,
        body.$themeClass .auth-link-primary,
        body.$themeClass .search-form button,
        body.$themeClass .category-tile:hover,
        body.$themeClass .category-tile.is-active,
        body.$themeClass .tags-cloud a:hover {
            background: {$p['accent']};
            border-color: {$p['accent']};
            color: #ffffff;
        }

        body.$themeClass .category-tile.is-active span,
        body.$themeClass .category-tile.is-active small,
        body.$themeClass .category-tile:hover span,
        body.$themeClass .category-tile:hover small {
            color: #ffffff;
            opacity: 1;
        }

        body.$themeClass .widget-gallery .read-more {
            display: inline;
            margin-top: 0;
            padding: 0;
            background: transparent;
            border: 0;
            color: {$p['accent']};
            box-shadow: none;
        }

        body.$themeClass .forum-index__titlebar,
        body.$themeClass .forum-index-stats div,
        body.$themeClass .forum-index__main,
        body.$themeClass .forum-index-side,
        body.$themeClass .forum-index-panel,
        body.$themeClass .forum-index-row,
        body.$themeClass .forum-topic-mini,
        body.$themeClass .marketplace-side section,
        body.$themeClass .marketplace-empty,
        body.$themeClass .market-product {
            background: {$p['surface']};
            border-color: {$p['border']};
            color: {$p['text']};
            box-shadow: 0 6px 16px {$p['shadow']};
        }

        body.$themeClass .forum-index__titlebar,
        body.$themeClass .marketplace-head {
            background: linear-gradient(135deg, {$p['surface']} 0%, {$p['soft']} 100%);
            border-color: {$p['border']};
            color: {$p['text']};
            box-shadow: 0 8px 20px {$p['shadow']};
            overflow: hidden;
        }

        body.$themeClass .marketplace-head::before {
            background: rgba(255, 255, 255, .26);
        }

        body.$themeClass .forum-index__titlebar h1,
        body.$themeClass .forum-index__titlebar p,
        body.$themeClass .marketplace-head h1,
        body.$themeClass .marketplace-head p,
        body.$themeClass .marketplace-section h2,
        body.$themeClass .marketplace-side h2,
        body.$themeClass .market-product h3 a {
            color: {$p['text']};
        }

        body.$themeClass .forum-index__tools a,
        body.$themeClass .market-category-strip a,
        body.$themeClass .market-account-link,
        body.$themeClass .market-product__foot a {
            background: {$p['surface']};
            border-color: {$p['border']};
            color: {$p['text']};
        }

        body.$themeClass .forum-index__tools a:hover,
        body.$themeClass .market-category-strip a.is-active,
        body.$themeClass .marketplace-toolbar button,
        body.$themeClass .market-product__foot a:hover {
            background: {$p['accent']};
            border-color: {$p['accent']};
            color: #ffffff;
        }

        body.$themeClass .market-product:hover {
            border-color: {$p['accent2']};
            box-shadow: 0 10px 22px {$p['shadow']};
        }

        body.$themeClass .scrap-home {
            color: {$p['text']};
        }

        body.$themeClass .scrap-home a {
            color: {$p['accent']};
        }

        body.$themeClass .scrap-hero,
        body.$themeClass .scrap-section,
        body.$themeClass .scrap-contact {
            background: {$p['surface']};
            border-color: {$p['border']};
            color: {$p['text']};
            box-shadow: 0 8px 20px {$p['shadow']};
        }

        body.$themeClass .scrap-hero::before,
        body.$themeClass .scrap-section::before,
        body.$themeClass .scrap-contact::before,
        body.$themeClass .scrap-card::before {
            background: {$p['soft']};
        }

        body.$themeClass .scrap-hero h1,
        body.$themeClass .scrap-section-head h2,
        body.$themeClass .scrap-card h3,
        body.$themeClass .scrap-card h3 a,
        body.$themeClass .scrap-contact h2,
        body.$themeClass .post-title,
        body.$themeClass .post-title a,
        body.$themeClass .posts > h2,
        body.$themeClass .featured-posts > h2 {
            color: {$p['text']} !important;
        }

        body.$themeClass .scrap-hero p,
        body.$themeClass .scrap-section-head p,
        body.$themeClass .scrap-card p,
        body.$themeClass .scrap-contact p,
        body.$themeClass .post-excerpt,
        body.$themeClass .post-stats,
        body.$themeClass .scrap-meta,
        body.$themeClass .scrap-stats {
            color: {$p['muted']};
        }

        body.$themeClass .scrap-eyebrow,
        body.$themeClass .scrap-pill,
        body.$themeClass .scrap-tag,
        body.$themeClass .scrap-read,
        body.$themeClass .scrap-pagination a,
        body.$themeClass .scrap-pagination span,
        body.$themeClass .pagination a,
        body.$themeClass .pagination span {
            background: {$p['soft']};
            border-color: {$p['border']};
            color: {$p['text']};
        }

        body.$themeClass .scrap-read:hover,
        body.$themeClass .scrap-pagination a.current,
        body.$themeClass .scrap-pagination a:hover,
        body.$themeClass .pagination a.current,
        body.$themeClass .pagination a:hover {
            background: {$p['accent']};
            border-color: {$p['accent']};
            color: #ffffff;
        }

        body.$themeClass .scrap-card,
        body.$themeClass .post-card {
            background: {$p['surface']};
            border-color: {$p['border']};
            color: {$p['text']};
            box-shadow: 0 8px 18px {$p['shadow']};
        }

        body.$themeClass .scrap-card-media,
        body.$themeClass .scrap-card-placeholder,
        body.$themeClass .post-image {
            background: linear-gradient(135deg, {$p['soft']} 0%, {$p['accent2']} 100%);
        }

        body.$themeClass .scrap-window,
        body.$themeClass .scrap-hero-art {
            background: linear-gradient(135deg, {$p['soft']} 0%, {$p['surface']} 58%, {$p['accent2']} 100%);
            border-color: {$p['border']};
        }

        body.$themeClass .scrap-window-caption {
            background: {$p['surface']};
            color: {$p['text']};
        }

        body.$themeClass .post-content,
        body.$themeClass .post-footer {
            background: {$p['surface']};
            color: {$p['text']};
            border-color: {$p['border']};
        }

        body.$themeClass .category-tile:hover,
        body.$themeClass .widget::before,
        body.$themeClass .site-back-home:hover {
            border-color: {$p['accent2']};
        }

        body.$themeClass .site-back-home {
            color: {$p['accent2']};
            border-color: {$p['border']};
        }

        body.$themeClass .count,
        body.$themeClass .widget-body,
        body.$themeClass .footer,
        body.$themeClass .footer-bottom {
            color: {$p['muted']};
        }

        body.$themeClass .category-tile small {
            color: {$p['muted']};
        }

CSS;
}
$sidebar_banner = (string)($sidebar_banner ?? '');

if (function_exists('enix_replace_banner_tokens')) {
    $content = enix_replace_banner_tokens((string)($content ?? ''));
}
if ($sidebar_banner === '' && function_exists('enix_render_banner_token')) {
    $sidebar_banner = enix_render_banner_token('{banner}');
}

$normalizeLayoutColumns = static function (array $rawColumns) use ($defaultLayoutColumns): array {
    $normalized = [];
    foreach (array_slice($rawColumns, 0, 4) as $index => $column) {
        if (!is_array($column)) {
            continue;
        }

        $id = preg_replace('/[^a-z0-9_-]/i', '', (string)($column['id'] ?? 'col_' . $index));
        if ($id === '') {
            $id = 'col_' . $index;
        }

        $title = trim((string)($column['title'] ?? 'Колонка ' . ($index + 1)));
        if ($title === '') {
            $title = 'Колонка ' . ($index + 1);
        }

        $widthRaw = trim((string)($column['width'] ?? '1fr'));
        if (!preg_match('/^(\d+(\.\d+)?fr|\d+px)$/', $widthRaw)) {
            $widthRaw = '1fr';
        }

        $blocks = [];
        $legacyTokenMap = ['{news}' => '{content}', '{galery}' => '{gallery}'];
        foreach ((array)($column['blocks'] ?? []) as $token) {
            $token = trim((string)$token);
            if (isset($legacyTokenMap[$token])) {
                $token = $legacyTokenMap[$token];
            }
            if ($token !== '' && !in_array($token, $blocks, true)) {
                $blocks[] = $token;
            }
        }

        $normalized[] = [
            'id' => $id,
            'title' => $title,
            'width' => $widthRaw,
            'blocks' => $blocks
        ];
    }

    return !empty($normalized) ? $normalized : $defaultLayoutColumns;
};

$normalizeBuilderMenuRow = static function (array $menuRow): array {
    $slots = (int)($menuRow['slots'] ?? 10);
    if ($slots < 1) {
        $slots = 1;
    } elseif ($slots > 24) {
        $slots = 24;
    }

    $mode = strtolower(trim((string)($menuRow['mode'] ?? 'auto')));

    return [
        'enabled' => !empty($menuRow['enabled']),
        'slots' => $slots,
        'mode' => in_array($mode, ['auto', 'manual'], true) ? $mode : 'auto',
        'items' => is_array($menuRow['items'] ?? null) ? $menuRow['items'] : [],
    ];
};

if (!$skipLayoutBuilder && file_exists($builderPath)) {
    $builderData = require $builderPath;
    if (is_array($builderData)) {
        $themeBuilderData = $builderData['templates'][$activeTemplate] ?? [];
        if (!is_array($themeBuilderData)) {
            $themeBuilderData = [];
        }

        $savedColumns = $themeBuilderData['contexts'][$layoutContext]['columns'] ?? [];
        if ((!is_array($savedColumns) || empty($savedColumns)) && $layoutContext === 'home') {
            $savedColumns = $themeBuilderData['columns'] ?? [];
        }
        if (is_array($savedColumns) && !empty($savedColumns)) {
            $layoutColumns = $normalizeLayoutColumns($savedColumns);
        }

        $savedMenuRow = $themeBuilderData['contexts'][$layoutContext]['menu_row'] ?? [];
        if ((!is_array($savedMenuRow) || empty($savedMenuRow)) && $layoutContext === 'home') {
            $savedMenuRow = $themeBuilderData['menu_row'] ?? [];
        }
        if (is_array($savedMenuRow) && !empty($savedMenuRow)) {
            $builderMenuRow = $normalizeBuilderMenuRow($savedMenuRow);
        }
    }
}


$layoutComposerRuntime = null;
$layoutComposerActive = false;
$layoutComposerPreview = false;
$layoutComposerComposition = null;
$layoutComposerShell = [
    'header' => ['mode' => 'classic', 'height' => 'normal', 'min_height' => 72, 'width' => 'boxed', 'sticky' => false, 'rows' => 1, 'padding_y' => 12],
    'main' => ['width' => 'boxed', 'max_width' => 1240, 'gap' => 24, 'padding_y' => 24],
    'footer' => ['mode' => 'classic', 'height' => 'normal', 'min_height' => 0, 'width' => 'boxed', 'columns' => 'auto', 'gap' => 24, 'padding_y' => 28],
];
try {
    $layoutComposerPreview = !empty($_SESSION['admin_logged_in'])
        && (string)($_GET['layout_preview'] ?? '') === 'draft';
    $composerContextEligible = !$isModulePage && !$isAuthPage && in_array($layoutContext, $builderManagedContexts, true);
    // Legacy templates may skip the old column builder to preserve their classic face.
    // A published composer layout can still take over only after explicit opt-in.
    if ($composerContextEligible && class_exists('\\Enix\\Modules\\LayoutCompositionEngine')) {
        $layoutComposerEngine = new \Enix\Modules\LayoutCompositionEngine(defined('ROOT_DIR') ? ROOT_DIR : dirname(__DIR__, 2));
        $layoutComposerRuntime = $layoutComposerEngine->runtime($activeTemplate, $layoutContext, $layoutComposerPreview, $layoutColumns);
        $layoutComposerActive = !empty($layoutComposerRuntime['use_composer']);
        $layoutComposerComposition = $layoutComposerRuntime['composition'] ?? null;
        if (is_array($layoutComposerRuntime['shell'] ?? null)) {
            $layoutComposerShell = $layoutComposerRuntime['shell'];
        }
    }
} catch (Throwable $layoutComposerError) {
    // Runtime errors must never break the public face. Classic layout remains authoritative fallback.
    $layoutComposerRuntime = null;
    $layoutComposerActive = false;
    $layoutComposerComposition = null;
    try {
        $logDir = (defined('DATA_DIR') ? DATA_DIR : dirname(__DIR__, 2) . '/data') . '/logs';
        if (!is_dir($logDir)) { @mkdir($logDir, 0750, true); }
        @file_put_contents($logDir . '/layout_composer_errors.log', '[' . date('c') . '] ' . $layoutComposerError->getMessage() . "\n", FILE_APPEND | LOCK_EX);
    } catch (Throwable $ignored) {
    }
}

if ($isStandalonePage) {
    $layoutColumns = [
        [
            'id' => 'main',
            'title' => 'Основной контент',
            'width' => '1fr',
            'blocks' => ['{content}']
        ]
    ];
}

if (empty($layoutColumns)) {
    $layoutColumns = $defaultLayoutColumns;
}


$layoutColumnsCss = implode(' ', array_map(static function ($column) {
    $width = (string)($column['width'] ?? '1fr');
    return preg_match('/^(\d+(\.\d+)?fr|\d+px)$/', $width) ? $width : '1fr';
}, $layoutColumns));

if ($layoutColumnsCss === '') {
    $layoutColumnsCss = '1fr 300px';
}

$categoryTiles = [];
$manualTiles = [];
$siteUrl = $siteBase;
$categoryById = [];
$pageById = [];
$homePostsTotal = 0;
$homePostsTotalResolved = false;
try {
    $db = function_exists('app') && app() ? app()->getDatabase() : null;
    if ($db && method_exists($db, 'count')) {
        $homePostsTotal = (int)$db->count('posts', ['status' => 'published']);
        $homePostsTotalResolved = true;
    }
} catch (Throwable $e) {
    $homePostsTotal = 0;
}
if (!$homePostsTotalResolved && !empty($categories) && is_array($categories)) {
    foreach ($categories as $cat) {
        $homePostsTotal += (int)($cat['posts_count'] ?? $cat['post_count'] ?? 0);
    }
}

foreach ((array)($categories ?? []) as $cat) {
    $catId = (int)($cat['id'] ?? 0);
    if ($catId > 0) {
        $categoryById[$catId] = $cat;
    }
}

foreach ((array)($tile_pages ?? []) as $pageTile) {
    $pageId = (int)($pageTile['id'] ?? 0);
    if ($pageId > 0) {
        $pageById[$pageId] = $pageTile;
    }
}

$normalizeTileUrl = static function (string $url) use ($siteUrl): string {
    $url = trim($url);
    if ($url === '') {
        return '#';
    }
    if (preg_match('/^https?:\/\//i', $url)) {
        return $url;
    }
    if ($url[0] !== '/') {
        $url = '/' . $url;
    }
    return $siteUrl . $url;
};

if (!empty($builderMenuRow['enabled']) && ($builderMenuRow['mode'] ?? 'auto') === 'manual') {
    foreach ((array)($builderMenuRow['items'] ?? []) as $item) {
        if (!is_array($item)) {
            continue;
        }

        $type = (string)($item['type'] ?? '');
        $label = trim((string)($item['label'] ?? ''));
        $caption = trim((string)($item['caption'] ?? ''));
        $url = '#';

        if ($type === 'home') {
            $label = $label !== '' ? $label : 'Главная';
            $caption = $caption !== '' ? $caption : ($homePostsTotal . ' материалов');
            $url = $siteUrl . '/';
        } elseif ($type === 'forum') {
            if (!$forumEnabled) {
                continue;
            }
            $label = $label !== '' ? $label : 'Форум';
            $caption = $caption !== '' ? $caption : 'Сообщество и обсуждения';
            $url = $siteUrl . '/forum';
        } elseif ($type === 'marketplace') {
            if (!$marketplaceEnabled) {
                continue;
            }
            $label = $label !== '' ? $label : 'Маркетплейс';
            $caption = $caption !== '' ? $caption : 'Каталог товаров';
            $url = $siteUrl . '/marketplace';
        } elseif ($type === 'gallery') {
            $label = $label !== '' ? $label : 'Галерея';
            $caption = $caption !== '' ? $caption : 'Скрины сайта';
            $url = $siteUrl . '/gallery';
        } elseif ($type === 'category') {
            $cat = $categoryById[(int)($item['id'] ?? 0)] ?? null;
            if (!$cat) {
                continue;
            }
            $label = $label !== '' ? $label : trim((string)($cat['name'] ?? 'Раздел'));
            $caption = $caption !== '' ? $caption : (((int)($cat['posts_count'] ?? $cat['post_count'] ?? 0)) . ' материалов');
            $url = category_url((string)($cat['slug'] ?? ''));
        } elseif ($type === 'page') {
            $pageTile = $pageById[(int)($item['id'] ?? 0)] ?? null;
            if (!$pageTile) {
                continue;
            }
            $slug = trim((string)($pageTile['slug'] ?? ''));
            if ($slug === '') {
                continue;
            }
            $label = $label !== '' ? $label : trim((string)($pageTile['title'] ?? $slug));
            $caption = $caption !== '' ? $caption : 'Страница';
            $url = $siteUrl . '/' . ltrim($slug, '/');
        } elseif ($type === 'custom') {
            if ($label === '') {
                continue;
            }
            $caption = $caption !== '' ? $caption : 'Ссылка';
            $url = $normalizeTileUrl((string)($item['url'] ?? ''));
        } else {
            continue;
        }

        $manualTiles[] = [
            'label' => $label !== '' ? $label : 'Раздел',
            'caption' => $caption,
            'url' => $url,
            'active' => ($type === 'home' && $currentPage === 'home')
                || ($type === 'forum' && $currentPage === 'forum')
                || ($type === 'marketplace' && $currentPage === 'marketplace')
                || ($type === 'gallery' && $currentPage === 'gallery'),
        ];
    }
    $manualTiles = array_slice($manualTiles, 0, (int)$builderMenuRow['slots']);
} elseif (!empty($builderMenuRow['enabled'])) {
    $serviceTilesCount = 1 + ($forumEnabled ? 1 : 0) + ($marketplaceEnabled ? 1 : 0);
    $categoryTilesLimit = max(0, (int)$builderMenuRow['slots'] - $serviceTilesCount);
    $categoryTiles = (!empty($categories) && is_array($categories) && $categoryTilesLimit > 0)
        ? array_slice($categories, 0, $categoryTilesLimit)
        : [];
}
$categoryTilesTotal = !empty($manualTiles)
    ? count($manualTiles)
    : (count($categoryTiles) + 1 + ($forumEnabled ? 1 : 0) + ($marketplaceEnabled ? 1 : 0));
$showCategoryTilesRow = !empty($builderMenuRow['enabled'])
    && (!empty($manualTiles) || (($builderMenuRow['mode'] ?? 'auto') === 'auto' && $categoryTilesTotal > 0));

// R51: Studio uses context-scoped content slots. The historical {content}
// token remains a Classic Builder compatibility contract only.
$contextContentTokenMap = [
    'post' => '{post_content}',
    'page' => '{page_content}',
    'category' => '{category_content}',
    'gallery' => '{gallery_content}',
    'search' => '{search_content}',
];
$layoutContextContentToken = (string)($contextContentTokenMap[$layoutContext] ?? '');
$allContextContentTokens = array_values($contextContentTokenMap);

$extractLayoutFragment = static function (string $html, string $fragment): string {
    $fragment = preg_replace('/[^a-z0-9_\-]/i', '', $fragment) ?: '';
    if ($fragment === '') { return ''; }
    $pattern = '/<!--\s*ENIX-HOME-FRAGMENT:' . preg_quote($fragment, '/') . ':START\s*-->(.*?)<!--\s*ENIX-HOME-FRAGMENT:' . preg_quote($fragment, '/') . ':END\s*-->/si';
    if (!preg_match($pattern, $html, $match)) { return ''; }
    $fragmentHtml = trim((string)($match[1] ?? ''));
    if ($fragmentHtml === '') { return ''; }

    $rootClasses = 'enix-home-fragment';
    if (preg_match('/<section\b[^>]*class=(["\'])([^"\']*(?:std-home|modern-home)[^"\']*)\1/i', $html, $rootMatch)) {
        $safeClasses = preg_replace('/[^a-z0-9_\-\s]/i', '', (string)($rootMatch[2] ?? '')) ?: '';
        if ($safeClasses !== '') { $rootClasses .= ' ' . trim($safeClasses); }
    }
    $rootClasses .= ' enix-home-fragment--' . $fragment;
    return '<div class="' . htmlspecialchars($rootClasses, ENT_QUOTES, 'UTF-8') . '">' . $fragmentHtml . '</div>';
};

$renderLayoutToken = static function (string $token, array $ctx = []) use ($siteUrlFor, $extractLayoutFragment): string {
    $config = $ctx['config'] ?? [];
    $categories = $ctx['categories'] ?? [];
    $popularPosts = $ctx['popular_posts'] ?? [];
    $tags = $ctx['tags'] ?? [];
    $rssWidgets = $ctx['rss_widgets'] ?? [];
    $sidebarBanner = $ctx['sidebar_banner'] ?? '';
    $user = $ctx['user'] ?? null;
    $marketplaceEnabled = !empty($ctx['marketplace_enabled']);
    $forumEnabled = !empty($ctx['forum_enabled']);
    $layoutColumnWidth = (string)($ctx['layout_column_width'] ?? '1fr');
    $layoutColumnIsWide = (bool)preg_match('/^(2|2\.5|3|4)(\.0)?fr$/', $layoutColumnWidth);
    $layoutContextForToken = (string)($ctx['layout_context'] ?? '');
    $contentHtml = (string)($ctx['content_html'] ?? '');
    $homeFragments = [
        '{home_hero}' => 'hero',
        '{home_pinned}' => 'pinned',
        '{home_quick_topics}' => 'quick_topics',
        '{home_news}' => 'news',
        '{home_categories}' => 'categories',
    ];
    if ($layoutContextForToken === 'home' && isset($homeFragments[$token])) {
        return $extractLayoutFragment($contentHtml, $homeFragments[$token]);
    }

    ob_start();

    if ($token === '{categories}') {
        ?>
        <div class="widget">
            <div class="widget-header">Категории</div>
            <div class="widget-body">
                <ul class="widget-list">
                    <?php foreach ($categories as $cat): ?>
                    <li>
                        <a href="<?= htmlspecialchars(category_url((string)($cat['slug'] ?? ''))) ?>">
                            <span><?= htmlspecialchars((string)($cat['name'] ?? '')) ?></span>
                            <span class="count"><?= (int)($cat['posts_count'] ?? 0) ?></span>
                        </a>
                    </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        </div>
        <?php
    } elseif ($token === '{popular}' && !empty($popularPosts)) {
        ?>
        <div class="widget">
            <div class="widget-header">Популярное</div>
            <div class="widget-body">
                <ul class="widget-list">
                    <?php foreach ($popularPosts as $post): ?>
                    <li>
                        <a href="<?= htmlspecialchars(post_url((array)$post)) ?>">
                            <?= htmlspecialchars(mb_substr((string)($post['title'] ?? ''), 0, 50)) ?>...
                        </a>
                    </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        </div>
        <?php
    } elseif ($token === '{tags}' && !empty($tags)) {
        ?>
        <div class="widget">
            <div class="widget-header">Облако тегов</div>
            <div class="widget-body">
                <?php
                $tagNavigatorTags = $tags;
                $tagNavigatorOptions = [
                    'display_mode' => (string)($config['tag_cloud_display_mode'] ?? 'classic'),
                    'globe_submode' => (string)($config['tag_cloud_globe_submode'] ?? 'globe'),
                    'show_count' => !empty($config['tag_cloud_show_count']),
                    'search_enabled' => !array_key_exists('tag_cloud_search_enabled', $config) || !empty($config['tag_cloud_search_enabled']),
                    'mode_switch_enabled' => !array_key_exists('tag_cloud_mode_switch_enabled', $config) || !empty($config['tag_cloud_mode_switch_enabled']),
                    'quick_tags_count' => 0,
                    'compact' => true,
                    'hint_enabled' => true,
                    'href_builder' => static fn(array $tag): string => $siteUrlFor('tag/' . (string)($tag['slug'] ?? '')),
                ];
                require __DIR__ . '/tag-navigator.php';
                ?>
            </div>
        </div>
        <?php
    } elseif ($token === '{rss_widgets}' && !empty($rssWidgets)) {
        ?>
        <?php foreach ($rssWidgets as $widget): ?>
        <div class="widget">
            <div class="widget-header"><?= htmlspecialchars((string)($widget['title'] ?? 'RSS')) ?></div>
            <div class="widget-body">
                <ul class="widget-list">
                    <?php foreach ((array)($widget['items'] ?? []) as $item): ?>
                    <li>
                        <a href="<?= htmlspecialchars((string)($item['link'] ?? '#')) ?>" target="_blank" rel="nofollow noopener">
                            <span><?= htmlspecialchars((string)($item['title'] ?? 'Без названия')) ?></span>
                        </a>
                    </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        </div>
        <?php endforeach; ?>
        <?php
    } elseif ($token === '{banner}' && !empty($sidebarBanner)) {
        ?>
        <div class="widget">
            <?= $sidebarBanner ?>
        </div>
        <?php
    } elseif ($token === '{calendar}') {
        $calendarData = null;
        try {
            $db = function_exists('app') && app() ? app()->getDatabase() : null;
            if ($db && class_exists(\Enix\Services\PublicationCalendarService::class)) {
                $calendarYear = (int)($_GET['calendar_year'] ?? 0);
                $calendarMonth = (int)($_GET['calendar_month'] ?? 0);
                $calendarData = (new \Enix\Services\PublicationCalendarService($db, (array)$config))->build($calendarYear, $calendarMonth);
            }
        } catch (Throwable $e) {
            $calendarData = null;
        }

        $calendarUrlFor = static function (int $year, int $month): string {
            $uri = (string)($_SERVER['REQUEST_URI'] ?? '/');
            $path = strtok($uri, '?');
            $path = is_string($path) && $path !== '' ? $path : '/';
            $query = $_GET;
            $query['calendar_year'] = $year;
            $query['calendar_month'] = $month;
            return $path . '?' . http_build_query($query);
        };

        if (is_array($calendarData)):
            $today = (array)($calendarData['today'] ?? []);
            $todaySpecial = (array)($today['special'] ?? []);
            $isOnThisDayEnabled = !empty($calendarData['on_this_day_enabled']);
            $prev = (array)($calendarData['prev'] ?? []);
            $next = (array)($calendarData['next'] ?? []);
            ?>
            <div class="publication-calendar widget">
                <div class="publication-calendar-hero">
                    <div class="publication-calendar-today">
                        <span><?= htmlspecialchars((string)($today['weekday'] ?? 'Сегодня')) ?></span>
                        <strong><?= (int)($today['day'] ?? date('j')) ?></strong>
                        <em><?= htmlspecialchars((string)($today['month_label'] ?? '')) ?></em>
                    </div>
                    <div class="publication-calendar-nav" aria-label="Навигация календаря">
                        <a href="<?= htmlspecialchars($calendarUrlFor((int)($prev['year'] ?? date('Y')), (int)($prev['month'] ?? date('n')))) ?>" aria-label="Предыдущий месяц">‹</a>
                        <a href="<?= htmlspecialchars($calendarUrlFor((int)($next['year'] ?? date('Y')), (int)($next['month'] ?? date('n')))) ?>" aria-label="Следующий месяц">›</a>
                    </div>
                </div>
                <div class="publication-calendar-body">
                    <div class="publication-calendar-monthline">
                        <strong><?= htmlspecialchars((string)($calendarData['month_label'] ?? '')) ?></strong>
                        <span><?= (int)($calendarData['total_month_posts'] ?? 0) ?> публикаций</span>
                    </div>
                    <div class="publication-calendar-weekdays">
                        <?php foreach ((array)($calendarData['weekdays'] ?? []) as $weekday): ?>
                            <span><?= htmlspecialchars((string)$weekday) ?></span>
                        <?php endforeach; ?>
                    </div>
                    <div class="publication-calendar-grid">
                        <?php foreach ((array)($calendarData['cells'] ?? []) as $cell): ?>
                            <?php
                            $cellClasses = ['publication-calendar-day'];
                            if (!empty($cell['outside'])) { $cellClasses[] = 'is-muted'; }
                            if (!empty($cell['today'])) { $cellClasses[] = 'is-today'; }
                            if ((int)($cell['count'] ?? 0) > 0) { $cellClasses[] = 'has-posts'; }
                            if (!empty($cell['special'])) { $cellClasses[] = 'has-special'; }
                            $titleParts = [];
                            if (!empty($cell['titles'])) {
                                $titleParts[] = 'Публикации: ' . implode('; ', array_map('strval', (array)$cell['titles']));
                            }
                            if (!empty($cell['special'])) {
                                $titleParts[] = 'Главное: ' . implode('; ', array_map('strval', (array)$cell['special']));
                            }
                            ?>
                            <div class="<?= htmlspecialchars(implode(' ', $cellClasses)) ?>" title="<?= htmlspecialchars(implode(' | ', $titleParts)) ?>">
                                <span class="publication-calendar-day-number"><?= (int)($cell['day'] ?? 0) ?></span>
                                <?php if ((int)($cell['count'] ?? 0) > 0): ?>
                                    <span class="publication-calendar-day-count"><?= (int)$cell['count'] ?></span>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <?php if ($isOnThisDayEnabled): ?>
                        <div class="publication-calendar-this-day<?= empty($todaySpecial) ? ' is-empty' : '' ?>">
                            <span>Главное в этот день</span>
                            <?php if (!empty($todaySpecial)): ?>
                                <strong><?= htmlspecialchars(implode(', ', array_map('strval', $todaySpecial))) ?></strong>
                            <?php else: ?>
                                <strong>На сегодня событие не задано</strong>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        <?php else: ?>
            <div class="publication-calendar widget">
                <div class="widget-header">Календарь публикаций</div>
                <div class="widget-body">Календарь временно недоступен.</div>
            </div>
        <?php endif; ?>
        <?php
    } elseif ($token === '{gallery}') {
        $galleryItems = [];
        try {
            $db = function_exists('app') && app() ? app()->getDatabase() : null;
            if ($db && class_exists(\Enix\Services\GalleryService::class)) {
                $galleryItems = (new \Enix\Services\GalleryService($db, defined('ROOT_DIR') ? ROOT_DIR : dirname(__DIR__, 2)))->listPublic(12);
            }
        } catch (Throwable $e) {
            $galleryItems = [];
        }
        ?>
        <div class="widget widget-gallery">
            <div class="widget-header">Галерея</div>
            <div class="widget-body">
                <?= function_exists('enix_render_gallery_block') ? enix_render_gallery_block($galleryItems, ['mode' => $layoutColumnIsWide ? 'page' : 'sidebar-compact', 'limit' => $layoutColumnIsWide ? 12 : 6]) : '' ?>
                <a href="<?= htmlspecialchars($siteUrlFor('')) ?>gallery" class="read-more" style="margin-top: 4px; display: block;">Открыть всю галерею →</a>
            </div>
        </div>
        <?php
    } elseif ($token === '{forum}' && $forumEnabled) {
        ?>
        <div class="widget">
            <div class="widget-header">Форум</div>
            <div class="widget-body">
                <p>Темы, обсуждения и структура сообщества.</p>
                <a href="<?= htmlspecialchars($siteUrlFor('forum')) ?>" class="read-more">Открыть форум</a>
            </div>
        </div>
        <?php
    } elseif ($token === '{marketplace}' && $marketplaceEnabled) {
        ?>
        <div class="widget">
            <div class="widget-header">Маркетплейс</div>
            <div class="widget-body">
                <p style="margin-bottom: 10px; color: #5c6980;">Каталог цифровых товаров и услуг сайта.</p>
                <a href="<?= htmlspecialchars($siteUrlFor('marketplace')) ?>" class="read-more">Открыть каталог</a>
            </div>
        </div>
        <?php
    } elseif ($token === '{profile}') {
        ?>
        <div class="widget">
            <div class="widget-header">Профиль</div>
            <div class="widget-body">
                <?php if (!empty($user)): ?>
                <p style="margin-bottom: 8px;">Вы вошли как <strong><?= htmlspecialchars((string)($user['name'] ?? 'Пользователь')) ?></strong>.</p>
                <a href="<?= htmlspecialchars($siteUrlFor('profile')) ?>">Открыть профиль</a>
                                <a href="<?= htmlspecialchars($siteUrlFor('messages')) ?>">Личные сообщения</a>
                <?php else: ?>
                <p style="margin-bottom: 8px;">Для доступа к профилю выполните вход в систему.</p>
                <a href="<?= htmlspecialchars($siteUrlFor('login')) ?>">Вход</a> и
                <a href="<?= htmlspecialchars($siteUrlFor('register')) ?>">Регистрация</a>
                <?php endif; ?>
            </div>
        </div>
        <?php
    } elseif (function_exists('enix_render_banner_token')) {
        $dynamicBanner = enix_render_banner_token($token);
        if ($dynamicBanner !== '') {
            ?>
            <div class="widget">
                <?= $dynamicBanner ?>
            </div>
            <?php
        }
    }

    return trim(ob_get_clean());
};
?>
<!DOCTYPE html>
<html lang="<?= htmlspecialchars((string)($html_lang ?? $config['html_lang'] ?? $config['language'] ?? 'ru')) ?>">
<head>
    <meta charset="UTF-8">
    <?php
    $enixHeadMobileMode = strtolower(trim((string)($config['mobile_layout_mode'] ?? 'adaptive')));
    $enixHeadIsMobile = function_exists('is_mobile') && is_mobile();
    $enixViewport = ($enixHeadIsMobile && $enixHeadMobileMode === 'desktop_parity') ? 'width=1200' : 'width=device-width, initial-scale=1.0';
    ?>
    <meta name="viewport" content="<?= htmlspecialchars($enixViewport, ENT_QUOTES, 'UTF-8') ?>">
<title><?= htmlspecialchars($meta_title ?? $config['site_title'] ?? 'Enix Platform', ENT_QUOTES, 'UTF-8') ?></title>
    <meta name="description" content="<?= htmlspecialchars($meta_description ?? $config['site_description'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
    <meta name="keywords" content="<?= htmlspecialchars($meta_keywords ?? $config['default_meta_keywords'] ?? '') ?>">
    <meta name="robots" content="<?= htmlspecialchars($meta_robots ?? 'index,follow') ?>">
    <link rel="canonical" href="<?= $canonical ?? $config['site_url'] ?? '' ?>">
    <link rel="icon" type="image/png" sizes="512x512" href="<?= htmlspecialchars($faviconUrl, ENT_QUOTES, 'UTF-8') ?>">
    <link rel="apple-touch-icon" href="<?= htmlspecialchars($appleTouchIconUrl, ENT_QUOTES, 'UTF-8') ?>">

    <!-- ENIX 2.3.46n16 CSS-FIRST: критические стили и внешние CSS объявляются в head до любого контента. -->
    <style id="enix-public-critical-css-first">
        html { scrollbar-gutter: stable; -webkit-text-size-adjust: 100%; text-size-adjust: 100%; }
        *, *::before, *::after { box-sizing: border-box; }
        body.standard-template { margin: 0; min-width: 0; overflow-x: clip; background: var(--std-bg, #f6fbff); color: var(--std-text, #14233d); }
        .standard-template .container,
        .standard-template .main,
        .standard-template .content,
        .standard-template .layout-grid,
        .standard-template .content-grid,
        .standard-template .site-grid,
        .standard-template .main-content,
        .standard-template .sidebar,
        .standard-template .widget,
        .standard-template article,
        .standard-template section { min-width: 0; }
        .standard-template img,
        .standard-template svg,
        .standard-template video,
        .standard-template iframe { max-width: 100%; }
        .standard-template .layout-grid { display: grid; grid-template-columns: var(--layout-columns, minmax(0, 1fr)); gap: clamp(16px, 2.4vw, 28px); align-items: start; }
        .standard-template.is-auth-page .layout-grid,
        .standard-template.is-auth-page .content-grid,
        .standard-template.is-auth-page .site-grid { grid-template-columns: minmax(0, 1fr) !important; }
        @media (max-width: 980px) { .standard-template .layout-grid { grid-template-columns: minmax(0, 1fr) !important; } }
        @supports not (overflow: clip) { body.standard-template { overflow-x: hidden; } }
    </style>
    <link rel="preload" href="<?= htmlspecialchars($siteUrlFor('assets/tag-navigator.css?v=1.8.20'), ENT_QUOTES, 'UTF-8') ?>" as="style">
    <link rel="stylesheet" href="<?= htmlspecialchars($siteUrlFor('assets/tag-navigator.css?v=1.8.20'), ENT_QUOTES, 'UTF-8') ?>">
    <?php if ($enixStandardAssetCss !== ''): ?>
    <link rel="preload" href="<?= htmlspecialchars($enixStandardAssetCss, ENT_QUOTES, 'UTF-8') ?>" as="style">
    <link rel="stylesheet" href="<?= htmlspecialchars($enixStandardAssetCss, ENT_QUOTES, 'UTF-8') ?>">
    <?php endif; ?>
    <?php if ($enixTemplateAssetCss !== ''): ?>
    <link rel="preload" href="<?= htmlspecialchars($enixTemplateAssetCss, ENT_QUOTES, 'UTF-8') ?>" as="style">
    <link rel="stylesheet" href="<?= htmlspecialchars($enixTemplateAssetCss, ENT_QUOTES, 'UTF-8') ?>">
    <?php endif; ?>
    <?php if ($enixLayoutComposerCss !== ''): ?>
    <link rel="stylesheet" href="<?= htmlspecialchars($enixLayoutComposerCss, ENT_QUOTES, 'UTF-8') ?>">
    <?php endif; ?>

    <meta property="og:title" content="<?= htmlspecialchars($meta_title ?? $config['site_title'] ?? '') ?>">
    <meta property="og:description" content="<?= htmlspecialchars($meta_description ?? '') ?>">
    <meta property="og:type" content="<?= $og_type ?? 'website' ?>">
    <meta property="og:url" content="<?= $canonical ?? '' ?>">
    <meta property="og:site_name" content="<?= htmlspecialchars($config['site_title'] ?? 'Enix Platform') ?>">
    <?php if (!empty($og_image)): ?>
    <meta property="og:image" content="<?= htmlspecialchars($og_image) ?>">
    <?php endif; ?>
    <meta name="twitter:card" content="<?= htmlspecialchars($twitter_card ?? 'summary') ?>">
    <meta name="twitter:title" content="<?= htmlspecialchars($twitter_title ?? ($meta_title ?? $config['site_title'] ?? 'Enix Platform')) ?>">
    <meta name="twitter:description" content="<?= htmlspecialchars($twitter_description ?? ($meta_description ?? '')) ?>">
    <?php if (!empty($twitter_image)): ?>
    <meta name="twitter:image" content="<?= htmlspecialchars($twitter_image) ?>">
    <?php endif; ?>
    <?php if (!empty($nofollow_head_code)): ?>
    <?= $nofollow_head_code ?>
    <?php endif; ?>

    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Segoe UI', -apple-system, BlinkMacSystemFont, Roboto, sans-serif;
            background:
                radial-gradient(circle at 8% 0%, rgba(250, 221, 142, .34), transparent 30%),
                radial-gradient(circle at 92% 18%, rgba(210, 154, 72, .12), transparent 28%),
                linear-gradient(180deg, #fffcee 0%, #fff8df 48%, #fff4d1 100%);
            color: #2d251b;
            line-height: 1.6;
        }

        a {
            color: #8a4f19;
            text-decoration: none;
            transition: color .2s ease;
        }

        a:hover {
            color: #4a2a11;
        }

        .container {
            max-width: 95vw;
            margin: 0 auto;
            padding: 0 12px;
        }

        .header {
            position: relative;
            background:
                linear-gradient(rgba(5, 5, 5, .48), rgba(5, 5, 5, .60)),
                url('/assets/branding/header-code-trading.png?v=2.1.0') center/cover no-repeat,
                #050505;
            color: #fff;
            box-shadow: 0 12px 30px rgba(0, 0, 0, .28);
            z-index: 2000;
        }

        .header-top .container {
            display: flex;
            align-items: center;
            justify-content: flex-end;
            gap: 16px;
            min-height: 54px;
            padding-right: 20px;
        }

        .site-back-home {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            align-self: stretch;
            flex: 0 0 34px;
            width: 34px;
            min-height: 54px;
            margin-left: -26px;
            margin-right: auto;
            border: 0;
            border-right: 1px solid rgba(180, 185, 190, .58);
            border-radius: 0 12px 12px 0;
            background: linear-gradient(90deg, rgba(255, 255, 255, .07), rgba(255, 255, 255, .02));
            color: #b9bec4;
            font-size: 19px;
            line-height: 1;
            font-weight: 600;
            text-shadow: 0 1px 2px rgba(0, 0, 0, .35);
            transition: color .2s ease, background .2s ease, border-color .2s ease;
        }

        .header-top .container:has(.site-back-home) {
            padding-left: 0;
        }

        .site-back-home:hover {
            color: #d2d6da;
            background: linear-gradient(90deg, rgba(255, 255, 255, .10), rgba(255, 255, 255, .04));
            border-color: rgba(205, 210, 214, .72);
        }

        .logo {
            display: block;
            flex: 0 1 auto;
            min-width: 0;
            width: 0;
            margin-right: auto;
            visibility: hidden;
            pointer-events: none;
            font-size: 0;
        }

        .logo-mark {
            display: none;
        }

        .search-form {
            margin-left: auto;
            display: flex;
            align-items: center;
            justify-content: flex-end;
            gap: 0;
            width: 36px;
            min-width: 36px;
            height: 36px;
            overflow: hidden;
            padding: 0;
            border: 1px solid rgba(255, 255, 255, .10);
            border-radius: 999px;
            background: rgba(8, 12, 18, .24);
            backdrop-filter: blur(10px);
            transition: width .22s ease, padding .22s ease, background .22s ease, border-color .22s ease;
        }

        .search-form input {
            width: 0;
            min-width: 0;
            padding: 0;
            border: none;
            border-radius: 0;
            background: transparent;
            color: #fff;
            opacity: 0;
            font-size: .9rem;
            line-height: 1;
            outline: none;
            box-shadow: none;
            appearance: none;
            -webkit-appearance: none;
            transition: width .22s ease, opacity .18s ease;
        }

        .search-form input::placeholder {
            color: rgba(255, 255, 255, .8);
        }

        .search-form.is-open {
            width: min(628px, 68vw);
            padding-left: 11px;
            background: rgba(8, 12, 18, .34);
        }

        .search-form.is-open input {
            width: calc(min(628px, 68vw) - 47px);
            opacity: 1;
        }

        .search-form button {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex: 0 0 36px;
            width: 36px;
            height: 36px;
            border: none;
            border-radius: 999px;
            background: transparent;
            color: #fff;
            padding: 0;
            font-size: .94rem;
            font-weight: 700;
            cursor: pointer;
        }

        .header-actions {
            display: flex;
            align-items: center;
            gap: 0;
            min-height: 36px;
            padding: 2px;
            border: 1px solid rgba(255, 255, 255, .14);
            border-radius: 999px;
            background: rgba(255, 255, 255, .06);
            backdrop-filter: blur(12px);
        }

        .header-actions > a {
            color: rgba(255, 255, 255, .92);
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-height: 32px;
            line-height: 1;
        }

        .header-actions > a:hover {
            color: #fff;
        }

        .header-actions.has-user-dropdown {
            padding: 2px;
        }

        .site-back-home + .logo {
            margin-right: 0;
        }

        .auth-link {
            border-radius: 999px;
            padding: 0 12px;
            font-size: .88rem;
            font-weight: 600;
            transition: background .2s ease, color .2s ease, border-color .2s ease, transform .2s ease;
        }

        .auth-link:hover {
            transform: translateY(-1px);
        }

        .auth-link-primary {
            background: rgba(255, 255, 255, .18);
            border: 1px solid rgba(255, 255, 255, .14);
            color: #fff;
        }

        .auth-link-primary:hover {
            background: rgba(255, 255, 255, .24);
        }

        .auth-link-secondary {
            margin-left: 5px;
            padding-right: 11px;
            color: rgba(255, 255, 255, .88);
            border: 1px solid rgba(255, 255, 255, .14);
            background: rgba(255, 255, 255, .03);
        }

        .auth-link-secondary:hover {
            border-color: rgba(255, 255, 255, .22);
            background: rgba(255, 255, 255, .08);
        }

        .user-dropdown {
            position: relative;
        }

        .user-dropdown::after {
            content: "";
            position: absolute;
            left: 0;
            right: 0;
            top: 100%;
            height: 12px;
        }

        .user-dropdown-toggle {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            border: 1px solid rgba(255, 255, 255, .18);
            background: rgba(255, 255, 255, .12);
            color: #fff;
            border-radius: 999px;
            min-height: 32px;
            padding: 0 13px 0 7px;
            cursor: pointer;
            font-size: .88rem;
            line-height: 1;
            transition: background .25s ease, transform .25s ease;
        }

        .user-dropdown-avatar {
            width: 24px;
            height: 24px;
            border-radius: 999px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            overflow: hidden;
            background: rgba(255, 255, 255, .24);
            border: 1px solid rgba(255, 255, 255, .28);
            color: #fff;
            font-size: .76rem;
            font-weight: 800;
            flex: 0 0 24px;
        }

        .user-dropdown-avatar img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .header-actions > a {
            font-size: .9rem;
        }

        .user-dropdown-toggle:hover {
            background: rgba(255, 255, 255, .24);
            transform: translateY(-1px);
        }

        .user-dropdown-menu {
            position: absolute;
            right: 0;
            top: calc(100% + 2px);
            min-width: 205px;
            background: #fff;
            border-radius: 8px;
            box-shadow: 0 14px 28px rgba(15, 23, 42, .18);
            padding: 6px;
            opacity: 0;
            transform: translateY(8px);
            pointer-events: none;
            transition: opacity .2s ease, transform .2s ease;
            z-index: 3000;
        }

        .user-dropdown:hover .user-dropdown-menu,
        .user-dropdown.open .user-dropdown-menu {
            opacity: 1;
            transform: translateY(0);
            pointer-events: auto;
        }

        .user-dropdown-menu a {
            display: block;
            color: #2d2117;
            border-radius: 7px;
            padding: 6px 8px;
            font-size: .82rem;
            line-height: 1.25;
            text-decoration: none;
        }

        .user-dropdown-menu a:hover {
            background: #fff4dd;
            color: #8a4f19;
        }

        .category-tiles-row {
            background: rgba(5, 5, 5, .42);
            border-top: 1px solid rgba(255, 255, 255, .08);
            border-bottom: 1px solid rgba(255, 255, 255, .08);
        }

        .category-tiles-row .container {
            max-width: 97.5vw;
            padding-left: 6px;
            padding-right: 6px;
        }

        .category-tiles-grid {
            display: flex;
            flex-wrap: nowrap;
            gap: 6px;
            padding: 8px 0;
            overflow: hidden;
        }

        .category-tile {
            flex: 0 1 auto;
            min-width: 58px;
            max-width: 190px;
            min-height: 42px;
            padding: 7px clamp(9px, 1.15vw, 15px);
            border: 1px solid rgba(242, 198, 109, .28);
            border-radius: 7px;
            background: linear-gradient(180deg, rgba(255, 255, 255, .10), rgba(255, 255, 255, .04));
            color: #fff8e4;
            display: flex;
            flex-direction: column;
            align-items: flex-start;
            justify-content: center;
            gap: 2px;
            overflow: hidden;
            text-align: left;
        }

        .category-tile:hover {
            background: #f2c66d;
            border-color: #f2c66d;
            color: #16100a;
        }

        .category-tile.is-active {
            background: #f2c66d;
            border-color: #f2c66d;
            color: #16100a;
        }

        .category-tile span {
            max-width: 100%;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
            font-size: .8rem;
            font-weight: 500;
            line-height: 1.15;
        }

        .category-tile small {
            max-width: 100%;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
            color: inherit;
            opacity: .72;
            font-size: .7rem;
            line-height: 1.1;
        }

        .main {
            padding: 24px 0 34px;
            min-height: 100vh;
        }

        .layout-grid--auth {
            min-height: clamp(520px, 66vh, 760px);
            align-items: center;
        }

        .layout-column-auth {
            max-width: 960px;
            width: 100%;
            margin: 0 auto;
        }

        .layout-grid {
            display: grid;
            grid-template-columns: var(--layout-columns);
            gap: 22px;
            align-items: start;
        }

        .content,
        .sidebar {
            min-width: 0;
        }

        .widget {
            position: relative;
            background:
                linear-gradient(90deg, rgba(134, 91, 44, .055) 1px, transparent 1px),
                linear-gradient(180deg, rgba(134, 91, 44, .045) 1px, transparent 1px),
                #fffaf0;
            background-size: 24px 24px;
            border: 2px solid #d8c09c;
            border-radius: 18px;
            box-shadow: 0 14px 30px rgba(99, 64, 33, .10);
            margin-bottom: 16px;
            overflow: hidden;
        }

        .widget::before {
            content: "";
            position: absolute;
            top: 8px;
            left: 50%;
            width: 48px;
            height: 12px;
            border-radius: 4px;
            background: rgba(214, 182, 130, .55);
            transform: translateX(-50%) rotate(-2deg);
            z-index: 1;
        }

        .widget-header {
            position: relative;
            background: transparent;
            color: #3d281a;
            font-weight: 800;
            padding: 22px 16px 8px;
        }

        .widget-body {
            padding: 8px 16px 16px;
        }

        .publication-calendar {
            width: 100%;
            max-width: 100%;
            min-width: 0;
            box-sizing: border-box;
            container-type: inline-size;
            overflow: hidden;
            background: var(--calendar-bg, #ffffff);
            color: var(--calendar-text, #14233d);
            border-color: var(--calendar-border, rgba(34, 49, 71, .14));
            box-shadow: 0 10px 24px var(--calendar-shadow, rgba(11, 36, 71, .12));
        }

        .publication-calendar,
        .publication-calendar * {
            box-sizing: border-box;
        }

        .publication-calendar::before {
            display: none;
        }

        .publication-calendar-hero {
            position: relative;
            min-height: 132px;
            padding: 18px 20px;
            background:
                radial-gradient(circle at 84% 18%, rgba(255, 255, 255, .20), transparent 30%),
                linear-gradient(135deg, var(--calendar-accent, #174a8b) 0%, var(--calendar-accent-2, #2e6fb8) 100%);
            color: var(--calendar-on-accent, #ffffff);
            overflow: hidden;
        }

        .publication-calendar-hero::after {
            content: "";
            position: absolute;
            right: -52px;
            bottom: -82px;
            width: 170px;
            height: 170px;
            border-radius: 50%;
            background: rgba(255, 255, 255, .13);
        }

        .publication-calendar-today {
            position: relative;
            z-index: 1;
            display: flex;
            flex-direction: column;
            align-items: flex-start;
            max-width: calc(100% - 76px);
            min-width: 0;
            line-height: 1;
        }

        .publication-calendar-today span {
            max-width: 100%;
            overflow-wrap: anywhere;
            font-size: .86rem;
            font-weight: 800;
            letter-spacing: .01em;
            opacity: .96;
        }

        .publication-calendar-today strong {
            margin-top: 8px;
            max-width: 100%;
            font-size: clamp(3.1rem, 9vw, 4.8rem);
            font-weight: 250;
            letter-spacing: -.075em;
            line-height: .88;
        }

        .publication-calendar-today em {
            margin-top: 4px;
            max-width: 100%;
            overflow-wrap: anywhere;
            font-style: normal;
            font-size: .82rem;
            font-weight: 700;
            opacity: .86;
        }

        .publication-calendar-nav {
            position: absolute;
            top: 16px;
            right: 16px;
            z-index: 2;
            display: flex;
            gap: 7px;
        }

        .publication-calendar-nav a {
            display: grid;
            place-items: center;
            width: 28px;
            height: 28px;
            border-radius: 999px;
            color: var(--calendar-on-accent, #ffffff);
            text-decoration: none;
            font-size: 1.45rem;
            line-height: 1;
            background: rgba(255, 255, 255, .14);
            border: 1px solid rgba(255, 255, 255, .24);
            transition: transform .18s ease, background .18s ease;
        }

        .publication-calendar-nav a:hover {
            transform: translateY(-1px);
            background: rgba(255, 255, 255, .24);
        }

        .publication-calendar-body {
            width: 100%;
            max-width: 100%;
            padding: 13px 14px 15px;
            background: var(--calendar-bg, #ffffff);
            overflow: hidden;
        }

        .publication-calendar-monthline {
            display: flex;
            justify-content: space-between;
            gap: 10px;
            align-items: center;
            min-width: 0;
            margin-bottom: 12px;
            color: var(--calendar-text, #14233d);
        }

        .publication-calendar-monthline strong {
            min-width: 0;
            overflow-wrap: anywhere;
            font-size: .96rem;
            font-weight: 900;
        }

        .publication-calendar-monthline span {
            min-width: 0;
            color: var(--calendar-muted, #53657d);
            font-size: .76rem;
            font-weight: 700;
            text-align: right;
        }

        .publication-calendar-weekdays,
        .publication-calendar-grid {
            display: grid;
            grid-template-columns: repeat(7, minmax(0, 1fr));
            gap: 4px;
            width: 100%;
            max-width: 100%;
            min-width: 0;
        }

        .publication-calendar-weekdays {
            margin-bottom: 6px;
        }

        .publication-calendar-weekdays span {
            min-width: 0;
            color: var(--calendar-accent, #174a8b);
            font-size: .72rem;
            font-weight: 900;
            text-align: center;
        }

        .publication-calendar-day {
            position: relative;
            min-width: 0;
            min-height: 0;
            aspect-ratio: 1 / 1;
            border-radius: 10px;
            display: grid;
            place-items: center;
            color: var(--calendar-muted, #53657d);
            font-size: .78rem;
            font-weight: 800;
            background: var(--calendar-soft, #eef4fb);
            border: 1px solid transparent;
            overflow: visible;
        }

        .publication-calendar-day.is-muted {
            opacity: .38;
            background: transparent;
        }

        .publication-calendar-day.has-posts {
            color: var(--calendar-on-accent, #ffffff);
            background: linear-gradient(135deg, var(--calendar-accent, #174a8b), var(--calendar-accent-2, #2e6fb8));
            box-shadow: 0 6px 14px var(--calendar-shadow, rgba(11, 36, 71, .12));
        }

        .publication-calendar-day.has-special:not(.has-posts) {
            color: var(--calendar-accent-2, #2e6fb8);
            background: var(--calendar-soft, #eef4fb);
            border-color: var(--calendar-border, rgba(34, 49, 71, .14));
        }

        .publication-calendar-day.is-today {
            color: var(--calendar-on-accent, #ffffff);
            background: var(--calendar-accent, #174a8b);
            box-shadow: 0 7px 16px var(--calendar-shadow, rgba(11, 36, 71, .12));
        }

        .publication-calendar-day-count {
            position: absolute;
            right: -3px;
            top: -4px;
            min-width: 16px;
            height: 16px;
            padding: 0 4px;
            border-radius: 999px;
            display: grid;
            place-items: center;
            color: var(--calendar-text, #14233d);
            background: var(--calendar-bg, #ffffff);
            border: 1px solid var(--calendar-border, rgba(34, 49, 71, .14));
            font-size: .58rem;
            font-weight: 900;
            box-shadow: 0 3px 8px var(--calendar-shadow, rgba(11, 36, 71, .12));
        }

        .publication-calendar-day.has-special::after {
            content: "";
            position: absolute;
            left: 50%;
            bottom: 4px;
            width: 4px;
            height: 4px;
            border-radius: 50%;
            transform: translateX(-50%);
            background: currentColor;
            opacity: .82;
        }

        .publication-calendar-this-day {
            margin-top: 13px;
            padding: 10px 11px;
            border-radius: 13px;
            background: var(--calendar-soft, #eef4fb);
            border: 1px solid var(--calendar-border, rgba(34, 49, 71, .14));
        }

        .publication-calendar-this-day span {
            display: block;
            color: var(--calendar-muted, #53657d);
            font-size: .7rem;
            font-weight: 900;
            text-transform: uppercase;
            letter-spacing: .04em;
            margin-bottom: 4px;
        }

        .publication-calendar-this-day strong {
            display: block;
            color: var(--calendar-text, #14233d);
            font-size: .88rem;
            line-height: 1.3;
            overflow-wrap: anywhere;
        }

        .publication-calendar-this-day.is-empty strong {
            color: var(--calendar-muted, #53657d);
            font-weight: 700;
        }

        @container (max-width: 320px) {
            .publication-calendar-hero {
                min-height: 110px;
                padding: 14px;
            }

            .publication-calendar-today {
                max-width: calc(100% - 66px);
            }

            .publication-calendar-today strong {
                font-size: 3.15rem;
            }

            .publication-calendar-nav {
                top: 12px;
                right: 12px;
                gap: 5px;
            }

            .publication-calendar-nav a {
                width: 25px;
                height: 25px;
                font-size: 1.25rem;
            }

            .publication-calendar-body {
                padding: 11px 9px 12px;
            }

            .publication-calendar-monthline {
                flex-direction: column;
                align-items: flex-start;
                gap: 3px;
            }

            .publication-calendar-monthline span {
                text-align: left;
            }

            .publication-calendar-weekdays,
            .publication-calendar-grid {
                gap: 3px;
            }

            .publication-calendar-weekdays span {
                font-size: .64rem;
            }

            .publication-calendar-day {
                border-radius: 8px;
                font-size: .7rem;
            }

            .publication-calendar-day-count {
                right: -2px;
                top: -3px;
                min-width: 14px;
                height: 14px;
                padding: 0 3px;
                font-size: .52rem;
            }
        }

        .widget-list {
            list-style: none;
        }

        .widget-list li + li {
            border-top: 1px solid #efe0c7;
        }

        .widget-list a {
            display: flex;
            justify-content: space-between;
            gap: 10px;
            color: #3f3125;
            padding: 9px 0;
        }

        .widget-list a:hover {
            color: #8a4f19;
        }

        .count {
            color: #94745b;
            font-size: .9em;
        }

        .read-more {
            display: inline-block;
            margin-top: -2px;
            color: #8a4f19;
            font-weight: 700;
        }

        .site-gallery-page {
            display: grid;
            gap: 18px;
        }

        .site-gallery-head {
            padding: 22px;
            border: 2px solid #d8c09c;
            border-radius: 18px;
            background: #fffaf0;
            box-shadow: 0 14px 30px rgba(99, 64, 33, .10);
        }

        .site-gallery-head span {
            color: #8a4f19;
            font-weight: 800;
            text-transform: uppercase;
            font-size: .75rem;
        }

        .site-gallery-head h1 {
            margin: 4px 0 6px;
            color: #312113;
            font-size: clamp(1.6rem, 3vw, 2.4rem);
            line-height: 1.12;
        }

        .site-gallery-head p {
            color: #6b4a30;
            max-width: 760px;
        }

        .site-gallery-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(180px, 1fr));
            gap: 12px;
        }

        .site-gallery--page .site-gallery-grid {
            grid-template-columns: repeat(auto-fill, minmax(220px, 1fr));
        }

        .site-gallery-tile {
            position: relative;
            aspect-ratio: 4 / 3;
            border: 1px solid rgba(80, 54, 31, .18);
            border-radius: 12px;
            overflow: hidden;
            background: #e8d5b6;
            cursor: zoom-in;
            padding: 0;
            text-align: left;
            box-shadow: 0 10px 22px rgba(83, 50, 24, .10);
        }

        .site-gallery-tile img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            display: block;
            transition: transform .2s ease;
        }

        .site-gallery-tile:hover img {
            transform: scale(1.035);
        }

        .site-gallery-tile span {
            position: absolute;
            left: 8px;
            right: 8px;
            bottom: 8px;
            padding: 7px 9px;
            border-radius: 9px;
            background: rgba(20, 15, 10, .72);
            color: #fff7e8;
            font-size: .78rem;
            font-weight: 800;
            line-height: 1.25;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        .site-gallery-empty {
            padding: 14px;
            border: 1px dashed #d8c09c;
            border-radius: 12px;
            color: #6b4a30;
            background: #fffaf0;
        }

        .site-gallery-viewer {
            position: fixed;
            inset: 0;
            z-index: 2600;
            display: none;
            grid-template-columns: minmax(0, 1fr) minmax(288px, 351px);
            background: rgba(8, 8, 9, .94);
            color: #fff;
        }

        .site-gallery-viewer.open {
            display: grid;
        }

        .site-gallery-viewer-stage {
            min-width: 0;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 0;
            background:
                radial-gradient(circle at 18% 14%, rgba(255, 255, 255, .08), transparent 30%),
                #121212;
            position: relative;
        }

        .site-gallery-viewer-image-wrapper {
            position: relative;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 100%;
            height: 100vh;
        }

        .site-gallery-viewer-stage img {
            max-width: 100%;
            max-height: 100vh;
            object-fit: contain;
            box-shadow: 0 30px 90px rgba(0, 0, 0, .58);
            display: block;
        }

        .site-gallery-download-btn {
            position: absolute;
            right: 18px;
            bottom: 26px;
            width: 24px;
            height: 24px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            border: 1px solid rgba(185, 185, 185, .62);
            border-radius: 5px;
            background: rgba(60, 60, 60, .75);
            color: rgba(220, 220, 220, .9);
            font-size: 0;
            font-weight: 900;
            cursor: pointer;
            text-decoration: none;
            transition: all .2s ease;
            backdrop-filter: blur(8px);
        }

        .site-gallery-download-btn:hover {
            background: rgba(80, 80, 80, .9);
            border-color: rgba(200, 200, 200, .8);
            color: #fff;
            transform: scale(1.06);
        }

        .site-gallery-download-btn:active {
            transform: scale(0.95);
        }

        .site-gallery-download-btn::before {
            content: "";
            width: 4px;
            height: 11px;
            border-radius: 2px;
            background: currentColor;
            transform: translateY(-2px);
        }

        .site-gallery-download-btn::after {
            content: "";
            position: absolute;
            left: 50%;
            top: 13px;
            transform: translateX(-50%);
            border-left: 6px solid transparent;
            border-right: 6px solid transparent;
            border-top: 7px solid currentColor;
        }

        .site-gallery-viewer-panel {
            min-height: 100vh;
            display: grid;
            grid-template-rows: auto auto 1fr auto;
            gap: 0;
            background: #f8fafc;
            color: #1f2937;
            border-left: 1px solid rgba(255, 255, 255, .08);
        }

        .site-gallery-viewer-meta {
            padding: 8px 18px 0;
            display: flex;
            align-items: center;
            gap: 9px;
        }

        .site-gallery-author-avatar {
            width: 36px;
            height: 36px;
            flex: 0 0 36px;
            border-radius: 999px;
            overflow: hidden;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            background: #dbeafe;
            color: #17406b;
            font-weight: 800;
            font-size: .9rem;
        }

        .site-gallery-author-avatar img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            display: block;
        }

        .site-gallery-author-text {
            min-width: 0;
            display: grid;
            gap: 1px;
        }

        .site-gallery-viewer-meta strong {
            color: #17406b;
            font-size: .88rem;
            line-height: 1.22;
        }

        .site-gallery-viewer-date {
            color: #94a3b8;
            font-size: .68rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0;
        }

        .site-gallery-viewer-separator {
            height: 1px;
            background: #e2e8f0;
            margin: 7px 0 0;
        }

        .site-gallery-viewer-body {
            display: grid;
            align-content: start;
            gap: 0;
            padding: 10px 18px 18px;
            overflow-y: auto;
        }

        .site-gallery-comment-box {
            min-height: 0;
            max-height: 280px;
            border: 0;
            border-radius: 0;
            background: transparent;
            padding: 0;
            color: #334155;
            line-height: 1.5;
            font-size: .9rem;
            overflow-y: auto;
        }

        .site-gallery-comment-form {
            padding: 12px 18px 16px;
            border-top: 1px solid #e2e8f0;
            background: #f8fafc;
            display: block;
        }

        .site-gallery-comment-form textarea {
            width: 100%;
            min-height: 22px;
            max-height: 108px;
            resize: none;
            border: 0;
            outline: 0;
            border-radius: 0;
            background: #fff;
            color: #1f2937;
            padding: 0;
            font: inherit;
            font-size: .86rem;
            line-height: 1.42;
            overflow: hidden;
            box-shadow: none;
        }

        .site-gallery-comments {
            display: grid;
            gap: 10px;
            margin-top: 14px;
        }

        .site-gallery-comment {
            position: relative;
            display: grid;
            grid-template-columns: 28px minmax(0, 1fr);
            gap: 8px;
            align-items: start;
            padding-right: 18px;
        }

        .site-gallery-comment-avatar {
            width: 28px;
            height: 28px;
            border-radius: 999px;
            background: #dbeafe;
            color: #17406b;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            overflow: hidden;
            font-size: .72rem;
            font-weight: 800;
        }

        .site-gallery-comment-avatar img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            display: block;
        }

        .site-gallery-comment-text {
            color: #334155;
            font-size: .84rem;
            line-height: 1.38;
        }

        .site-gallery-comment-text strong {
            display: inline;
            color: #17406b;
            font-size: .84rem;
        }

        .site-gallery-comment-date {
            display: block;
            color: #94a3b8;
            font-size: .7rem;
            margin-top: 37px;
        }

        .site-gallery-comment-delete {
            position: absolute;
            top: -2px;
            right: 0;
            width: 16px;
            height: 16px;
            border: 0;
            background: transparent;
            color: #94a3b8;
            font-size: 14px;
            line-height: 16px;
            cursor: pointer;
            opacity: .55;
        }

        .site-gallery-comment-delete:hover {
            opacity: 1;
            color: #dc2626;
        }

        .site-gallery-back {
            position: fixed;
            top: 0;
            left: 0;
            z-index: 2601;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 38px;
            height: 58px;
            border: 0;
            border-right: 1px solid rgba(180, 185, 190, .58);
            border-bottom: 1px solid rgba(180, 185, 190, .34);
            border-radius: 0 16px 16px 0;
            background: linear-gradient(90deg, rgba(255, 255, 255, .10), rgba(255, 255, 255, .03));
            color: #b9bec4;
            font-size: 21px;
            line-height: 1;
            font-weight: 600;
            cursor: pointer;
            text-shadow: 0 1px 2px rgba(0, 0, 0, .45);
            transition: color .2s ease, background .2s ease, border-color .2s ease;
        }

        .site-gallery-back:hover {
            color: #d2d6da;
            background: linear-gradient(90deg, rgba(255, 255, 255, .14), rgba(255, 255, 255, .05));
            border-color: rgba(205, 210, 214, .72);
        }

        /* Компактная галерея для сайдбара */
        .site-gallery--sidebarcompact .site-gallery-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 8px;
        }

        .site-gallery--sidebarcompact .site-gallery-tile {
            aspect-ratio: 1;
            border: 1px solid #dfe7ef;
            border-radius: 10px;
            overflow: hidden;
            background: #f1f5f9;
            cursor: pointer;
            padding: 0;
            position: relative;
            transition: all .2s ease;
            box-shadow: 0 2px 8px rgba(15, 23, 42, .06);
        }

        .site-gallery--sidebarcompact .site-gallery-tile:hover {
            border-color: #cbd5e1;
            box-shadow: 0 8px 16px rgba(15, 23, 42, .12);
            transform: translateY(-2px);
        }

        .site-gallery--sidebarcompact .site-gallery-tile img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            display: block;
            transition: transform .3s ease, filter .3s ease;
        }

        .site-gallery--sidebarcompact .site-gallery-tile:hover img {
            transform: scale(1.1);
            filter: brightness(1.05);
        }

        @media (max-width: 840px) {
            .site-gallery-viewer {
                grid-template-columns: 1fr;
                grid-template-rows: minmax(0, 1fr) auto;
            }

            .site-gallery-viewer-stage {
                min-height: 50vh;
                padding: 0;
            }

            .site-gallery-viewer-stage img {
                max-height: 50vh;
            }

            .site-gallery-download-btn {
                width: 24px;
                height: 24px;
            }

            .site-gallery-viewer-panel {
                min-height: auto;
                max-height: 42vh;
                overflow: auto;
            }

            .site-gallery-comment-box {
                min-height: 82px;
            }
        }

        .breadcrumbs {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
            align-items: center;
            margin-bottom: 16px;
            padding: 12px 16px;
            background: #fffdf4;
            border: 1px solid rgba(126, 82, 39, .12);
            border-radius: 16px;
            box-shadow: 0 10px 26px rgba(99, 64, 33, .08);
            font-size: .93rem;
            color: #94745b;
        }

        .breadcrumbs a {
            display: inline-flex;
            align-items: center;
            min-height: 28px;
            padding: 0 10px;
            border-radius: 999px;
            background: rgba(242, 198, 109, .14);
            color: #8a4f19;
        }

        .breadcrumbs a:hover {
            background: rgba(242, 198, 109, .24);
        }

        .breadcrumbs > span:last-child {
            color: #5a4330;
            font-weight: 700;
        }
        .footer {
            position: static;
            inset: auto;
            bottom: auto;
            z-index: auto;
            background:
                radial-gradient(circle at 12% 24%, rgba(245, 158, 11, .08), transparent 28%),
                linear-gradient(90deg, rgba(3, 7, 12, .84), rgba(3, 7, 12, .78) 46%, rgba(3, 7, 12, .90)),
                linear-gradient(rgba(5, 5, 5, .74), rgba(5, 5, 5, .84)),
                url('/assets/branding/header-code-trading.png?v=2.1.0') center/cover no-repeat,
                #050505;
            color: rgba(255, 255, 255, .82);
            margin-top: 18px;
            isolation: isolate;
            overflow: hidden;
            border-top: 1px solid rgba(245, 158, 11, .18);
        }

        .footer .container {
            position: relative;
        }

        .footer-main {
            position: relative;
            z-index: 1;
            display: grid;
            grid-template-columns: minmax(220px, 292px) minmax(0, 1fr);
            gap: clamp(24px, 3.2vw, 52px);
            align-items: start;
            padding: 38px 0 31px;
        }

        .footer-brand {
            position: relative;
            min-width: 0;
            padding-right: 26px;
        }

        .footer-brand::after {
            content: '';
            position: absolute;
            top: 12px;
            right: 0;
            width: 1px;
            height: calc(100% - 20px);
            background: linear-gradient(to bottom, transparent, rgba(255, 255, 255, .14), transparent);
        }

        .footer-brand-logo {
            width: 142px;
            height: 142px;
            margin: -6px 0 12px;
            background: url('<?= htmlspecialchars($footerSealUrl, ENT_QUOTES, 'UTF-8') ?>') center/contain no-repeat;
            image-rendering: auto;
            filter: drop-shadow(0 10px 22px rgba(0, 0, 0, .34));
        }

        .footer-brand-title {
            display: block;
            margin: 0 0 8px;
            font-size: clamp(1.75rem, 2.4vw, 2.45rem);
            line-height: 1;
            letter-spacing: .13em;
            text-transform: uppercase;
            font-weight: 800;
            color: #f59e0b;
        }

        .footer-brand-title span {
            color: #fff;
            letter-spacing: .04em;
            font-weight: 700;
        }

        .footer-brand-kicker {
            margin: 0 0 18px;
            color: rgba(255, 255, 255, .68);
            font-size: .72rem;
            line-height: 1.5;
            letter-spacing: .08em;
            text-transform: uppercase;
        }

        .footer-brand-text {
            max-width: 276px;
            margin: 0;
            color: rgba(255, 255, 255, .64);
            font-size: .92rem;
            line-height: 1.62;
        }

        .footer-socials {
            display: flex;
            align-items: center;
            gap: 10px;
            margin-top: 19px;
        }

        .footer-socials a {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 38px;
            height: 38px;
            border-radius: 9px;
            border: 1px solid rgba(255, 255, 255, .12);
            background: rgba(15, 23, 42, .48);
            color: #f59e0b;
            font-size: .92rem;
            font-weight: 800;
            box-shadow: inset 0 1px 0 rgba(255, 255, 255, .06);
        }

        .footer-socials a:hover {
            border-color: rgba(245, 158, 11, .52);
            background: rgba(245, 158, 11, .10);
            color: #fff;
            transform: translateY(-1px);
        }

        .footer-seal {
            position: absolute;
            left: 18px;
            top: 58px;
            width: 152px;
            height: 154px;
            background: url('<?= htmlspecialchars($footerSealUrl, ENT_QUOTES, 'UTF-8') ?>') center/contain no-repeat;
            pointer-events: none;
            z-index: 0;
            opacity: .10;
            transform: rotate(-1.5deg);
            mix-blend-mode: screen;
            filter: none;
            image-rendering: auto;
        }

        .footer-grid {
            position: relative;
            z-index: 1;
            display: flex;
            flex-direction: row-reverse;
            gap: clamp(18px, 2.2vw, 34px);
            padding: 0;
            align-items: flex-start;
            direction: ltr;
            flex-wrap: wrap;
            justify-content: center;
            margin-top: 32px;
            margin-bottom: 16px;
        }

        .footer-section {
            flex: 0 0 154px;
            min-width: 154px;
            width: 154px;
            text-align: left;
            direction: ltr;
            position: relative;
            padding: 0 8px;
        }

        .footer-section:not(:last-child)::before {
            content: '';
            position: absolute;
            left: 0;
            top: 2px;
            bottom: 8px;
            width: 0;
            background: none;
        }

        .footer h4 {
            position: relative;
            color: #fff;
            margin: 0 0 24px;
            font-size: .92rem;
            line-height: 1.2;
            font-weight: 800;
            letter-spacing: .055em;
            text-transform: uppercase;
            text-shadow: 0 2px 10px rgba(0, 0, 0, .35);
        }

        .footer h4::after {
            content: '';
            position: absolute;
            left: 0;
            bottom: -10px;
            width: 32px;
            height: 2px;
            border-radius: 999px;
            background: linear-gradient(90deg, #f59e0b, rgba(245, 158, 11, 0));
            box-shadow: 0 0 12px rgba(245, 158, 11, .28);
        }

        .footer ul {
            list-style: none;
            line-height: 1.45;
            font-size: .88rem;
            margin: 0;
            padding: 0;
        }

        .footer li {
            position: relative;
            border-bottom: 1px solid rgba(255, 255, 255, .045);
        }

        .footer li:last-child {
            border-bottom-color: transparent;
        }

        .footer a {
            color: rgba(255, 255, 255, .72);
        }

        .footer ul a {
            display: inline-flex;
            align-items: center;
            min-height: 31px;
            padding: 4px 18px 4px 8px;
            width: 100%;
        }

        .footer ul a::after {
            content: '›';
            margin-left: auto;
            color: #f59e0b;
            opacity: .72;
            transform: translateX(0);
            transition: transform .2s ease, opacity .2s ease;
        }

        .footer ul a:hover {
            color: #fff;
        }

        .footer ul a:hover::after {
            opacity: 1;
            transform: translateX(3px);
        }

        .footer-section-contacts_footer li a::before,
        .footer-section-contacts li a::before,
        .footer-section-contact li a::before {
            content: '◆';
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 18px;
            margin-right: 10px;
            color: #f59e0b;
            font-size: .72rem;
        }

        .footer p {
            font-size: .88rem;
            line-height: 1.62;
            color: rgba(255, 255, 255, .68);
        }

        .metric-rect-row {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
            margin-top: 8px;
        }

        .metric-rect-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 112px;
            height: 38px;
            padding: 0 15px;
            border-radius: 8px;
            border: 1px solid rgba(245, 158, 11, 0.26);
            background: linear-gradient(180deg, rgba(255, 255, 255, .08), rgba(255, 255, 255, .035));
            color: rgba(255, 255, 255, .84);
            font-size: .82rem;
            font-weight: 600;
            text-decoration: none;
            white-space: nowrap;
            box-shadow: inset 0 1px 0 rgba(255, 255, 255, .08);
            transition: background .2s ease, border-color .2s ease, transform .2s ease, color .2s ease;
        }

        .metric-rect-btn::before {
            content: '⌁';
            margin-right: 8px;
            color: #f59e0b;
            font-weight: 900;
        }

        .metric-rect-btn:hover {
            background: rgba(245, 158, 11, 0.12);
            border-color: rgba(245, 158, 11, 0.55);
            color: #fff;
            transform: translateY(-1px);
        }

        .footer-bottom {
            position: relative;
            z-index: 1;
            border-top: 1px solid rgba(245, 158, 11, .16);
            padding: 18px 0 22px;
            color: rgba(255, 255, 255, .66);
            font-size: .82rem;
        }

        .footer-bottom-inner {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 18px;
        }

        .footer-copy {
            margin: 0;
            min-width: 0;
        }

        .footer-copy a {
            color: #f59e0b;
            font-weight: 700;
        }

        .footer-metrics {
            display: flex;
            align-items: center;
            justify-content: flex-end;
            gap: 12px;
            flex-wrap: wrap;
            margin-left: auto;
        }

        .footer-metric-code {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-height: 38px;
        }

        .metric-rect-placeholder {
            opacity: .72;
            cursor: default;
        }

        .metric-rect-placeholder:hover {
            background: linear-gradient(180deg, rgba(255, 255, 255, .08), rgba(255, 255, 255, .035));
            border-color: rgba(245, 158, 11, 0.26);
            color: rgba(255, 255, 255, .84);
            transform: none;
        }

        @media (max-width: 1180px) {
            .footer-main {
                grid-template-columns: 1fr;
                gap: 22px;
            }

            .footer-brand {
                display: grid;
                grid-template-columns: 110px minmax(0, 1fr);
                column-gap: 18px;
                padding-right: 0;
                align-items: center;
            }

            .footer-brand::after {
                display: none;
            }

            .footer-brand-logo {
                grid-row: span 4;
                width: 104px;
                height: 104px;
                margin: 0;
            }

            .footer-brand-text {
                max-width: 620px;
            }

            .footer-socials {
                margin-top: 11px;
            }

            .footer-grid {
                grid-template-columns: repeat(5, minmax(120px, 1fr));
                gap: 18px;
            }
        }

        @media (max-width: 760px) {
            .footer-main {
                padding: 28px 0 22px;
            }

            .footer-brand {
                display: block;
                text-align: center;
            }

            .footer-brand-logo {
                width: 96px;
                height: 96px;
                margin: 0 auto 12px;
            }

            .footer-brand-text {
                margin-left: auto;
                margin-right: auto;
            }

            .footer-socials {
                justify-content: center;
            }

            .footer-seal {
                width: 76px;
                height: 78px;
                top: 47px;
                left: 8px;
                opacity: .08;
            }
        }

        @media (max-width: 1180px) {
            .layout-grid {
                grid-template-columns: 1fr;
            }
        }

        @media (max-width: 980px) {
            .header-top .container {
                flex-wrap: wrap;
                padding-top: 10px;
                padding-bottom: 10px;
                gap: 10px;
            }

            .logo {
                min-width: 0;
                font-size: .98rem;
            }

            .search-form {
                margin-left: 0;
                order: 3;
                width: 40px;
                min-width: 40px;
            }

            .search-form input {
                width: 0;
            }

            .search-form.is-open {
                width: 100%;
                min-width: 0;
            }

            .search-form.is-open input {
                width: calc(100% - 47px);
            }

            .footer-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }

            .footer-section {
                grid-column: auto;
            }

            .footer-bottom-inner {
                flex-direction: column;
                align-items: flex-start;
            }

            .footer-metrics {
                justify-content: flex-start;
                margin-left: 0;
            }
        }

        .post-inline-image.align-left {
            margin-right: auto;
            display: block;
        }

        .post-inline-image.align-center {
            margin-left: auto;
            margin-right: auto;
            display: block;
        }

        .post-inline-image.align-right {
            margin-left: auto;
            display: block;
        }

        .post-inline-image.zoom-rounded_shadow,
        .post-inline-image.zoom-soft_shadow {
            box-shadow: 0 16px 36px rgba(15, 23, 42, .14);
        }

        .enix-lightbox {
            position: fixed;
            inset: 0;
            display: none;
            align-items: center;
            justify-content: center;
            flex-direction: column;
            gap: 14px;
            padding: 28px;
            background: rgba(15, 23, 42, .78);
            z-index: 1400;
        }

        .enix-lightbox.open {
            display: flex;
        }

        .enix-lightbox[data-dim="0"] {
            background: rgba(15, 23, 42, .35);
        }

        .enix-lightbox img {
            max-width: min(92vw, 1400px);
            max-height: 78vh;
            border-radius: 14px;
            box-shadow: 0 25px 60px rgba(0, 0, 0, .35);
            background: #fff;
        }

        .enix-lightbox-close {
            position: absolute;
            top: 18px;
            right: 18px;
            border: 0;
            border-radius: 999px;
            width: 42px;
            height: 42px;
            background: rgba(255, 255, 255, .14);
            color: #fff;
            font-size: 24px;
            cursor: pointer;
        }

        @media (max-width: 560px) {
            .container {
                padding: 0 7px;
            }

            .search-form.is-open {
                width: min(520px, 100%);
            }

            .search-form.is-open input {
                width: calc(min(520px, 100%) - 52px);
            }

            .footer-grid {
                grid-template-columns: 1fr;
            }
        }
        body.theme-default .logo {
            visibility: visible;
            pointer-events: auto;
            width: auto;
            display: inline-flex;
            align-items: center;
            gap: 12px;
            margin-right: auto;
            color: #f6fbff;
            font-weight: 800;
            letter-spacing: .02em;
            font-size: 1.05rem;
        }

        body.theme-default .logo-mark {
            display: inline-block;
            width: 38px;
            height: 38px;
            object-fit: contain;
            border-radius: 10px;
            background: rgba(255, 255, 255, .08);
            padding: 4px;
        }

        body.theme-default .header {
            background:
                radial-gradient(circle at 18% 0%, rgba(95, 165, 255, .26), transparent 34%),
                linear-gradient(135deg, #071a33 0%, #0b2447 48%, #123d73 100%);
            box-shadow: 0 14px 34px rgba(11, 36, 71, .22);
        }

        body.theme-default .header-top .container {
            justify-content: space-between;
        }

        body.theme-default .category-tiles-row {
            background: rgba(255, 255, 255, .05);
            border-top: 1px solid rgba(255, 255, 255, .10);
        }

        body.theme-default .footer {
            background:
                radial-gradient(circle at 12% 24%, rgba(95, 165, 255, .13), transparent 28%),
                linear-gradient(135deg, #06162d 0%, #0b2447 54%, #09203f 100%);
            border-top-color: rgba(99, 174, 255, .22);
        }

        body.theme-default .footer-brand-title,
        body.theme-default .footer-socials a,
        body.theme-default .footer ul a::after,
        body.theme-default .footer-copy a,
        body.theme-default .metric-rect-btn::before,
        body.theme-default .footer-section-contacts_footer li a::before,
        body.theme-default .footer-section-contacts li a::before,
        body.theme-default .footer-section-contact li a::before {
            color: #7db7ff;
        }

        body.theme-default .footer h4::after {
            background: linear-gradient(90deg, #7db7ff, rgba(125, 183, 255, 0));
            box-shadow: 0 0 12px rgba(125, 183, 255, .24);
        }


        @media (max-width: 760px) {
            .header-actions {
                margin-left: auto;
            }

            .user-dropdown-toggle,
            .auth-link,
            .auth-link-secondary {
                min-height: 30px;
                font-size: .82rem;
            }

            .category-tiles-row {
                padding-top: 12px;
                padding-bottom: 12px;
            }

            .footer-main {
                padding: 22px 0 18px;
                gap: 16px;
            }

            .footer-brand-logo {
                width: 82px;
                height: 82px;
                margin-bottom: 10px;
            }

            .footer-brand-title {
                font-size: clamp(1.6rem, 7vw, 2.3rem);
            }

            .footer-brand-text,
            .footer p {
                font-size: .84rem;
                line-height: 1.55;
            }

            .footer-socials {
                gap: 10px;
            }

            .footer-socials a {
                width: 40px;
                height: 40px;
            }

            .footer-bottom {
                padding: 15px 0 18px;
            }

            .footer-bottom-inner {
                flex-direction: column;
                align-items: flex-start;
                gap: 12px;
            }

            .footer-metrics {
                width: 100%;
                justify-content: flex-start;
                gap: 8px;
            }

            .metric-rect-btn {
                min-width: 96px;
                height: 34px;
                padding: 0 12px;
                font-size: .78rem;
            }
        }

        @media (max-width: 560px) {
            .header-top .container {
                gap: 8px;
            }

            .logo {
                gap: 8px;
                font-size: .92rem;
            }

            .logo-mark {
                width: 32px;
                height: 32px;
            }

            .search-form,
            .search-form.is-open {
                width: 100%;
                min-width: 0;
            }

            .search-form input,
            .search-form.is-open input {
                width: calc(100% - 47px);
                opacity: 1;
            }

            .footer-seal {
                display: none;
            }
        }

        <?= $enixTemplateCss ?>

        /* ENIX PLATFORM 2.3.46n16 — public first-paint stability guard. */
        html { scrollbar-gutter: stable; -webkit-text-size-adjust: 100%; text-size-adjust: 100%; }
        body.standard-template { overflow-x: clip; }
        .standard-template .container,
        .standard-template .layout-grid,
        .standard-template .content-grid,
        .standard-template .site-grid,
        .standard-template .main-content,
        .standard-template .std-home,
        .standard-template .std-archive,
        .standard-template .std-search,
        .standard-template .std-static-page,
        .standard-template .std-gallery-page,
        .standard-template .std-post-grid,
        .standard-template .std-featured-grid,
        .standard-template .std-post-card,
        .standard-template .std-post-body { min-width: 0; }
        .standard-template img,
        .standard-template svg,
        .standard-template video { max-width: 100%; }
        .standard-template .std-post-media,
        .standard-template .std-search-thumb { aspect-ratio: 16 / 10; }
        .standard-template .std-post-card--lead .std-post-media { aspect-ratio: 16 / 9; }
        .standard-template .std-post-media img,
        .standard-template .std-search-thumb img { display: block; width: 100%; height: 100%; object-fit: cover; }
        .standard-template .std-post-card--no-image { grid-template-columns: 1fr !important; }
        .standard-template .std-post-card--no-image .std-post-body { grid-column: 1 / -1; }
        .standard-template .std-news-layout-classic_list .std-post-card--has-image,
        .standard-template .std-post-card--has-image.std-post-card--classic { grid-template-columns: minmax(150px, 180px) minmax(0, 1fr) !important; align-items: stretch; }
        .standard-template .std-post-card--has-image .std-post-media { width: 100%; height: 100%; align-self: stretch; z-index: 1; }
        .standard-template .std-post-card--has-image .std-post-body { position: relative; z-index: 2; min-width: 0; overflow: hidden; background: var(--std-card-bg, var(--std-surface, #fff)); }
        @media (max-width: 980px) {
            .standard-template .std-news-layout-classic_list .std-post-card--has-image,
            .standard-template .std-post-card--has-image.std-post-card--classic { grid-template-columns: 1fr !important; }
            .standard-template .std-news-layout-classic_list .std-post-card--has-image .std-post-media,
            .standard-template .std-post-card--has-image.std-post-card--classic .std-post-media { min-height: 190px; aspect-ratio: 16 / 9; }
        }
        @supports not (overflow: clip) { body.standard-template { overflow-x: hidden; } }
    </style>

    <!-- ENIX 2.3.46n16 CSS-FIRST: CSS ссылки перенесены в верх head. -->

    <?php if (!empty($custom_css)): ?>
    <style><?= $custom_css ?></style>
    <?php endif; ?>


    <style id="enix-public-spacing-modes">
      body.public-spacing-spacious .container { width:calc(100% - 48px) !important; max-width:1440px; margin-left:auto !important; margin-right:auto !important; padding-left:24px !important; padding-right:24px !important; }
      body.public-spacing-compact .container { width:calc(100% - 16px) !important; max-width:none; margin-left:auto !important; margin-right:auto !important; padding-left:8px !important; padding-right:8px !important; }
      body.public-spacing-edge .container { width:100% !important; max-width:none !important; margin-left:0 !important; margin-right:0 !important; padding-left:8px !important; padding-right:8px !important; }
      body.public-spacing-edge :is(.page-shell,.site-shell,.main-shell,.layout-shell) { max-width:none !important; margin-left:0 !important; margin-right:0 !important; }
      @media (max-width:760px) { body.public-spacing-spacious .container { width:calc(100% - 24px) !important; padding-left:12px !important; padding-right:12px !important; } }
    </style>

    <style id="enix-mobile-layout-modes">
    @media (max-width: 992px) {
      body.public-mobile-layout-compact-desktop .container { width:100% !important; max-width:100% !important; padding-left:10px !important; padding-right:10px !important; }
      body.public-mobile-layout-compact-desktop :is(.grid,.cards-grid,.news-grid,.posts-grid,.content-grid,.footer-grid) { grid-template-columns:repeat(2,minmax(0,1fr)) !important; gap:8px !important; }
      body.public-mobile-layout-compact-desktop :is(.main-layout,.content-sidebar,.page-grid) { display:grid !important; grid-template-columns:minmax(0,2fr) minmax(160px,1fr) !important; gap:10px !important; }
      body.public-mobile-layout-compact-desktop img, body.public-mobile-layout-compact-desktop video, body.public-mobile-layout-compact-desktop iframe { max-width:100% !important; height:auto; }
    }
    </style>

</head>

<?php
$enixMobileLayoutMode = strtolower(trim((string)($config['mobile_layout_mode'] ?? 'adaptive')));
if (!in_array($enixMobileLayoutMode, ['adaptive', 'desktop_parity', 'compact_desktop'], true)) {
    $enixMobileLayoutMode = 'adaptive';
}
$enixIsMobileDevice = function_exists('is_mobile') && is_mobile();
$enixMobileLayoutClass = $enixIsMobileDevice ? ' public-mobile-layout-' . str_replace('_', '-', $enixMobileLayoutMode) : '';
$enixSiteZoomPercent = (string)($config['site_zoom_percent'] ?? '100');
$enixSiteSpacingMode = strtolower((string)($config['site_spacing_mode'] ?? 'compact'));
if (!in_array($enixSiteSpacingMode, ['spacious', 'compact', 'edge'], true)) { $enixSiteSpacingMode = 'compact'; }
if (!in_array($enixSiteZoomPercent, ['60', '70', '80', '85', '90', '100'], true)) {
    $enixSiteZoomPercent = '100';
}
$composerHeader = (array)($layoutComposerShell['header'] ?? []);
$composerMainShell = (array)($layoutComposerShell['main'] ?? []);
$composerFooter = (array)($layoutComposerShell['footer'] ?? []);
$layoutComposerShellManaged = $layoutComposerActive
    || (($composerHeader['mode'] ?? 'classic') === 'composer')
    || (($composerFooter['mode'] ?? 'classic') === 'composer');
$composerMainWidth = in_array((string)($composerMainShell['width'] ?? 'boxed'), ['boxed', 'wide', 'full'], true) ? (string)$composerMainShell['width'] : 'boxed';
$composerBodyClass = $layoutComposerShellManaged ? ' enix-layout-composer enix-composer-main-width-' . $composerMainWidth : '';
if ($layoutComposerActive) {
    $composerBodyClass .= ' enix-main-composer';
}
$homeCornerStyle = strtolower(trim((string)($config['home_corner_style'] ?? 'theme')));
if (!in_array($homeCornerStyle, ['theme', 'soft', 'strict'], true)) { $homeCornerStyle = 'theme'; }
$homeAppearanceClass = $layoutContext === 'home' ? ' enix-home-corners-' . $homeCornerStyle : '';
$composerStyleVars = sprintf(
    '--enix-composer-main-gap:%dpx;--enix-composer-max-width:%dpx;--enix-composer-main-padding-y:%dpx;--enix-composer-header-min-height:%dpx;--enix-composer-header-padding-y:%dpx;--enix-composer-footer-min-height:%dpx;--enix-composer-footer-gap:%dpx;--enix-composer-footer-padding-y:%dpx;',
    max(0, min(80, (int)($composerMainShell['gap'] ?? 24))),
    max(760, min(1920, (int)($composerMainShell['max_width'] ?? 1240))),
    max(0, min(120, (int)($composerMainShell['padding_y'] ?? 24))),
    max(44, min(420, max((int)($composerHeader['min_height'] ?? 72), ((int)($composerHeader['rows'] ?? 1)) * 52))),
    max(0, min(96, (int)($composerHeader['padding_y'] ?? 12))),
    max(0, min(640, (int)($composerFooter['min_height'] ?? 0))),
    max(0, min(80, (int)($composerFooter['gap'] ?? 24))),
    max(0, min(140, (int)($composerFooter['padding_y'] ?? 28)))
);
$headerShellClasses = [];
if (($composerHeader['mode'] ?? 'classic') === 'composer') {
    $headerShellClasses[] = 'enix-shell-header-composer';
    $headerShellClasses[] = 'enix-shell-header-' . preg_replace('/[^a-z]/', '', (string)($composerHeader['height'] ?? 'normal'));
    $headerShellClasses[] = 'enix-shell-width-' . preg_replace('/[^a-z]/', '', (string)($composerHeader['width'] ?? 'boxed'));
    if (!empty($composerHeader['sticky'])) { $headerShellClasses[] = 'enix-shell-header-sticky'; }
}
?>
<body style="zoom:<?= (int)$enixSiteZoomPercent ?>%;<?= htmlspecialchars($composerStyleVars, ENT_QUOTES, 'UTF-8') ?>" data-enix-site-zoom="<?= (int)$enixSiteZoomPercent ?>" class="theme-<?= htmlspecialchars($enixTemplateId, ENT_QUOTES, 'UTF-8') ?> standard-template standard-template-<?= htmlspecialchars($enixTemplateId, ENT_QUOTES, 'UTF-8') ?> <?= $isAuthPage ? 'is-auth-page' : '' ?><?= htmlspecialchars($enixMobileLayoutClass, ENT_QUOTES, 'UTF-8') ?> public-spacing-<?= htmlspecialchars($enixSiteSpacingMode, ENT_QUOTES, 'UTF-8') ?><?= htmlspecialchars($homeAppearanceClass, ENT_QUOTES, 'UTF-8') ?><?= htmlspecialchars($composerBodyClass, ENT_QUOTES, 'UTF-8') ?>">
    <header class="header <?= htmlspecialchars(implode(' ', $headerShellClasses), ENT_QUOTES, 'UTF-8') ?>">
        <div class="header-top">
            <div class="container">
                <a href="<?= htmlspecialchars($siteUrlFor('')) ?>" class="logo">
                    <img src="<?= htmlspecialchars($brandLogo) ?>" alt="Enix Platform" class="logo-mark">
                    <span><?= htmlspecialchars($config['site_title'] ?? 'Enix Platform') ?></span>
                </a>

                <form class="search-form" action="<?= htmlspecialchars($siteUrlFor('search')) ?>" method="get">
                    <input type="text" name="q" placeholder="Поиск по сайту">
                    <button type="submit" aria-label="Поиск по сайту">?</button>
                </form>

                <div class="header-actions">
                    <?php if (!empty($user)): ?>
                        <div class="user-dropdown" id="site-user-dropdown">
                            <button type="button" class="user-dropdown-toggle">
                                <span class="user-dropdown-avatar">
                                    <?php if ($currentUserAvatar !== ''): ?>
                                    <img src="<?= htmlspecialchars($currentUserAvatar) ?>" alt="">
                                    <?php else: ?>
                                    <?= htmlspecialchars($currentUserInitial) ?>
                                    <?php endif; ?>
                                </span>
                                <?= htmlspecialchars($currentUserName) ?>
                            </button>
                            <div class="user-dropdown-menu">
                                <a href="<?= htmlspecialchars($siteUrlFor('profile')) ?>">Карточка пользователя</a>
                                <?php if ($currentUserCanPublish): ?>
                                <a href="<?= htmlspecialchars($siteUrlFor('admin/?page=posts&action=create')) ?>">Создать новую статью</a>
                                <?php endif; ?>
                                <a href="<?= htmlspecialchars($siteUrlFor('login')) ?>?switch=1">Сменить пользователя</a>
                                <a href="<?= htmlspecialchars($siteUrlFor('logout')) ?>">Выход из системы</a>
                            </div>
                        </div>
                    <?php else: ?>
                        <a class="auth-link auth-link-primary" href="<?= htmlspecialchars($siteUrlFor('login')) ?>">Вход</a>
                        <a class="auth-link auth-link-secondary" href="<?= htmlspecialchars($siteUrlFor('register')) ?>">Регистрация</a>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <?php if ($showCategoryTilesRow): ?>
        <div class="category-tiles-row">
            <div class="container">
                <div class="category-tiles-grid" style="--category-tile-count: <?= max(1, $categoryTilesTotal) ?>;">
                    <?php if (!empty($manualTiles)): ?>
                    <?php foreach ($manualTiles as $tile): ?>
                    <a class="category-tile <?= !empty($tile['active']) ? 'is-active' : '' ?>" href="<?= htmlspecialchars((string)($tile['url'] ?? '#')) ?>">
                        <span><?= htmlspecialchars((string)($tile['label'] ?? 'Раздел')) ?></span>
                        <small><?= htmlspecialchars((string)($tile['caption'] ?? '')) ?></small>
                    </a>
                    <?php endforeach; ?>
                    <?php else: ?>
                    <a class="category-tile" href="<?= htmlspecialchars($siteUrlFor('')) ?>">
                        <span>Главная</span>
                        <small><?= $homePostsTotal ?> материалов</small>
                    </a>
                    <?php if ($forumEnabled): ?>
                    <a class="category-tile <?= $currentPage === 'forum' ? 'is-active' : '' ?>" href="<?= htmlspecialchars($siteUrlFor('forum')) ?>">
                        <span>Форум</span>
                        <small>Сообщество и обсуждения</small>
                    </a>
                    <?php endif; ?>
                    <?php if ($marketplaceEnabled): ?>
                    <a class="category-tile <?= $currentPage === 'marketplace' ? 'is-active' : '' ?>" href="<?= htmlspecialchars($siteUrlFor('marketplace')) ?>">
                        <span>Маркетплейс</span>
                        <small>Каталог товаров</small>
                    </a>
                    <?php endif; ?>
                    <?php foreach ($categoryTiles as $cat): ?>
                    <?php
                        $catName = trim((string)($cat['name'] ?? 'Раздел'));
                        $catSlug = (string)($cat['slug'] ?? '');
                        $catCount = (int)($cat['posts_count'] ?? $cat['post_count'] ?? 0);
                    ?>
                    <a class="category-tile" href="<?= htmlspecialchars(category_url($catSlug)) ?>">
                        <span><?= htmlspecialchars($catName !== '' ? $catName : 'Раздел') ?></span>
                        <small><?= $catCount ?> материалов</small>
                    </a>
                    <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        <?php endif; ?>
    </header>

    <main class="main">
        <?php if ($layoutComposerActive && is_array($layoutComposerComposition)): ?>
        <div class="enix-composer-main" data-layout-context="<?= htmlspecialchars($layoutContext, ENT_QUOTES, 'UTF-8') ?>">
            <?php foreach ((array)($layoutComposerComposition['sections'] ?? []) as $section): ?>
            <?php
                $sectionWidth = in_array((string)($section['width'] ?? 'boxed'), ['boxed', 'wide', 'full'], true) ? (string)$section['width'] : 'boxed';
                $sectionClass = trim((string)($section['css_class'] ?? ''));
                $sectionStyle = sprintf(
                    '--enix-section-padding-y:%dpx;--enix-section-min-height:%dpx;',
                    max(0, min(140, (int)($section['padding_y'] ?? 16))),
                    max(0, min(1600, (int)($section['min_height'] ?? 0)))
                );
            ?>
            <section class="enix-composer-section enix-composer-section--<?= htmlspecialchars($sectionWidth, ENT_QUOTES, 'UTF-8') ?> <?= htmlspecialchars($sectionClass, ENT_QUOTES, 'UTF-8') ?>" style="<?= htmlspecialchars($sectionStyle, ENT_QUOTES, 'UTF-8') ?>" data-section="<?= htmlspecialchars((string)($section['id'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                <div class="enix-composer-container">
                    <?php foreach ((array)($section['rows'] ?? []) as $row): ?>
                    <?php
                        $rowAlign = in_array((string)($row['align'] ?? 'stretch'), ['stretch', 'start', 'center', 'end'], true) ? (string)$row['align'] : 'stretch';
                        $rowColumns = array_values(array_filter((array)($row['columns'] ?? []), static fn($item): bool => is_array($item)));
                        $desktopSpace = is_array($row['desktop_space'] ?? null) ? (array)$row['desktop_space'] : [];
                        $desktopBefore = max(0, min(1000, (int)($desktopSpace['before'] ?? 0)));
                        $desktopAfter = max(0, min(1000, (int)($desktopSpace['after'] ?? 0)));
                        $desktopTracks = [];
                        if ($desktopBefore > 0) {
                            $desktopTracks[] = 'minmax(0,' . $desktopBefore . 'fr)';
                        }
                        foreach ($rowColumns as $trackColumn) {
                            $trackBasis = max(20, min(1000, (int)($trackColumn['basis']['desktop'] ?? 0)));
                            if ($trackBasis <= 20 && empty($trackColumn['basis']['desktop'])) {
                                $trackBasis = max(20, (int)round((max(1, min(12, (int)($trackColumn['span']['desktop'] ?? 12))) / 12) * 1000));
                            }
                            $desktopTracks[] = 'minmax(0,' . $trackBasis . 'fr)';
                        }
                        if ($desktopAfter > 0) {
                            $desktopTracks[] = 'minmax(0,' . $desktopAfter . 'fr)';
                        }
                        if (empty($desktopTracks)) {
                            $desktopTracks[] = 'minmax(0,1fr)';
                        }
                        $rowStyle = sprintf(
                            '--enix-row-gap:%dpx;--enix-row-align:%s;--enix-row-template-desktop:%s;',
                            max(0, min(80, (int)($row['gap'] ?? 20))),
                            $rowAlign,
                            implode(' ', $desktopTracks)
                        );
                    ?>
                    <div class="enix-composer-row" style="<?= htmlspecialchars($rowStyle, ENT_QUOTES, 'UTF-8') ?>" data-row="<?= htmlspecialchars((string)($row['id'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                        <?php if ($desktopBefore > 0): ?><div class="enix-composer-free-space enix-composer-free-space--before" aria-hidden="true"></div><?php endif; ?>
                        <?php foreach ($rowColumns as $column): ?>
                        <?php
                            $columnBlocks = (array)($column['blocks'] ?? []);
                            $semanticHomeBlocks = ['{home_hero}', '{home_pinned}', '{home_quick_topics}', '{home_news}', '{home_categories}'];
                            $contentSlotBlocks = array_merge(['{content}'], $semanticHomeBlocks, $allContextContentTokens);
                            $isContentColumn = !empty(array_intersect($contentSlotBlocks, $columnBlocks));
                            $columnAlign = in_array((string)($column['align'] ?? 'stretch'), ['stretch', 'start', 'center', 'end'], true) ? (string)$column['align'] : 'stretch';
                            $desktopBasis = max(20, min(1000, (int)($column['basis']['desktop'] ?? 0)));
                            $desktopSpan = max(1, min(12, (int)($column['span']['desktop'] ?? 12)));
                            if ($desktopBasis <= 20 && empty($column['basis']['desktop'])) {
                                $desktopBasis = max(20, (int)round(($desktopSpan / 12) * 1000));
                            }
                            $columnStyle = sprintf(
                                '--enix-basis-desktop:%d;--enix-span-desktop:%d;--enix-span-tablet:%d;--enix-span-mobile:%d;--enix-column-min-height:%dpx;--enix-column-align:%s;',
                                $desktopBasis,
                                $desktopSpan,
                                max(1, min(12, (int)($column['span']['tablet'] ?? 12))),
                                max(1, min(12, (int)($column['span']['mobile'] ?? 12))),
                                max(0, min(1200, (int)($column['min_height'] ?? 0))),
                                $columnAlign
                            );
                            $tokenWidth = $desktopBasis >= 650 ? '3fr' : ($desktopBasis >= 400 ? '2fr' : '1fr');
                            $columnTag = $isContentColumn ? 'div' : 'aside';
                        ?>
                        <<?= $columnTag ?> class="enix-composer-column <?= $isContentColumn ? 'content layout-column layout-column-main' : 'sidebar layout-column' ?>" style="<?= htmlspecialchars($columnStyle, ENT_QUOTES, 'UTF-8') ?>" data-column="<?= htmlspecialchars((string)($column['id'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" data-enix-span-desktop="<?= $desktopSpan ?>" data-enix-basis-desktop="<?= $desktopBasis ?>">
                            <?php foreach ($columnBlocks as $token): ?>
                                <?php $isExactContextContent = $token === '{content}' || ($layoutContextContentToken !== '' && $token === $layoutContextContentToken); ?>
                                <?php if ($isExactContextContent): ?>
                                    <?php if (!empty($breadcrumbs) && is_array($breadcrumbs)): ?>
                                    <nav class="breadcrumbs" aria-label="Хлебные крошки">
                                        <?php
                                        $separator = trim((string)($config['speedbar_separator'] ?? '›'));
                                        $separator = $separator !== '' ? html_entity_decode($separator, ENT_QUOTES | ENT_HTML5, 'UTF-8') : '›';
                                        $lastIndex = count($breadcrumbs) - 1;
                                        ?>
                                        <?php foreach ($breadcrumbs as $index => $crumb): ?>
                                            <?php if ($index > 0): ?><span><?= htmlspecialchars($separator) ?></span><?php endif; ?>
                                            <?php if (!empty($crumb['url']) && $index !== $lastIndex): ?>
                                                <a href="<?= htmlspecialchars((string)$crumb['url']) ?>"><?= htmlspecialchars((string)($crumb['title'] ?? '')) ?></a>
                                            <?php else: ?>
                                                <span><?= htmlspecialchars((string)($crumb['title'] ?? '')) ?></span>
                                            <?php endif; ?>
                                        <?php endforeach; ?>
                                    </nav>
                                    <?php endif; ?>
                                    <div class="enix-context-content enix-context-content--<?= htmlspecialchars($layoutContext, ENT_QUOTES, 'UTF-8') ?>" data-content-slot="<?= htmlspecialchars(trim((string)$token, '{}'), ENT_QUOTES, 'UTF-8') ?>">
                                        <?= $content ?? '' ?>
                                    </div>
                                <?php else: ?>
                                    <?= $renderLayoutToken((string)$token, [
                                        'config' => $config ?? [],
                                        'content_html' => $content ?? '',
                                        'layout_context' => $layoutContext,
                                        'categories' => $categories ?? [],
                                        'popular_posts' => $popular_posts ?? [],
                                        'tags' => $tags ?? [],
                                        'rss_widgets' => $rss_widgets ?? [],
                                        'sidebar_banner' => $sidebar_banner ?? '',
                                        'user' => $user ?? null,
                                        'marketplace_enabled' => $marketplaceEnabled,
                                        'forum_enabled' => $forumEnabled,
                                        'layout_column_width' => $tokenWidth,
                                    ]) ?>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </<?= $columnTag ?>>
                        <?php endforeach; ?>
                        <?php if ($desktopAfter > 0): ?><div class="enix-composer-free-space enix-composer-free-space--after" aria-hidden="true"></div><?php endif; ?>
                    </div>
                    <?php endforeach; ?>
                </div>
            </section>
            <?php endforeach; ?>
        </div>
        <?php elseif ($isStandalonePage): ?>
        <div class="container layout-grid layout-grid--module <?= $isAuthPage ? 'layout-grid--auth' : '' ?>" style="--layout-columns: minmax(0, 1fr);">
            <div class="content layout-column layout-column-main layout-column-module <?= $isAuthPage ? 'layout-column-auth' : '' ?>" data-column="module-main">
                <?php if (!empty($breadcrumbs) && is_array($breadcrumbs)): ?>
                <nav class="breadcrumbs" aria-label="Хлебные крошки">
                    <?php
                    $separator = trim((string)($config['speedbar_separator'] ?? '›'));
                    $separator = $separator !== '' ? html_entity_decode($separator, ENT_QUOTES | ENT_HTML5, 'UTF-8') : '›';
                    $lastIndex = count($breadcrumbs) - 1;
                    ?>
                    <?php foreach ($breadcrumbs as $index => $crumb): ?>
                        <?php if ($index > 0): ?><span><?= htmlspecialchars($separator) ?></span><?php endif; ?>
                        <?php if (!empty($crumb['url']) && $index !== $lastIndex): ?>
                            <a href="<?= htmlspecialchars((string)$crumb['url']) ?>"><?= htmlspecialchars((string)($crumb['title'] ?? '')) ?></a>
                        <?php else: ?>
                            <span><?= htmlspecialchars((string)($crumb['title'] ?? '')) ?></span>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </nav>
                <?php endif; ?>
                <?= $content ?? '' ?>
            </div>
        </div>
        <?php else: ?>
        <div class="container layout-grid" style="--layout-columns: <?= htmlspecialchars($layoutColumnsCss) ?>;">
            <?php foreach ($layoutColumns as $column): ?>
            <?php
                $columnBlocks = (array)($column['blocks'] ?? []);
                $columnId = htmlspecialchars((string)($column['id'] ?? 'column'));
                $isContentColumn = in_array('{content}', $columnBlocks, true);
            ?>

            <?php if ($isContentColumn): ?>
            <div class="content layout-column layout-column-main" data-column="<?= $columnId ?>">
                <?php if (!empty($breadcrumbs) && is_array($breadcrumbs)): ?>
                <nav class="breadcrumbs" aria-label="Хлебные крошки">
                    <?php
                    $separator = trim((string)($config['speedbar_separator'] ?? '›'));
                    $separator = $separator !== '' ? html_entity_decode($separator, ENT_QUOTES | ENT_HTML5, 'UTF-8') : '›';
                    $lastIndex = count($breadcrumbs) - 1;
                    ?>
                    <?php foreach ($breadcrumbs as $index => $crumb): ?>
                        <?php if ($index > 0): ?><span><?= htmlspecialchars($separator) ?></span><?php endif; ?>
                        <?php if (!empty($crumb['url']) && $index !== $lastIndex): ?>
                        <a href="<?= htmlspecialchars((string)$crumb['url']) ?>"><?= htmlspecialchars((string)($crumb['title'] ?? '')) ?></a>
                        <?php else: ?>
                        <span><?= htmlspecialchars((string)($crumb['title'] ?? '')) ?></span>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </nav>
                <?php endif; ?>
                <?= $content ?? '' ?>
                <?php foreach ($columnBlocks as $token): ?>
                    <?php if ($token === '{content}') { continue; } ?>
                    <?= $renderLayoutToken((string)$token, [
                        'config' => $config ?? [],
                        'content_html' => $content ?? '',
                        'layout_context' => $layoutContext,
                        'categories' => $categories ?? [],
                        'popular_posts' => $popular_posts ?? [],
                        'tags' => $tags ?? [],
                        'rss_widgets' => $rss_widgets ?? [],
                        'sidebar_banner' => $sidebar_banner ?? '',
                        'user' => $user ?? null,
                        'marketplace_enabled' => $marketplaceEnabled,
                        'forum_enabled' => $forumEnabled,
                        'layout_column_width' => (string)($column['width'] ?? '1fr')
                    ]) ?>
                <?php endforeach; ?>
            </div>
            <?php else: ?>
            <aside class="sidebar layout-column" data-column="<?= $columnId ?>">
                <?php foreach ($columnBlocks as $token): ?>
                    <?= $renderLayoutToken((string)$token, [
                        'config' => $config ?? [],
                        'content_html' => $content ?? '',
                        'layout_context' => $layoutContext,
                        'categories' => $categories ?? [],
                        'popular_posts' => $popular_posts ?? [],
                        'tags' => $tags ?? [],
                        'rss_widgets' => $rss_widgets ?? [],
                        'sidebar_banner' => $sidebar_banner ?? '',
                        'user' => $user ?? null,
                        'marketplace_enabled' => $marketplaceEnabled,
                        'forum_enabled' => $forumEnabled,
                        'layout_column_width' => (string)($column['width'] ?? '1fr')
                    ]) ?>
                <?php endforeach; ?>
            </aside>
            <?php endif; ?>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </main>
    <!-- Enix Platform shared generator footer: content stays in Footer Generator, geometry comes from Layout Composition Engine. -->
    <?php
    $footerShellClasses = [];
    if (($composerFooter['mode'] ?? 'classic') === 'composer') {
        $footerShellClasses[] = 'enix-shell-footer-composer';
        $footerShellClasses[] = 'enix-shell-footer-' . preg_replace('/[^a-z]/', '', (string)($composerFooter['height'] ?? 'normal'));
        $footerShellClasses[] = 'enix-shell-width-' . preg_replace('/[^a-z]/', '', (string)($composerFooter['width'] ?? 'boxed'));
    }
    $footerColumnCount = (string)($composerFooter['columns'] ?? 'auto');
    if (!in_array($footerColumnCount, ['auto', '1', '2', '3', '4', '5', '6', '8'], true)) { $footerColumnCount = 'auto'; }
    ?>
    <footer class="footer <?= htmlspecialchars(implode(' ', $footerShellClasses), ENT_QUOTES, 'UTF-8') ?>" data-enix-footer-columns="<?= htmlspecialchars($footerColumnCount, ENT_QUOTES, 'UTF-8') ?>">
        <div class="container">
            <div class="footer-seal" aria-hidden="true"></div>
            <div class="footer-main">
                <div class="footer-brand">
                    <div class="footer-brand-logo" aria-hidden="true"></div>
                    <strong class="footer-brand-title">ENIX<span>CMS</span></strong>
                    <p class="footer-brand-kicker">Строгий редакционный шаблон</p>
                    <p class="footer-brand-text">Универсальная синяя тема для публикаций, страниц, категорий и модулей Enix Platform.</p>
                    <div class="footer-socials" aria-label="Социальные ссылки">
                        <a href="<?= htmlspecialchars($siteUrlFor('/page/contacts'), ENT_QUOTES, 'UTF-8') ?>" aria-label="Telegram">✈</a>
                        <a href="<?= htmlspecialchars($siteUrlFor('/forum'), ENT_QUOTES, 'UTF-8') ?>" aria-label="Сообщество">●</a>
                        <a href="<?= htmlspecialchars($siteUrlFor('/page/contacts'), ENT_QUOTES, 'UTF-8') ?>" aria-label="LinkedIn">in</a>
                    </div>
                </div>
                <div class="footer-grid">
                <?php
                // Load all active footer sections from database. Each DB row is one separate footer column.
                $footerSections = [];
                try {
                    global $app;
                    if (isset($app) && method_exists($app, 'getDatabase')) {
                        $footerSections = $app->getDatabase()->findAll('footer_sections', ['is_active' => 1], ['order' => 'position ASC, id ASC']);
                    }
                } catch (Throwable $e) {
                    $footerSections = [];
                }

                
                if (false && empty($footerSections)) {
                    try {
                        global $app;
                        if (isset($app) && method_exists($app, 'getDatabase')) {
                            $db = $app->getDatabase();
                            
                            // Проверяем все секции без фильтра
                            $allSections = $db->findAll('footer_sections', [], []);
                            
                            if (!empty($allSections)) {
                                foreach ($allSections as $sec) {
                                }
                            }
                        } else {
                        }
                    } catch (Throwable $dbErr) {
                    }
                }

                $normalizeFooterUrl = static function (string $href): string {
                    $href = trim($href);
                    if ($href === '') {
                        return '#';
                    }
                    if (preg_match('#^(https?:)?//#i', $href) || preg_match('#^(mailto:|tel:)#i', $href) || str_starts_with($href, '#')) {
                        return $href;
                    }
                    return function_exists('url') ? url($href) : ('/' . ltrim($href, '/'));
                };

                $footerPageExcerpt = static function (array $item) use ($config): string {
                    $slug = trim((string)($item['page_slug'] ?? ''));
                    if ($slug === '') {
                        return '';
                    }

                    try {
                        global $app;
                        if (!isset($app) || !method_exists($app, 'getDatabase')) {
                            return '';
                        }
                        $page = $app->getDatabase()->findOne('pages', ['slug' => $slug, 'status' => 'published']);
                        if (!$page) {
                            return '';
                        }
                        $text = trim(strip_tags((string)($page['meta_description'] ?? '')));
                        if ($text === '') {
                            $text = trim(strip_tags((string)($page['content'] ?? '')));
                        }
                        if (function_exists('mb_strimwidth')) {
                            return mb_strimwidth($text, 0, 180, '...', 'UTF-8');
                        }
                        return strlen($text) > 180 ? substr($text, 0, 177) . '...' : $text;
                    } catch (Throwable $e) {
                        return '';
                    }
                };

                foreach ($footerSections as $section):
                    // Position is an open-ended sort order. Classic templates keep their
                    // historical right-to-left flex flow; composer geometry can place the
                    // same sections into 1–8 responsive columns without rewriting content.
                    $sectionPosition = max(0, (int)($section['position'] ?? 0));
                    $sectionTitle = (string)($section['title'] ?? '');
                    $sectionType = (string)($section['content_type'] ?? 'text');
                    $sectionConfig = (string)($section['config'] ?? '[]');

                    // Extract style parameters
                    $fontSize = htmlspecialchars((string)($section['font_size'] ?? '14px'), ENT_QUOTES, 'UTF-8');
                    $paddingV = htmlspecialchars((string)($section['padding_vertical'] ?? '8px'), ENT_QUOTES, 'UTF-8');
                    $paddingH = htmlspecialchars((string)($section['padding_horizontal'] ?? '0px'), ENT_QUOTES, 'UTF-8');
                    $lineHeight = htmlspecialchars((string)($section['line_height'] ?? '1.6'), ENT_QUOTES, 'UTF-8');
                    $textColor = htmlspecialchars((string)($section['text_color'] ?? '#333333'), ENT_QUOTES, 'UTF-8');
                    $linkColor = htmlspecialchars((string)($section['link_color'] ?? '#0066cc'), ENT_QUOTES, 'UTF-8');
                    
                    // Build style string
                    $sectionStyle = sprintf(
                        'font-size: %s; padding: %s %s; line-height: %s; color: %s;',
                        $fontSize,
                        $paddingV,
                        $paddingH,
                        $lineHeight,
                        $textColor
                    );

                    $configData = json_decode($sectionConfig, true);
                    if (!is_array($configData)) {
                        $configData = [];
                    }
                    if (!empty($configData) && !isset($configData[0])) {
                        $configData = [$configData];
                    }
                ?>
                <div class="footer-section footer-section-<?= htmlspecialchars((string)($section['key'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" data-footer-position="<?= $sectionPosition ?>" style="<?= $sectionStyle ?>">
                    <?php if ($sectionTitle !== ''): ?>
                    <h4><?= htmlspecialchars($sectionTitle, ENT_QUOTES, 'UTF-8') ?></h4>
                    <?php endif; ?>

                    <?php if ($sectionType === 'links'): ?>
                        <?php if (!empty($configData)): ?>
                        <ul style="color: <?= $linkColor ?>;">
                            <?php foreach ($configData as $item): ?>
                                <?php
                                $itemTitle = trim((string)($item['title'] ?? ''));
                                $itemUrl = trim((string)($item['url'] ?? ''));
                                ?>
                                <?php if ($itemTitle !== ''): ?>
                                <li><a href="<?= htmlspecialchars($normalizeFooterUrl($itemUrl), ENT_QUOTES, 'UTF-8') ?>" style="color: <?= $linkColor ?>;"><?= htmlspecialchars($itemTitle, ENT_QUOTES, 'UTF-8') ?></a></li>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </ul>
                        <?php endif; ?>
                    <?php elseif ($sectionType === 'text'): ?>
                        <?php
                        $text = trim((string)($configData[0]['text'] ?? ''));
                        if ($text === '') {
                            $text = $footerPageExcerpt((array)($configData[0] ?? []));
                        }
                        ?>
                        <?php if ($text !== ''): ?>
                        <p><?= nl2br(htmlspecialchars($text, ENT_QUOTES, 'UTF-8')) ?></p>
                        <?php endif; ?>
                    <?php elseif ($sectionType === 'custom'): ?>
                        <?php if (!empty($configData[0]['html'])): ?>
                        <?= (string)$configData[0]['html'] ?>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
                <?php endforeach; ?>
                </div>
            </div>
            <div class="footer-bottom">
                <?php if (function_exists('support_center_enabled') && support_center_enabled()): ?>
                <div class="enix-support-widget <?= (!array_key_exists('operators_online', (array)($config['support_center'] ?? [])) || !empty($config['support_center']['operators_online'])) ? 'is-online' : 'is-offline' ?>" data-enix-support-widget data-api="<?= e($siteUrlFor('api/support')) ?>" data-poll="<?= (int)($config['support_center']['poll_interval_ms'] ?? 4000) ?>">
                  <div class="enix-support-panel" data-support-panel aria-hidden="true">
                    <div class="enix-support-header">
                      <span class="enix-support-header-icon" aria-hidden="true"><svg viewBox="0 0 32 32" fill="none"><path d="M8 14a8 8 0 0 1 16 0v8" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"/><rect x="5" y="14" width="5" height="8" rx="2.5" fill="currentColor"/><rect x="22" y="14" width="5" height="8" rx="2.5" fill="currentColor"/><path d="M24 22c0 3-2.5 4-6 4" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"/><circle cx="16" cy="26" r="1.6" fill="currentColor"/></svg></span>
                      <span class="enix-support-heading"><b><?= e((string)($config['support_center']['title'] ?? 'Поддержка')) ?></b><span data-support-status-text><?= (!array_key_exists('operators_online', (array)($config['support_center'] ?? [])) || !empty($config['support_center']['operators_online'])) ? 'Мы онлайн и готовы помочь' : e(trim((string)($config['support_center']['offline_text'] ?? '')) !== '' ? (string)$config['support_center']['offline_text'] : 'Сейчас мы офлайн. Оставьте сообщение — ответим позже.') ?></span></span>
                    </div>
                    <div class="enix-support-screen" data-support-screen data-support-start>
                      <p class="enix-support-intro"><strong>Расскажите, чем мы можем помочь?</strong><span>Заполните контакты и задайте вопрос. Ответ появится в этом чате.</span></p>
                      <form class="enix-support-start-form" data-support-start-form>
                        <input name="website" class="enix-support-honeypot" tabindex="-1" autocomplete="off">
                        <div class="enix-support-contact-grid">
                          <label class="enix-support-field"><span>Имя <em>*</em></span><input name="name" required maxlength="190" autocomplete="name" placeholder="Ваше имя"></label>
                          <label class="enix-support-field"><span>Email <em>*</em></span><input name="email" required maxlength="190" type="email" autocomplete="email" placeholder="you@example.com"></label>
                        </div>
                        <label class="enix-support-field"><span>Телефон <small class="enix-support-optional">необязательно</small></span><input name="phone" maxlength="64" autocomplete="tel" placeholder="+7 ..."></label>
                        <label class="enix-support-field enix-support-question"><span>Ваш вопрос <em>*</em></span><textarea name="message" data-support-start-message required maxlength="1000" placeholder="Опишите вопрос подробнее..."></textarea><small class="enix-support-counter" data-support-message-counter>0/1000</small></label>
                        <input type="hidden" name="entry_url" value="<?= e((string)($current_url ?? '')) ?>">
                        <span class="enix-support-error" data-support-error></span>
                        <div class="enix-support-start-actions"><small class="enix-support-submit-hint">После отправки откроется чат · Ctrl + Enter</small><button class="enix-support-button enix-support-start-submit" type="submit"><span>Начать диалог</span><svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M21 3 9.7 14.3M21 3l-7.2 18-4.1-6.7L3 10.2 21 3Z" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/></svg></button></div>
                      </form>
                    </div>
                    <div class="enix-support-screen enix-support-chat-screen" data-support-screen data-support-chat hidden>
                      <div class="enix-support-divider">Чат с поддержкой</div>
                      <div class="enix-support-messages" data-support-messages></div>
                      <div class="enix-support-chat-bottom">
                        <div class="enix-support-chat-tools"><span class="enix-support-error" data-support-chat-error></span><button class="enix-support-finish" type="button" data-support-finish>Завершить диалог</button></div>
                        <div class="enix-support-selected-files" data-support-selected-files hidden></div>
                        <form class="enix-support-chat-composer" data-support-send-form>
                          <input class="enix-support-file-input" type="file" data-support-file-input accept="image/jpeg,image/png,image/webp" multiple hidden>
                          <button class="enix-support-attach-button" type="button" data-support-attach aria-label="Прикрепить скриншот" title="Прикрепить скриншот JPG, PNG или WEBP до 5 МБ"><svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="m8.5 12.8 6.9-6.9a3 3 0 0 1 4.2 4.2l-8.4 8.4a5 5 0 1 1-7.1-7.1l8.5-8.5" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg></button>
                          <textarea data-support-input maxlength="4000" rows="1" placeholder="Введите сообщение..."></textarea>
                          <button class="enix-support-send-button" type="submit" aria-label="Отправить"><svg viewBox="0 0 24 24" fill="none"><path d="M21 3 9.7 14.3M21 3l-7.2 18-4.1-6.7L3 10.2 21 3Z" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/></svg></button>
                        </form>
                      </div>
                    </div>
                  </div>
                  <div class="enix-support-lightbox" data-support-lightbox hidden><button type="button" data-support-lightbox-close aria-label="Закрыть изображение">×</button><span class="enix-support-lightbox-stage" data-support-lightbox-stage><img data-support-lightbox-image alt="Скриншот из чата" title="Нажмите на изображение, чтобы переключить исходный размер"></span></div>
                  <button class="enix-support-toggle" type="button" data-support-toggle aria-label="Открыть чат поддержки" title="Поддержка"><span class="enix-support-status-dot" data-support-status-dot aria-hidden="true"></span><span class="enix-support-toggle-label"><?= e((string)($config['support_center']['button_text'] ?? 'Написать нам')) ?></span></button>
                </div>
                <?php endif; ?>
                <div class="footer-bottom-inner">
                    <p class="footer-copy">&copy; <?= date('Y') ?> <?= htmlspecialchars($config['site_title'] ?? 'Enix Platform') ?>. Работает на <a href="#">Enix Platform</a></p>
                    <?php if (!empty($footerMetricSlots) || !empty($metricButtons)): ?>
                    <div class="footer-metrics" aria-label="Метрики сайта">
                        <?php foreach ($footerMetricSlots as $metricSlot): ?>
                            <?php if (!empty($metricSlot['placeholder'])): ?>
                                <span class="metric-rect-btn metric-rect-placeholder"><?= htmlspecialchars((string)$metricSlot['label'], ENT_QUOTES, 'UTF-8') ?></span>
                            <?php else: ?>
                                <span class="footer-metric-code"><?= (string)$metricSlot['code'] ?></span>
                            <?php endif; ?>
                        <?php endforeach; ?>
                        <?php foreach ($metricButtons as $metricButton): ?>
                            <a class="metric-rect-btn" href="<?= htmlspecialchars($metricButton['url'], ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="nofollow noopener noreferrer"><?= htmlspecialchars($metricButton['text'], ENT_QUOTES, 'UTF-8') ?></a>
                        <?php endforeach; ?>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </footer>

    <?php
    $jqueryVersion = trim((string)($config['jquery_version'] ?? ''));
    if ($jqueryVersion !== ''):
    ?>
    <script src="https://code.jquery.com/jquery-<?= htmlspecialchars($jqueryVersion) ?>.min.js" crossorigin="anonymous"></script>
    <?php endif; ?>

    <?php if (!empty($config['image_gallery_mode'])): ?>
    <div class="enix-lightbox" id="enix-lightbox" data-dim="<?= !empty($config['image_dim_overlay']) ? '1' : '0' ?>">
        <button type="button" class="enix-lightbox-close" aria-label="Закрыть">×</button>
        <img src="" alt="Просмотр изображения" id="enix-lightbox-image">
    </div>
    <?php endif; ?>

    <div class="site-gallery-viewer" id="site-gallery-viewer" aria-hidden="true">
        <button type="button" class="site-gallery-back" aria-label="Назад к галерее" title="Назад к галерее">←</button>
        <div class="site-gallery-viewer-stage">
            <div class="site-gallery-viewer-image-wrapper">
                <img src="" alt="" id="site-gallery-viewer-image">
                <a href="#" class="site-gallery-download-btn" id="site-gallery-download-btn" download title="Скачать оригинал">↓</a>
            </div>
        </div>
        <div class="site-gallery-viewer-panel">
            <div class="site-gallery-viewer-meta">
                <span class="site-gallery-author-avatar" id="site-gallery-author-avatar"></span>
                <span class="site-gallery-author-text">
                    <strong id="site-gallery-viewer-author"></strong>
                    <span class="site-gallery-viewer-date" id="site-gallery-viewer-date">Фотография галереи</span>
                </span>
            </div>
            <div class="site-gallery-viewer-separator"></div>
            <div class="site-gallery-viewer-body">
                <div class="site-gallery-comment-box" id="site-gallery-viewer-description"></div>
                <div class="site-gallery-comments" id="site-gallery-comments"></div>
            </div>
            <form class="site-gallery-comment-form" id="site-gallery-comment-form">
                <textarea name="content" rows="1" placeholder="Написать комментарий..."></textarea>
            </form>
        </div>
    </div>

    <script>
        (function () {
            const dropdown = document.getElementById('site-user-dropdown');
            if (!dropdown) {
                return;
            }

            const headerActions = dropdown.closest('.header-actions');
            if (headerActions) {
                headerActions.classList.add('has-user-dropdown');
            }

            const toggle = dropdown.querySelector('.user-dropdown-toggle');
            const menu = dropdown.querySelector('.user-dropdown-menu');
            if (!toggle || !menu) {
                return;
            }

            let pinned = false;
            let closeTimer = null;

            const openMenu = function () {
                if (closeTimer) {
                    clearTimeout(closeTimer);
                }
                dropdown.classList.add('open');
            };

            const closeMenu = function () {
                if (closeTimer) {
                    clearTimeout(closeTimer);
                }
                dropdown.classList.remove('open');
            };

            const scheduleClose = function () {
                if (closeTimer) {
                    clearTimeout(closeTimer);
                }
                closeTimer = setTimeout(function () {
                    if (!pinned) {
                        dropdown.classList.remove('open');
                    }
                }, 220);
            };

            dropdown.addEventListener('mouseenter', openMenu);
            dropdown.addEventListener('mouseleave', scheduleClose);

            toggle.addEventListener('click', function (event) {
                event.preventDefault();
                event.stopPropagation();
                pinned = !pinned;
                if (pinned) {
                    openMenu();
                } else {
                    closeMenu();
                }
            });

            menu.querySelectorAll('a').forEach(function (link) {
                link.addEventListener('click', function () {
                    pinned = false;
                    closeMenu();
                });
            });

            document.addEventListener('click', function (event) {
                if (!event.target.closest('#site-user-dropdown')) {
                    pinned = false;
                    closeMenu();
                }
            });
        })();

        (function () {
            const lightbox = document.getElementById('enix-lightbox');
            if (!lightbox) {
                return;
            }

            const image = document.getElementById('enix-lightbox-image');
            const closeButton = lightbox.querySelector('.enix-lightbox-close');

            function closeLightbox() {
                lightbox.classList.remove('open');
                image.src = '';
            }

            document.addEventListener('click', function (event) {
                const trigger = event.target.closest('.post-inline-image-link[data-gallery]');
                if (trigger) {
                    event.preventDefault();
                    image.src = trigger.getAttribute('href') || '';
                    lightbox.classList.add('open');
                    return;
                }

                if (event.target === lightbox || event.target === closeButton) {
                    closeLightbox();
                }
            });

            document.addEventListener('keydown', function (event) {
                if (event.key === 'Escape') {
                    closeLightbox();
                }
            });
        })();

        (function () {
            const viewer = document.getElementById('site-gallery-viewer');
            if (!viewer) {
                return;
            }

            const image = document.getElementById('site-gallery-viewer-image');
            const author = document.getElementById('site-gallery-viewer-author');
            const date = document.getElementById('site-gallery-viewer-date');
            const avatar = document.getElementById('site-gallery-author-avatar');
            const description = document.getElementById('site-gallery-viewer-description');
            const downloadBtn = document.getElementById('site-gallery-download-btn');
            const commentsNode = document.getElementById('site-gallery-comments');
            const commentForm = document.getElementById('site-gallery-comment-form');
            const commentInput = commentForm ? commentForm.querySelector('textarea[name="content"]') : null;
            const close = viewer.querySelector('.site-gallery-back');
            const csrfToken = <?= json_encode((string)($csrf_token ?? ''), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
            let currentGalleryId = 0;

            function closeViewer() {
                viewer.classList.remove('open');
                viewer.setAttribute('aria-hidden', 'true');
                if (image) image.src = '';
                if (downloadBtn) downloadBtn.href = '#';
                currentGalleryId = 0;
            }

            function escapeText(value) {
                return String(value || '').replace(/[&<>"']/g, function (char) {
                    return ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;'})[char] || char;
                });
            }

            function renderComment(comment) {
                const avatarUrl = comment.author_avatar_url || '';
                const initial = comment.author_initial || (comment.author_name || 'Г').charAt(0);
                const avatarHtml = avatarUrl
                    ? '<span class="site-gallery-comment-avatar"><img src="' + escapeText(avatarUrl) + '" alt=""></span>'
                    : '<span class="site-gallery-comment-avatar">' + escapeText(initial) + '</span>';
                return '<article class="site-gallery-comment" data-comment-id="' + escapeText(comment.id || '') + '">'
                    + avatarHtml
                    + '<div class="site-gallery-comment-text"><strong>' + escapeText(comment.author_name || 'Гость') + '</strong> '
                    + escapeText(comment.content || '')
                    + '<span class="site-gallery-comment-date">' + escapeText(comment.created_label || '') + '</span></div>'
                    + '<button type="button" class="site-gallery-comment-delete" data-gallery-comment-delete title="Удалить">×</button>'
                    + '</article>';
            }

            function loadComments(id) {
                if (!commentsNode) return;
                commentsNode.innerHTML = '';
                fetch('<?= htmlspecialchars($siteUrlFor('')) ?>gallery/comments/' + encodeURIComponent(id), {
                    headers: {'Accept': 'application/json'}
                }).then(function (response) {
                    return response.json();
                }).then(function (payload) {
                    const rows = payload && Array.isArray(payload.comments) ? payload.comments : [];
                    commentsNode.innerHTML = rows.map(renderComment).join('');
                }).catch(function () {
                    commentsNode.innerHTML = '';
                });
            }

            function autosizeCommentField() {
                if (!commentInput) return;
                commentInput.style.height = 'auto';
                commentInput.style.height = Math.min(commentInput.scrollHeight, 108) + 'px';
            }

            function submitGalleryComment() {
                const content = commentInput ? (commentInput.value || '').trim() : '';
                if (!currentGalleryId || content === '') {
                    return;
                }
                const data = new FormData();
                data.append('_token', csrfToken);
                data.append('csrf_token', csrfToken);
                data.append('content', content);
                fetch('<?= htmlspecialchars($siteUrlFor('')) ?>gallery/comment/' + encodeURIComponent(currentGalleryId), {
                    method: 'POST',
                    headers: {
                        'Accept': 'application/json',
                        'X-CSRF-Token': csrfToken,
                        'X-Requested-With': 'XMLHttpRequest'
                    },
                    body: data
                }).then(function (response) {
                    return response.json();
                }).then(function (payload) {
                    if (!payload || !payload.success || !payload.comment) {
                        return;
                    }
                    if (commentsNode) {
                        commentsNode.insertAdjacentHTML('beforeend', renderComment(payload.comment));
                    }
                    commentInput.value = '';
                    autosizeCommentField();
                });
            }

            document.addEventListener('click', function (event) {
                const trigger = event.target.closest('[data-gallery-open]');
                if (trigger) {
                    event.preventDefault();
                    const src = trigger.getAttribute('data-gallery-src') || '';
                    if (!src) return;
                    currentGalleryId = parseInt(trigger.getAttribute('data-gallery-id') || '0', 10) || 0;
                    if (image) {
                        image.src = src;
                        image.alt = trigger.getAttribute('data-gallery-title') || '';
                    }
                    const authorName = trigger.getAttribute('data-gallery-author') || 'Администратор';
                    const authorAvatar = trigger.getAttribute('data-gallery-author-avatar') || '';
                    const authorInitial = trigger.getAttribute('data-gallery-author-initial') || authorName.charAt(0) || 'A';
                    const createdLabel = trigger.getAttribute('data-gallery-created') || '';
                    const galleryTitle = trigger.getAttribute('data-gallery-title') || 'Скрин галереи';
                    if (author) author.textContent = authorName;
                    if (date) date.textContent = (createdLabel ? createdLabel + ' · ' : '') + galleryTitle;
                    if (avatar) {
                        avatar.textContent = '';
                        if (authorAvatar) {
                            const img = document.createElement('img');
                            img.src = authorAvatar;
                            img.alt = authorName;
                            avatar.appendChild(img);
                        } else {
                            avatar.textContent = authorInitial;
                        }
                    }
                    if (description) description.textContent = trigger.getAttribute('data-gallery-description') || '';
                    if (downloadBtn) downloadBtn.href = trigger.getAttribute('data-gallery-download') || src;
                    if (commentInput) commentInput.value = '';
                    autosizeCommentField();
                    if (currentGalleryId > 0) loadComments(currentGalleryId);
                    viewer.classList.add('open');
                    viewer.setAttribute('aria-hidden', 'false');
                    return;
                }

                if (event.target === viewer || event.target === close) {
                    closeViewer();
                }

                const deleteButton = event.target.closest('[data-gallery-comment-delete]');
                if (deleteButton) {
                    event.preventDefault();
                    const node = deleteButton.closest('.site-gallery-comment');
                    const commentId = node ? parseInt(node.getAttribute('data-comment-id') || '0', 10) : 0;
                    if (!commentId) return;
                    const data = new FormData();
                    data.append('_token', csrfToken);
                    data.append('csrf_token', csrfToken);
                    fetch('<?= htmlspecialchars($siteUrlFor('')) ?>gallery/comment/' + encodeURIComponent(commentId) + '/delete', {
                        method: 'POST',
                        headers: {
                            'Accept': 'application/json',
                            'X-CSRF-Token': csrfToken,
                            'X-Requested-With': 'XMLHttpRequest'
                        },
                        body: data
                    }).then(function (response) {
                        return response.json();
                    }).then(function (payload) {
                        if (payload && payload.success && node) {
                            node.remove();
                        }
                    });
                }
            });

            document.addEventListener('keydown', function (event) {
                if (event.key === 'Escape') {
                    closeViewer();
                }
            });

            if (commentForm && commentInput) {
                commentForm.addEventListener('submit', function (event) {
                    event.preventDefault();
                    submitGalleryComment();
                });
                commentInput.addEventListener('input', autosizeCommentField);
                commentInput.addEventListener('keydown', function (event) {
                    if (event.key !== 'Enter') {
                        return;
                    }
                    if (event.ctrlKey || event.metaKey) {
                        const start = commentInput.selectionStart || 0;
                        const end = commentInput.selectionEnd || 0;
                        commentInput.value = commentInput.value.slice(0, start) + "\n" + commentInput.value.slice(end);
                        commentInput.selectionStart = commentInput.selectionEnd = start + 1;
                        event.preventDefault();
                        autosizeCommentField();
                        return;
                    }
                    event.preventDefault();
                    submitGalleryComment();
                });
            }
        })();

        (function () {
            const searchShell = document.querySelector('.search-form');
            if (!searchShell) {
                return;
            }

            const searchInput = searchShell.querySelector('input[name="q"]');
            const searchTrigger = searchShell.querySelector('button[type="submit"]');
            if (!searchInput || !searchTrigger) {
                return;
            }

            let idleTimer = null;

            const clearIdleTimer = function () {
                if (idleTimer) {
                    clearTimeout(idleTimer);
                    idleTimer = null;
                }
            };

            const collapseSearch = function () {
                if ((searchInput.value || '').trim() !== '') {
                    return;
                }
                searchShell.classList.remove('is-open');
            };

            const armCollapse = function () {
                clearIdleTimer();
                idleTimer = setTimeout(collapseSearch, 5000);
            };

            searchTrigger.addEventListener('click', function (event) {
                const query = (searchInput.value || '').trim();

                if (!searchShell.classList.contains('is-open')) {
                    event.preventDefault();
                    searchShell.classList.add('is-open');
                    searchInput.focus();
                    armCollapse();
                    return;
                }

                if (query === '') {
                    event.preventDefault();
                    searchInput.focus();
                    armCollapse();
                }
            });

            searchInput.addEventListener('input', function () {
                clearIdleTimer();
                if ((searchInput.value || '').trim() === '') {
                    armCollapse();
                }
            });

            searchInput.addEventListener('blur', function () {
                if ((searchInput.value || '').trim() === '') {
                    armCollapse();
                }
            });
        })();
    </script>

    <script src="<?= htmlspecialchars($siteUrlFor('assets/tag-navigator.js?v=1.8.20'), ENT_QUOTES, 'UTF-8') ?>" defer></script>

    <?php if (!empty($custom_js)): ?>
    <script><?= $custom_js ?></script>
    <?php endif; ?>
    <?php if (!empty($nofollow_footer_code)): ?>
    <?= $nofollow_footer_code ?>
    <?php endif; ?>

    <?php if (function_exists('support_center_enabled') && support_center_enabled()): ?>
    <link rel="stylesheet" href="<?= e($siteUrlFor('assets/support-center/widget.css?v=2.1.0')) ?>">
    <script src="<?= e($siteUrlFor('assets/support-center/widget.js?v=2.1.0')) ?>" defer></script>
    <?php endif; ?>

<?php if ($layoutComposerPreview): ?>
<div class="enix-composer-preview-ribbon">Предпросмотр черновика · <?= htmlspecialchars($layoutContext, ENT_QUOTES, 'UTF-8') ?></div>
<?php endif; ?>
</body>
</html>
