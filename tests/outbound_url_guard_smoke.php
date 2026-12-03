<?php
declare(strict_types=1);
define('CORE_DIR', dirname(__DIR__) . '/core');
require_once CORE_DIR . '/Security/OutboundUrlGuard.php';
use Enix\Security\OutboundUrlGuard as G;

foreach (['127.0.0.1','10.0.0.5','172.16.1.1','192.168.0.1','169.254.169.254','100.64.0.1','0.0.0.0','::1','fc00::1','fe80::1','::ffff:127.0.0.1','::ffff:10.0.0.1','64:ff9b::7f00:1'] as $ip) {
    assert(G::isPublicIp($ip) === false, "must reject $ip");
}
foreach (['8.8.8.8','1.1.1.1','2606:4700:4700::1111'] as $ip) {
    assert(G::isPublicIp($ip) === true, "must accept $ip");
}
foreach (['file:///etc/passwd','gopher://127.0.0.1/','http://user:pw@8.8.8.8/','http://127.0.0.1/','http://[::1]/','http://8.8.8.8:22/','http://localhost/','ftp://8.8.8.8/'] as $u) {
    $ok = false;
    try { G::validate($u); } catch (RuntimeException $e) { $ok = true; }
    assert($ok, "must reject $u");
}
assert(G::validate('https://8.8.8.8/x')['ips'] === ['8.8.8.8']);
assert(G::validate('http://127.0.0.1:8081/', true)['port'] === 8081);
echo "OK outbound_url_guard_smoke\n";
