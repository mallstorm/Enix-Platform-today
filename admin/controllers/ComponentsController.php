<?php
require_once __DIR__ . '/../services/MarketplaceAdminService.php';

use Enix\Core\ConfigVault;
use Enix\Modules\BuiltinComponentRegistry;

class ComponentsController
{
    private array $componentConfig;
    private string $componentDataDir;
    private MarketplaceAdminService $marketplaceTools;

    public function __construct($config)
    {
        $this->componentConfig = (array)$config;
        $this->componentDataDir = dirname(__DIR__, 2) . '/data';
        $this->marketplaceTools = new MarketplaceAdminService($config);
    }

    public function allowedActions(): array
    {
        return ['index', 'marketplace'];
    }

    public function index($id = null): array
    {
        $message = '';
        $error = '';
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && ($_POST['components_action'] ?? '') === 'toggle_component') {
            $key = trim((string)($_POST['component_key'] ?? ''));
            $enabled = (int)($_POST['enabled'] ?? 0) === 1;
            $result = $this->toggleComponent($key, $enabled);
            $message = $result['success'] ? 'Статус встроенного компонента обновлён.' : '';
            $error = $result['success'] ? '' : (string)$result['error'];
        }
        return ['components' => BuiltinComponentRegistry::all($this->componentConfig), 'message' => $message, 'error' => $error];
    }

    public function marketplace($id = null): array
    {
        return $this->marketplaceTools->marketplace($id);
    }

    private function toggleComponent(string $key, bool $enabled): array
    {
        $allowed = [];
        foreach (BuiltinComponentRegistry::all($this->componentConfig) as $component) {
            if (!empty($component['toggleable'])) { $allowed[(string)$component['key']] = true; }
        }
        if (!isset($allowed[$key])) { return ['success' => false, 'error' => 'Компонент не поддерживает ручное переключение.']; }
        $new = $this->componentConfig;
        $new['modules'][$key] = (array)($new['modules'][$key] ?? []);
        $new['modules'][$key]['enabled'] = $enabled;
        $new['modules'][$key]['updated_at'] = date('Y-m-d H:i:s');
        try {
            ConfigVault::save($new, $this->componentDataDir);
            $this->componentConfig = $new;
            $GLOBALS['config'] = $new;
            return ['success' => true];
        } catch (Throwable $e) {
            return ['success' => false, 'error' => 'Не удалось сохранить настройку: ' . $e->getMessage()];
        }
    }
}
