<?php
$root = dirname(__DIR__);
$view = (string)file_get_contents($root . '/admin/views/failover/index.php');

$checks = [
    ['data-pulse-effective-budget="<?= $workerEffectiveBudget ?>"', 'form runtime budget attribute is namespaced'],
    ['data-effective-budget-label', 'visible budget label has a dedicated selector'],
    ["text('[data-effective-budget-label]',detail.effective_budget_ms)", 'heartbeat updates only the visible budget label'],
    ["setAttribute('data-pulse-effective-budget'", 'heartbeat updates only the namespaced form attribute'],
    ["getAttribute('data-pulse-effective-budget')", 'mode switch reads the namespaced form attribute'],
];

foreach ($checks as [$needle, $label]) {
    if (strpos($view, $needle) === false) {
        throw new RuntimeException('Missing ' . $label . ': ' . $needle);
    }
}

$forbidden = [
    "text('[data-effective-budget]',detail.effective_budget_ms)",
    "setAttribute('data-effective-budget'",
    "getAttribute('data-effective-budget')",
];
foreach ($forbidden as $needle) {
    if (strpos($view, $needle) !== false) {
        throw new RuntimeException('Dangerous DOM selector collision remains: ' . $needle);
    }
}


$formLine = '';
foreach (preg_split('/\R/', $view) as $line) {
    if (strpos($line, 'id="failoverPulseForm"') !== false) { $formLine = $line; break; }
}
if ($formLine === '' || strpos($formLine, 'data-pulse-effective-budget=') === false) {
    throw new RuntimeException('Pulse form does not expose the namespaced effective budget attribute.');
}
if (strpos($formLine, 'data-effective-budget=') !== false) {
    throw new RuntimeException('Pulse form still exposes the old visible-label selector.');
}

echo "OK: heartbeat cannot replace the pulse form with a budget number\n";
