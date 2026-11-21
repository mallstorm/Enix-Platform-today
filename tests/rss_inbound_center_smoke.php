<?php
$root = dirname(__DIR__);
define('ROOT_DIR', $root); define('CORE_DIR', $root . '/core');
require_once CORE_DIR . '/Autoloader.php';
\Enix\Core\Autoloader::register();
require_once $root . '/core/Services/RssInboundCenterService.php';
require_once $root . '/core/Services/RssInboundReadinessService.php';

$service = new \Enix\Services\RssInboundCenterService(null, $root, []);
$xml = <<<XML
<?xml version="1.0" encoding="UTF-8"?>
<rss version="2.0" xmlns:media="http://search.yahoo.com/mrss/" xmlns:content="http://purl.org/rss/1.0/modules/content/">
  <channel>
    <title>Test</title>
    <item>
      <title>Тестовая новость RSS</title>
      <link>https://example.com/news/1</link>
      <guid>guid-1</guid>
      <pubDate>Sat, 27 Jun 2026 12:00:00 +0000</pubDate>
      <description>Краткое описание</description>
      <media:thumbnail url="https://example.com/image.jpg" />
      <content:encoded><![CDATA[<p>Полный текст <strong>новости</strong></p>]]></content:encoded>
    </item>
  </channel>
</rss>
XML;
$items = $service->parseFeedStringForTest($xml);
if (count($items) !== 1 || ($items[0]['title'] ?? '') !== 'Тестовая новость RSS') {
    fwrite(STDERR, "RSS parser failed\n");
    exit(1);
}
$qa = (new \Enix\Services\RssInboundReadinessService($root))->run();
if ((int)($qa['score'] ?? 0) < 90) {
    fwrite(STDERR, "Readiness too low: " . ($qa['score'] ?? 'n/a') . "\n");
    exit(1);
}
echo "RSS Inbound Center smoke OK\n";
