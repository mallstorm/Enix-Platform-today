<?php
namespace Enix\Services;

use Enix\Core\ConfigVault;
use Throwable;

/**
 * Public/runtime facade for ProductVerticalCatalogService.
 *
 * The legacy catalog still owns definitions and preview sample_items, but
 * production public routes must never render those samples as real content.
 * Samples are exposed only in an explicit demo/preview/development mode.
 */
final class ProductVerticalRuntimeCatalogService
{
    private ProductVerticalCatalogService $catalog;
    /** @var array<string,mixed> */
    private array $config = [];

    public function __construct($db = null, ?string $rootDir = null)
    {
        $root = rtrim($rootDir ?: (defined('ROOT_DIR') ? ROOT_DIR : dirname(__DIR__, 2)), '/\\');
        try {
            $this->config = ConfigVault::load($root . '/data');
        } catch (Throwable $e) {
            $this->config = (array)($GLOBALS['config'] ?? []);
        }
        $this->catalog = new ProductVerticalCatalogService($db, $root);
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
        return $this->isPersistedRuntimeItem($item) ? $item : null;
    }

    /** @return array<string,mixed> */
    public function saveLead(string $slug, array $payload): array
    {
        return $this->catalog->saveLead($slug, $payload);
    }

    /** @return array<int,array<string,mixed>> */
    public function recentLeads(int $limit = 50): array
    {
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
}
