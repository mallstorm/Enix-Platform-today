<?php
try {
    $service = new \Enix\Services\StructuredVerticalService(($app ?? app())->getDatabase(), $verticalSlug);
    $structured_module = $service->spec();
    $structured_snapshot = $service->publicSnapshot();
} catch (\Throwable $e) {
    error_log('[profile-home:' . (string)$verticalSlug . '] ' . $e->getMessage());
    $structured_module = \Enix\Modules\StructuredVerticalCatalog::get((string)$verticalSlug) ?? [];
    $structured_snapshot = [
        'module' => $structured_module,
        'entities' => [],
        'profile_unavailable' => true,
    ];
}
$structured_flash = [];
require __DIR__ . '/native-home.php';
