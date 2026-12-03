<?php
/**
 * Enix Platform - Система шаблонов
 */

namespace Enix\Core;

class Template
{
    private Application $app;
    private string $templateDir;
    private string $defaultTemplateDir;
    private string $cacheDir;
    private bool $cacheEnabled;
    private array $sections = [];
    private ?string $currentSection = null;
    private ?string $parentTemplate = null;
    
    public function __construct(Application $app)
    {
        $this->app = $app;
        $this->defaultTemplateDir = TEMPLATES_DIR . '/default';
        $this->templateDir = TEMPLATES_DIR . '/' . $this->resolveTheme();
        $this->cacheDir = CACHE_DIR . '/templates';
        $this->cacheEnabled = (bool)$app->getConfig(
            'cache_templates',
            $app->getConfig('cache_enabled', false)
        );
        
        if (!is_dir($this->templateDir)) {
            $this->templateDir = $this->defaultTemplateDir;
        }
        
        if (!is_dir($this->cacheDir)) {
            @mkdir($this->cacheDir, 0755, true);
        }
    }
    
    /**
     * Рендеринг шаблона
     */
    public function render(string $template, array $data = []): string
    {
        $templatePath = $this->getTemplatePath($template);
        
        if (!file_exists($templatePath)) {
            throw new \Exception("Шаблон не найден: {$template}");
        }
        
        // Кэшируем результат. Ключ зависит не только от выбранного файла,
        // но и от файлов, которые layout подключает мостом из других тем.
        // Иначе после обновления default/layout.php часть тем может продолжать
        // показывать старый закэшированный HTML без общего футера.
        $cacheKey = $this->buildCacheKey($templatePath, $data);
        if ($this->cacheEnabled && $cached = $this->getCache($cacheKey)) {
            return $cached;
        }
        
        // Рендерим шаблон
        $content = $this->renderFile($templatePath, $data);
        
        // Обрабатываем наследование
        if ($this->parentTemplate) {
            $parentPath = $this->getTemplatePath($this->parentTemplate);
            $this->parentTemplate = null;
            
            // Передаем секции в родительский шаблон
            $data['sections'] = $this->sections;
            $content = $this->renderFile($parentPath, $data);
            $this->sections = [];
        }
        
        if ($template === 'layout') {
            // One system bootstrap applies public smartphone topology to every
            // template layout, including independent product verticals.
            $content = (new PublicMobileBootstrap($this->app))->apply($content);
            $content = $this->injectStealthAdminLogin($content);
        }

        // Сохраняем в кэш
        if ($this->cacheEnabled) {
            $this->setCache($cacheKey, $content);
        }
        
        return $content;
    }
    
    private function injectStealthAdminLogin(string $content): string
    {
        if (!$this->isTruthy($this->app->getConfig('stealth_admin_enabled', false))) {
            return $content;
        }
        if (PHP_SAPI === 'cli' || str_contains((string)($_SERVER['REQUEST_URI'] ?? ''), '/admin/')) {
            return $content;
        }
        if (stripos($content, '</body>') === false || stripos($content, 'ENIX_STEALTH_LOGIN') !== false) {
            return $content;
        }

        $base = rtrim($this->app->getSiteUrl(), '/');
        $method = $this->normalizeStealthMethod((string)$this->app->getConfig('stealth_admin_trigger_method', 'combined'));
        $zone = $this->normalizeStealthZone((string)$this->app->getConfig('stealth_admin_click_zone', 'logo'));
        $secret = $this->normalizeStealthSecret((string)$this->app->getConfig('stealth_admin_secret_word', 'enix'));
        $hotkey = $this->normalizeStealthHotkey((string)$this->app->getConfig('stealth_admin_hotkey', 'ctrl+alt+e'));
        $clickCount = max(3, min(12, (int)$this->app->getConfig('stealth_admin_click_count', 5)));
        $clickWindow = max(500, min(10000, (int)$this->app->getConfig('stealth_admin_click_window_ms', 3000)));

        $payload = [
            'enabled' => true,
            'method' => $method,
            'secretWord' => $secret,
            'clickZone' => $zone,
            'clickCount' => $clickCount,
            'clickWindowMs' => $clickWindow,
            'hotkey' => $hotkey,
            'endpoint' => $base . '/enix-system-gateway',
            'adminUrl' => $base . '/admin/index.php',
            'loginUrl' => $base . '/login?redirect=' . rawurlencode('/admin/'),
            'csrfToken' => $this->app->getCsrfToken(),
        ];
        $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (!is_string($json) || $json === '') {
            return $content;
        }

        $asset = $base . '/assets/enix-stealth-login.js?v=2.3.46n16-stealth-login-1';
        $snippet = "
<script>window.ENIX_STEALTH_LOGIN={$json};</script>
";
        $snippet .= '<script src="' . htmlspecialchars($asset, ENT_QUOTES, 'UTF-8') . '" defer></script>' . "
";
        return preg_replace('/<\/body>/i', $snippet . '</body>', $content, 1) ?: $content;
    }

    private function isTruthy(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }
        if (is_int($value) || is_float($value)) {
            return (int)$value === 1;
        }
        return in_array(strtolower(trim((string)$value)), ['1', 'true', 'yes', 'on', 'enabled'], true);
    }

    private function normalizeStealthMethod(string $value): string
    {
        return in_array($value, ['word', 'logo_clicks', 'page_clicks', 'hotkey', 'combined'], true) ? $value : 'combined';
    }

    private function normalizeStealthZone(string $value): string
    {
        return in_array($value, ['logo', 'page', 'corner'], true) ? $value : 'logo';
    }

    private function normalizeStealthSecret(string $value): string
    {
        $value = mb_strtolower(trim($value));
        $value = preg_replace('/[^a-z0-9а-яё_-]+/iu', '', $value) ?: '';
        return $value !== '' ? mb_substr($value, 0, 32) : 'enix';
    }

    private function normalizeStealthHotkey(string $value): string
    {
        $value = mb_strtolower(trim($value));
        $value = str_replace([' ', 'control', 'cmd', 'command'], ['', 'ctrl', 'meta', 'meta'], $value);
        $parts = array_values(array_filter(array_unique(explode('+', $value)), static fn($part): bool => $part !== ''));
        $key = '';
        $mods = [];
        foreach ($parts as $part) {
            if (in_array($part, ['ctrl', 'alt', 'shift', 'meta'], true)) {
                $mods[] = $part;
            } elseif ($key === '' && preg_match('/^[a-z0-9]$/', $part)) {
                $key = $part;
            }
        }
        if ($key === '') {
            return 'ctrl+alt+e';
        }
        $ordered = [];
        foreach (['ctrl', 'alt', 'shift', 'meta'] as $mod) {
            if (in_array($mod, $mods, true)) {
                $ordered[] = $mod;
            }
        }
        $ordered[] = $key;
        return implode('+', $ordered);
    }

    /**
     * Собрать ключ кэша с учетом зависимостей шаблона.
     */
    private function buildCacheKey(string $templatePath, array $data): string
    {
        $dependencies = $this->getTemplateDependencies($templatePath);
        $fingerprint = [];

        foreach ($dependencies as $file) {
            $fingerprint[] = $file . ':' . (is_file($file) ? (string)filemtime($file) : 'missing');
        }

        return md5(implode('|', $fingerprint) . '|' . json_encode($this->normalizeCacheData($data), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    /**
     * Keep template cache keys deterministic without serializing runtime handles
     * such as PDO, closures, streams or the Application container.
     */
    private function normalizeCacheData(mixed $value): mixed
    {
        if (is_array($value)) {
            $normalized = [];
            foreach ($value as $key => $item) {
                $normalized[$key] = $this->normalizeCacheData($item);
            }

            if (array_is_list($normalized)) {
                return $normalized;
            }

            ksort($normalized);
            return $normalized;
        }

        if (is_object($value)) {
            return ['__object' => get_class($value)];
        }

        if (is_resource($value)) {
            return ['__resource' => get_resource_type($value)];
        }

        return $value;
    }

    /**
     * Файлы, изменение которых должно сбрасывать кэш конкретного рендера.
     */
    private function getTemplateDependencies(string $templatePath): array
    {
        $dependencies = [$templatePath];

        // Стандартные шаблоны используют общий Template Core.
        // Кэш layout должен инвалидироваться при изменении ядра, метаданных
        // шаблона или его индивидуального CSS, а не только при изменении wrapper-файла.
        if (basename($templatePath) === 'layout.php') {
            $coreLayout = TEMPLATES_DIR . '/_core/layout.php';
            if (is_file($coreLayout)) {
                $dependencies[] = $coreLayout;
            }

            // Public mobile integration and its stylesheet participate in the
            // layout cache fingerprint, preventing stale pre-bootstrap HTML.
            $publicMobileBootstrap = CORE_DIR . '/Core/PublicMobileBootstrap.php';
            if (is_file($publicMobileBootstrap)) {
                $dependencies[] = $publicMobileBootstrap;
            }
            $publicMobileCss = TEMPLATES_DIR . '/_core/mobile-display-modes.css';
            if (is_file($publicMobileCss)) {
                $dependencies[] = $publicMobileCss;
            }
            $layoutComposerCss = TEMPLATES_DIR . '/_core/layout-composer.css';
            if (is_file($layoutComposerCss)) {
                $dependencies[] = $layoutComposerCss;
            }
            $layoutComposerEngine = CORE_DIR . '/Modules/LayoutCompositionEngine.php';
            if (is_file($layoutComposerEngine)) {
                $dependencies[] = $layoutComposerEngine;
            }
            $layoutContentSlotRegistry = CORE_DIR . '/Modules/LayoutContentSlotRegistry.php';
            if (is_file($layoutContentSlotRegistry)) {
                $dependencies[] = $layoutContentSlotRegistry;
            }
            // Unified constructor (schema 5): region rules, renderer and public block markup.
            foreach ([
                CORE_DIR . '/Modules/LayoutRegionRegistry.php',
                CORE_DIR . '/Modules/LayoutRegionRenderer.php',
                TEMPLATES_DIR . '/_core/layout-blocks.php',
                TEMPLATES_DIR . '/_core/footer-section.php',
            ] as $unifiedLayoutDependency) {
                if (is_file($unifiedLayoutDependency)) {
                    $dependencies[] = $unifiedLayoutDependency;
                }
            }

            $themeDir = dirname($templatePath);
            foreach ([$themeDir . '/template.json', $themeDir . '/assets/theme.css'] as $themeDependency) {
                if (is_file($themeDependency)) {
                    $dependencies[] = $themeDependency;
                }
            }
        }

        // Стандартные view-файлы могут быть тонкими wrapper-файлами,
        // которые подключают общий визуальный пакет templates/_core/standard.
        $coreStandardDir = TEMPLATES_DIR . '/_core/standard';
        if (is_dir($coreStandardDir)) {
            foreach (['helpers.php', 'home.php', 'category.php', 'search.php', 'page.php', 'gallery.php', 'standard.css'] as $standardDependency) {
                $standardFile = $coreStandardDir . '/' . $standardDependency;
                if (is_file($standardFile)) {
                    $dependencies[] = $standardFile;
                }
            }
        }

        // Конструктор шаблонов меняет сетку/меню без правки layout.php.
        $builderFile = (defined('DATA_DIR') ? DATA_DIR : dirname(__DIR__, 2) . '/data') . '/template_builder.php';
        if (is_file($builderFile)) {
            $dependencies[] = $builderFile;
        }

        return array_values(array_unique($dependencies));
    }

    /**
     * Рендеринг файла шаблона
     */
    private function renderFile(string $path, array $data): string
    {
        // Извлекаем переменные
        extract($data);
        
        // Добавляем хелперы
        $template = $this;
        
        ob_start();
        include $path;
        return ob_get_clean();
    }
    
    /**
     * Получить путь к шаблону
     */
    private function getTemplatePath(string $template): string
    {
        // Удаляем расширение если есть
        $template = preg_replace('/\.php$/', '', $template);
        if (!preg_match('#^[A-Za-z0-9_/-]+$#', $template)) {
            throw new \InvalidArgumentException('Некорректный путь шаблона.');
        }

        $localPath = $this->templateDir . '/' . $template . '.php';
        if (file_exists($localPath)) {
            return $localPath;
        }

        $defaultPath = $this->defaultTemplateDir . '/' . $template . '.php';
        if (file_exists($defaultPath)) {
            return $defaultPath;
        }

        // A dedicated vertical view may only be loaded by the active profile.
        // This is a second boundary behind Router, protecting direct controller calls.
        $segments = explode('/', $template, 2);
        $dedicatedRoot = (string)($segments[0] ?? '');
        $activeTemplate = \Enix\Modules\SiteModeIsolation::activeTemplate((array)$this->app->getConfig());
        if ($dedicatedRoot !== '' && isset($segments[1]) && $dedicatedRoot === $activeTemplate) {
            $dedicatedPath = TEMPLATES_DIR . '/' . $dedicatedRoot . '/' . $template . '.php';
            if (file_exists($dedicatedPath)) {
                return $dedicatedPath;
            }
        }

        return $defaultPath;
    }

    private function resolveTheme(): string
    {
        // Smartphone rendering always uses the active desktop template.
        // Only its topology changes through PublicMobileBootstrap; legacy
        // mobile_theme switching is intentionally ignored.
        return $this->resolveBaseTheme();
    }

    private function resolveBaseTheme(): string
    {
        // Exclusive site mode forbids per-user template substitution. A stored
        // preference may remain in the user profile, but it cannot create a
        // second public theme alongside the administrator-selected site mode.
        return \Enix\Modules\SiteModeIsolation::activeTemplate((array)$this->app->getConfig());
    }
    
    /**
     * Наследование шаблона
     */
    public function extend(string $parent): void
    {
        $this->parentTemplate = $parent;
    }
    
    /**
     * Начать секцию
     */
    public function section(string $name): void
    {
        $this->currentSection = $name;
        ob_start();
    }
    
    /**
     * Завершить секцию
     */
    public function endSection(): void
    {
        if ($this->currentSection) {
            $this->sections[$this->currentSection] = ob_get_clean();
            $this->currentSection = null;
        }
    }
    
    /**
     * Вывести секцию
     */
    public function yield(string $name, string $default = ''): string
    {
        return $this->sections[$name] ?? $default;
    }
    
    /**
     * Подключить частичный шаблон
     */
    public function include(string $template, array $data = []): string
    {
        $path = $this->getTemplatePath($template);
        
        if (!file_exists($path)) {
            return '';
        }
        
        return $this->renderFile($path, $data);
    }
    
    /**
     * Компонент
     */
    public function component(string $name, array $props = []): string
    {
        return $this->include('components/' . $name, $props);
    }
    
    /**
     * Экранирование
     */
    public function e(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
    
    /**
     * Генерация URL ассета
     */
    public function asset(string $path): string
    {
        return function_exists('url') ? url('assets/' . ltrim($path, '/')) : rtrim($this->app->getSiteUrl(), '/') . '/assets/' . ltrim($path, '/');
    }
    
    /**
     * Генерация URL
     */
    public function url(string $path): string
    {
        return function_exists('url') ? url($path) : rtrim($this->app->getSiteUrl(), '/') . '/' . ltrim($path, '/');
    }
    
    /**
     * Получить кэш
     */
    private function getCache(string $key): ?string
    {
        $cacheFile = $this->cacheDir . '/' . $key . '.html';
        
        if (file_exists($cacheFile)) {
            $cacheTime = $this->app->getConfig('cache_lifetime', 300);
            if (time() - filemtime($cacheFile) < $cacheTime) {
                return file_get_contents($cacheFile);
            }
        }
        
        return null;
    }
    
    /**
     * Сохранить в кэш
     */
    private function setCache(string $key, string $content): void
    {
        if (!is_dir($this->cacheDir)) {
            @mkdir($this->cacheDir, 0755, true);
        }
        if (!is_dir($this->cacheDir) || !is_writable($this->cacheDir)) {
            // Кэш является оптимизацией: отсутствие прав не должно ломать сайт.
            return;
        }

        $cacheFile = $this->cacheDir . '/' . $key . '.html';
        @file_put_contents($cacheFile, $content, LOCK_EX);
    }
    
    /**
     * Очистить кэш
     */
    public function clearCache(): void
    {
        $files = glob($this->cacheDir . '/*.html');
        foreach ($files as $file) {
            unlink($file);
        }
    }
}
