<?php
namespace Enix\Services;

use Enix\Core\ConfigVault;
use Enix\Security\ClientIpResolver;
use Throwable;

/**
 * Public/runtime facade for ProductVerticalCatalogService.
 *
 * The legacy catalog still owns definitions, preview sample_items and historic
 * JSON lead compatibility. Public production routes never expose sample_items
 * and never acknowledge a lead until the active DatabaseInterface accepted it.
 * MySQL/SQLite failover therefore remains the single runtime durability path.
 */
final class ProductVerticalRuntimeCatalogService
{
    private ProductVerticalCatalogService $catalog;
    private $db;
    private string $rootDir;
    /** @var array<string,mixed> */
    private array $config = [];

    public function __construct($db = null, ?string $rootDir = null)
    {
        $this->db = $db;
        $this->rootDir = rtrim($rootDir ?: (defined('ROOT_DIR') ? ROOT_DIR : dirname(__DIR__, 2)), '/\\');
        try {
            $this->config = ConfigVault::load($this->rootDir . '/data');
        } catch (Throwable $e) {
            $this->config = (array)($GLOBALS['config'] ?? []);
        }
        $this->catalog = new ProductVerticalCatalogService($db, $this->rootDir);
    }

    /** @return array<string,array<string,mixed>> */
    public function definitions(): array
    {
        return $this->catalog->definitions();
    }

    /** @return array<string,mixed> */
    public function get(string $slug): array
    {
        return $this->catalog->get($slug);
    }

    /** @return array<string,mixed> */
    public function byRoute(string $route): array
    {
        return $this->catalog->byRoute($route);
    }

    /** @return array<int,array<string,mixed>> */
    public function items(string $slug, int $limit = 24): array
    {
        $items = $this->catalog->items($slug, $limit);
        if ($this->previewSamplesAllowed()) {
            return $items;
        }
        return array_values(array_filter($items, [$this, 'isPersistedRuntimeItem']));
    }

    /** @return array<string,mixed>|null */
    public function item(string $slug, string $itemSlugOrId): ?array
    {
        $item = $this->catalog->item($slug, $itemSlugOrId);
        if ($item === null || $this->previewSamplesAllowed()) {
            return $item;
        }
        if (!$this->isPersistedRuntimeItem($item)) { return null; }
        $definition = $this->catalog->get($slug);
        $statusColumn = (string)($definition['status_column'] ?? 'status');
        if ($statusColumn !== '' && (string)($item['meta'][$statusColumn] ?? '') !== 'published') {
            return null;
        }
        return $item;
    }

    /** @return array<string,mixed> */
    public function saveLead(string $slug, array $payload): array
    {
        $slug = preg_replace('/[^a-z0-9_-]/i', '', trim($slug)) ?: '';
        $definition = $this->catalog->get($slug);
        if (!$definition) {
            return ['ok' => false, 'message' => 'Неизвестная вертикаль.'];
        }

        $name = trim((string)($payload['name'] ?? $payload['client_name'] ?? ''));
        $email = trim((string)($payload['email'] ?? ''));
        $phone = trim((string)($payload['phone'] ?? ''));
        $message = trim((string)($payload['message'] ?? $payload['comment'] ?? ''));
        if ($name === '' || ($email === '' && $phone === '')) {
            return ['ok' => false, 'message' => 'Укажите имя и телефон или email.'];
        }
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['ok' => false, 'message' => 'Некорректный email.'];
        }
        if (!is_object($this->db) || !method_exists($this->db, 'insert')) {
            $this->logEvent('lead_rejected_database_unavailable', ['vertical' => $slug]);
            return ['ok' => false, 'message' => 'Хранилище заявок временно недоступно. Попробуйте позже.'];
        }

        $workflow = trim((string)($payload['workflow'] ?? 'lead')) ?: 'lead';
        $lead = [
            'vertical' => $slug,
            'vertical_title' => (string)($definition['title'] ?? $slug),
            'workflow' => $workflow,
            'item_id' => (int)($payload['item_id'] ?? 0),
            'item_title' => trim((string)($payload['item_title'] ?? '')),
            'client_name' => $name,
            'client_email' => $email,
            'client_phone' => $phone,
            'message' => $message,
            'status' => 'new',
            'source_url' => (string)($_SERVER['REQUEST_URI'] ?? ''),
            'ip_address' => (new ClientIpResolver($this->config))->resolve($_SERVER),
            'user_agent' => substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255),
            'created_at' => date('Y-m-d H:i:s'),
            'updated_at' => date('Y-m-d H:i:s'),
        ];

        try {
            $id = $this->db->insert('product_vertical_leads', $lead);
            $this->logEvent('lead_created', ['id' => $id, 'vertical' => $slug, 'workflow' => $workflow]);
            return ['ok' => true, 'id' => $id, 'message' => 'Заявка сохранена. Администратор увидит её в центре вертикалей.'];
        } catch (Throwable $e) {
            $this->logEvent('lead_write_failed', [
                'vertical' => $slug,
                'workflow' => $workflow,
                'error' => $e->getMessage(),
            ]);
            return ['ok' => false, 'message' => 'Не удалось сохранить заявку в основном хранилище. Попробуйте позже.'];
        }
    }

    /** @return array<int,array<string,mixed>> */
    public function recentLeads(int $limit = 50): array
    {
        // Historic JSON rows remain readable for migration/operations, but new
        // public submissions are written only through the active DB adapter.
        return $this->catalog->recentLeads($limit);
    }

    /** @return array<string,mixed> */
    public function leadSummary(): array
    {
        return $this->catalog->leadSummary();
    }

    public function previewSamplesAllowed(): bool
    {
        if (!empty($this->config['product_vertical_demo_mode']) || !empty($this->config['demo_mode'])) {
            return true;
        }
        $environment = strtolower(trim((string)($this->config['environment'] ?? $this->config['app_env'] ?? 'production')));
        return in_array($environment, ['dev', 'development', 'preview', 'demo', 'test', 'testing'], true);
    }

    /** @param array<string,mixed> $item */
    private function isPersistedRuntimeItem(array $item): bool
    {
        // DB rows are normalized by ProductVerticalCatalogService and always
        // carry their original record in meta. Preview sample_items are raw
        // definition arrays and intentionally have no persisted-row marker.
        return array_key_exists('meta', $item) && is_array($item['meta']);
    }

    /** @param array<string,mixed> $context */
    private function logEvent(string $event, array $context): void
    {
        $dir = $this->rootDir . '/data/logs';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        @file_put_contents(
            $dir . '/product_verticals.log',
            '[' . date('c') . '] ' . $event . ' ' . json_encode($context, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n",
            FILE_APPEND | LOCK_EX
        );
    }
}
