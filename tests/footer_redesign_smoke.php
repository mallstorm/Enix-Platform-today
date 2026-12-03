<?php

declare(strict_types=1);

/**
 * Public footer redesign (approved mock-up): brand block, divider, four equal
 * navigation columns, copyright and three metric slots, admin management.
 */

$sourceRoot = dirname(__DIR__);
$tmp = sys_get_temp_dir() . '/enix_footer_redesign_' . bin2hex(random_bytes(5));
@mkdir($tmp . '/data', 0755, true);
define('ROOT_DIR', $tmp);
define('DATA_DIR', $tmp . '/data');
require_once $sourceRoot . '/core/Modules/LayoutCompositionEngine.php';
require_once $sourceRoot . '/core/Modules/LayoutRegionRenderer.php';
require_once $sourceRoot . '/core/Modules/FooterBrandSettings.php';

use Enix\Modules\FooterBrandSettings;

if (!function_exists('url')) { function url(string $path = ''): string { return '/' . ltrim($path, '/'); } }
if (!function_exists('category_url')) { function category_url(string $path = ''): string { return '/category/' . ltrim($path, '/'); } }
if (!function_exists('post_url')) { function post_url(array $post): string { return '/post/' . (string)($post['slug'] ?? 'item'); } }
if (!function_exists('is_mobile')) { function is_mobile(): bool { return false; } }
if (!function_exists('app')) { function app() { return null; } }

$checks = 0;
$errors = [];
$expect = static function (bool $ok, string $message) use (&$checks, &$errors): void {
    $checks++;
    if (!$ok) { $errors[] = $message; }
};

// ---------------------------------------------------------------- settings
$defaults = FooterBrandSettings::fromConfig([]);
$expect($defaults['logo_path'] === FooterBrandSettings::DEFAULT_LOGO && is_file($sourceRoot . '/' . FooterBrandSettings::DEFAULT_LOGO), 'default emblem asset missing');
$expect($defaults['title_primary'] === 'ENIX' && $defaults['title_secondary'] === 'CMS', 'default brand title is not ENIXCMS');
$expect($defaults['show_metrics'] && $defaults['show_copyright'] && $defaults['socials'] === [], 'defaults are wrong');
$legacy = FooterBrandSettings::fromConfig(['footer_seal_path' => 'uploads/my-seal.png']);
$expect($legacy['logo_path'] === 'uploads/my-seal.png', 'legacy footer_seal_path is not honoured');
$normalized = FooterBrandSettings::normalize(['socials' => [
    ['network' => 'telegram', 'url' => 'https://t.me/a'],
    ['network' => 'evil', 'url' => 'javascript:alert(1)'],
    ['network' => 'email', 'url' => 'info@example.com'],
    ['network' => 'vk', 'url' => ''],
], 'show_metrics' => false, 'title_primary' => '<b>MY</b>']);
$expect(count($normalized['socials']) === 2 && $normalized['socials'][1]['url'] === 'mailto:info@example.com', 'social links are not sanitized');
$expect($normalized['show_metrics'] === false && $normalized['title_primary'] === 'MY', 'visibility or title sanitizing failed');
$expect(count(FooterBrandSettings::mockupColumns()) === 4, 'mock-up columns must be four');
$expect(str_contains(FooterBrandSettings::icon('youtube'), '<svg') && str_contains(FooterBrandSettings::icon('unknown'), '<svg'), 'social icons missing');

// ---------------------------------------------------------------- public render
class FooterSmokeDb {
    public function findAll($table, $where = [], $options = []) {
        if ($table !== 'footer_sections') { return []; }
        $rows = [];
        foreach (FooterBrandSettings::mockupColumns() as $index => $column) {
            $rows[] = ['key' => $column['key'], 'title' => $column['title'], 'content_type' => 'links', 'position' => $index, 'is_active' => 1,
                'config' => json_encode($column['items']), 'font_size' => '14px', 'padding_vertical' => '8px', 'padding_horizontal' => '0px',
                'line_height' => '1.6', 'text_color' => '#333333', 'link_color' => $index === 3 ? '#ff0000' : '#0066cc'];
        }
        return $rows;
    }
    public function findOne(...$args) { return null; }
}
class FooterSmokeApp { public function getDatabase() { return new FooterSmokeDb(); } }

$render = static function (string $template, array $brand) use ($sourceRoot): string {
    global $app;
    $app = new FooterSmokeApp();
    $config = ['template' => $template, 'theme' => $template, 'site_url' => 'http://localhost', 'site_title' => 'Блог Технолога', 'footer_brand' => $brand];
    $current_page = 'home'; $currentPage = 'home'; $layout_context = 'home';
    $content = '<section class="std-home"><!-- ENIX-HOME-FRAGMENT:news:START --><div>NEWS</div><!-- ENIX-HOME-FRAGMENT:news:END --></section>';
    $categories = []; $popular_posts = []; $tags = []; $rss_widgets = []; $user = null; $breadcrumbs = [];
    ob_start();
    require $sourceRoot . '/templates/_core/layout.php';
    $html = (string)ob_get_clean();
    $start = (int)strpos($html, '<footer');
    return (string)substr($html, $start, (int)strpos($html, '</footer>') - $start);
};
$brand = ['socials' => [['network' => 'telegram', 'url' => 'https://t.me/enix'], ['network' => 'vk', 'url' => 'https://vk.com/enix'], ['network' => 'youtube', 'url' => 'https://youtube.com/@enix']], 'powered_url' => 'https://enix.example'];
$footer = $render('default', $brand);
$expect(str_contains($footer, 'enix-footer-v2') && str_contains($footer, 'data-region-default="1"'), 'redesigned footer class missing');
$expect(!str_contains($footer, 'Строгий редакционный шаблон') && !str_contains($footer, 'Универсальная синяя тема'), 'removed brand texts are still rendered');
$expect(str_contains($footer, 'class="footer-brand-emblem" src="http://localhost/assets/branding/enix-footer-emblem.png"'), 'original emblem image missing');
$expect(str_contains($footer, '<strong class="footer-brand-title">ENIX<span>CMS</span></strong>'), 'ENIXCMS title missing');
$expect(substr_count($footer, '<svg viewBox="0 0 24 24"') === 3 && str_contains($footer, 'href="https://t.me/enix"'), 'three social icons missing');
$expect(substr_count($footer, 'class="footer-section ') === 4 && str_contains($footer, '<h4>Сообщество</h4>'), 'four navigation columns missing');
$expect(str_contains($footer, 'style=""') && str_contains($footer, 'style="color: #ff0000;"'), 'default section styles must not be inline, custom ones must');
$expect(!str_contains($footer, 'class="footer-seal"'), 'decorative seal must not be rendered');
$expect(str_contains($footer, '&copy; ' . date('Y') . ' Блог Технолога. Работает на <a href="https://enix.example">Enix Platform</a>'), 'copyright with Enix Platform link wrong');
$expect(substr_count($footer, 'metric-rect-placeholder') === 3, 'three metric slots missing');
$hidden = $render('default', ['show_metrics' => false, 'show_socials' => false, 'show_powered' => false, 'copyright_owner' => 'ООО Тест']);
$expect(!str_contains($hidden, 'footer-metrics') && !str_contains($hidden, 'footer-socials') && str_contains($hidden, '&copy; ' . date('Y') . ' ООО Тест.</p>'), 'visibility switches ignored');
$own = $render('rukopis', []);
$expect(!str_contains($own, 'enix-footer-v2') && str_contains($own, 'footer-brand-kicker') && str_contains($own, 'aria-label="Telegram">✈</a>'), 'own-design template footer changed');

// ---------------------------------------------------------------- css and admin
$css = (string)file_get_contents($sourceRoot . '/templates/_core/footer.css');
foreach (['grid-template-columns:repeat(4,minmax(0,1fr))!important', '--fx-divider:rgba(140,180,235,.16)', '[data-region-default="1"] .footer-bottom', '@media (max-width:900px)', '@media (max-width:640px)', 'content:none!important'] as $needle) {
    $expect(str_contains($css, $needle), 'footer.css misses ' . $needle);
}
$expect(!preg_match('/(^|\})\s*(body|html|a|p|ul|li|h4|\.container)\s*\{/', $css), 'footer.css contains global rules');
$expect(!str_contains($css, 'border-top:1px solid'), 'solid horizontal borders must stay removed');
$expect(str_contains($css, '[data-region-default="1"] .footer-bottom::before')
    && str_contains($css, 'linear-gradient(90deg,transparent,var(--fx-divider) 14%,var(--fx-divider) 86%,transparent)'),
    'footer must separate copyright and metrics with a low-contrast fading line');
$expect(str_contains($css, '.footer-main:not(:has(.footer-grid)) .footer-brand::after{display:none!important}'), 'divider must hide when there are no columns');
$controller = (string)file_get_contents($sourceRoot . '/admin/controllers/FooterController.php');
$view = (string)file_get_contents($sourceRoot . '/admin/views/footer/index.php');
foreach (["'save_brand'", "'seed_mockup_columns'", 'ConfigVault::save', 'FooterBrandSettings::normalize'] as $needle) {
    $expect(str_contains($controller, $needle), 'footer controller misses ' . $needle);
}
foreach (['name="show_logo"', 'name="logo_path"', 'name="title_primary"', 'name="social_url[]"', 'name="copyright_owner"', 'name="powered_url"', 'name="show_metrics"', 'Создать 4 колонки по макету'] as $needle) {
    $expect(str_contains($view, $needle), 'footer admin view misses ' . $needle);
}
$expect(json_decode((string)file_get_contents($sourceRoot . '/templates/rukopis/template.json'), true)['footer_design'] === 'own', 'rukopis must declare its own footer design');

if ($errors !== []) {
    fwrite(STDERR, "FAILED\n- " . implode("\n- ", $errors) . "\n");
    exit(1);
}
echo "OK: footer redesign — {$checks} checks.\n";
