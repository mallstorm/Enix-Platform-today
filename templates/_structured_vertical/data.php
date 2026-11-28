<?php
/**
 * Data for a structured vertical page (no markup). Sets:
 *   $structured_module, $structured_snapshot, $structured_flash,
 *   $vfLookup(table, conditions, order, limit) — read-only public dictionaries
 *   (brands, categories, cities…) for the vertical's own homepage face.
 */
try {
    $structuredService = new \Enix\Services\StructuredVerticalService(($app ?? app())->getDatabase(), $verticalSlug);
    $structured_module = $structuredService->spec();
    // Controllers already pass a fresh snapshot for catalog pages; homepages load their own.
    $structured_snapshot = is_array($structured_snapshot ?? null) && isset($structured_snapshot['entities'])
        ? $structured_snapshot
        : $structuredService->publicSnapshot();
} catch (\Throwable $e) {
    error_log('[profile-home:' . (string)$verticalSlug . '] ' . $e->getMessage());
    $structuredService = null;
    $structured_module = \Enix\Modules\StructuredVerticalCatalog::get((string)$verticalSlug) ?? [];
    $structured_snapshot = ['module' => $structured_module, 'entities' => [], 'profile_unavailable' => true];
}
$structured_flash = $structured_flash ?? [];
$vfApp = $app ?? app();
$vfLookup = static function (string $table, array $conditions = [], string $order = 'id ASC', int $limit = 100) use ($vfApp): array {
    try {
        $rows = $vfApp->getDatabase()->findAll($table, $conditions, ['order' => $order, 'limit' => $limit]);
        return is_array($rows) ? $rows : [];
    } catch (\Throwable $e) {
        return [];
    }
};
$vfDetail = static function (string $slug) use (&$structuredService): ?array {
    try {
        return $structuredService ? $structuredService->publicDetail($slug) : null;
    } catch (\Throwable $e) {
        return null;
    }
};
$vfEntities = (array)($structured_snapshot['entities'] ?? []);
$vfBase = rtrim((string)($base_url ?? ''), '/');
$vfCatalog = !empty($structured_catalog_view);
$vfH = static fn($value): string => htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
$vfMoney = static fn($value, string $currency = 'RUB'): string => number_format((float)$value, ((float)$value === (float)(int)$value) ? 0 : 2, ',', ' ') . ' ' . ($currency === 'RUB' || $currency === '' ? '₽' : $currency);
