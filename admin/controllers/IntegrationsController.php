<?php
require_once __DIR__ . '/../services/CloudflareAdminService.php';
require_once __DIR__ . '/../services/CloudBackupAdminService.php';

use Enix\Modules\FeatureRegistry;

class IntegrationsController
{
    private array $integrationConfig;
    private CloudflareAdminService $cloudflareTools;
    private CloudBackupAdminService $cloudBackupTools;

    public function __construct($config)
    {
        $this->integrationConfig = (array)$config;
        $this->cloudflareTools = new CloudflareAdminService($config);
        $this->cloudBackupTools = new CloudBackupAdminService($config);
    }

    public function allowedActions(): array
    {
        return ['index', 'cloudflare', 'cloud_backup'];
    }

    public function index($id = null): array
    {
        return ['integrations' => FeatureRegistry::integrations($this->integrationConfig)];
    }

    public function cloudflare($id = null): array
    {
        return $this->cloudflareTools->cloudflare($id);
    }

    public function cloud_backup($id = null): array
    {
        return $this->cloudBackupTools->cloud_backup($id);
    }
}
