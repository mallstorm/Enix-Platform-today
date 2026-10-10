<?php
define('ROOT_DIR', dirname(__DIR__));
define('CORE_DIR', ROOT_DIR . '/core');
define('DATA_DIR', ROOT_DIR . '/data');
define('CACHE_DIR', ROOT_DIR . '/cache');
require_once CORE_DIR . '/Autoloader.php';
\Enix\Core\Autoloader::register();

$ref = new ReflectionClass(\Enix\Database\FailoverMirrorWorker::class);
$worker = $ref->newInstanceWithoutConstructor();
$method = $ref->getMethod('adaptiveProfile');
$method->setAccessible(true);

$cases = [
    [0, 1, 100, 'idle'],
    [1, 10, 300, 'maintenance'],
    [100, 10, 300, 'maintenance'],
    [101, 25, 750, 'balanced'],
    [500, 25, 750, 'balanced'],
    [501, 40, 1200, 'intensive'],
    [2000, 40, 1200, 'intensive'],
    [2001, 60, 1800, 'turbo'],
];
foreach ($cases as [$pending, $batch, $budget, $tier]) {
    $profile = $method->invoke($worker, $pending, []);
    if ((int)$profile['batch_size'] !== $batch || (int)$profile['budget_ms'] !== $budget || (string)$profile['tier'] !== $tier) {
        throw new RuntimeException('Adaptive profile mismatch for pending=' . $pending . ': ' . json_encode($profile));
    }
}

$stressed = $method->invoke($worker, 2500, [
    'mirror_worker_last_errors' => 1,
    'mirror_worker_effective_budget_ms' => 1800,
    'mirror_worker_last_processing_ms' => 100,
]);
if ((int)$stressed['batch_size'] !== 40 || (int)$stressed['budget_ms'] !== 1200 || (string)$stressed['downshift_reason'] !== 'previous_errors') {
    throw new RuntimeException('Error downshift failed: ' . json_encode($stressed));
}

$nearBudget = $method->invoke($worker, 800, [
    'mirror_worker_effective_budget_ms' => 1200,
    'mirror_worker_last_processing_ms' => 1020,
    'mirror_worker_effective_batch_size' => 40,
    'mirror_worker_last_processed' => 30,
]);
if ((int)$nearBudget['batch_size'] !== 25 || (string)$nearBudget['downshift_reason'] !== 'previous_budget_above_85_percent') {
    throw new RuntimeException('85 percent incomplete-batch downshift failed: ' . json_encode($nearBudget));
}

$completedNearBudget = $method->invoke($worker, 800, [
    'mirror_worker_effective_budget_ms' => 1200,
    'mirror_worker_last_processing_ms' => 1150,
    'mirror_worker_effective_batch_size' => 40,
    'mirror_worker_last_processed' => 40,
]);
if ((int)$completedNearBudget['batch_size'] !== 40 || (string)$completedNearBudget['downshift_reason'] !== '') {
    throw new RuntimeException('Completed batch was downshifted unnecessarily: ' . json_encode($completedNearBudget));
}

echo "OK: adaptive pulse profiles and downshift policy\n";
