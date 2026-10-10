<?php
namespace Enix\Services;

use DOMDocument;
use DOMXPath;
use Throwable;

/**
 * ENIX RSS Inbound Center: Spider Auto prototype.
 * Безопасный полуавтоматический обход: sitemap/news-sitemap/auto-link/hybrid,
 * извлечение article/meta/OG/JSON-LD, оценка пригодности найденных материалов.
 */
final class RssSpiderAutoService
{
    private string $rootDir;
    private int $maxHtmlBytes = 3145728;
    private int $timeout = 12;
    private bool $allowInsecureTls = false;
    private string $defaultUserAgent = 'ENIX RSS Inbound Center iCrawl/1.0';

    public function __construct(?string $rootDir = null, array $config = [])
    {
        $this->rootDir = rtrim((string)($rootDir ?: (defined('ROOT_DIR') ? ROOT_DIR : dirname(__DIR__, 2))), '/\\');
        $this->allowInsecureTls = !empty($config['rss_allow_insecure_tls'])
            || !empty($config['rss']['allow_insecure_tls']);
        $this->maxHtmlBytes = (int)($config['max_html_bytes'] ?? $this->maxHtmlBytes);
    }

    /** @return array<string,mixed> */
    public function diagnoseSource(array $source): array
    {
        $started = microtime(true);
        try {
            $items = $this->previewSource($source);
            $scores = array_map(static fn($i) => (int)($i['extract_score'] ?? 0), $items);
            $avg = $scores ? (int)round(array_sum($scores) / count($scores)) : 0;
            return [
                'ok' => true,
                'message' => 'Spider Auto источник проверен.',
                'format' => $this->formatName((string)($source['type'] ?? 'spider_auto')),
                'bytes' => 0,
                'items_found' => count($items),
                'first_title' => (string)($items[0]['title'] ?? ''),
                'first_link' => (string)($items[0]['link'] ?? ''),
                'first_image' => (string)($items[0]['image_url'] ?? ''),
                'avg_score' => $avg,
                'duration_ms' => (int)round((microtime(true) - $started) * 1000),
            ];
        } catch (Throwable $e) {
            return ['ok'=>false, 'message'=>$e->getMessage(), 'duration_ms'=>(int)round((microtime(true)-$started)*1000)];
        }
    }

    /** @return array<int,array<string,mixed>> */
    public function previewSource(array $source): array
    {
        $url = trim((string)($source['url'] ?? ''));
        if (!$this->isPublicHttpUrl($url)) {
            throw new \RuntimeException('Spider Auto: нужен публичный http/https URL.');
        }
        $cfg = $this->sourceConfig($source);
        $limit = max(1, min(50, (int)($source['item_limit'] ?? $cfg['item_limit'] ?? 10)));
        $pageLimit = max(1, min(80, (int)($cfg['spider_page_limit'] ?? $cfg['page_limit'] ?? 20)));
        $mode = (string)($cfg['spider_mode'] ?? 'hybrid');
        $type = (string)($source['type'] ?? 'spider_auto');
        if ($type === 'sitemap') { $mode = 'sitemap'; }
        if ($type === 'news_sitemap') { $mode = 'news_sitemap'; }

        $candidateUrls = [];
        if (in_array($mode, ['news_sitemap','hybrid'], true)) {
            $candidateUrls = array_merge($candidateUrls, $this->urlsFromNewsSitemaps($url, $pageLimit));
        }
        if (count($candidateUrls) < $limit && in_array($mode, ['sitemap','hybrid'], true)) {
            $candidateUrls = array_merge($candidateUrls, $this->urlsFromSitemaps($url, $pageLimit));
        }
        // Hybrid spider: если сайт имеет RSS/Atom, используем ленту как карту ссылок,
        // а сами материалы всё равно открываем как HTML-страницы и извлекаем полный текст/картинки.
        if (count($candidateUrls) < $limit && in_array($mode, ['auto_link','hybrid'], true)) {
            $candidateUrls = array_merge($candidateUrls, $this->urlsFromFeeds($url, $pageLimit));
        }
        if (count($candidateUrls) < $limit && in_array($mode, ['auto_link','hybrid'], true)) {
            $candidateUrls = array_merge($candidateUrls, $this->urlsFromAutoLinks($url, $cfg, $pageLimit));
        }
        $candidateUrls = $this->uniqueUrls($candidateUrls);
        $beforeFilter = $candidateUrls;
        $include = trim((string)($cfg['spider_include_url'] ?? ''));
        $exclude = trim((string)($cfg['spider_exclude_url'] ?? ''));
        if ($include !== '' || $exclude !== '') {
            $candidateUrls = array_values(array_filter($candidateUrls, fn($u) => $this->urlAllowedByFilters($u, $include, $exclude)));
            // Защита от слишком узкого фильтра из iCrawl/ручной настройки: если фильтр обнулил
            // все найденные новости, пробуем без include/exclude, иначе Spider Auto выглядит «пустым».
            if (!$candidateUrls && $beforeFilter) { $candidateUrls = $beforeFilter; }
        }

        $items = [];
        $minScore = max(0, min(99, (int)($cfg['spider_min_score'] ?? 45)));
        foreach ($candidateUrls as $u) {
            if (count($items) >= $limit) { break; }
            if (!$this->isPublicHttpUrl($u)) { continue; }
            try {
                $html = $this->fetch($u, $this->maxHtmlBytes, $source);
                $item = $this->extractArticle($html, $u);
                if (($item['title'] ?? '') === '' && ($item['content'] ?? '') === '') { continue; }
                $score = (int)($item['extract_score'] ?? 0);
                $warnings = implode(' ', (array)($item['extract_warnings'] ?? []));
                if ($score < $minScore && preg_match('/подборк|список ссылок|раздел/iu', $warnings)) { continue; }
                $item['spider_ok'] = $score >= $minScore;
                $item['source_type'] = $this->formatName($type);
                $items[] = $item;
                $this->delay($source, $cfg);
            } catch (Throwable $e) {
                continue;
            }
        }
        usort($items, static fn($a, $b) => ((int)($b['extract_score'] ?? 0) <=> (int)($a['extract_score'] ?? 0)) ?: strcmp((string)($b['published_at'] ?? ''), (string)($a['published_at'] ?? '')));
        return array_slice($items, 0, $limit);
    }

    /** @return array<int,string> */
    public function discoverSitemaps(string $url): array
    {
        $base = $this->origin($url);
        $found = [];
        foreach (['/sitemap.xml','/sitemap_index.xml','/sitemap-news.xml','/news-sitemap.xml'] as $path) {
            $candidate = $base . $path;
            try { $body = $this->fetch($candidate, 512000, []); if (stripos($body, '<urlset') !== false || stripos($body, '<sitemapindex') !== false) { $found[] = $candidate; } } catch (Throwable $e) {}
        }
        try {
            $robots = $this->fetch($base . '/robots.txt', 262144, []);
            if (preg_match_all('/^\s*Sitemap:\s*(\S+)/mi', $robots, $m)) {
                foreach ($m[1] as $s) { if ($this->isPublicHttpUrl($s)) { $found[] = $s; } }
            }
        } catch (Throwable $e) {}
        return $this->uniqueUrls($found);
    }

    /** @return array<int,string> */
    public function discoverNewsLinks(string $url, int $limit = 30): array
    {
        return array_slice($this->urlsFromAutoLinks($url, ['spider_depth'=>1], $limit), 0, $limit);
    }

    /** @return array<int,string> */
    private function urlsFromNewsSitemaps(string $url, int $limit): array
    {
        $urls = [];
        foreach ($this->discoverSitemaps($url) as $sitemap) {
            if (stripos($sitemap, 'news') === false) { continue; }
            $urls = array_merge($urls, $this->parseSitemapUrls($sitemap, $limit, true));
            if (count($urls) >= $limit) { break; }
        }
        return array_slice($this->uniqueUrls($urls), 0, $limit);
    }

    /** @return array<int,string> */
    private function urlsFromSitemaps(string $url, int $limit): array
    {
        $urls = [];
        foreach ($this->discoverSitemaps($url) as $sitemap) {
            $urls = array_merge($urls, $this->parseSitemapUrls($sitemap, $limit, false));
            if (count($urls) >= $limit) { break; }
        }
        return array_slice($this->uniqueUrls($urls), 0, $limit);
    }

    /** @return array<int,string> */
    private function parseSitemapUrls(string $sitemapUrl, int $limit, bool $newsOnly): array
    {
        $xml = $this->fetch($sitemapUrl, $this->maxHtmlBytes, []);
        $urls = [];
        if (stripos($xml, '<sitemapindex') !== false && preg_match_all('~<loc>\s*([^<]+)\s*</loc>~i', $xml, $m)) {
            foreach ($m[1] as $child) {
                $child = html_entity_decode(trim($child), ENT_QUOTES | ENT_HTML5, 'UTF-8');
                if (!$this->isPublicHttpUrl($child)) { continue; }
                if ($newsOnly && stripos($child, 'news') === false) { continue; }
                try { $urls = array_merge($urls, $this->parseSitemapUrls($child, $limit, $newsOnly)); } catch (Throwable $e) {}
                if (count($urls) >= $limit) { break; }
            }
            return array_slice($this->uniqueUrls($urls), 0, $limit);
        }
        if (preg_match_all('~<url>\s*(.*?)\s*</url>~is', $xml, $blocks)) {
            foreach ($blocks[1] as $block) {
                if (!preg_match('~<loc>\s*([^<]+)\s*</loc>~i', $block, $lm)) { continue; }
                $u = html_entity_decode(trim($lm[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8');
                if (!$this->isPublicHttpUrl($u)) { continue; }
                if ($newsOnly && stripos($block, '<news:news') === false && !$this->looksLikeArticleUrl($u)) { continue; }
                if (!$newsOnly && !$this->looksLikeArticleUrl($u)) { continue; }
                $urls[] = $u;
                if (count($urls) >= $limit) { break; }
            }
        }
        return array_slice($this->uniqueUrls($urls), 0, $limit);
    }

    /** @return array<int,string> */
    private function urlsFromFeeds(string $url, int $limit): array
    {
        $feeds = $this->discoverFeeds($url);
        $out = [];
        foreach ($feeds as $feedUrl) {
            try {
                $body = $this->fetch($feedUrl, $this->maxHtmlBytes, []);
                $out = array_merge($out, $this->linksFromFeed($body, $feedUrl));
            } catch (Throwable $e) {}
            if (count($out) >= $limit) { break; }
        }
        $host = strtolower((string)parse_url($url, PHP_URL_HOST));
        $out = array_values(array_filter($this->uniqueUrls($out), function ($u) use ($host) {
            $lh = strtolower((string)parse_url($u, PHP_URL_HOST));
            return $lh === $host || $this->sameRegistrableHost($lh, $host);
        }));
        return array_slice($out, 0, $limit);
    }

    /** @return array<int,string> */
    private function discoverFeeds(string $url): array
    {
        $base = $this->origin($url);
        $found = [];
        try {
            $html = $this->fetch($url, min($this->maxHtmlBytes, 1048576), []);
            if (preg_match_all('~<link\s+[^>]*rel=["\'][^"\']*alternate[^"\']*["\'][^>]*>~i', $html, $m)) {
                foreach ($m[0] as $tag) {
                    if (stripos($tag, 'rss') === false && stripos($tag, 'atom') === false && stripos($tag, 'xml') === false) { continue; }
                    if (preg_match('/href=["\']([^"\']+)["\']/i', $tag, $hm)) {
                        $href = $this->absoluteUrl(html_entity_decode($hm[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'), $url);
                        if ($this->isPublicHttpUrl($href)) { $found[] = $href; }
                    }
                }
            }
        } catch (Throwable $e) {}
        foreach (['/rss','/rss/','/feed','/feed/','/atom.xml','/feed.xml','/rss.xml','/news/rss','/news/feed','/blog/feed'] as $path) {
            $candidate = $base . $path;
            try {
                $body = $this->fetch($candidate, 512000, []);
                if (stripos($body, '<rss') !== false || stripos($body, '<feed') !== false || stripos($body, '<item') !== false || stripos($body, '<entry') !== false) { $found[] = $candidate; }
            } catch (Throwable $e) {}
        }
        return $this->uniqueUrls($found);
    }

    /** @return array<int,string> */
    private function linksFromFeed(string $body, string $base): array
    {
        $out = [];
        if (preg_match_all('~<item\b.*?</item>~is', $body, $items)) {
            foreach ($items[0] as $item) {
                $link = '';
                if (preg_match('~<link[^>]*>\s*<!\[CDATA\[(.*?)\]\]>\s*</link>~is', $item, $m)) { $link = trim($m[1]); }
                elseif (preg_match('~<link[^>]*>\s*([^<]+)\s*</link>~is', $item, $m)) { $link = trim($m[1]); }
                elseif (preg_match('~<guid[^>]*isPermaLink=["\']true["\'][^>]*>\s*([^<]+)\s*</guid>~is', $item, $m)) { $link = trim($m[1]); }
                if ($link !== '') { $out[] = $this->absoluteUrl(html_entity_decode($link, ENT_QUOTES | ENT_HTML5, 'UTF-8'), $base); }
            }
        }
        if (preg_match_all('~<entry\b.*?</entry>~is', $body, $entries)) {
            foreach ($entries[0] as $entry) {
                $link = '';
                if (preg_match('~<link[^>]+href=["\']([^"\']+)["\'][^>]*>~is', $entry, $m)) { $link = trim($m[1]); }
                elseif (preg_match('~<id[^>]*>\s*([^<]+)\s*</id>~is', $entry, $m)) { $link = trim($m[1]); }
                if ($link !== '') { $out[] = $this->absoluteUrl(html_entity_decode($link, ENT_QUOTES | ENT_HTML5, 'UTF-8'), $base); }
            }
        }
        return array_values(array_filter($this->uniqueUrls($out), fn($u) => $this->looksLikeArticleUrl($u)));
    }

    /** @return array<int,string> */
    private function urlsFromAutoLinks(string $url, array $cfg, int $limit): array
    {
        $depth = max(1, min(3, (int)($cfg['spider_depth'] ?? 1)));
        $queue = [[$url, 0]];
        $seen = [];
        $out = [];
        $host = strtolower((string)parse_url($url, PHP_URL_HOST));
        while ($queue && count($seen) < $limit * 3 && count($out) < $limit) {
            [$current, $level] = array_shift($queue);
            if (isset($seen[$current]) || !$this->isPublicHttpUrl($current)) { continue; }
            $seen[$current] = true;
            try { $html = $this->fetch($current, $this->maxHtmlBytes, []); } catch (Throwable $e) { continue; }
            foreach ($this->linksFromHtml($html, $current) as $link) {
                $lh = strtolower((string)parse_url($link, PHP_URL_HOST));
                if ($lh !== $host || !$this->isPublicHttpUrl($link) || $this->isExcludedUrl($link)) { continue; }
                if ($this->looksLikeArticleUrl($link)) { $out[] = $link; }
                elseif ($level + 1 < $depth && !$this->isExcludedUrl($link)) { $queue[] = [$link, $level + 1]; }
                if (count($out) >= $limit) { break 2; }
            }
            $this->delay([], $cfg);
        }
        return array_slice($this->uniqueUrls($out), 0, $limit);
    }

    /** @return array<string,mixed> */
    private function extractArticle(string $html, string $url): array
    {
        $meta = $this->extractMeta($html);
        $jsonLd = $this->extractJsonLdArticle($html);
        $title = (string)($jsonLd['headline'] ?? $meta['og:title'] ?? $meta['twitter:title'] ?? $this->firstText($html, 'h1') ?? $this->titleTag($html));
        $description = (string)($jsonLd['description'] ?? $meta['og:description'] ?? $meta['description'] ?? $meta['twitter:description'] ?? '');
        $image = (string)($this->jsonLdImage($jsonLd) ?: ($meta['og:image'] ?? $meta['twitter:image'] ?? $this->firstImage($html, $url)));
        $image = $image !== '' ? $this->absoluteUrl($image, $url) : '';
        $date = (string)($jsonLd['datePublished'] ?? $meta['article:published_time'] ?? $this->firstAttr($html, 'time', 'datetime') ?? $this->firstText($html, 'time'));
        $section = (string)($meta['article:section'] ?? '');
        $tags = [];
        if (isset($meta['article:tag'])) { $tags[] = (string)$meta['article:tag']; }
        if (isset($jsonLd['keywords'])) { $tags = array_merge($tags, is_array($jsonLd['keywords']) ? $jsonLd['keywords'] : preg_split('/[,;]+/', (string)$jsonLd['keywords'])); }
        $content = $this->mainTextHtml($html);
        $contentQuality = $this->contentQuality($content);
        $textLen = mb_strlen(trim(strip_tags($content)), 'UTF-8');
        if ($description === '') { $description = mb_substr(trim(preg_replace('/\s+/u', ' ', strip_tags($content))), 0, 240, 'UTF-8'); }
        $genericTitle = $this->isGenericListingTitle($title);
        $sectionLikeUrl = $this->looksLikeSectionUrl($url);
        $contentScore = $textLen > 800 ? 30 : ($textLen > 250 ? 18 : ($textLen > 80 ? 8 : 0));
        if (!empty($contentQuality['listing_like'])) { $contentScore = min($contentScore, 4); }
        if ($genericTitle) { $contentScore = min($contentScore, 8); }
        if ($sectionLikeUrl) { $contentScore = min($contentScore, 6); }
        $scoreParts = [
            'title' => ($title !== '' && !$genericTitle) ? 20 : 0,
            'content' => $contentScore,
            'image' => $image !== '' ? 18 : 0,
            'date' => strtotime($date) ? 12 : 0,
            'meta' => (!empty($meta['og:type']) || $jsonLd) ? 10 : 0,
            'category' => ($section !== '' || $tags) ? 7 : 0,
        ];
        $score = min(99, array_sum($scoreParts));
        $warnings = [];
        if ($image === '') { $warnings[] = 'картинка не определена'; }
        if (!strtotime($date)) { $warnings[] = 'дата определяется неуверенно'; }
        if ($textLen < 250) { $warnings[] = 'текст короткий или смешан с навигацией'; }
        if ($genericTitle) { $warnings[] = 'заголовок похож на раздел, а не на статью'; }
        if ($sectionLikeUrl) { $warnings[] = 'URL похож на раздел/ленту, а не на отдельную статью'; }
        if (!empty($contentQuality['listing_like'])) { $warnings[] = 'страница похожа на подборку/список ссылок, текст ограничен фильтром Spider'; }
        if (!empty($contentQuality['listing_like']) || $genericTitle || $sectionLikeUrl) { $score = min($score, 39); }
        return [
            'guid' => $url,
            'link' => $url,
            'title' => trim($title) ?: parse_url($url, PHP_URL_PATH),
            'excerpt' => trim($description),
            'content' => $content,
            'published_at' => $this->normalizeDate($date),
            'image_url' => $image,
            'category' => $section,
            'tags' => array_values(array_unique(array_filter(array_map('trim', $tags)))),
            'author' => (string)($jsonLd['author']['name'] ?? $jsonLd['author'] ?? $meta['author'] ?? ''),
            'extract_score' => $score,
            'extract_score_parts' => $scoreParts,
            'extract_notes' => $this->scoreNotes($scoreParts),
            'extract_warnings' => $warnings,
            'source_hash' => hash('sha256', $url),
            'content_hash' => hash('sha256', trim(strip_tags($content)) ?: $url),
        ];
    }

    /** @return array<string,string> */
    private function extractMeta(string $html): array
    {
        $meta = [];
        if (preg_match_all('~<meta\s+([^>]+)>~i', $html, $m)) {
            foreach ($m[1] as $attrs) {
                $key = '';
                if (preg_match('/(?:property|name)=["\']([^"\']+)["\']/i', $attrs, $km)) { $key = strtolower($km[1]); }
                if ($key !== '' && preg_match('/content=["\']([^"\']*)["\']/is', $attrs, $cm)) { $meta[$key] = html_entity_decode($cm[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'); }
            }
        }
        return $meta;
    }

    /** @return array<string,mixed> */
    private function extractJsonLdArticle(string $html): array
    {
        if (!preg_match_all('~<script[^>]+type=["\']application/ld\+json["\'][^>]*>(.*?)</script>~is', $html, $m)) { return []; }
        foreach ($m[1] as $raw) {
            $data = json_decode(html_entity_decode(trim($raw), ENT_QUOTES | ENT_HTML5, 'UTF-8'), true);
            foreach ($this->jsonLdCandidates($data) as $node) {
                $type = $node['@type'] ?? '';
                $types = is_array($type) ? $type : [$type];
                foreach ($types as $t) {
                    if (in_array((string)$t, ['Article','NewsArticle','BlogPosting'], true)) { return $node; }
                }
            }
        }
        return [];
    }

    /** @return array<int,array<string,mixed>> */
    private function jsonLdCandidates($data): array
    {
        if (!is_array($data)) { return []; }
        $out = [];
        if (isset($data['@type'])) { $out[] = $data; }
        foreach (['@graph','itemListElement'] as $key) {
            if (isset($data[$key]) && is_array($data[$key])) {
                foreach ($data[$key] as $item) { $out = array_merge($out, $this->jsonLdCandidates($item)); }
            }
        }
        return $out;
    }

    private function jsonLdImage(array $node): string
    {
        $img = $node['image'] ?? '';
        if (is_string($img)) { return $img; }
        if (is_array($img)) {
            if (isset($img['url'])) { return (string)$img['url']; }
            if (isset($img[0])) { return is_string($img[0]) ? $img[0] : (string)($img[0]['url'] ?? ''); }
        }
        return '';
    }

    /** @return array<int,string> */
    private function linksFromHtml(string $html, string $base): array
    {
        if (!preg_match_all('~<a\s+[^>]*href=["\']([^"\']+)["\'][^>]*>~i', $html, $m)) { return []; }
        $out = [];
        foreach ($m[1] as $href) { $out[] = $this->absoluteUrl(html_entity_decode($href, ENT_QUOTES | ENT_HTML5, 'UTF-8'), $base); }
        return $this->uniqueUrls($out);
    }

    private function mainTextHtml(string $html): string
    {
        $selectors = ['article','.article','.post-content','.entry-content','.article-content','.article__text','.news-text','.text','main','.content'];
        $best = '';
        $bestScore = PHP_INT_MIN;
        foreach ($selectors as $sel) {
            foreach ($this->outerHtmlCandidatesBySelector($html, $sel, 10) as $frag) {
                $clean = $this->sanitizeHtml($this->removeArticleNoise($frag));
                $q = $this->contentQuality($clean);
                if ((int)$q['text_len'] < 120) { continue; }
                $score = (int)$q['score'];
                if ($score > $bestScore) { $bestScore = $score; $best = $clean; }
            }
        }
        if ($best !== '' && mb_strlen(strip_tags($best), 'UTF-8') > 180) { return $best; }
        $body = preg_replace('~<(script|style|nav|footer|header|aside)[^>]*>.*?</\1>~is', '', $html);
        if (preg_match('~<body[^>]*>(.*?)</body>~is', (string)$body, $m)) { $body = $m[1]; }
        return $this->sanitizeHtml($this->removeArticleNoise((string)$body));
    }

    /** @return array<int,string> */
    private function outerHtmlCandidatesBySelector(string $html, string $selector, int $limit = 10): array
    {
        if (!class_exists('DOMDocument')) { return []; }
        $dom = $this->dom($html); $xp = new DOMXPath($dom);
        $nodes = $xp->query($this->cssToXpath($selector));
        if (!$nodes || !$nodes->length) { return []; }
        $out = [];
        $n = min($nodes->length, max(1, $limit));
        for ($i = 0; $i < $n; $i++) { $out[] = $dom->saveHTML($nodes->item($i)) ?: ''; }
        return $out;
    }

    /** @return array<string,int|bool> */
    private function contentQuality(string $html): array
    {
        $text = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
        $textLen = mb_strlen($text, 'UTF-8');
        $linkText = '';
        if (preg_match_all('~<a\b[^>]*>(.*?)</a>~is', $html, $m)) { $linkText = trim(preg_replace('/\s+/u', ' ', strip_tags(implode(' ', $m[1])))); }
        $linkTextLen = mb_strlen($linkText, 'UTF-8');
        $linkCount = preg_match_all('~<a\b~i', $html);
        $pCount = preg_match_all('~<p\b~i', $html);
        $headingCount = preg_match_all('~<h[1-4]\b~i', $html);
        $linkDensity = $textLen > 0 ? $linkTextLen / max(1, $textLen) : 0;
        $listingLike = ($linkCount >= 8 && ($linkDensity > 0.35 || $pCount < 4));
        $score = $textLen + ($pCount * 180) + ($headingCount * 80) - ($linkCount * 120) - (int)($linkDensity * 900);
        if ($listingLike) { $score -= 1200; }
        return ['text_len'=>$textLen, 'link_text_len'=>$linkTextLen, 'link_count'=>$linkCount, 'p_count'=>$pCount, 'score'=>$score, 'listing_like'=>$listingLike];
    }

    private function removeArticleNoise(string $html): string
    {
        $html = preg_replace('~<(script|style|nav|footer|header|aside|form|button|input)[^>]*>.*?</\1>~is', '', $html);
        // Убираем типовые блоки “ещё по теме”, ленты ссылок, подборки и виджеты. Именно они
        // превращали одну Spider Auto новость в страницу с 20 чужими ссылками/анонсами.
        $noise = '(related|similar|recommend|popular|also|read-more|more-news|news-list|article-list|rubric|tag|tags|chronicle-list|timeline|feed|sidebar|widget|share|social|comments|promo|teaser|cards|digest)';
        $html = preg_replace('~<(div|section|aside|ul|ol)\b[^>]*(?:class|id)=(["\'])[^"\']*' . $noise . '[^"\']*\2[^>]*>.*?</\1>~is', '', (string)$html);
        $html = preg_replace('~<h[2-4][^>]*>\s*(Читайте также|Смотрите также|Еще по теме|Ещё по теме|По теме|Другие новости|Все новости|Популярное).*?$~isu', '', (string)$html);
        return (string)$html;
    }

    private function outerHtmlBySelector(string $html, string $selector): string
    {
        if (!class_exists('DOMDocument')) { return ''; }
        $dom = $this->dom($html); $xp = new DOMXPath($dom);
        $nodes = $xp->query($this->cssToXpath($selector));
        if (!$nodes || !$nodes->length) { return ''; }
        return $dom->saveHTML($nodes->item(0)) ?: '';
    }

    private function firstText(string $html, string $selector): string
    {
        $frag = $this->outerHtmlBySelector($html, $selector);
        return trim(html_entity_decode(strip_tags($frag), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    private function firstAttr(string $html, string $selector, string $attr): string
    {
        if (!class_exists('DOMDocument')) { return ''; }
        $dom = $this->dom($html); $xp = new DOMXPath($dom);
        $nodes = $xp->query($this->cssToXpath($selector));
        if (!$nodes || !$nodes->length) { return ''; }
        return trim((string)$nodes->item(0)->getAttribute($attr));
    }

    private function firstImage(string $html, string $base): string
    {
        if (preg_match('~<img\s+[^>]*(?:src|data-src|data-original|data-lazy-src)=["\']([^"\']+)["\']~i', $html, $m)) { return $this->absoluteUrl($m[1], $base); }
        if (preg_match('~<img\s+[^>]*srcset=["\']([^"\']+)["\']~i', $html, $m)) { $p = trim(explode(' ', trim(explode(',', $m[1])[0]))[0]); return $this->absoluteUrl($p, $base); }
        return '';
    }

    private function titleTag(string $html): string
    {
        return preg_match('~<title[^>]*>(.*?)</title>~is', $html, $m) ? trim(html_entity_decode(strip_tags($m[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8')) : '';
    }

    /** @param array<string,int> $parts @return array<int,string> */
    private function scoreNotes(array $parts): array
    {
        $notes = [];
        if (($parts['title'] ?? 0) > 0) { $notes[] = 'найден заголовок'; }
        if (($parts['content'] ?? 0) >= 18) { $notes[] = 'найден основной текст'; }
        if (($parts['image'] ?? 0) > 0) { $notes[] = 'найдена картинка'; }
        if (($parts['date'] ?? 0) > 0) { $notes[] = 'найдена дата'; }
        if (($parts['meta'] ?? 0) > 0) { $notes[] = 'есть OG/Schema метаданные'; }
        return $notes;
    }

    private function isGenericListingTitle(string $title): bool
    {
        $t = mb_strtolower(trim(preg_replace('/\s+/u', ' ', strip_tags($title))), 'UTF-8');
        if ($t === '') { return true; }
        return (bool)preg_match('/^(новости|лента новостей|главная|раздел|архив|хроника|фото|видео|темы|спецпроекты|blog|news|articles|archive)$/iu', $t);
    }

    private function sanitizeHtml(string $html): string
    {
        $html = preg_replace('~<(script|style|iframe|object|embed|form|input|button)[^>]*>.*?</\1>~is', '', $html);
        $html = preg_replace('/\s+on[a-z]+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', (string)$html);
        $html = preg_replace('/javascript\s*:/i', '', (string)$html);
        return trim((string)$html);
    }

    private function cssToXpath(string $selector): string
    {
        $selector = trim($selector);
        if ($selector === '') { return '//*'; }
        $parts = preg_split('/\s+/', $selector) ?: [];
        $xpath = '';
        foreach ($parts as $part) {
            $tag = '*'; $pred = '';
            if (preg_match('/^([a-z0-9_-]+)?#([a-z0-9_-]+)$/i', $part, $m)) { $tag = $m[1] ?: '*'; $pred = "[@id='".$m[2]."']"; }
            elseif (preg_match('/^([a-z0-9_-]+)?\.([a-z0-9_-]+)$/i', $part, $m)) { $tag = $m[1] ?: '*'; $pred = "[contains(concat(' ',normalize-space(@class),' '),' ".$m[2]." ')]"; }
            elseif (preg_match('/^#([a-z0-9_-]+)$/i', $part, $m)) { $pred = "[@id='".$m[1]."']"; }
            elseif (preg_match('/^\.([a-z0-9_-]+)$/i', $part, $m)) { $pred = "[contains(concat(' ',normalize-space(@class),' '),' ".$m[1]." ')]"; }
            elseif (preg_match('/^[a-z0-9_-]+$/i', $part)) { $tag = $part; }
            $xpath .= '//' . $tag . $pred;
        }
        return $xpath ?: '//*';
    }

    private function dom(string $html): DOMDocument
    {
        $dom = new DOMDocument('1.0', 'UTF-8');
        $prev = libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NOWARNING | LIBXML_NOERROR | LIBXML_NONET);
        libxml_clear_errors(); libxml_use_internal_errors($prev);
        return $dom;
    }

    private function fetch(string $url, int $maxBytes, array $source = []): string
    {
        $current = $url;
        $redirects = 0;
        $ua = (string)($source['crawler_user_agent'] ?? $this->defaultUserAgent);
        while (true) {
            if (!$this->isPublicHttpUrl($current)) { throw new \RuntimeException('Небезопасный или неподдерживаемый URL.'); }
            $body = '';
            $status = 0;
            $location = '';
            $error = '';
            if (function_exists('curl_init')) {
                $ch = curl_init($current);
                curl_setopt_array($ch, [
                    CURLOPT_RETURNTRANSFER => false,
                    CURLOPT_FOLLOWLOCATION => false,
                    CURLOPT_CONNECTTIMEOUT => $this->timeout,
                    CURLOPT_TIMEOUT => $this->timeout,
                    CURLOPT_USERAGENT => $ua,
                    CURLOPT_SSL_VERIFYPEER => !$this->allowInsecureTls,
                    CURLOPT_SSL_VERIFYHOST => $this->allowInsecureTls ? 0 : 2,
                ]);
                if (defined('CURLOPT_PROTOCOLS') && defined('CURLPROTO_HTTP') && defined('CURLPROTO_HTTPS')) {
                    curl_setopt($ch, CURLOPT_PROTOCOLS, CURLPROTO_HTTP | CURLPROTO_HTTPS);
                }
                curl_setopt($ch, CURLOPT_HEADERFUNCTION, static function ($ch, string $line) use (&$location): int {
                    if (stripos(trim($line), 'Location:') === 0) { $location = trim(substr(trim($line), 9)); }
                    return strlen($line);
                });
                curl_setopt($ch, CURLOPT_WRITEFUNCTION, static function ($ch, string $chunk) use (&$body, $maxBytes): int {
                    $remaining = ($maxBytes + 1) - strlen($body);
                    if ($remaining > 0) { $body .= substr($chunk, 0, $remaining); }
                    return strlen($chunk);
                });
                $ok = curl_exec($ch);
                $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
                $error = (string)curl_error($ch);
                curl_close($ch);
                if ($ok === false && $status === 0) { throw new \RuntimeException('HTTP-запрос не выполнен' . ($error !== '' ? ': ' . $error : '.')); }
            } else {
                $verify = !$this->allowInsecureTls;
                $ctx = stream_context_create([
                    'http' => ['method' => 'GET', 'timeout' => $this->timeout, 'ignore_errors' => true, 'follow_location' => 0, 'max_redirects' => 0, 'header' => 'User-Agent: ' . $ua . "\r\n"],
                    'ssl' => ['verify_peer' => $verify, 'verify_peer_name' => $verify, 'allow_self_signed' => !$verify],
                ]);
                $result = @file_get_contents($current, false, $ctx, 0, $maxBytes + 1);
                foreach (is_array($http_response_header ?? null) ? $http_response_header : [] as $header) {
                    if (preg_match('~^HTTP/\S+\s+(\d+)~i', (string)$header, $m)) { $status = (int)$m[1]; }
                    elseif (stripos((string)$header, 'Location:') === 0) { $location = trim(substr((string)$header, 9)); }
                }
                if ($result === false && !($status >= 300 && $status < 400)) { throw new \RuntimeException('Не удалось получить URL.'); }
                $body = is_string($result) ? $result : '';
            }
            if ($status >= 300 && $status < 400 && $location !== '') {
                if ($redirects >= 4) { throw new \RuntimeException('Слишком много перенаправлений.'); }
                $current = $this->absoluteUrl($location, $current);
                $redirects++;
                continue;
            }
            if ($status >= 400) { throw new \RuntimeException('HTTP ' . $status . ($error !== '' ? ': ' . $error : '')); }
            if (strlen($body) > $maxBytes) { throw new \RuntimeException('Ответ больше лимита.'); }
            return $body;
        }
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

    private function absoluteUrl(string $url, string $base): string
    {
        $url = trim($url); if ($url === '') { return ''; }
        if (preg_match('~^https?://~i', $url)) { return $url; }
        if (str_starts_with($url, '//')) { return (parse_url($base, PHP_URL_SCHEME) ?: 'https') . ':' . $url; }
        $origin = $this->origin($base);
        if (str_starts_with($url, '/')) { return $origin . $url; }
        $path = (string)parse_url($base, PHP_URL_PATH); $dir = rtrim(str_replace('\\','/', dirname($path)), '/');
        $full = $origin . ($dir ? $dir . '/' : '/') . $url;
        $parts = [];
        foreach (explode('/', (string)parse_url($full, PHP_URL_PATH)) as $p) { if ($p === '..') { array_pop($parts); } elseif ($p !== '.' && $p !== '') { $parts[] = $p; } }
        return $origin . '/' . implode('/', $parts) . (parse_url($full, PHP_URL_QUERY) ? '?' . parse_url($full, PHP_URL_QUERY) : '');
    }

    private function origin(string $url): string
    {
        $scheme = parse_url($url, PHP_URL_SCHEME) ?: 'https'; $host = parse_url($url, PHP_URL_HOST) ?: ''; $port = parse_url($url, PHP_URL_PORT); return $scheme . '://' . $host . ($port ? ':' . $port : '');
    }

    /** @param array<int,string> $urls @return array<int,string> */
    private function uniqueUrls(array $urls): array
    {
        $out = [];
        foreach ($urls as $u) { $u = strtok((string)$u, '#') ?: (string)$u; if ($u !== '') { $out[$u] = $u; } }
        return array_values($out);
    }


    private function looksLikeSectionUrl(string $url): bool
    {
        $path = strtolower('/' . trim((string)parse_url($url, PHP_URL_PATH), '/'));
        if ($path === '/' || $path === '') { return true; }
        // Разделы/ленты часто короткие и без ID/slug статьи: /news, /world, /business, /category/name.
        if (preg_match('~^/(news|world|russia|business|sport|culture|science|tech|technology|economy|politics|society|media|press|blog|articles|archive)(/)?$~', $path)) { return true; }
        if (preg_match('~^/(tag|tags|category|rubric|section|topic|topics)/[^/]+/?$~', $path)) { return true; }
        return false;
    }

    private function looksLikeArticleUrl(string $url): bool
    {
        $path = strtolower((string)parse_url($url, PHP_URL_PATH));
        if ($this->isExcludedUrl($url)) { return false; }
        $path = '/' . trim($path, '/');
        if ($path === '/') { return false; }
        // Классические news/article/blog URL.
        if (preg_match('~/(news|article|articles|blog|post|posts|story|stories|press|media|events?)/~', $path)) { return true; }
        // URL с датой.
        if (preg_match('~/20[0-9]{2}/[0-9]{1,2}/~', $path)) { return true; }
        // Новостные сайты часто используют раздел + числовой ID: /world/1098813, /russia/123456.
        if (preg_match('~^/[a-z0-9_-]+/[0-9]{4,}(/)?$~', $path)) { return true; }
        // Раздел + человекочитаемый slug.
        if (preg_match('~^/[a-z0-9_-]+/[a-z0-9][a-z0-9_-]{10,}(/)?$~', $path)) { return true; }
        // Два и более сегмента, последний похож на ID/slug статьи.
        if (preg_match('~/[0-9]{5,}(/)?$~', $path) || preg_match('~/[a-z0-9_-]{14,}(/)?$~', $path)) { return true; }
        return (bool)preg_match('~[-/][a-z0-9]{6,}[-/][a-z0-9-]{6,}~', $path);
    }

    private function isExcludedUrl(string $url): bool
    {
        $u = strtolower($url);
        return (bool)preg_match('~/(login|register|account|cart|search|tag/|tags/|author/|page/|privacy|terms|contacts?|about|chronicle|chronicles|photo|photos|video|videos|special|theme|themes|project|projects)(/|$)|[?&](s|search|replytocom)=|#|mailto:|tel:|javascript:~', $u);
    }

    private function sameRegistrableHost(string $a, string $b): bool
    {
        $a = preg_replace('~^www\.~', '', strtolower($a));
        $b = preg_replace('~^www\.~', '', strtolower($b));
        return $a !== '' && $b !== '' && $a === $b;
    }

    private function urlAllowedByFilters(string $url, string $include, string $exclude): bool
    {
        if ($include !== '') { $ok = false; foreach (preg_split('/[,\n]+/', $include) ?: [] as $p) { $p=trim($p); if ($p!=='' && stripos($url, $p)!==false) { $ok=true; break; } } if (!$ok) { return false; } }
        if ($exclude !== '') { foreach (preg_split('/[,\n]+/', $exclude) ?: [] as $p) { $p=trim($p); if ($p!=='' && stripos($url, $p)!==false) { return false; } } }
        return true;
    }

    private function normalizeDate(string $value): string
    {
        $ts = strtotime($value); return $ts ? date('Y-m-d H:i:s', $ts) : '';
    }

    private function sourceConfig(array $source): array
    {
        $cfg = json_decode((string)($source['crawl_config_json'] ?? '{}'), true); return is_array($cfg) ? $cfg : [];
    }

    private function delay(array $source, array $cfg): void
    {
        $ms = max(0, min(5000, (int)($cfg['request_delay_ms'] ?? 0))); if ($ms > 0) { usleep($ms * 1000); }
    }

    private function formatName(string $type): string
    {
        return match ($type) { 'sitemap'=>'Sitemap Spider', 'news_sitemap'=>'News Sitemap Spider', 'spider_auto'=>'Spider Auto', default=>'Spider Auto' };
    }
}
