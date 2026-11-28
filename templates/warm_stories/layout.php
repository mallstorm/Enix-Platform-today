<?php
/**
 * ENIX PLATFORM: «Тёплые истории».
 * Вторая полноценная тема ветки Modern Portal / new_line.
 *
 * Шаблон использует общий renderer ENIX PLATFORM, но поверх него формирует
 * самостоятельный shell шапки и футера. Это защищает тему от визуальных
 * правил других шаблонов, не копирует ядро и не отключает системные виджеты.
 */
$enix_standard_template = 'warm_stories';
if ((string)($current_page ?? 'home') === 'home') {
    $hide_sidebar = true;
    $skip_layout_builder = true;
}

$warmEscape = static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
$warmSiteUrl = rtrim((string)($config['site_url'] ?? ''), '/');
$warmUrl = static function (string $path = '') use ($warmSiteUrl): string {
    $path = ltrim($path, '/');
    if (function_exists('url')) {
        return url($path);
    }
    return ($warmSiteUrl !== '' ? $warmSiteUrl : '') . '/' . $path;
};

// Navigation is built from real sections: home + top-level published categories.
// (Earlier builds linked to /tag/inspiration and /page/about, which do not exist on a fresh site.)
$warmNav = [
    ['title' => 'Главная', 'url' => $warmUrl(''), 'active' => (string)($current_page ?? 'home') === 'home'],
];
$warmRequestPath = trim((string)parse_url((string)($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH), '/');
foreach (array_slice(array_values(array_filter((array)($categories ?? []), static fn($c): bool => is_array($c) && (int)($c['parent_id'] ?? 0) === 0 && (string)($c['slug'] ?? '') !== '' && (string)($c['status'] ?? 'active') !== 'hidden')), 0, 3) as $warmCat) {
    $warmNav[] = [
        'title' => (string)($warmCat['name'] ?? 'Раздел'),
        'url' => function_exists('category_url') ? category_url((string)$warmCat['slug']) : $warmUrl((string)$warmCat['slug']),
        'active' => $warmRequestPath === (string)$warmCat['slug'],
    ];
}
$warmNavHtml = '<nav class="template-header-nav" aria-label="Основная навигация">';
foreach ($warmNav as $warmItem) {
    $title = trim((string)($warmItem['title'] ?? ''));
    if ($title === '') {
        continue;
    }
    $href = trim((string)($warmItem['url'] ?? '#')) ?: '#';
    $warmNavHtml .= '<a href="' . $warmEscape($href) . '" class="' . (!empty($warmItem['active']) ? 'is-active' : '') . '">' . $warmEscape($title) . '</a>';
}
$warmNavHtml .= '</nav>';

ob_start();
require dirname(__DIR__) . '/_core/layout.php';
$warmHtml = (string)ob_get_clean();

/* Вставляем навигацию строго между логотипом и поиском. */
$warmHtml = preg_replace_callback(
    '~(<a\s+href="[^"]*"\s+class="logo">.*?</a>)~s',
    static fn(array $matches): string => (string)($matches[1] ?? '') . $warmNavHtml,
    $warmHtml,
    1
) ?? $warmHtml;

$warmFooterTitle = trim((string)($config['site_title'] ?? '')) ?: 'Тёплые истории';
$warmFooterText = trim((string)($config['site_description'] ?? '')) ?: 'О простом, важном и настоящем.';
$warmFooterYear = date('Y');
// Footer links point only to pages that really exist (published pages), never to guessed URLs.
$warmFooterLinks = '';
foreach (array_slice((array)($tile_pages ?? []), 0, 4) as $warmPage) {
    if (!is_array($warmPage) || (string)($warmPage['slug'] ?? '') === '') { continue; }
    $warmFooterLinks .= '<a href="' . $warmEscape(function_exists('page_url') ? page_url((string)$warmPage['slug']) : $warmUrl('page/' . $warmPage['slug'])) . '">' . $warmEscape((string)($warmPage['title'] ?? 'Страница')) . '</a>';
}
$warmFooterLinks .= '<a href="' . $warmEscape($warmUrl('search')) . '">Поиск</a>';
$warmFooterNavHtml = '<nav class="warm-footer-nav" aria-label="Навигация в подвале">' . $warmFooterLinks . '</nav>';
$warmFooterHtml = '<div class="warm-footer-shell">'
    . '<div class="warm-footer-botanical" aria-hidden="true"><svg viewBox="0 0 150 76" fill="none"><path d="M9 66C33 59 47 45 58 25M42 50c-12-1-20-7-25-16m33 5c10-2 17-8 22-17m-17 4c-7-7-9-14-7-22m13 17c12-4 24-2 34 6m-39 11c-2 12 1 22 9 30m-24-18c-11 7-18 16-21 28m45-36c8 9 20 15 35 17" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/><path d="M17 33c8-2 15 1 20 8M48 6c8 4 12 10 12 19M73 22c7-5 14-6 22-3M64 57c8 1 15 5 20 12" stroke="currentColor" stroke-width="1.3" stroke-linecap="round"/></svg></div>'
    . '<div class="warm-footer-copy"><strong>' . $warmEscape($warmFooterTitle) . ' — ' . $warmEscape($warmFooterText) . '</strong><small>© ' . $warmFooterYear . ' ' . $warmEscape($warmFooterTitle) . '. Все права защищены.</small></div>'
    . $warmFooterNavHtml
    . '</div>';

/* Свой футер вставляется внутри штатного container. Системный support-widget
 * остаётся в исходном footer-bottom, поэтому функциональность не теряется. */
$warmHtml = preg_replace_callback(
    // Unified constructor: the botanical footer replaces only the default
    // footer region. A footer built in the constructor is shown as designed.
    '~(<footer\b[^>]*\bclass="footer\b[^"]*"[^>]*\bdata-region-default="1"[^>]*>)~s',
    static fn(array $matches): string => (string)($matches[1] ?? '') . $warmFooterHtml,
    $warmHtml,
    1
) ?? $warmHtml;

/* Критический shell CSS идёт после всех общих стилей. Это устраняет влияние
 * старых blue-profile/search правил и не зависит от браузерного кэша theme.css. */
$warmCriticalCss = <<<'CSS'
<style id="warm-stories-shell-r25">
body.theme-warm_stories .header {
    position: relative !important;
    z-index: 9000 !important;
    width: 100% !important;
    margin: 0 !important;
    border: 0 !important;
    border-bottom: 1px solid rgba(111,86,62,.15) !important;
    border-radius: 0 !important;
    background: rgba(255,251,244,.97) !important;
    box-shadow: 0 1px 0 rgba(255,255,255,.75) !important;
    overflow: visible !important;
}
body.theme-warm_stories .header-top { background: transparent !important; }
body.theme-warm_stories .header-top > .container {
    max-width: none !important;
    width: 100% !important;
    min-height: 76px !important;
    margin: 0 !important;
    padding: 0 clamp(12px,2.2vw,34px) !important;
    display: grid !important;
    grid-template-columns: minmax(220px,1fr) auto 40px auto !important;
    align-items: center !important;
    gap: 34px !important;
    overflow: visible !important;
}
body.theme-warm_stories .logo {
    grid-column: 1 !important;
    justify-self: start !important;
    width: auto !important;
    min-width: 0 !important;
    margin: 0 !important;
    padding: 0 !important;
    border: 0 !important;
    background: transparent !important;
    box-shadow: none !important;
    color: #2d2722 !important;
    font: 400 clamp(1.75rem,2.25vw,2.08rem)/1 Georgia,'Times New Roman',serif !important;
    letter-spacing: -.035em !important;
    text-decoration: none !important;
}
body.theme-warm_stories .logo-mark { display: none !important; }
body.theme-warm_stories .template-header-nav {
    grid-column: 2 !important;
    align-self: stretch !important;
    display: flex !important;
    align-items: stretch !important;
    justify-content: center !important;
    gap: 34px !important;
    min-width: max-content !important;
    margin: 0 !important;
    font-family: Arial,Helvetica,sans-serif !important;
}
body.theme-warm_stories .template-header-nav a {
    position: relative !important;
    display: inline-flex !important;
    align-items: center !important;
    padding: 3px 0 0 !important;
    color: #342f2a !important;
    font-size: .91rem !important;
    font-weight: 500 !important;
    text-decoration: none !important;
    white-space: nowrap !important;
}
body.theme-warm_stories .template-header-nav a::after {
    content: '' !important;
    position: absolute !important;
    left: 0 !important;
    right: 0 !important;
    bottom: 0 !important;
    height: 2px !important;
    background: #b85c37 !important;
    transform: scaleX(0) !important;
    transition: transform .18s ease !important;
}
body.theme-warm_stories .template-header-nav a:hover::after,
body.theme-warm_stories .template-header-nav a.is-active::after { transform: scaleX(1) !important; }
body.theme-warm_stories .template-header-nav a.is-active { font-weight: 700 !important; }
body.theme-warm_stories .search-form,
body.theme-warm_stories .search-form.is-open,
body.theme-warm_stories .search-form:focus-within {
    grid-column: 3 !important;
    justify-self: end !important;
    position: relative !important;
    display: inline-flex !important;
    justify-content: flex-end !important;
    width: 40px !important;
    min-width: 40px !important;
    height: 40px !important;
    margin: 0 !important;
    padding: 0 !important;
    border: 0 !important;
    border-radius: 999px !important;
    background: transparent !important;
    box-shadow: none !important;
    overflow: hidden !important;
    transform: none !important;
}
body.theme-warm_stories .search-form.is-open,
body.theme-warm_stories .search-form:focus-within {
    width: min(310px,28vw) !important;
    padding-left: 12px !important;
    border: 1px solid rgba(116,91,65,.22) !important;
    background: #fffaf4 !important;
}
body.theme-warm_stories .search-form input {
    min-width: 0 !important;
    color: #342f2a !important;
    background: transparent !important;
    border: 0 !important;
    box-shadow: none !important;
    font: 500 .82rem Arial,sans-serif !important;
}
body.theme-warm_stories .search-form button {
    position: relative !important;
    flex: 0 0 40px !important;
    width: 40px !important;
    height: 40px !important;
    padding: 0 !important;
    border: 0 !important;
    border-radius: 999px !important;
    background: transparent !important;
    color: #26211c !important;
    box-shadow: none !important;
    font-size: 0 !important;
}
body.theme-warm_stories .search-form button::before {
    content: '' !important;
    display: block !important;
    width: 15px !important;
    height: 15px !important;
    margin: auto !important;
    border: 1.8px solid currentColor !important;
    border-radius: 50% !important;
    background: transparent !important;
}
body.theme-warm_stories .search-form button::after {
    content: '' !important;
    position: absolute !important;
    left: 24px !important;
    top: 25px !important;
    width: 7px !important;
    height: 1.8px !important;
    border-radius: 2px !important;
    background: currentColor !important;
    transform: rotate(45deg) !important;
}
body.theme-warm_stories .header-actions,
body.theme-warm_stories .header-actions.has-user-dropdown {
    grid-column: 4 !important;
    justify-self: end !important;
    display: inline-flex !important;
    align-items: center !important;
    gap: 10px !important;
    min-width: max-content !important;
    margin: 0 !important;
}
body.theme-warm_stories .category-tiles-row { display: none !important; }
body.theme-warm_stories .header-actions > a,
body.theme-warm_stories .header-actions .user-dropdown-toggle {
    display: inline-flex !important;
    align-items: center !important;
    justify-content: center !important;
    min-height: 38px !important;
    padding: 0 15px !important;
    border-radius: 999px !important;
    text-decoration: none !important;
    font: 700 .82rem/1 Arial,Helvetica,sans-serif !important;
    letter-spacing: .01em !important;
    transition: background-color .18s ease,color .18s ease,border-color .18s ease,box-shadow .18s ease !important;
    box-shadow: none !important;
}
body.theme-warm_stories .header-actions > a.auth-link-primary,
body.theme-warm_stories .header-actions .user-dropdown-toggle {
    border: 1px solid rgba(184,92,55,.24) !important;
    background: linear-gradient(180deg,#fffaf4 0%,#f6ede0 100%) !important;
    color: #6f4932 !important;
}
body.theme-warm_stories .header-actions > a.auth-link-secondary {
    border: 1px solid rgba(111,86,62,.18) !important;
    background: transparent !important;
    color: #4c4036 !important;
}
body.theme-warm_stories .header-actions > a.auth-link-primary:hover,
body.theme-warm_stories .header-actions .user-dropdown-toggle:hover {
    background: linear-gradient(180deg,#fff4e8 0%,#f1dfcb 100%) !important;
    border-color: rgba(184,92,55,.35) !important;
    color: #8d4d2d !important;
}
body.theme-warm_stories .header-actions > a.auth-link-secondary:hover {
    border-color: rgba(111,86,62,.28) !important;
    background: rgba(255,255,255,.52) !important;
    color: #6a5344 !important;
}
body.theme-warm_stories .user-dropdown {
    position: relative !important;
    display: inline-flex !important;
    align-items: center !important;
}
body.theme-warm_stories .user-dropdown::after { display: none !important; }
body.theme-warm_stories .user-dropdown-toggle {
    gap: 10px !important;
    padding-right: 16px !important;
}
body.theme-warm_stories .user-dropdown-avatar {
    width: 26px !important;
    height: 26px !important;
    border: 1px solid rgba(184,92,55,.2) !important;
    background: rgba(184,92,55,.08) !important;
    color: #8d4d2d !important;
}
body.theme-warm_stories .user-dropdown-menu {
    top: calc(100% + 8px) !important;
    right: 0 !important;
    left: auto !important;
    min-width: 220px !important;
    border: 1px solid rgba(111,86,62,.14) !important;
    border-radius: 18px !important;
    background: #fffaf4 !important;
    box-shadow: 0 20px 40px rgba(51,36,24,.14) !important;
}
body.theme-warm_stories .user-dropdown-menu a {
    color: #4d4035 !important;
    font-size: .82rem !important;
}
body.theme-warm_stories .user-dropdown-menu a:hover {
    background: rgba(184,92,55,.08) !important;
    color: #8d4d2d !important;
}

body.theme-warm_stories .footer {
    margin-top: 0 !important;
    border-top: 1px solid rgba(111,86,62,.15) !important;
    background: linear-gradient(180deg,#efe5d8 0%,#eadfce 100%) !important;
    color: #675b50 !important;
    box-shadow: inset 0 1px 0 rgba(255,255,255,.65) !important;
}
body.theme-warm_stories .footer > .container {
    max-width: 1376px !important;
    margin: 0 auto !important;
    padding: 0 18px !important;
}
body.theme-warm_stories .footer-seal,
body.theme-warm_stories .footer[data-region-default="1"] .footer-main,
body.theme-warm_stories .footer[data-region-default="1"] .footer-bottom { display: none !important; }
body.theme-warm_stories .footer-bottom {
    min-height: 0 !important;
    margin: 0 !important;
    padding: 0 !important;
    border: 0 !important;
    background: transparent !important;
}
body.theme-warm_stories .warm-footer-shell {
    min-height: 108px !important;
    display: grid !important;
    grid-template-columns: 170px minmax(300px,1fr) auto auto !important;
    align-items: center !important;
    gap: 28px !important;
    padding: 18px 0 16px !important;
    font-family: Arial,Helvetica,sans-serif !important;
}
body.theme-warm_stories .warm-footer-botanical {
    width: 145px !important;
    color: #a58f6b !important;
}
body.theme-warm_stories .warm-footer-botanical svg { display: block !important; width: 100% !important; height: auto !important; }
body.theme-warm_stories .warm-footer-copy { min-width: 0 !important; }
body.theme-warm_stories .warm-footer-copy strong {
    display: block !important;
    color: #6d6054 !important;
    font: 400 .83rem/1.45 Georgia,'Times New Roman',serif !important;
}
body.theme-warm_stories .warm-footer-copy small {
    display: block !important;
    margin-top: 12px !important;
    color: #8c7f72 !important;
    font-size: .69rem !important;
}
body.theme-warm_stories .warm-footer-nav {
    display: flex !important;
    align-items: center !important;
    gap: 24px !important;
    white-space: nowrap !important;
}
body.theme-warm_stories .warm-footer-nav a,
body.theme-warm_stories .warm-footer-socials a {
    color: #675b50 !important;
    text-decoration: none !important;
}
body.theme-warm_stories .warm-footer-nav a { font-size: .76rem !important; }
body.theme-warm_stories .warm-footer-nav a:hover,
body.theme-warm_stories .warm-footer-socials a:hover { color: #9b462c !important; }
body.theme-warm_stories .warm-footer-socials {
    display: flex !important;
    align-items: center !important;
    justify-content: flex-end !important;
    gap: 13px !important;
}
body.theme-warm_stories .warm-footer-socials a {
    display: inline-flex !important;
    align-items: center !important;
    justify-content: center !important;
    width: 27px !important;
    height: 27px !important;
    padding: 0 !important;
    border: 0 !important;
    border-radius: 50% !important;
    background: transparent !important;
    box-shadow: none !important;
    font: 700 .76rem/1 Arial,sans-serif !important;
}
@media (max-width: 980px) {
    body.theme-warm_stories .header-top > .container {
        grid-template-columns: minmax(170px,1fr) auto 40px auto !important;
        gap: 20px !important;
    }
    body.theme-warm_stories .template-header-nav { gap: 20px !important; }
    body.theme-warm_stories .header-actions { gap: 8px !important; }
    body.theme-warm_stories .header-actions > a,
    body.theme-warm_stories .header-actions .user-dropdown-toggle { min-height: 34px !important; padding: 0 12px !important; font-size: .77rem !important; }
    body.theme-warm_stories .warm-footer-shell {
        grid-template-columns: 120px minmax(240px,1fr) !important;
        gap: 18px 24px !important;
    }
    body.theme-warm_stories .warm-footer-nav,
    body.theme-warm_stories .warm-footer-socials { grid-column: 2 !important; justify-content: flex-start !important; }
}
@media (max-width: 760px) {
    body.theme-warm_stories .header-top > .container {
        grid-template-columns: minmax(0,1fr) 38px auto !important;
        gap: 8px !important;
        padding: 10px 10px 0 !important;
    }
    body.theme-warm_stories .logo { grid-column: 1 !important; font-size: 1.58rem !important; }
    body.theme-warm_stories .header-actions {
        grid-column: 3 !important;
        grid-row: 1 !important;
        justify-self: end !important;
        gap: 6px !important;
    }
    body.theme-warm_stories .header-actions > a,
    body.theme-warm_stories .header-actions .user-dropdown-toggle {
        min-height: 32px !important;
        padding: 0 10px !important;
        font-size: .74rem !important;
    }
    body.theme-warm_stories .search-form,
    body.theme-warm_stories .search-form.is-open,
    body.theme-warm_stories .search-form:focus-within { grid-column: 2 !important; grid-row: 1 !important; }
    body.theme-warm_stories .template-header-nav {
        grid-column: 1/-1 !important;
        grid-row: 2 !important;
        justify-content: flex-start !important;
        min-width: 0 !important;
        min-height: 42px !important;
        overflow-x: auto !important;
        gap: 24px !important;
    }
    body.theme-warm_stories .warm-footer-shell {
        grid-template-columns: 1fr !important;
        gap: 13px !important;
        padding: 20px 0 !important;
        text-align: center !important;
    }
    body.theme-warm_stories .warm-footer-botanical { width: 112px !important; margin: 0 auto !important; }
    body.theme-warm_stories .warm-footer-nav,
    body.theme-warm_stories .warm-footer-socials {
        grid-column: 1 !important;
        justify-content: center !important;
        flex-wrap: wrap !important;
    }
}
</style>
CSS;
$warmHtml = str_replace('</head>', $warmCriticalCss . '</head>', $warmHtml);

echo $warmHtml;
