<?php
declare(strict_types=1);

$root = dirname(__DIR__);
define('ROOT_DIR', $root);
define('CORE_DIR', $root . '/core');
require CORE_DIR . '/Autoloader.php';
\Enix\Core\Autoloader::register();

function check(bool $ok, string $message): void
{
    if (!$ok) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
}

function tarHeader(string $name, string $content = '', string $type = '0', string $link = ''): string
{
    $size = $type === '0' || $type === "\0" ? strlen($content) : 0;
    $field = static fn(int $value, int $length): string => str_pad(decoct($value), $length - 1, '0', STR_PAD_LEFT) . "\0";
    $header = str_pad(substr($name, 0, 100), 100, "\0")
        . $field(0644, 8)
        . $field(0, 8)
        . $field(0, 8)
        . $field($size, 12)
        . $field(time(), 12)
        . str_repeat(' ', 8)
        . $type
        . str_pad(substr($link, 0, 100), 100, "\0")
        . "ustar\0"
        . "00"
        . str_pad('enix', 32, "\0")
        . str_pad('enix', 32, "\0")
        . $field(0, 8)
        . $field(0, 8)
        . str_repeat("\0", 155)
        . str_repeat("\0", 12);
    $header = substr($header, 0, 512);
    $sum = 0;
    for ($i = 0; $i < 512; $i++) {
        $sum += ord($header[$i]);
    }
    $checksum = str_pad(decoct($sum), 6, '0', STR_PAD_LEFT) . "\0 ";
    return substr_replace($header, $checksum, 148, 8);
}

/** @param list<array{name:string,content?:string,type?:string,link?:string}> $entries */
function writeTar(string $path, array $entries): void
{
    $out = fopen($path, 'wb');
    if (!is_resource($out)) {
        throw new RuntimeException('cannot create tar');
    }
    foreach ($entries as $entry) {
        $name = (string)$entry['name'];
        $content = (string)($entry['content'] ?? '');
        $type = (string)($entry['type'] ?? '0');
        fwrite($out, tarHeader($name, $content, $type, (string)($entry['link'] ?? '')));
        if ($type === '0' || $type === "\0") {
            fwrite($out, $content);
            $padding = (512 - (strlen($content) % 512)) % 512;
            if ($padding > 0) {
                fwrite($out, str_repeat("\0", $padding));
            }
        }
    }
    fwrite($out, str_repeat("\0", 1024));
    fclose($out);
}

$tmp = sys_get_temp_dir() . '/enix_update_security_' . bin2hex(random_bytes(5));
mkdir($tmp, 0755, true);

// Safe TAR extraction is entry-by-entry and rejects traversal/special/conflicts.
$validTar = $tmp . '/valid.tar';
writeTar($validTar, [
    ['name' => 'admin/', 'type' => '5'],
    ['name' => 'admin/demo.php', 'content' => "<?php echo 'ok';\n"],
]);
$target = $tmp . '/valid-out';
$report = \Enix\Update\SafeArchiveExtractor::extract($validTar, $target, 'tar', ['max_entry_size' => 1024]);
check(($report['entries'] ?? 0) === 2, 'valid TAR entry count');
check(is_file($target . '/admin/demo.php'), 'valid TAR extracted');

foreach ([
    'traversal' => [['name' => '../outside.php', 'content' => 'x']],
    'symlink' => [['name' => 'admin/link', 'type' => '2', 'link' => '/etc/passwd']],
    'path-conflict' => [['name' => 'admin', 'content' => 'x'], ['name' => 'admin/demo.php', 'content' => 'y']],
] as $name => $entries) {
    $tar = $tmp . '/' . $name . '.tar';
    writeTar($tar, $entries);
    $failed = false;
    try {
        \Enix\Update\SafeArchiveExtractor::extract($tar, $tmp . '/' . $name . '-out', 'tar');
    } catch (Throwable $e) {
        $failed = true;
    }
    check($failed, $name . ' TAR rejected');
}

$oversizeTar = $tmp . '/oversize.tar';
writeTar($oversizeTar, [['name' => 'admin/a.txt', 'content' => '1234']]);
$failed = false;
try {
    \Enix\Update\SafeArchiveExtractor::extract($oversizeTar, $tmp . '/oversize-out', 'tar', ['max_entry_size' => 3]);
} catch (Throwable $e) {
    $failed = true;
}
check($failed, 'entry size limit enforced');

// Strict inventory + local-owner gate.
$pkg = $tmp . '/package';
mkdir($pkg . '/admin', 0755, true);
file_put_contents($pkg . '/admin/demo.php', "<?php return 'demo';\n");
file_put_contents($pkg . '/RELEASE.json', "{\"version\":\"2.3.46n16\"}\n");
$files = [
    'admin/demo.php' => hash_file('sha256', $pkg . '/admin/demo.php'),
    'RELEASE.json' => hash_file('sha256', $pkg . '/RELEASE.json'),
];
$manifest = [
    'package_id' => 'enix-update-security-smoke',
    'package_type' => 'fix_only',
    'source_version' => ['2.3.46n16', '2.3'],
    'target_version' => '2.3.46n16',
    'release_branch' => '2.3',
    'target_branch' => '2.3',
    'min_php' => '8.1.0',
    'max_php' => '8.9.99',
    'required_extensions' => [],
    'files' => $files,
    'migrations' => [],
    'affected_tables' => [],
    'required_free_disk' => 0,
    'estimated_operation_class' => 'small',
    'rollback_strategy' => 'file_snapshot',
    'update_class' => 'files_only',
    'signature' => ['algorithm' => 'local-owner', 'key_id' => 'site-owner', 'value' => 'explicit-confirmation'],
];
file_put_contents($pkg . '/enix-release.json', json_encode($manifest, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));

$runtime = ['environment' => 'production', 'current_version' => '2.3.46n16', 'current_branch' => '2.3'];
$analysis = \Enix\Update\UpdateManifestVerifier::validate($manifest, $pkg, $runtime);
check(!empty($analysis['ok']), 'local-owner files-only package can be analyzed');
check(!empty($analysis['signature']['requires_confirmation']), 'local-owner requires explicit confirmation');
check(empty($analysis['signature']['verified']), 'local-owner is not silently trusted');
$approved = \Enix\Update\UpdateManifestVerifier::validate($manifest, $pkg, $runtime + ['local_owner_approved' => true]);
check(!empty($approved['ok']) && !empty($approved['signature']['verified']), 'local-owner explicit approval accepted');

$tampered = $manifest;
file_put_contents($pkg . '/admin/demo.php', "tampered\n");
$r = \Enix\Update\UpdateManifestVerifier::validate($tampered, $pkg, $runtime + ['local_owner_approved' => true]);
check(empty($r['ok']) && str_contains(implode(' ', $r['errors']), 'SHA-256'), 'tampered payload rejected');
file_put_contents($pkg . '/admin/demo.php', "<?php return 'demo';\n");
file_put_contents($pkg . '/undeclared.txt', 'x');
$r = \Enix\Update\UpdateManifestVerifier::validate($manifest, $pkg, $runtime + ['local_owner_approved' => true]);
check(empty($r['ok']) && str_contains(implode(' ', $r['errors']), 'незадекларированный'), 'undeclared payload rejected');
unlink($pkg . '/undeclared.txt');

$dbLocal = $manifest;
$dbLocal['update_class'] = 'mixed';
$dbLocal['migrations'] = [['id' => 'm-test', 'path' => 'data/migrations/m-test.php', 'type' => 'php']];
$dbLocal['affected_tables'] = ['posts'];
$r = \Enix\Update\UpdateManifestVerifier::validate($dbLocal, $pkg, $runtime + ['local_owner_approved' => true]);
check(empty($r['ok']) && str_contains(implode(' ', $r['errors']), 'local-owner'), 'local-owner DB package rejected');

$service = (string)file_get_contents($root . '/admin/services/AdminUpdateCenterService.php');
$controller = (string)file_get_contents($root . '/admin/controllers/UpdatesController.php');
$view = (string)file_get_contents($root . '/admin/views/updates/index.php');
check(str_contains($service, 'SafeArchiveExtractor::extract'), 'Update Center uses safe extractor');
check(!str_contains($service, 'extractTo('), 'unsafe bulk extractTo removed');
check(!str_contains($service, 'new PharData'), 'PharData bulk extraction removed');
check(str_contains($service, 'verifyApplyIntegrity'), 'archive/staging revalidated at apply');
check(str_contains($controller, "confirm_local_owner"), 'controller passes local-owner confirmation');
check(str_contains($view, 'update-local-owner-confirmation'), 'separate local-owner checkbox rendered');

echo "stabilization_0125_update_security_smoke: OK\n";
