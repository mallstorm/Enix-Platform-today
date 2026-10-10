<?php
namespace Enix\Services;

use Throwable;

/**
 * ENIX iCrawl Service.
 * Анализ внешнего ресурса перед подключением: RSS/Atom/Sitemap/robots/OG/Schema,
 * техническая пригодность извлечения и рекомендация режима источника.
 */
final class RssIcrawlService
{
    private $db;
    private string $rootDir;
    private string $dataDir;
    private int $timeout = 12;
    private int $maxBytes = 3145728;
    private string $ua = 'ENIX RSS Inbound Center iCrawl/1.0';
    private bool $allowInsecureTls = false;

    public function __construct($db = null, ?string $rootDir = null, array $config = [])
    {
        $this->db = $db;
        $this->rootDir = rtrim((string)($rootDir ?: (defined('ROOT_DIR') ? ROOT_DIR : dirname(__DIR__, 2))), '/\\');
        $this->dataDir = $this->rootDir . '/data/rss_inbound';
        $this->allowInsecureTls = !empty($config['rss_allow_insecure_tls'])
            || !empty($config['rss']['allow_insecure_tls']);
        if (!is_dir($this->dataDir)) { @mkdir($this->dataDir, 0755, true); }
        $this->ensureSchema();
    }

    /** @return array<int,array<string,mixed>> */
    public function recentReports(int $limit = 10): array
    {
        try {
            if ($this->db) {
                $rows = $this->db->findAll('rss_icrawl_reports', [], ['order'=>'id DESC', 'limit'=>$limit]);
                return is_array($rows) ? array_map(fn($r) => is_array($r) ? $this->backfillDisplayTitle($r) : $r, $rows) : [];
            }
        } catch (Throwable $e) {}
        $rows = $this->readJson('icrawl_reports.json');
        usort($rows, static fn($a,$b)=>(int)($b['id'] ?? 0) <=> (int)($a['id'] ?? 0));
        return array_map(fn($r) => is_array($r) ? $this->backfillDisplayTitle($r) : $r, array_slice($rows, 0, $limit));
    }

    /** @return array<string,mixed>|null */
    public function findReport(int $id): ?array
    {
        try { if ($this->db) { $r = $this->db->findOne('rss_icrawl_reports', ['id'=>$id]); return is_array($r) ? $this->inflateReport($r) : null; } } catch (Throwable $e) {}
        foreach ($this->readJson('icrawl_reports.json') as $row) { if ((int)($row['id'] ?? 0) === $id) { return $this->inflateReport($row); } }
        return null;
    }

    /** @return array<string,mixed> */
    public function analyze(string $url, string $mode = 'quick'): array
    {
        $url = $this->normalizeInputUrl($url);
        if (!$this->isPublicHttpUrl($url)) { return ['ok'=>false, 'message'=>'Нужен публичный http/https URL. Localhost, приватные IP и служебные адреса запрещены.']; }
        $mode = in_array($mode, ['quick','deep'], true) ? $mode : 'quick';
        $started = microtime(true);
        $warnings = [];
        $found = [];
        $behavior = ['url'=>$url, 'normalized_host'=>(string)parse_url($url, PHP_URL_HOST), 'mode'=>$mode];
        $html = '';
        try {
            $response = $this->fetchWithMeta($url, $this->maxBytes);
            $html = (string)$response['body'];
            $behavior += $response['meta'];
        } catch (Throwable $e) {
            $warnings[] = 'Главная страница или раздел не получены: ' . $e->getMessage();
        }

        $origin = $this->origin($url);
        $robots = $this->checkRobots($origin);
        $feeds = $this->discoverFeeds($url, $html, $mode === 'deep');
        $feeds = $this->enrichFeeds($feeds, $mode === 'deep');
        $sitemaps = $this->discoverSitemaps($url, $robots, $mode === 'deep');
        $sitemaps = $this->enrichSitemaps($sitemaps, $mode === 'deep');
        $og = $html !== '' ? $this->extractMeta($html) : [];
        $schema = $html !== '' ? $this->extractSchemaTypes($html) : [];
        $links = $html !== '' ? $this->sampleLinks($html, $url, $mode === 'deep' ? 50 : 15) : [];
        $candidateUrls = $this->candidateArticleUrls($feeds, $sitemaps, $links, $url, $mode === 'deep' ? 14 : 7);
        $sampleArticles = $this->analyzeArticleSamples($candidateUrls, $mode === 'deep' ? 6 : 3);
        $topic = $this->guessTopic($html, $url, $feeds, $candidateUrls ?: $links);
        $pageTitle = $this->titleTag($html);
        $description = (string)($og['description'] ?? $og['og:description'] ?? '');
        $siteTitle = $this->bestDisplayTitle($html, $url, $og, $pageTitle, $description);
        $extractability = $this->extractability($html, $feeds, $sitemaps, $candidateUrls ?: $links, $og, $schema, $sampleArticles);
        $score = $this->score($extractability, $behavior, $robots, $warnings);
        $recommended = $this->recommendMode($extractability, $score);
        $sourceMatrix = $this->sourceMatrix($recommended, $score, $feeds, $sitemaps, $candidateUrls, $sampleArticles, $extractability);
        $recommendedPlan = $this->recommendedPlan($recommended, $score, $feeds, $sitemaps, $sampleArticles, $extractability);
        $selectorSuggestions = $this->buildSelectorSuggestions($html, $url, $sampleArticles, $extractability);

        $report = [
            'ok'=>true,
            'message'=>'iCrawl проверка завершена.',
            'url'=>$url,
            'normalized_host'=>(string)parse_url($url, PHP_URL_HOST),
            'mode'=>$mode,
            'status'=>'done',
            'score'=>$score,
            'recommended_mode'=>$recommended,
            'title'=>$siteTitle,
            'display_title'=>$siteTitle,
            'page_title'=>$this->cleanTitle($pageTitle),
            'site_name'=>$this->cleanTitle((string)($og['og:site_name'] ?? '')),
            'description'=>$description,
            'topic_guess'=>$topic,
            'language'=>$this->detectLanguage($html),
            'has_rss'=>!empty($feeds['rss']) ? 1 : 0,
            'has_atom'=>!empty($feeds['atom']) ? 1 : 0,
            'has_sitemap'=>!empty($sitemaps['sitemap']) ? 1 : 0,
            'has_news_sitemap'=>!empty($sitemaps['news_sitemap']) ? 1 : 0,
            'has_robots'=>!empty($robots['exists']) ? 1 : 0,
            'has_og'=>!empty($og) ? 1 : 0,
            'has_schema_article'=>in_array('Article', $schema, true) || in_array('NewsArticle', $schema, true) || in_array('BlogPosting', $schema, true) ? 1 : 0,
            'behavior'=>$behavior + ['duration_ms'=>(int)round((microtime(true)-$started)*1000)],
            'robots'=>$robots,
            'feeds'=>$feeds,
            'sitemaps'=>$sitemaps,
            'sample_urls'=>$candidateUrls ?: $links,
            'sample_articles'=>$sampleArticles,
            'source_matrix'=>$sourceMatrix,
            'recommended_plan'=>$recommendedPlan,
            'extraction_profile'=>$this->extractionProfile($feeds, $sitemaps, $sampleArticles, $candidateUrls),
            'selector_suggestions'=>$selectorSuggestions,
            'extractability'=>$extractability,
            'warnings'=>$warnings,
            'sections'=>$this->humanSections($score, $recommended, $extractability, $behavior, $robots, $warnings),
        ];
        $report['id'] = $this->storeReport($report);
        return $report;
    }

    /** @return array<string,mixed> */
    public function buildSourcePayload(array $report, string $type = ''): array
    {
        $type = $type ?: (string)($report['recommended_mode'] ?? 'rss');
        $feeds = (array)($report['feeds'] ?? []);
        $sitemaps = (array)($report['sitemaps'] ?? []);
        $url = (string)($report['url'] ?? '');
        if ($type === 'rss') { $url = (string)($feeds['rss'][0]['url'] ?? $url); }
        elseif ($type === 'atom') { $url = (string)($feeds['atom'][0]['url'] ?? $url); }
        elseif ($type === 'news_sitemap') { $url = (string)($sitemaps['news_sitemap'][0]['url'] ?? $url); }
        elseif ($type === 'sitemap') { $url = (string)($sitemaps['sitemap'][0]['url'] ?? $url); }
        elseif ($type === 'html_crawl') { $type = 'crawl'; }
        elseif (!in_array($type, ['rss','atom','crawl','sitemap','news_sitemap','spider_auto'], true)) { $type = 'spider_auto'; }
        $payload = [
            'title' => 'iCrawl: ' . $this->sourceTitle($report, $url),
            'type' => $type,
            'url' => $url,
            'enabled' => 0,
            'import_mode' => 'moderation',
            'fetch_interval_minutes' => 60,
            'item_limit' => 10,
            'download_images' => 1,
            'localize_content_images' => 1,
            'append_source_link' => 1,
            'fetch_detail' => 1,
            'fetch_og_image' => 1,
            'respect_robots' => 1,
            'spider_mode' => $type === 'news_sitemap' ? 'news_sitemap' : ($type === 'sitemap' ? 'sitemap' : 'hybrid'),
            'spider_depth' => 1,
            'spider_page_limit' => 20,
            'spider_min_score' => max(35, min(70, (int)($report['score'] ?? 50) - 15)),
            'spider_include_url' => implode("
", array_slice((array)($report['sections']['suggested_include_filters'] ?? []), 0, 5)),
            'spider_exclude_url' => "/login
/search
/tag
/account
/cart
/chronicle
/photo
/video
/theme",
        ];
        if ($type === 'crawl') {
            $sel = (array)($report['selector_suggestions'] ?? []);
            foreach (['card_selector','title_selector','link_selector','date_selector','image_selector','excerpt_selector','content_selector','detail_title_selector','detail_date_selector','detail_image_selector','detail_excerpt_selector','next_page_selector','pagination_selector'] as $key) {
                if (!empty($sel[$key])) { $payload[$key] = (string)$sel[$key]; }
            }
            $payload['icrawl_selector_confidence'] = (string)(int)($sel['confidence'] ?? 0);
            $payload['icrawl_selector_note'] = (string)($sel['note'] ?? '');
            $payload['crawl_mode'] = !empty($payload['next_page_selector']) ? 'pagination' : 'list_detail';
            $payload['base_url'] = (string)($report['url'] ?? $url);
            $payload['fetch_detail'] = 1;
            $payload['fetch_og_image'] = 1;
            $payload['item_limit'] = 10;
        }
        return $payload;
    }



    /** @return array<string,mixed> */
    public function deleteReport(int $id): array
    {
        if ($id <= 0) { return ['ok'=>false, 'message'=>'Не выбран iCrawl отчёт для удаления.']; }
        try {
            if ($this->db) {
                $this->db->delete('rss_icrawl_reports', ['id'=>$id]);
                return ['ok'=>true, 'message'=>'iCrawl отчёт удалён.', 'details'=>['deleted'=>$id]];
            }
        } catch (Throwable $e) {}
        $rows = $this->readJson('icrawl_reports.json');
        $before = count($rows);
        $rows = array_values(array_filter($rows, static fn($r) => (int)($r['id'] ?? 0) !== $id));
        $this->writeJson('icrawl_reports.json', $rows);
        return ['ok'=>true, 'message'=>$before === count($rows) ? 'iCrawl отчёт уже отсутствует.' : 'iCrawl отчёт удалён.', 'details'=>['deleted'=>$before-count($rows)]];
    }

    /** @return array<string,mixed> */
    public function clearReports(): array
    {
        try {
            if ($this->db) {
                $count = count($this->recentReports(1000));
                $this->db->query('DELETE FROM {rss_icrawl_reports}');
                return ['ok'=>true, 'message'=>'История iCrawl очищена.', 'details'=>['deleted'=>$count]];
            }
        } catch (Throwable $e) {}
        $rows = $this->readJson('icrawl_reports.json');
        $count = count($rows);
        $this->writeJson('icrawl_reports.json', []);
        return ['ok'=>true, 'message'=>'История iCrawl очищена.', 'details'=>['deleted'=>$count]];
    }

    /** @return array<string,mixed> */
    private function buildSelectorSuggestions(string $html, string $url, array $sampleArticles, array $extractability): array
    {
        $suggestions = [
            'card_selector' => '',
            'title_selector' => '',
            'link_selector' => '',
            'date_selector' => '',
            'image_selector' => '',
            'excerpt_selector' => '',
            'content_selector' => 'article',
            'detail_title_selector' => 'h1',
            'detail_date_selector' => 'time',
            'detail_image_selector' => 'meta[property="og:image"]',
            'detail_excerpt_selector' => 'meta[name="description"]',
            'next_page_selector' => '',
            'pagination_selector' => '',
            'confidence' => 0,
            'note' => '',
        ];
        $candidates = [
            ['selector'=>'article', 'title'=>'h2 a', 'link'=>'a', 'image'=>'img', 'date'=>'time'],
            ['selector'=>'.news-item', 'title'=>'a', 'link'=>'a', 'image'=>'img', 'date'=>'time'],
            ['selector'=>'.news', 'title'=>'a', 'link'=>'a', 'image'=>'img', 'date'=>'time'],
            ['selector'=>'.news-list__item', 'title'=>'a', 'link'=>'a', 'image'=>'img', 'date'=>'time'],
            ['selector'=>'.news-feed__item', 'title'=>'a', 'link'=>'a', 'image'=>'img', 'date'=>'time'],
            ['selector'=>'.feed__item', 'title'=>'a', 'link'=>'a', 'image'=>'img', 'date'=>'time'],
            ['selector'=>'.timeline__item', 'title'=>'a', 'link'=>'a', 'image'=>'img', 'date'=>'time'],
            ['selector'=>'.rubric-list__item', 'title'=>'a', 'link'=>'a', 'image'=>'img', 'date'=>'time'],
            ['selector'=>'.article-list__item', 'title'=>'a', 'link'=>'a', 'image'=>'img', 'date'=>'time'],
            ['selector'=>'.item', 'title'=>'a', 'link'=>'a', 'image'=>'img', 'date'=>'time'],
            ['selector'=>'.card', 'title'=>'a', 'link'=>'a', 'image'=>'img', 'date'=>'time'],
            ['selector'=>'.post', 'title'=>'a', 'link'=>'a', 'image'=>'img', 'date'=>'time'],
            ['selector'=>'.entry', 'title'=>'a', 'link'=>'a', 'image'=>'img', 'date'=>'time'],
        ];
        foreach ($this->dynamicListSelectorCandidates($html) as $candidate) {
            $candidates[] = $candidate;
        }
        $best = ['score'=>0];
        foreach ($candidates as $candidate) {
            $count = $this->selectorCount($html, (string)$candidate['selector']);
            if ($count < 2) { continue; }
            $score = min(50, $count * 8);
            if ($this->selectorCount($html, (string)$candidate['selector'] . ' ' . (string)$candidate['title']) > 0) { $score += 15; }
            if ($this->selectorCount($html, (string)$candidate['selector'] . ' img') > 0) { $score += 12; }
            if ($this->selectorCount($html, (string)$candidate['selector'] . ' time') > 0) { $score += 8; }
            if ($score > (int)$best['score']) { $best = $candidate + ['score'=>$score, 'count'=>$count]; }
        }
        if (!empty($best['selector'])) {
            $suggestions['card_selector'] = (string)$best['selector'];
            $suggestions['title_selector'] = (string)($best['title'] ?? 'a');
            $suggestions['link_selector'] = (string)($best['link'] ?? 'a');
            $suggestions['image_selector'] = (string)($best['image'] ?? 'img');
            $suggestions['date_selector'] = (string)($best['date'] ?? 'time');
            $suggestions['excerpt_selector'] = 'p';
            $suggestions['confidence'] = min(92, (int)$best['score']);
            $suggestions['selector_count'] = (int)($best['count'] ?? 0);
            $suggestions['auto_generated'] = 1;
            $suggestions['note'] = 'Найден повторяющийся шаблон карточек: ' . (string)$best['selector'] . ' (' . (int)($best['count'] ?? 0) . ' шт.).';
        } else {
            $suggestions['confidence'] = (int)max(0, min(55, (($extractability['titles'] ?? 0) + ($extractability['text'] ?? 0)) / 4));
            $suggestions['note'] = 'Повторяющийся шаблон карточек не определён уверенно. HTML Crawl возможен как ручной fallback.';
        }
        foreach (['.article-content','.post-content','.entry-content','.article__text','.news-text','main','article'] as $sel) {
            if ($this->selectorCount($html, $sel) > 0) { $suggestions['content_selector'] = $sel; break; }
        }
        foreach (['a.next','.next a','.pagination a[rel="next"]','.pagination a'] as $sel) {
            if ($this->selectorCount($html, $sel) > 0) { $suggestions['next_page_selector'] = $sel; $suggestions['pagination_selector'] = '.pagination a'; break; }
        }
        if ($sampleArticles) { $suggestions['confidence'] = max((int)$suggestions['confidence'], min(96, (int)round(array_sum(array_map(static fn($a)=>(int)($a['score'] ?? 0), $sampleArticles))/max(1,count($sampleArticles))) - 8)); }
        $suggestions['confidence_label'] = ((int)$suggestions['confidence'] >= 70) ? 'высокая' : (((int)$suggestions['confidence'] >= 45) ? 'средняя' : 'низкая');
        return $suggestions;
    }

    /** @return array<int,array<string,string>> */
    private function dynamicListSelectorCandidates(string $html): array
    {
        $out = [];
        if (!preg_match_all('/class=["\']([^"\']+)["\']/i', $html, $m)) { return $out; }
        $counts = [];
        foreach ($m[1] as $classes) {
            foreach (preg_split('/\s+/', trim((string)$classes)) ?: [] as $class) {
                $class = trim($class);
                if ($class === '' || strlen($class) < 3) { continue; }
                if (!preg_match('/(news|post|article|entry|story|item|card|feed|list|timeline|rubric|material|teaser)/i', $class)) { continue; }
                $counts[$class] = ($counts[$class] ?? 0) + 1;
            }
        }
        arsort($counts);
        foreach (array_slice($counts, 0, 18, true) as $class => $count) {
            if ($count < 2) { continue; }
            $out[] = ['selector'=>'.' . $class, 'title'=>'a', 'link'=>'a', 'image'=>'img', 'date'=>'time'];
        }
        return $out;
    }

    private function selectorCount(string $html, string $selector): int
    {
        $selector = trim($selector);
        if ($selector === '') { return 0; }
        if (!class_exists('DOMDocument') || !class_exists('DOMXPath')) {
            if ($selector === 'article') { return substr_count(strtolower($html), '<article'); }
            if (preg_match('/^\.([a-z0-9_-]+)$/i', $selector, $m)) { return preg_match_all('/class=["\'][^"\']*' . preg_quote($m[1], '/') . '[^"\']*["\']/i', $html); }
            if ($selector === 'img') { return substr_count(strtolower($html), '<img'); }
            if ($selector === 'time') { return substr_count(strtolower($html), '<time'); }
            return 0;
        }
        try { $dom = $this->dom($html); $xp = new \DOMXPath($dom); $nodes = $xp->query($this->cssToXpath($selector)); return $nodes ? (int)$nodes->length : 0; } catch (Throwable $e) { return 0; }
    }

    private function dom(string $html): \DOMDocument
    {
        $dom = new \DOMDocument('1.0', 'UTF-8');
        libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NOWARNING | LIBXML_NOERROR);
        libxml_clear_errors();
        return $dom;
    }

    private function cssToXpath(string $selector): string
    {
        $selector = trim((string)explode(',', $selector)[0]);
        if ($selector === '') { return './/*'; }
        $parts = preg_split('/\s+/', $selector) ?: [];
        $segments = [];
        foreach ($parts as $part) {
            $part = trim($part);
            if ($part === '' || $part === '>') { continue; }
            $segments[] = $this->cssTokenToXpath($part);
        }
        return $segments ? './/' . implode('//', $segments) : './/*';
    }

    private function cssTokenToXpath(string $token): string
    {
        $tag = '*'; $pred = [];
        if (preg_match('/^[a-z][a-z0-9_-]*/i', $token, $m)) { $tag = $m[0]; }
        if (preg_match('/#([a-z0-9_-]+)/i', $token, $m)) { $pred[] = "@id='" . str_replace("'", "&apos;", $m[1]) . "'"; }
        if (preg_match_all('/\.([a-z0-9_-]+)/i', $token, $m)) { foreach ($m[1] as $class) { $pred[] = "contains(concat(' ', normalize-space(@class), ' '), ' " . str_replace("'", "&apos;", $class) . " ')"; } }
        if (preg_match('/\[([a-zA-Z0-9_:-]+)(?:=["\']?([^"\']+)["\']?)?\]/', $token, $m)) { $pred[] = isset($m[2]) && $m[2] !== '' ? '@'.$m[1]."='".str_replace("'", "&apos;", $m[2])."'" : '@'.$m[1]; }
        return $tag . ($pred ? '[' . implode(' and ', $pred) . ']' : '');
    }

    /** @return array<string,mixed> */
    private function checkRobots(string $origin): array
    {
        try {
            $body = $this->fetch($origin . '/robots.txt', 262144);
            preg_match_all('/^\s*Sitemap:\s*(\S+)/mi', $body, $m);
            preg_match_all('/^\s*(Disallow|Allow|Crawl-delay):\s*(.*)$/mi', $body, $rules);
            return ['exists'=>true, 'url'=>$origin . '/robots.txt', 'sitemaps'=>$m[1] ?? [], 'rules_count'=>count($rules[0] ?? []), 'has_disallow'=>stripos($body, 'Disallow:') !== false, 'crawl_delay'=>preg_match('/^\s*Crawl-delay:\s*(.+)$/mi', $body, $dm) ? trim($dm[1]) : ''];
        } catch (Throwable $e) { return ['exists'=>false, 'message'=>$e->getMessage(), 'sitemaps'=>[]]; }
    }

    /** @return array<string,array<int,array<string,mixed>>> */
    private function discoverFeeds(string $url, string $html, bool $deep): array
    {
        $out = ['rss'=>[], 'atom'=>[]];
        if ($html !== '' && preg_match_all('~<link\s+[^>]*rel=["\'][^"\']*alternate[^"\']*["\'][^>]*>~i', $html, $m)) {
            foreach ($m[0] as $tag) {
                if (!preg_match('/href=["\']([^"\']+)["\']/i', $tag, $hm)) { continue; }
                $href = $this->absoluteUrl($hm[1], $url);
                $type = stripos($tag, 'atom') !== false ? 'atom' : (stripos($tag, 'rss') !== false || stripos($tag, 'xml') !== false ? 'rss' : '');
                if ($type && $this->isPublicHttpUrl($href)) { $out[$type][] = ['url'=>$href, 'source'=>'autodiscovery']; }
            }
        }
        $common = ['/feed','/feed/','/rss','/rss/','/atom.xml','/feed.xml','/rss.xml','/news/rss','/news/feed','/blog/feed'];
        foreach ($common as $path) {
            if (!$deep && count($out['rss']) + count($out['atom']) >= 2) { break; }
            $candidate = $this->origin($url) . $path;
            try { $body = $this->fetch($candidate, 512000); $fmt = $this->detectFeedFormat($body); if ($fmt === 'atom') { $out['atom'][] = ['url'=>$candidate, 'source'=>'common', 'items'=>$this->countFeedItems($body)]; } elseif ($fmt === 'rss') { $out['rss'][] = ['url'=>$candidate, 'source'=>'common', 'items'=>$this->countFeedItems($body)]; } } catch (Throwable $e) {}
        }
        $out['rss'] = $this->uniqueRows($out['rss']); $out['atom'] = $this->uniqueRows($out['atom']);
        return $out;
    }

    /** @return array<string,array<int,array<string,mixed>>> */
    private function discoverSitemaps(string $url, array $robots, bool $deep): array
    {
        $out = ['sitemap'=>[], 'news_sitemap'=>[]];
        $candidates = ['/sitemap.xml','/sitemap_index.xml','/sitemap-news.xml','/news-sitemap.xml'];
        foreach ((array)($robots['sitemaps'] ?? []) as $s) { if ($this->isPublicHttpUrl((string)$s)) { $candidates[] = (string)$s; } }
        foreach ($candidates as $c) {
            $u = preg_match('~^https?://~i', $c) ? $c : $this->origin($url) . $c;
            try { $body = $this->fetch($u, 1048576); if (stripos($body, '<urlset') !== false || stripos($body, '<sitemapindex') !== false) { $kind = (stripos($u, 'news') !== false || stripos($body, '<news:news') !== false) ? 'news_sitemap' : 'sitemap'; $out[$kind][] = ['url'=>$u, 'items'=>$this->countSitemapUrls($body), 'source'=>str_starts_with($c, 'http') ? 'robots' : 'common']; } } catch (Throwable $e) {}
        }
        $out['sitemap'] = $this->uniqueRows($out['sitemap']); $out['news_sitemap'] = $this->uniqueRows($out['news_sitemap']);
        return $out;
    }

    /** @return array<string,array<int,array<string,mixed>>> */
    private function enrichFeeds(array $feeds, bool $deep): array
    {
        foreach (['rss','atom'] as $type) {
            foreach ((array)($feeds[$type] ?? []) as $i => $row) {
                $url = (string)($row['url'] ?? '');
                if ($url === '') { continue; }
                try {
                    $xml = $this->fetch($url, $deep ? 1048576 : 524288);
                    $summary = $this->feedSummary($xml, $url, $type, $deep ? 5 : 3);
                    $feeds[$type][$i] = $row + $summary;
                } catch (Throwable $e) {
                    $feeds[$type][$i]['error'] = $e->getMessage();
                    $feeds[$type][$i]['quality_score'] = 15;
                }
            }
        }
        return $feeds;
    }

    /** @return array<string,mixed> */
    private function feedSummary(string $xml, string $base, string $type, int $sampleLimit): array
    {
        $blocks = [];
        if ($type === 'atom' || stripos($xml, '<feed') !== false) {
            if (preg_match_all('~<entry\b[^>]*>(.*?)</entry>~is', $xml, $m)) { $blocks = $m[1]; }
        } else {
            if (preg_match_all('~<item\b[^>]*>(.*?)</item>~is', $xml, $m)) { $blocks = $m[1]; }
        }
        $samples = [];
        $hasImage = 0; $hasDate = 0; $hasCategory = 0; $lastDate = '';
        foreach (array_slice($blocks, 0, max(1, $sampleLimit)) as $block) {
            $title = $this->xmlText($block, 'title');
            $link = $this->xmlText($block, 'link');
            if ($link === '' && preg_match('~<link\b[^>]*href=["\']([^"\']+)~i', $block, $lm)) { $link = $lm[1]; }
            $date = $this->xmlText($block, 'pubDate') ?: $this->xmlText($block, 'published') ?: $this->xmlText($block, 'updated');
            $cat = $this->xmlText($block, 'category');
            $img = $this->imageFromFeedBlock($block, $base);
            if ($img !== '') { $hasImage++; }
            if ($date !== '') { $hasDate++; $lastDate = $this->newerDate($lastDate, $date); }
            if ($cat !== '') { $hasCategory++; }
            $samples[] = ['title'=>$title, 'link'=>$this->absoluteUrl($link, $base), 'date'=>$date, 'category'=>$cat, 'image'=>$img];
        }
        $count = count($blocks);
        $quality = 35;
        if ($count > 0) { $quality += 25; }
        if ($hasDate > 0) { $quality += 12; }
        if ($hasImage > 0) { $quality += 18; }
        if ($hasCategory > 0) { $quality += 8; }
        return [
            'items' => $count,
            'sample_count' => count($samples),
            'last_date' => $lastDate,
            'has_images' => $hasImage > 0,
            'has_dates' => $hasDate > 0,
            'has_categories' => $hasCategory > 0,
            'quality_score' => min(99, $quality),
            'samples' => $samples,
        ];
    }

    /** @return array<string,array<int,array<string,mixed>>> */
    private function enrichSitemaps(array $sitemaps, bool $deep): array
    {
        foreach (['news_sitemap','sitemap'] as $type) {
            foreach ((array)($sitemaps[$type] ?? []) as $i => $row) {
                $url = (string)($row['url'] ?? '');
                if ($url === '') { continue; }
                try {
                    $xml = $this->fetch($url, $deep ? 2097152 : 1048576);
                    $summary = $this->sitemapSummary($xml, $type, $deep ? 12 : 6);
                    $sitemaps[$type][$i] = $row + $summary;
                } catch (Throwable $e) {
                    $sitemaps[$type][$i]['error'] = $e->getMessage();
                    $sitemaps[$type][$i]['quality_score'] = 20;
                }
            }
        }
        return $sitemaps;
    }

    /** @return array<string,mixed> */
    private function sitemapSummary(string $xml, string $type, int $sampleLimit): array
    {
        $urls = [];
        $lastmod = '';
        $newsCount = 0;
        $titles = [];
        if (preg_match_all('~<url>\s*(.*?)\s*</url>~is', $xml, $m)) {
            foreach ($m[1] as $block) {
                if (!preg_match('~<loc>\s*([^<]+)\s*</loc>~i', $block, $lm)) { continue; }
                $loc = html_entity_decode(trim($lm[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8');
                if (!$this->isPublicHttpUrl($loc)) { continue; }
                if (stripos($block, '<news:news') !== false) { $newsCount++; }
                if (preg_match('~<news:title>\s*(.*?)\s*</news:title>~is', $block, $tm)) { $titles[] = trim(html_entity_decode(strip_tags($tm[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8')); }
                if (preg_match('~<lastmod>\s*([^<]+)\s*</lastmod>~i', $block, $dm)) { $lastmod = $this->newerDate($lastmod, trim($dm[1])); }
                if (count($urls) < $sampleLimit && ($type === 'news_sitemap' || $this->looksNewsLike($loc))) { $urls[] = $loc; }
            }
        }
        $sitemapIndexCount = preg_match_all('~<sitemap>\s*(.*?)\s*</sitemap>~is', $xml, $sm);
        $count = substr_count(strtolower($xml), '<url>');
        $quality = $type === 'news_sitemap' ? 70 : 48;
        if ($count > 0) { $quality += 15; }
        if ($newsCount > 0) { $quality += 14; }
        if ($lastmod !== '') { $quality += 5; }
        if ($urls) { $quality += 8; }
        return [
            'items' => $count,
            'sitemap_index_count' => (int)$sitemapIndexCount,
            'news_items' => $newsCount,
            'lastmod' => $lastmod,
            'sample_urls' => $urls,
            'sample_titles' => array_slice($titles, 0, 5),
            'quality_score' => min(99, $quality),
        ];
    }

    /** @return array<int,string> */
    private function candidateArticleUrls(array $feeds, array $sitemaps, array $links, string $baseUrl, int $limit): array
    {
        $out = [];
        foreach (['rss','atom'] as $type) {
            foreach ((array)($feeds[$type] ?? []) as $feed) {
                foreach ((array)($feed['samples'] ?? []) as $sample) {
                    $u = (string)($sample['link'] ?? '');
                    if ($this->isPublicHttpUrl($u)) { $out[] = $u; }
                }
            }
        }
        foreach (['news_sitemap','sitemap'] as $type) {
            foreach ((array)($sitemaps[$type] ?? []) as $sm) {
                foreach ((array)($sm['sample_urls'] ?? []) as $u) {
                    if ($this->isPublicHttpUrl((string)$u)) { $out[] = (string)$u; }
                }
            }
        }
        foreach ($links as $u) { if ($this->isPublicHttpUrl((string)$u)) { $out[] = (string)$u; } }
        if ($this->looksNewsLike($baseUrl)) { $out[] = $baseUrl; }
        return array_slice(array_values(array_unique($out)), 0, $limit);
    }

    /** @return array<int,array<string,mixed>> */
    private function analyzeArticleSamples(array $urls, int $limit): array
    {
        $out = [];
        foreach (array_slice($urls, 0, $limit) as $url) {
            try {
                $html = $this->fetch((string)$url, $this->maxBytes);
                $out[] = $this->articleProbe($html, (string)$url);
            } catch (Throwable $e) {
                $out[] = ['url'=>(string)$url, 'ok'=>false, 'score'=>0, 'warning'=>$e->getMessage()];
            }
        }
        return $out;
    }

    /** @return array<string,mixed> */
    private function articleProbe(string $html, string $url): array
    {
        $meta = $this->extractMeta($html);
        $title = (string)($meta['og:title'] ?? $meta['twitter:title'] ?? $this->titleTag($html) ?: $this->firstHeading($html));
        $description = (string)($meta['og:description'] ?? $meta['description'] ?? $meta['twitter:description'] ?? '');
        $image = (string)($meta['og:image'] ?? $meta['twitter:image'] ?? $this->firstHtmlImage($html, $url));
        $date = (string)($meta['article:published_time'] ?? $this->firstTime($html));
        $category = (string)($meta['article:section'] ?? $this->categoryFromUrl($url));
        $tags = [];
        if (isset($meta['article:tag'])) { $tags[] = (string)$meta['article:tag']; }
        $textLength = $this->mainTextLength($html);
        $score = 0;
        $score += $title !== '' ? 20 : 0;
        $score += $textLength > 800 ? 30 : ($textLength > 250 ? 20 : ($textLength > 80 ? 10 : 0));
        $score += $image !== '' ? 18 : 0;
        $score += strtotime($date) ? 12 : 0;
        $score += ($category !== '' || $tags) ? 8 : 0;
        $score += (!empty($meta['og:type']) || stripos($html, 'application/ld+json') !== false) ? 10 : 0;
        $warnings = [];
        if ($image === '') { $warnings[] = 'картинка не найдена'; }
        if (!strtotime($date)) { $warnings[] = 'дата не определена'; }
        if ($textLength < 250) { $warnings[] = 'текст короткий'; }
        return [
            'ok' => true,
            'url' => $url,
            'title' => trim($title),
            'description' => trim($description),
            'image' => $image !== '' ? $this->absoluteUrl($image, $url) : '',
            'date' => $this->normalizeDateValue($date),
            'category' => $category,
            'tags' => array_values(array_filter(array_unique($tags))),
            'text_length' => $textLength,
            'score' => min(99, $score),
            'warnings' => $warnings,
        ];
    }

    /** @return array<int,array<string,mixed>> */
    private function sourceMatrix(string $recommended, int $score, array $feeds, array $sitemaps, array $urls, array $sampleArticles, array $x): array
    {
        $hasArticles = count(array_filter($sampleArticles, static fn($a)=>(int)($a['score'] ?? 0) >= 45)) > 0;
        return [
            ['mode'=>'rss', 'title'=>'RSS', 'score'=>!empty($feeds['rss']) ? (int)($feeds['rss'][0]['quality_score'] ?? 85) : 0, 'status'=>!empty($feeds['rss']) ? 'подходит' : 'не найден', 'note'=>!empty($feeds['rss']) ? 'Лучший стабильный вариант для регулярного импорта.' : 'RSS-лента не обнаружена.'],
            ['mode'=>'atom', 'title'=>'Atom', 'score'=>!empty($feeds['atom']) ? (int)($feeds['atom'][0]['quality_score'] ?? 80) : 0, 'status'=>!empty($feeds['atom']) ? 'подходит' : 'не найден', 'note'=>!empty($feeds['atom']) ? 'Можно использовать как feed-источник.' : 'Atom-лента не обнаружена.'],
            ['mode'=>'news_sitemap', 'title'=>'News Sitemap', 'score'=>!empty($sitemaps['news_sitemap']) ? (int)($sitemaps['news_sitemap'][0]['quality_score'] ?? 88) : 0, 'status'=>!empty($sitemaps['news_sitemap']) ? 'подходит' : 'не найден', 'note'=>'Подходит для свежих новостей и дат публикации.'],
            ['mode'=>'sitemap', 'title'=>'Sitemap Spider', 'score'=>!empty($sitemaps['sitemap']) ? (int)($sitemaps['sitemap'][0]['quality_score'] ?? 70) : 0, 'status'=>!empty($sitemaps['sitemap']) ? 'можно пробовать' : 'не найден', 'note'=>'Нужна фильтрация URL, чтобы не брать служебные страницы.'],
            ['mode'=>'spider_auto', 'title'=>'Spider Auto', 'score'=>$hasArticles ? max(45, min(89, $score - 5)) : (count($urls) ? 42 : 0), 'status'=>$hasArticles ? 'можно пробовать' : 'нужна настройка', 'note'=>'Сам открывает найденные URL и оценивает качество статьи.'],
            ['mode'=>'html_crawl', 'title'=>'HTML Crawl', 'score'=>($x['titles'] ?? 0) > 0 ? 45 : 25, 'status'=>'ручной режим', 'note'=>'Использовать, если автоматический Spider ошибается и нужны точные селекторы.'],
        ];
    }

    /** @return array<int,string> */
    private function recommendedPlan(string $recommended, int $score, array $feeds, array $sitemaps, array $sampleArticles, array $x): array
    {
        $plan = [];
        if ($recommended === 'rss') { $plan[] = 'Создать RSS-источник из найденной ленты и оставить его выключенным до проверки предпросмотра.'; $plan[] = 'Включить дозагрузку картинок со страниц через OpenGraph, если в RSS нет media:content/enclosure.'; }
        elseif ($recommended === 'atom') { $plan[] = 'Создать Atom-источник и проверить поля даты/картинки в предпросмотре.'; }
        elseif ($recommended === 'news_sitemap') { $plan[] = 'Создать News Sitemap источник: он лучше всего подходит для свежих новостей.'; $plan[] = 'Включить Spider Auto для открытия карточек и извлечения полного текста/картинки.'; }
        elseif ($recommended === 'sitemap') { $plan[] = 'Создать Sitemap Spider источник с фильтрами URL /news/ или /article/.'; $plan[] = 'Порог качества статьи поставить не ниже 45–55%, чтобы отсечь служебные страницы.'; }
        elseif ($recommended === 'spider_auto') { $plan[] = 'Создать Spider Auto источник и выполнить Spider-пробу.'; $plan[] = 'Импорт держать на модерации, пока не проверены первые материалы.'; }
        else { $plan[] = 'Использовать HTML Crawl по селекторам или отказаться от автоимпорта для этого ресурса.'; }
        if (($x['images'] ?? 0) < 60) { $plan[] = 'Картинки определяются не всегда: включить OG-image и локализацию первой картинки из статьи.'; }
        if (($x['dates'] ?? 0) < 60) { $plan[] = 'Даты определяются неуверенно: новые материалы лучше отправлять на модерацию.'; }
        return $plan;
    }

    /** @return array<string,mixed> */
    private function extractionProfile(array $feeds, array $sitemaps, array $sampleArticles, array $urls): array
    {
        $feedCount = count((array)($feeds['rss'] ?? [])) + count((array)($feeds['atom'] ?? []));
        $sitemapCount = count((array)($sitemaps['sitemap'] ?? [])) + count((array)($sitemaps['news_sitemap'] ?? []));
        $avg = 0;
        if ($sampleArticles) {
            $avg = (int)round(array_sum(array_map(static fn($a)=>(int)($a['score'] ?? 0), $sampleArticles)) / max(1, count($sampleArticles)));
        }
        if ($avg === 0) {
            $scores = [];
            foreach (['rss','atom'] as $fk) { foreach ((array)($feeds[$fk] ?? []) as $row) { $scores[] = (int)($row['quality_score'] ?? 0); } }
            foreach (['news_sitemap','sitemap'] as $sk) { foreach ((array)($sitemaps[$sk] ?? []) as $row) { $scores[] = (int)($row['quality_score'] ?? 0); } }
            $scores = array_values(array_filter($scores, static fn($v)=>(int)$v > 0));
            if ($scores) { $avg = (int)round(array_sum($scores) / count($scores)); }
        }
        $complexity = $avg >= 75 ? 'низкая' : ($avg >= 50 ? 'средняя' : ($feedCount || $sitemapCount || $urls ? 'средняя' : 'высокая'));
        return [
            'feed_count' => $feedCount,
            'sitemap_count' => $sitemapCount,
            'candidate_url_count' => count($urls),
            'sample_article_count' => count($sampleArticles),
            'sample_avg_score' => $avg,
            'complexity' => $complexity,
        ];
    }

    private function xmlText(string $block, string $tag): string
    {
        return preg_match('~<'.preg_quote($tag, '~').'\b[^>]*>(.*?)</'.preg_quote($tag, '~').'>~is', $block, $m) ? trim(html_entity_decode(strip_tags($m[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8')) : '';
    }

    private function imageFromFeedBlock(string $block, string $base): string
    {
        if (preg_match('~<media:(?:content|thumbnail)\b[^>]*(?:url|href)=["\']([^"\']+)~i', $block, $m)) { return $this->absoluteUrl($m[1], $base); }
        if (preg_match('~<enclosure\b[^>]*url=["\']([^"\']+)["\'][^>]*(?:type=["\']image/|)~i', $block, $m)) { return $this->absoluteUrl($m[1], $base); }
        if (preg_match('~<img\b[^>]*(?:src|data-src)=["\']([^"\']+)~i', $block, $m)) { return $this->absoluteUrl($m[1], $base); }
        return '';
    }

    private function newerDate(string $a, string $b): string
    {
        $ta = strtotime($a) ?: 0; $tb = strtotime($b) ?: 0; return $tb > $ta ? $b : $a;
    }

    private function feedHasCategories(array $feeds): bool
    {
        foreach (['rss','atom'] as $type) { foreach ((array)($feeds[$type] ?? []) as $f) { if (!empty($f['has_categories'])) { return true; } } }
        return false;
    }

    private function firstHeading(string $html): string
    {
        return preg_match('~<h1[^>]*>(.*?)</h1>~is', $html, $m) ? trim(html_entity_decode(strip_tags($m[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8')) : '';
    }

    private function firstHtmlImage(string $html, string $base): string
    {
        if (preg_match('~<img\b[^>]*(?:src|data-src|data-original|data-lazy-src)=["\']([^"\']+)~i', $html, $m)) { return $this->absoluteUrl($m[1], $base); }
        return '';
    }

    private function firstTime(string $html): string
    {
        if (preg_match('~<time\b[^>]*datetime=["\']([^"\']+)~i', $html, $m)) { return trim($m[1]); }
        if (preg_match('~<time\b[^>]*>(.*?)</time>~is', $html, $m)) { return trim(html_entity_decode(strip_tags($m[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8')); }
        return '';
    }

    private function categoryFromUrl(string $url): string
    {
        $path = trim((string)parse_url($url, PHP_URL_PATH), '/');
        $parts = array_values(array_filter(explode('/', $path)));
        foreach ($parts as $p) { if (in_array(strtolower($p), ['news','article','blog','post','story'], true)) { continue; } if (!preg_match('/^20\d{2}$/', $p)) { return $p; } }
        return '';
    }

    private function mainTextLength(string $html): int
    {
        $clean = preg_replace('~<(script|style|nav|footer|header|aside|form)[^>]*>.*?</\1>~is', '', $html);
        if (preg_match('~<article\b[^>]*>(.*?)</article>~is', (string)$clean, $m)) { $clean = $m[1]; }
        elseif (preg_match('~<main\b[^>]*>(.*?)</main>~is', (string)$clean, $m)) { $clean = $m[1]; }
        $txt = trim(preg_replace('/\s+/u', ' ', strip_tags((string)$clean)));
        return mb_strlen($txt, 'UTF-8');
    }

    private function normalizeDateValue(string $value): string
    {
        $ts = strtotime($value); return $ts ? date('Y-m-d H:i:s', $ts) : '';
    }

    /** @return array<string,int> */
    private function extractability(string $html, array $feeds, array $sitemaps, array $links, array $og, array $schema, array $sampleArticles = []): array
    {
        $text = trim(strip_tags($html));
        $hasArticle = (stripos($html, '<article') !== false || preg_match('~class=["\'][^"\']*(article|post-content|entry-content|news)[^"\']*~i', $html));
        $hasTime = stripos($html, '<time') !== false || preg_match('~(published|datePublished|article:published_time)~i', $html);
        $hasImage = !empty($og['og:image']) || preg_match('~<img\s~i', $html);
        $hasCat = preg_match('~/(category|rubric|tag|tags)/|rel=["\']tag|article:section|article:tag~i', $html);
        $sampleCount = count($sampleArticles);
        $avgScore = $sampleCount ? (int)round(array_sum(array_map(static fn($a)=>(int)($a['score'] ?? 0), $sampleArticles)) / $sampleCount) : 0;
        $withImages = $sampleCount ? count(array_filter($sampleArticles, static fn($a)=>!empty($a['image']))) : 0;
        $withDates = $sampleCount ? count(array_filter($sampleArticles, static fn($a)=>!empty($a['date']))) : 0;
        $withText = $sampleCount ? count(array_filter($sampleArticles, static fn($a)=>(int)($a['text_length'] ?? 0) > 250)) : 0;
        $withCategories = $sampleCount ? count(array_filter($sampleArticles, static fn($a)=>!empty($a['category']) || !empty($a['tags']))) : 0;
        return [
            'rss' => !empty($feeds['rss']) ? max(80, (int)($feeds['rss'][0]['quality_score'] ?? 95)) : 0,
            'atom' => !empty($feeds['atom']) ? max(75, (int)($feeds['atom'][0]['quality_score'] ?? 90)) : 0,
            'sitemap' => !empty($sitemaps['sitemap']) ? max(65, (int)($sitemaps['sitemap'][0]['quality_score'] ?? 75)) : 0,
            'news_sitemap' => !empty($sitemaps['news_sitemap']) ? max(80, (int)($sitemaps['news_sitemap'][0]['quality_score'] ?? 92)) : 0,
            'titles' => $sampleCount ? min(99, max(60, $avgScore + 12)) : (preg_match('~<h1|<h2|og:title|twitter:title~i', $html) ? 90 : 30),
            'text' => $sampleCount ? (int)round(($withText / max(1, $sampleCount)) * 95) : ($hasArticle ? 86 : (mb_strlen($text, 'UTF-8') > 1000 ? 62 : 25)),
            'images' => $sampleCount ? (int)round(($withImages / max(1, $sampleCount)) * 95) : ($hasImage ? 88 : 15),
            'dates' => $sampleCount ? (int)round(($withDates / max(1, $sampleCount)) * 90) : ($hasTime ? 78 : 20),
            'categories' => $sampleCount ? (int)round(($withCategories / max(1, $sampleCount)) * 78) : ($hasCat ? 65 : 20),
            'tags' => $this->feedHasCategories($feeds) ? 62 : (preg_match('~article:tag|rel=["\']tag|keywords~i', $html) ? 55 : 15),
            'authors' => preg_match('~author|byline~i', $html) ? 45 : 10,
            'links' => count($links) ? 85 : 20,
            'schema' => $schema ? 75 : 0,
        ];
    }

    private function score(array $x, array $behavior, array $robots, array $warnings): int
    {
        $score = 0;
        if (($x['rss'] ?? 0) > 0 || ($x['atom'] ?? 0) > 0) { $score += 25; }
        if (($x['news_sitemap'] ?? 0) > 0) { $score += 20; } elseif (($x['sitemap'] ?? 0) > 0) { $score += 15; }
        $score += (int)round((($x['titles'] ?? 0) / 100) * 10);
        $score += (int)round((($x['text'] ?? 0) / 100) * 15);
        $score += (int)round((($x['images'] ?? 0) / 100) * 10);
        $score += (int)round((($x['dates'] ?? 0) / 100) * 8);
        $score += (int)round(max(($x['categories'] ?? 0), ($x['tags'] ?? 0)) / 100 * 5);
        $score += (int)round((($x['links'] ?? 0) / 100) * 10);
        $score += (int)round((($x['schema'] ?? 0) / 100) * 6);
        if (!empty($behavior['http_code']) && (int)$behavior['http_code'] < 400) { $score += 5; }
        if (!empty($robots['has_disallow'])) { $score -= 5; }
        $score -= min(12, count($warnings) * 3);
        return max(1, min(99, $score));
    }

    private function recommendMode(array $x, int $score): string
    {
        if (($x['rss'] ?? 0) > 0) { return 'rss'; }
        if (($x['atom'] ?? 0) > 0) { return 'atom'; }
        if (($x['news_sitemap'] ?? 0) > 0) { return 'news_sitemap'; }
        if (($x['sitemap'] ?? 0) > 0 && $score >= 60) { return 'sitemap'; }
        if ($score >= 55) { return 'spider_auto'; }
        if ($score >= 35) { return 'html_crawl'; }
        return 'not_recommended';
    }

    /** @return array<string,mixed> */
    private function humanSections(int $score, string $mode, array $x, array $behavior, array $robots, array $warnings): array
    {
        $level = $score >= 80 ? 'высокая пригодность' : ($score >= 60 ? 'можно подключать с ограничениями' : ($score >= 40 ? 'нужна ручная настройка' : 'сложный ресурс'));
        return [
            'summary' => 'Техническая пригодность: ' . $level . '. Рекомендуемый режим: ' . $mode . '.',
            'behavior_text' => 'Сайт отвечает с HTTP ' . (string)($behavior['http_code'] ?? '—') . ', время ответа ' . (int)($behavior['duration_ms'] ?? 0) . ' мс, размер ответа ' . (int)($behavior['bytes'] ?? 0) . ' байт.',
            'robots_text' => !empty($robots['exists']) ? 'robots.txt найден; sitemap в robots: ' . count((array)($robots['sitemaps'] ?? [])) . '. Это техническая информация, не юридическое разрешение.' : 'robots.txt не найден или недоступен.',
            'suggested_include_filters' => $this->suggestedFilters($x),
            'warnings_text' => $warnings ?: ['Критичных технических сложностей при быстрой проверке не выявлено.'],
        ];
    }

    /** @return array<int,string> */
    private function suggestedFilters(array $x): array { return ['/news/','/article/','/blog/','/post/','/story/']; }

    /** @return array<int,string> */
    private function sampleLinks(string $html, string $base, int $limit): array
    {
        if (!preg_match_all('~<a\s+[^>]*href=["\']([^"\']+)["\'][^>]*>(.*?)</a>~is', $html, $m)) { return []; }
        $out = [];
        foreach ($m[1] as $href) { $u = $this->absoluteUrl(html_entity_decode($href, ENT_QUOTES | ENT_HTML5, 'UTF-8'), $base); if ($this->isPublicHttpUrl($u) && $this->looksNewsLike($u)) { $out[] = $u; } if (count($out) >= $limit) { break; } }
        return array_values(array_unique($out));
    }

    private function guessTopic(string $html, string $url, array $feeds, array $links): string
    {
        $text = mb_strtolower(strip_tags($html), 'UTF-8');
        $map = ['технологии'=>'ai|openai|android|software|технолог|искусственн|программ', 'финансы'=>'finance|market|stocks|bank|crypto|биткоин|финанс|рынок', 'спорт'=>'sport|football|hockey|спорт|футбол', 'кино/медиа'=>'movie|cinema|film|кино|сериал', 'новости'=>'news|новост|politic|общество'];
        foreach ($map as $name=>$rx) { if (preg_match('/'.$rx.'/iu', $text . ' ' . $url)) { return $name; } }
        return count($links) > 5 ? 'новостной/блоговый ресурс' : 'не определена';
    }

    private function detectLanguage(string $html): string
    {
        if (preg_match('/<html[^>]+lang=["\']([^"\']+)/i', $html, $m)) { return strtolower($m[1]); }
        return '';
    }

    private function fetchWithMeta(string $url, int $maxBytes): array
    {
        $started = microtime(true);
        $current = $url;
        $redirects = 0;
        while (true) {
            if (!$this->isPublicHttpUrl($current)) {
                throw new \RuntimeException('Небезопасный URL или адрес перенаправления.');
            }
            $body = '';
            $status = 0;
            $contentType = '';
            $location = '';
            $error = '';
            if (function_exists('curl_init')) {
                $ch = curl_init($current);
                curl_setopt_array($ch, [
                    CURLOPT_RETURNTRANSFER => false,
                    CURLOPT_FOLLOWLOCATION => false,
                    CURLOPT_CONNECTTIMEOUT => $this->timeout,
                    CURLOPT_TIMEOUT => $this->timeout,
                    CURLOPT_USERAGENT => $this->ua,
                    CURLOPT_HEADER => false,
                    CURLOPT_SSL_VERIFYPEER => !$this->allowInsecureTls,
                    CURLOPT_SSL_VERIFYHOST => $this->allowInsecureTls ? 0 : 2,
                ]);
                if (defined('CURLOPT_PROTOCOLS') && defined('CURLPROTO_HTTP') && defined('CURLPROTO_HTTPS')) {
                    curl_setopt($ch, CURLOPT_PROTOCOLS, CURLPROTO_HTTP | CURLPROTO_HTTPS);
                }
                curl_setopt($ch, CURLOPT_HEADERFUNCTION, static function ($ch, string $line) use (&$location, &$contentType): int {
                    $trim = trim($line);
                    if (stripos($trim, 'Location:') === 0) { $location = trim(substr($trim, 9)); }
                    if (stripos($trim, 'Content-Type:') === 0) { $contentType = trim(substr($trim, 13)); }
                    return strlen($line);
                });
                curl_setopt($ch, CURLOPT_WRITEFUNCTION, static function ($ch, string $chunk) use (&$body, $maxBytes): int {
                    $remaining = ($maxBytes + 1) - strlen($body);
                    if ($remaining > 0) { $body .= substr($chunk, 0, $remaining); }
                    return strlen($chunk);
                });
                $ok = curl_exec($ch);
                $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
                if ($contentType === '') { $contentType = (string)curl_getinfo($ch, CURLINFO_CONTENT_TYPE); }
                $error = (string)curl_error($ch);
                curl_close($ch);
                if ($ok === false && $status === 0) {
                    throw new \RuntimeException('HTTP-запрос не выполнен' . ($error !== '' ? ': ' . $error : '.'));
                }
            } else {
                $verify = !$this->allowInsecureTls;
                $ctx = stream_context_create([
                    'http' => [
                        'timeout' => $this->timeout,
                        'ignore_errors' => true,
                        'follow_location' => 0,
                        'max_redirects' => 0,
                        'header' => 'User-Agent: ' . $this->ua . "\r\n",
                    ],
                    'ssl' => [
                        'verify_peer' => $verify,
                        'verify_peer_name' => $verify,
                        'allow_self_signed' => !$verify,
                    ],
                ]);
                $result = @file_get_contents($current, false, $ctx, 0, $maxBytes + 1);
                $headers = is_array($http_response_header ?? null) ? $http_response_header : [];
                foreach ($headers as $header) {
                    if (preg_match('~^HTTP/\S+\s+(\d+)~i', (string)$header, $m)) { $status = (int)$m[1]; }
                    elseif (stripos((string)$header, 'Location:') === 0) { $location = trim(substr((string)$header, 9)); }
                    elseif (stripos((string)$header, 'Content-Type:') === 0) { $contentType = trim(substr((string)$header, 13)); }
                }
                if ($result === false && !($status >= 300 && $status < 400)) {
                    throw new \RuntimeException('Не удалось получить URL.');
                }
                $body = is_string($result) ? $result : '';
            }

            if ($status >= 300 && $status < 400 && $location !== '') {
                if ($redirects >= 4) { throw new \RuntimeException('Слишком много перенаправлений.'); }
                $current = $this->absoluteUrl($location, $current);
                $redirects++;
                continue;
            }
            if ($status >= 400) {
                throw new \RuntimeException('HTTP ' . $status . ($error !== '' ? ': ' . $error : ''));
            }
            if (strlen($body) > $maxBytes) { throw new \RuntimeException('Ответ больше лимита.'); }
            return [
                'body' => $body,
                'meta' => [
                    'http_code' => $status,
                    'bytes' => strlen($body),
                    'content_type' => $contentType,
                    'redirects' => $redirects,
                    'final_url' => $current,
                    'duration_ms' => (int)round((microtime(true) - $started) * 1000),
                    'tls_verification' => $this->allowInsecureTls ? 'explicitly_disabled' : 'enabled',
                ],
            ];
        }
    }

    private function fetch(string $url, int $maxBytes): string
    {
        $response = $this->fetchWithMeta($url, $maxBytes);
        return (string)($response['body'] ?? '');
    }

    private function isPublicHttpUrl(string $url): bool
    {
        if (filter_var($url, FILTER_VALIDATE_URL) === false) { return false; }
        $parts = parse_url($url);
        if (!is_array($parts) || !in_array(strtolower((string)($parts['scheme'] ?? '')), ['http', 'https'], true)) { return false; }
        if (!empty($parts['user']) || !empty($parts['pass'])) { return false; }
        $host = trim((string)($parts['host'] ?? ''), '[]');
        $lower = strtolower($host);
        if ($host === '' || $lower === 'localhost' || str_ends_with($lower, '.localhost') || str_ends_with($lower, '.local')) { return false; }
        $ips = [];
        if (filter_var($host, FILTER_VALIDATE_IP) !== false) { $ips[] = $host; }
        else {
            foreach ((array)@gethostbynamel($host) as $ip) { if (is_string($ip) && $ip !== '') { $ips[] = $ip; } }
            if (function_exists('dns_get_record') && defined('DNS_AAAA')) {
                foreach ((array)@dns_get_record($host, DNS_AAAA) as $record) { if (!empty($record['ipv6'])) { $ips[] = (string)$record['ipv6']; } }
            }
        }
        if ($ips === []) { return false; }
        foreach (array_unique($ips) as $ip) {
            if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) { return false; }
        }
        return true;
    }

    private function normalizeInputUrl(string $url): string { $url = trim($url); if ($url !== '' && !preg_match('~^https?://~i', $url)) { $url = 'https://' . $url; } return $url; }
    private function origin(string $url): string { $scheme=parse_url($url, PHP_URL_SCHEME) ?: 'https'; $host=parse_url($url, PHP_URL_HOST) ?: ''; $port=parse_url($url, PHP_URL_PORT); return $scheme.'://'.$host.($port?':'.$port:''); }
    private function absoluteUrl(string $url, string $base): string { $url=trim($url); if ($url==='') return ''; if (preg_match('~^https?://~i',$url)) return $url; if (str_starts_with($url,'//')) return (parse_url($base,PHP_URL_SCHEME)?:'https').':'.$url; $origin=$this->origin($base); if (str_starts_with($url,'/')) return $origin.$url; $dir=rtrim(str_replace('\\','/',dirname((string)parse_url($base,PHP_URL_PATH))),'/'); return $origin.($dir? $dir.'/' : '/').$url; }
    private function detectFeedFormat(string $xml): string { if (stripos($xml,'<rss')!==false || stripos($xml,'<channel')!==false) return 'rss'; if (stripos($xml,'<feed')!==false && stripos($xml,'Atom')!==false) return 'atom'; return ''; }
    private function countFeedItems(string $xml): int { return max(substr_count(strtolower($xml), '<item'), substr_count(strtolower($xml), '<entry')); }
    private function countSitemapUrls(string $xml): int { return substr_count(strtolower($xml), '<url>'); }
    private function titleTag(string $html): string { return preg_match('~<title[^>]*>(.*?)</title>~is',$html,$m) ? trim(html_entity_decode(strip_tags($m[1]), ENT_QUOTES|ENT_HTML5,'UTF-8')) : ''; }

    private function cleanTitle(string $title): string
    {
        $title = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($title), ENT_QUOTES | ENT_HTML5, 'UTF-8')) ?: '');
        $title = preg_replace('~\s*[|—–-]\s*(Главная|Home|Official site|Официальный сайт)\s*$~iu', '', $title) ?: $title;
        $title = trim($title, " \t\n\r\0\x0B-|—–");
        return mb_substr($title, 0, 120, 'UTF-8');
    }

    private function isDomainLikeTitle(string $title, string $url): bool
    {
        $title = mb_strtolower(trim($title), 'UTF-8');
        if ($title === '') { return true; }
        $host = mb_strtolower((string)parse_url($url, PHP_URL_HOST), 'UTF-8');
        $host = preg_replace('~^www\.~i', '', $host) ?: $host;
        $plain = preg_replace('~[^a-zа-я0-9]+~iu', '', $title) ?: '';
        $hostPlain = preg_replace('~[^a-zа-я0-9]+~iu', '', $host) ?: '';
        if ($plain !== '' && $hostPlain !== '' && ($plain === $hostPlain || str_starts_with($plain, $hostPlain))) { return true; }
        return (bool)preg_match('~^[a-z0-9.-]+\.[a-z]{2,}(\s*)$~i', $title);
    }

    private function bestDisplayTitle(string $html, string $url, array $meta, string $pageTitle = '', string $description = ''): string
    {
        $host = (string)parse_url($url, PHP_URL_HOST);
        $cleanPage = $this->cleanTitle($pageTitle);
        $siteName = $this->cleanTitle((string)($meta['og:site_name'] ?? ''));
        $ogTitle = $this->cleanTitle((string)($meta['og:title'] ?? $meta['twitter:title'] ?? ''));
        $h1 = $this->cleanTitle($this->firstHeading($html));
        $desc = $this->cleanTitle($description);
        foreach ([$cleanPage, $ogTitle, $h1, $siteName, $desc] as $candidate) {
            if ($candidate !== '' && !$this->isDomainLikeTitle($candidate, $url)) { return $candidate; }
        }
        return $siteName !== '' ? $siteName : ($cleanPage !== '' ? $cleanPage : $host);
    }

    private function sourceTitle(array $report, string $url): string
    {
        $title = (string)($report['display_title'] ?? $report['title'] ?? '');
        if ($title === '' || $this->isDomainLikeTitle($title, $url)) {
            $title = (string)($report['description'] ?? parse_url($url, PHP_URL_HOST));
        }
        return $this->cleanTitle($title) ?: ((string)parse_url($url, PHP_URL_HOST));
    }

    private function looksNewsLike(string $url): bool { return (bool)preg_match('~/(news|article|blog|post|story|press|media|20[0-9]{2})[/-]~i', $url); }

    /** @return array<string,string> */
    private function extractMeta(string $html): array
    {
        $meta=[]; if (preg_match_all('~<meta\s+([^>]+)>~i',$html,$m)) foreach ($m[1] as $attrs) { $key=''; if (preg_match('/(?:property|name)=["\']([^"\']+)["\']/i',$attrs,$km)) $key=strtolower($km[1]); if ($key!=='' && preg_match('/content=["\']([^"\']*)["\']/is',$attrs,$cm)) $meta[$key]=html_entity_decode($cm[1],ENT_QUOTES|ENT_HTML5,'UTF-8'); } return $meta;
    }
    /** @return array<int,string> */
    private function extractSchemaTypes(string $html): array { $types=[]; if (preg_match_all('/"@type"\s*:\s*"([^"]+)"/i',$html,$m)) $types=$m[1]; return array_values(array_unique($types)); }
    /** @param array<int,array<string,mixed>> $rows @return array<int,array<string,mixed>> */
    private function uniqueRows(array $rows): array { $out=[]; foreach ($rows as $row) { $u=(string)($row['url'] ?? ''); if ($u!=='') $out[$u]=$row; } return array_values($out); }

    private function storeReport(array $report): int
    {
        $now = date('Y-m-d H:i:s');
        $row = [
            'url'=>$report['url'], 'normalized_host'=>$report['normalized_host'], 'mode'=>$report['mode'], 'status'=>'done', 'score'=>(int)$report['score'], 'recommended_mode'=>$report['recommended_mode'], 'title'=>$report['title'], 'description'=>$report['description'], 'topic_guess'=>$report['topic_guess'], 'language'=>$report['language'], 'has_rss'=>(int)$report['has_rss'], 'has_atom'=>(int)$report['has_atom'], 'has_sitemap'=>(int)$report['has_sitemap'], 'has_news_sitemap'=>(int)$report['has_news_sitemap'], 'has_robots'=>(int)$report['has_robots'], 'has_og'=>(int)$report['has_og'], 'has_schema_article'=>(int)$report['has_schema_article'], 'extractability_json'=>json_encode($report['extractability'], JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES), 'feeds_json'=>json_encode($report['feeds'], JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES), 'sitemaps_json'=>json_encode($report['sitemaps'], JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES), 'sample_urls_json'=>json_encode($report['sample_urls'], JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES), 'warnings_json'=>json_encode($report['warnings'], JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES), 'report_json'=>json_encode($report, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES), 'created_at'=>$now, 'updated_at'=>$now
        ];
        try { if ($this->db) { return (int)$this->db->insert('rss_icrawl_reports', $row); } } catch (Throwable $e) {}
        $rows=$this->readJson('icrawl_reports.json'); $id=$this->nextId($rows); $row['id']=$id; $rows[]=$row; if (count($rows)>100) $rows=array_slice($rows,-100); $this->writeJson('icrawl_reports.json',$rows); return $id;
    }

    /** @return array<string,mixed> */
    private function inflateReport(array $row): array
    {
        $full = json_decode((string)($row['report_json'] ?? '{}'), true);
        if (is_array($full) && $full) {
            $full['id'] = (int)($row['id'] ?? $full['id'] ?? 0);
            return $this->backfillDisplayTitle($full);
        }
        foreach (['extractability','feeds','sitemaps','sample_urls','warnings'] as $k) { $row[$k]=json_decode((string)($row[$k.'_json'] ?? '[]'), true) ?: []; }
        return $this->backfillDisplayTitle($row);
    }

    /** @return array<string,mixed> */
    private function backfillDisplayTitle(array $report): array
    {
        $url = (string)($report['url'] ?? '');
        $title = (string)($report['display_title'] ?? $report['title'] ?? '');
        if ($url !== '' && ($title === '' || $this->isDomainLikeTitle($title, $url))) {
            $alt = (string)($report['page_title'] ?? '');
            if ($alt === '' || $this->isDomainLikeTitle($alt, $url)) { $alt = (string)($report['description'] ?? ''); }
            if ($alt !== '') { $title = $this->cleanTitle($alt); }
        }
        if ($title !== '') { $report['display_title'] = $title; $report['title'] = $title; }
        return $report;
    }

    private function ensureSchema(): void
    {
        if (!$this->db) { return; }
        $sql = "CREATE TABLE IF NOT EXISTS {rss_icrawl_reports} (id INTEGER PRIMARY KEY AUTO_INCREMENT, url TEXT NOT NULL, normalized_host VARCHAR(255) NOT NULL, mode VARCHAR(32) NOT NULL DEFAULT 'quick', status VARCHAR(32) NOT NULL DEFAULT 'done', score INTEGER NOT NULL DEFAULT 0, recommended_mode VARCHAR(64) NULL, title VARCHAR(255) NULL, description TEXT NULL, topic_guess VARCHAR(255) NULL, language VARCHAR(32) NULL, has_rss TINYINT(1) NOT NULL DEFAULT 0, has_atom TINYINT(1) NOT NULL DEFAULT 0, has_sitemap TINYINT(1) NOT NULL DEFAULT 0, has_news_sitemap TINYINT(1) NOT NULL DEFAULT 0, has_robots TINYINT(1) NOT NULL DEFAULT 0, has_og TINYINT(1) NOT NULL DEFAULT 0, has_schema_article TINYINT(1) NOT NULL DEFAULT 0, extractability_json MEDIUMTEXT NULL, feeds_json MEDIUMTEXT NULL, sitemaps_json MEDIUMTEXT NULL, sample_urls_json MEDIUMTEXT NULL, warnings_json MEDIUMTEXT NULL, report_json MEDIUMTEXT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
        try { $this->db->query($sql); } catch (Throwable $e) {}
    }
    private function readJson(string $name): array { $p=$this->dataDir.'/'.$name; if (!is_file($p)) return []; $j=json_decode((string)@file_get_contents($p), true); return is_array($j)?$j:[]; }
    private function writeJson(string $name, array $rows): void { if (!is_dir($this->dataDir)) @mkdir($this->dataDir,0755,true); @file_put_contents($this->dataDir.'/'.$name, json_encode($rows, JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES), LOCK_EX); }
    private function nextId(array $rows): int { $m=0; foreach ($rows as $r) $m=max($m,(int)($r['id'] ?? 0)); return $m+1; }
}
