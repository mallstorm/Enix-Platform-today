<?php
declare(strict_types=1);
/**
 * Vertical faces: every profile vertical has its own homepage markup, its own stylesheet
 * and (for shared-shell verticals) its own header/footer, so neighbours never share a face.
 */
$root = dirname(__DIR__);
$fail = [];
$checks = 0;
$assert = static function (bool $ok, string $msg) use (&$fail, &$checks): void { $checks++; if (!$ok) { $fail[] = $msg; } };

$sharedShell = ['hotel_residence', 'restaurant_delivery', 'auto_dealer', 'job_board', 'company_directory', 'knowledge_base', 'charity_foundation', 'sports_league', 'crypto_portfolio', 'saas_status'];
$ownShell = [
    'medical_clinic' => 'templates/_clinic/layout.php',
    'edu_academy' => 'templates/_academy/layout.php',
    'algo_portfolio' => 'templates/algo_portfolio/layout.php',
    'm3u_portal' => 'templates/m3u_portal/layout.php',
];
$verticals = array_merge($sharedShell, array_keys($ownShell));

$layout = (string)file_get_contents($root . '/templates/_vertical/layout.php');
$assert(str_contains($layout, "/partials/header.php") && str_contains($layout, "/partials/footer.php"), 'shared shell supports per-vertical header/footer');
$assert(str_contains($layout, "assets/verticals/"), 'shared shell links per-vertical stylesheet');
$assert(str_contains($layout, 'vf-<?=$h($verticalSlug)?>'), 'shared shell exposes vf-<slug> body class');

$data = (string)file_get_contents($root . '/templates/_structured_vertical/data.php');
$assert(str_contains($data, 'catch (\\Throwable $e)') && str_contains($data, 'error_log('), 'structured data loader has graceful fallback');
$assert(!str_contains($data, '<section'), 'structured data loader renders no markup');

$prefixes = [];
$cssHashes = [];
$faceHashes = [];
foreach ($verticals as $v) {
    $index = $root . "/templates/{$v}/home/index.php";
    $face = $root . "/templates/{$v}/home/face.php";
    $css = $root . "/assets/verticals/{$v}.css";
    $assert(is_file($face), "own face exists: {$v}");
    $assert(is_file($css), "own stylesheet exists: {$v}");
    $assert(str_contains((string)@file_get_contents($index), "/face.php"), "home entry renders own face: {$v}");
    $faceSrc = (string)@file_get_contents($face);
    $cssSrc = (string)@file_get_contents($css);
    $assert(!str_contains($faceSrc, 'native-home.php') && !str_contains($faceSrc, 'business-hero.php') && !str_contains($faceSrc, 'landing.php'), "face does not reuse shared landing: {$v}");
    $assert(str_contains($cssSrc, '@media'), "face stylesheet is responsive: {$v}");
    // Every rule outside @keyframes must be scoped to the vertical.
    $plain = preg_replace('#/\*.*?\*/#s', '', $cssSrc);
    $plain = preg_replace('#@keyframes[^{]+\{(?:[^{}]*\{[^{}]*\})*[^{}]*\}#', '', (string)$plain);
    preg_match_all('#([^{}@;]+)\{#', (string)$plain, $m);
    $unscoped = array_filter(array_map('trim', $m[1]), static fn($sel) => $sel !== '' && !str_starts_with($sel, '@') && !str_starts_with($sel, 'media') && !preg_match('/^(from|to|\d+%)$/', $sel) && !str_contains($sel, "vf-{$v}"));
    $assert(!$unscoped, "stylesheet rules are scoped to .vf-{$v}" . ($unscoped ? ' (' . implode(' | ', array_slice($unscoped, 0, 2)) . ')' : ''));
    preg_match('/class="([a-z]{2})-/', $faceSrc, $pm);
    $prefix = $pm[1] ?? '';
    $assert($prefix !== '', "face uses own class namespace: {$v}");
    $assert(!isset($prefixes[$prefix]), "class namespace '{$prefix}' is unique: {$v}");
    $prefixes[$prefix] = $v;
    $assert(!isset($cssHashes[md5($cssSrc)]) && !isset($faceHashes[md5($faceSrc)]), "face and stylesheet are not copies: {$v}");
    $cssHashes[md5($cssSrc)] = true;
    $faceHashes[md5($faceSrc)] = true;
}
foreach ($sharedShell as $v) {
    $assert(is_file($root . "/templates/{$v}/partials/header.php"), "own header: {$v}");
    $assert(is_file($root . "/templates/{$v}/partials/footer.php"), "own footer: {$v}");
}
foreach ($ownShell as $v => $rel) {
    $src = (string)file_get_contents($root . '/' . $rel);
    $assert(str_contains($src, "assets/verticals/{$v}.css"), "own shell links face stylesheet: {$v}");
    $assert(str_contains($src, "vf-{$v}"), "own shell exposes vf-{$v}: {$v}");
}
// Structured verticals keep the platform PII filter: faces must not read contacts around publicSnapshot().
foreach ($sharedShell as $v) {
    $src = (string)@file_get_contents($root . "/templates/{$v}/home/face.php");
    $assert(!preg_match("/\\['(phone|email|address)'\\]/", $src), "face does not expose filtered contact fields: {$v}");
}
// Home-only interactivity must not use blocking dialogs.
foreach ($verticals as $v) {
    $src = (string)@file_get_contents($root . "/templates/{$v}/home/face.php");
    $assert(!preg_match('/\b(alert|confirm|prompt)\s*\(/', $src), "face has no blocking dialogs: {$v}");
}

if ($fail) {
    fwrite(STDERR, "VERTICAL FACES: FAIL\n- " . implode("\n- ", $fail) . "\n");
    exit(1);
}
echo "VERTICAL FACES: PASS ({$checks} checks)\n";
