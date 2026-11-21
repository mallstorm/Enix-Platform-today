<?php
namespace Enix\Services;

use Enix\Core\ConfigVault;
use Enix\Modules\TemplateContentRegistry;
use Enix\Modules\VerticalRegistry;
use RuntimeException;

/**
 * Единый слой активации профильных вертикалей.
 *
 * Вертикали больше не являются просто карточками мониторинга: сервис показывает,
 * какая вертикаль сейчас является активным шаблоном сайта, позволяет включать
 * рабочий режим вертикали и переключать публичную главную на выбранный профиль.
 * Демо-данные не создаются.
 */
final class VerticalActivationService
{
    private string $rootDir;
    private string $dataDir;
    private string $templatesDir;

    public function __construct(?string $rootDir = null)
    {
        $this->rootDir = rtrim($rootDir ?: (defined('ROOT_DIR') ? ROOT_DIR : dirname(__DIR__, 2)), '/\\');
        $this->dataDir = $this->rootDir . '/data';
        $this->templatesDir = $this->rootDir . '/templates';
    }

    /** @return array<string,mixed> */
    public function dashboard(): array
    {
        $config = $this->loadConfig();
        $activeTemplate = TemplateContentRegistry::activeTemplate($config);
        $verticalsConfig = is_array($config['verticals'] ?? null) ? $config['verticals'] : [];
        $verticals = [];
        $activeVertical = null;
        $enabledCount = 0;
        $readyCount = 0;

        foreach (VerticalRegistry::blueprints() as $slug => $blueprint) {
            $state = is_array($verticalsConfig[$slug] ?? null) ? $verticalsConfig[$slug] : [];
            $templateReady = is_file($this->templatesDir . '/' . $slug . '/layout.php');
            $isActive = $activeTemplate === $slug;
            $isEnabled = $isActive;
            if ($isActive) { $enabledCount++; }
            if ($templateReady) { $readyCount++; }

            $registry = VerticalRegistry::get((string)$slug) ?? [];
            $identity = (array)($registry['identity'] ?? []);
            $item = [
                'slug' => $slug,
                'title' => (string)($identity['title'] ?? $blueprint['title'] ?? \Enix\Modules\TemplateDisplayCatalog::title((string)$slug, $this->rootDir . '/templates', 'Профильная вертикаль')),
                'admin_page' => (string)($blueprint['admin_page'] ?? ''),
                'public_routes' => (array)($blueprint['public_routes'] ?? []),
                'public_url' => $this->firstPublicUrl((array)($blueprint['public_routes'] ?? [])),
                'tables' => (array)($blueprint['tables'] ?? []),
                'entities' => (array)($blueprint['entities'] ?? []),
                'settings' => (array)($blueprint['settings'] ?? []),
                'cron' => (array)($blueprint['cron'] ?? []),
                'template_ready' => $templateReady,
                'is_active' => $isActive,
                'is_enabled' => $isEnabled,
                'mode' => $isActive ? 'active' : 'inactive',
                'activated_at' => (string)($state['activated_at'] ?? ''),
                'updated_at' => (string)($state['updated_at'] ?? ''),
                'note' => (string)($state['note'] ?? ''),
            ];
            if ($isActive) {
                $activeVertical = $item;
            }
            $verticals[$slug] = $item;
        }

        uasort($verticals, static function (array $a, array $b): int {
            if (!empty($a['is_active']) !== !empty($b['is_active'])) {
                return !empty($a['is_active']) ? -1 : 1;
            }
            return strcmp((string)$a['title'], (string)$b['title']);
        });

        return [
            'vertical_activation' => [
                'active_template' => $activeTemplate,
                'active_is_vertical' => $activeVertical !== null,
                'active_vertical' => $activeVertical,
                'verticals' => $verticals,
                'summary' => [
                    'total' => count($verticals),
                    'enabled' => $enabledCount,
                    'inactive' => max(0, count($verticals) - $enabledCount),
                    'disabled' => max(0, count($verticals) - $enabledCount),
                    'template_ready' => $readyCount,
                ],
                'note' => 'Эксклюзивный режим: одновременно работает только один стандартный шаблон или одна вертикаль. Все остальные вертикали не маршрутизируются, не запускают фоновые задачи и не доступны по прямым адресам.',
            ],
        ];
    }

    /** @return array<string,mixed> */
    public function activate(string $slug): array
    {
        $slug = $this->normalizeSlug($slug);
        $blueprint = $this->blueprint($slug);
        $this->assertTemplateReady($slug);

        $config = \Enix\Modules\SiteModeIsolation::selectTemplate($this->loadConfig(), $slug);
        $this->saveConfig($config);
        $this->clearTemplateCache();

        return [
            'message' => 'Вертикаль «' . (string)($blueprint['title'] ?? \Enix\Modules\TemplateDisplayCatalog::title((string)$slug, $this->rootDir . '/templates', 'Профильная вертикаль')) . '» активирована как публичный шаблон сайта.',
            'vertical' => $slug,
        ];
    }

    /** @return array<string,mixed> */
    public function enable(string $slug): array
    {
        return $this->activate($slug);
    }

    /** @return array<string,mixed> */
    public function disable(string $slug): array
    {
        $slug = $this->normalizeSlug($slug);
        $blueprint = $this->blueprint($slug);
        $config = $this->loadConfig();
        if (TemplateContentRegistry::activeTemplate($config) === $slug) {
            throw new RuntimeException('Активную вертикаль нельзя выключить в пустоту. Сначала выберите стандартный шаблон или другую вертикаль.');
        }

        return [
            'message' => 'Вертикаль «' . (string)($blueprint['title'] ?? \Enix\Modules\TemplateDisplayCatalog::title((string)$slug, $this->rootDir . '/templates', 'Профильная вертикаль')) . '» уже неактивна. В эксклюзивном режиме отдельного фонового включения нет.',
            'vertical' => $slug,
        ];
    }

    private function normalizeSlug(string $slug): string
    {
        return preg_replace('/[^a-z0-9_-]/i', '', trim($slug)) ?: '';
    }

    /** @return array<string,mixed> */
    private function blueprint(string $slug): array
    {
        $blueprint = VerticalRegistry::blueprint($slug);
        if (!$blueprint) {
            throw new RuntimeException('Неизвестная профильная вертикаль.');
        }
        return $blueprint;
    }

    private function assertTemplateReady(string $slug): void
    {
        if (!is_file($this->templatesDir . '/' . $slug . '/layout.php')) {
            throw new RuntimeException('У выбранной вертикали нет готового layout.php в templates/' . $slug . '/.');
        }
    }

    /** @return array<string,mixed> */
    private function loadConfig(): array
    {
        return ConfigVault::load($this->dataDir);
    }

    /** @param array<string,mixed> $config */
    private function saveConfig(array $config): void
    {
        ConfigVault::save($config, $this->dataDir);
        $GLOBALS['config'] = $config;
    }

    private function clearTemplateCache(): void
    {
        $dir = $this->rootDir . '/cache/templates';
        if (!is_dir($dir)) {
            return;
        }
        foreach (glob($dir . '/*') ?: [] as $file) {
            if (is_file($file)) {
                @unlink($file);
            }
        }
    }

    /** @param string[] $routes */
    private function firstPublicUrl(array $routes): string
    {
        foreach ($routes as $route) {
            $route = (string)$route;
            if ($route === '') { continue; }
            $route = preg_replace('/\{[^}]+\}/', '', $route) ?: '/';
            $route = preg_replace('#/+#', '/', $route) ?: '/';
            $route = rtrim($route, '/');
            return $route !== '' ? $route : '/';
        }
        return '/';
    }

    private function now(): string
    {
        return date('Y-m-d H:i:s');
    }
}
