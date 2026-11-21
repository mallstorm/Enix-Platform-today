<?php
$root = dirname(__DIR__);
$file = $root . '/templates/m3u_portal/home/index.php';
$src = file_get_contents($file) ?: '';
$ok = true;
$messages = [];
if (strpos($src, '$app->getDatabase()') !== false) {
    $ok = false;
    $messages[] = 'M3U home template must not directly call $app because template data may not expose it in older cache/runtime states.';
}
foreach (['function_exists(\'app\')', 'instanceof \\Enix\\Core\\Application', 'try {', "require dirname(__DIR__) . '/m3u_portal/index.php'"] as $needle) {
    if (strpos($src, $needle) === false) {
        $ok = false;
        $messages[] = 'Missing M3U home safety marker: ' . $needle;
    }
}
if (!$ok) {
    fwrite(STDERR, implode("\n", $messages) . "\n");
    exit(1);
}
echo "M3U PORTAL HOME STATIC: PASS\n";
