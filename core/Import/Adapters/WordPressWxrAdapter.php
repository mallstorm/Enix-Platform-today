<?php
namespace Enix\Import\Adapters;

use RuntimeException;

class WordPressWxrAdapter extends AbstractImportAdapter
{
    public function key(): string { return 'wordpress'; }
    public function label(): string { return 'WordPress WXR'; }
    public function group(): string { return 'cms'; }
    public function description(): string { return 'Безопасный разбор XML WXR: записи, страницы, рубрики, теги, авторы, комментарии и ссылки на изображения.'; }
    public function icon(): string { return 'WP'; }
    public function sourceKind(): string { return 'file'; }
    public function acceptedExtensions(): array { return ['xml']; }

    public function extract(array $source, array $options = []): array
    {
        $file = $this->requireFile($source);
        $limit = $this->limit($options);
        if (function_exists('simplexml_load_file')) {
            return $this->extractWithSimpleXml($file, $limit);
        }
        return $this->extractWithFallbackParser($file, $limit);
    }

    private function extractWithSimpleXml(string $file, int $limit): array
    {
        $old = libxml_use_internal_errors(true);
        $xml = simplexml_load_file($file, 'SimpleXMLElement', LIBXML_NONET | LIBXML_NOCDATA | LIBXML_COMPACT);
        libxml_use_internal_errors($old);
        if (!$xml || !isset($xml->channel)) {
            throw new RuntimeException('Некорректный XML WXR WordPress.');
        }
        $namespaces = $xml->getNamespaces(true);
        $wp = (string)($namespaces['wp'] ?? 'http://wordpress.org/export/1.2/');
        $contentNs = (string)($namespaces['content'] ?? 'http://purl.org/rss/1.0/modules/content/');
        $excerptNs = (string)($namespaces['excerpt'] ?? 'http://wordpress.org/export/1.2/excerpt/');
        $dc = (string)($namespaces['dc'] ?? 'http://purl.org/dc/elements/1.1/');
        $package = $this->package(['format' => 'wordpress-wxr', 'parser' => 'simplexml']);
        $categoryBySlug = [];
        $categoryRows = [];

        foreach ($xml->channel->children($wp)->author as $author) {
            $this->appendAuthor($package, (string)$author->author_id, (string)$author->author_login, (string)$author->author_email, (string)$author->author_display_name);
        }
        foreach ($xml->channel->children($wp)->category as $category) {
            $id = (string)$category->term_id;
            $slug = (string)$category->category_nicename;
            $categoryBySlug[$slug] = $id;
            $categoryRows[] = [
                'source_id' => $id,
                'name' => (string)$category->cat_name,
                'slug' => $slug,
                'parent_slug' => (string)$category->category_parent,
            ];
        }
        $this->appendCategories($package, $categoryRows, $categoryBySlug);
        foreach ($xml->channel->children($wp)->tag as $tag) {
            $package['tags'][] = ['source_id' => (string)$tag->term_id, 'name' => (string)$tag->tag_name, 'slug' => (string)$tag->tag_slug];
        }

        $attachments = [];
        foreach ($xml->channel->item as $item) {
            $wordpress = $item->children($wp);
            if ((string)$wordpress->post_type === 'attachment') {
                $attachments[(string)$wordpress->post_id] = (string)$wordpress->attachment_url;
            }
        }

        $count = 0;
        foreach ($xml->channel->item as $item) {
            if (++$count > $limit) break;
            $wordpress = $item->children($wp);
            $type = (string)$wordpress->post_type;
            $status = (string)$wordpress->status;
            if (!in_array($type, ['post', 'page'], true) || in_array($status, ['trash', 'auto-draft'], true)) continue;
            $id = (string)$wordpress->post_id;
            $tagNames = [];
            $categoryId = '';
            foreach ($item->category as $category) {
                $domain = (string)$category['domain'];
                if ($domain === 'post_tag') $tagNames[] = (string)$category;
                if ($domain === 'category' && $categoryId === '') $categoryId = $categoryBySlug[(string)$category['nicename']] ?? '';
            }
            $thumbnail = '';
            foreach ($wordpress->postmeta as $meta) {
                if ((string)$meta->meta_key === '_thumbnail_id') $thumbnail = $attachments[(string)$meta->meta_value] ?? '';
            }
            $row = [
                'source_id' => $id,
                'title' => (string)$item->title,
                'slug' => (string)$wordpress->post_name,
                'content' => (string)$item->children($contentNs)->encoded,
                'short_content' => (string)$item->children($excerptNs)->encoded,
                'status' => $status === 'publish' ? 'published' : 'draft',
                'created_at' => (string)$wordpress->post_date,
                'published_at' => (string)$item->pubDate,
                'user_source_id' => (string)$item->children($dc)->creator,
                'category_source_id' => $categoryId,
                'tag_names' => $tagNames,
                'image' => $thumbnail,
                'old_url' => (string)$item->link,
            ];
            if ($type === 'page') $package['pages'][] = $row; else $package['posts'][] = $row;
            foreach ($wordpress->comment as $comment) {
                $package['comments'][] = $this->commentRow(
                    (string)$comment->comment_id,
                    $id,
                    (string)$comment->comment_parent,
                    (string)$comment->comment_user_id,
                    (string)$comment->comment_author,
                    (string)$comment->comment_author_email,
                    (string)$comment->comment_content,
                    (string)$comment->comment_author_IP,
                    (string)$comment->comment_approved,
                    (string)$comment->comment_date
                );
            }
        }
        return $this->finishPackage($package, $attachments);
    }

    /**
     * Минимальный WXR-разборщик для хостингов без ext-simplexml.
     * Он не исполняет XML-сущности, не загружает внешние ресурсы и читает только
     * известные секции экспортного формата WordPress.
     */
    private function extractWithFallbackParser(string $file, int $limit): array
    {
        $raw = file_get_contents($file);
        if (!is_string($raw) || stripos($raw, '<channel') === false) {
            throw new RuntimeException('Некорректный XML WXR WordPress.');
        }
        if (preg_match('/<!DOCTYPE|<!ENTITY/i', $raw)) {
            throw new RuntimeException('WXR содержит запрещённые DTD или XML-сущности.');
        }
        $package = $this->package(['format' => 'wordpress-wxr', 'parser' => 'safe-fallback']);
        $categoryBySlug = [];
        $categoryRows = [];
        foreach ($this->blocks($raw, 'wp:author') as $block) {
            $this->appendAuthor($package, $this->value($block, 'wp:author_id'), $this->value($block, 'wp:author_login'), $this->value($block, 'wp:author_email'), $this->value($block, 'wp:author_display_name'));
        }
        foreach ($this->blocks($raw, 'wp:category') as $block) {
            $id = $this->value($block, 'wp:term_id');
            $slug = $this->value($block, 'wp:category_nicename');
            $categoryBySlug[$slug] = $id;
            $categoryRows[] = ['source_id' => $id, 'name' => $this->value($block, 'wp:cat_name'), 'slug' => $slug, 'parent_slug' => $this->value($block, 'wp:category_parent')];
        }
        $this->appendCategories($package, $categoryRows, $categoryBySlug);
        foreach ($this->blocks($raw, 'wp:tag') as $block) {
            $package['tags'][] = ['source_id' => $this->value($block, 'wp:term_id'), 'name' => $this->value($block, 'wp:tag_name'), 'slug' => $this->value($block, 'wp:tag_slug')];
        }

        $items = $this->blocks($raw, 'item');
        $attachments = [];
        foreach ($items as $item) {
            if ($this->value($item, 'wp:post_type') === 'attachment') $attachments[$this->value($item, 'wp:post_id')] = $this->value($item, 'wp:attachment_url');
        }
        $count = 0;
        foreach ($items as $item) {
            if (++$count > $limit) break;
            $type = $this->value($item, 'wp:post_type');
            $status = $this->value($item, 'wp:status');
            if (!in_array($type, ['post', 'page'], true) || in_array($status, ['trash', 'auto-draft'], true)) continue;
            $id = $this->value($item, 'wp:post_id');
            $tagNames = [];
            $categoryId = '';
            if (preg_match_all('/<category\b([^>]*)>(.*?)<\/category>/si', $item, $matches, PREG_SET_ORDER)) {
                foreach ($matches as $match) {
                    $domain = $this->attribute((string)$match[1], 'domain');
                    $nicename = $this->attribute((string)$match[1], 'nicename');
                    $name = $this->decoded((string)$match[2]);
                    if ($domain === 'post_tag') $tagNames[] = $name;
                    if ($domain === 'category' && $categoryId === '') $categoryId = $categoryBySlug[$nicename] ?? '';
                }
            }
            $thumbnail = '';
            foreach ($this->blocks($item, 'wp:postmeta') as $meta) {
                if ($this->value($meta, 'wp:meta_key') === '_thumbnail_id') $thumbnail = $attachments[$this->value($meta, 'wp:meta_value')] ?? '';
            }
            $row = [
                'source_id' => $id,
                'title' => $this->value($item, 'title'),
                'slug' => $this->value($item, 'wp:post_name'),
                'content' => $this->value($item, 'content:encoded'),
                'short_content' => $this->value($item, 'excerpt:encoded'),
                'status' => $status === 'publish' ? 'published' : 'draft',
                'created_at' => $this->value($item, 'wp:post_date'),
                'published_at' => $this->value($item, 'pubDate'),
                'user_source_id' => $this->value($item, 'dc:creator'),
                'category_source_id' => $categoryId,
                'tag_names' => $tagNames,
                'image' => $thumbnail,
                'old_url' => $this->value($item, 'link'),
            ];
            if ($type === 'page') $package['pages'][] = $row; else $package['posts'][] = $row;
            foreach ($this->blocks($item, 'wp:comment') as $comment) {
                $package['comments'][] = $this->commentRow(
                    $this->value($comment, 'wp:comment_id'), $id, $this->value($comment, 'wp:comment_parent'),
                    $this->value($comment, 'wp:comment_user_id'), $this->value($comment, 'wp:comment_author'),
                    $this->value($comment, 'wp:comment_author_email'), $this->value($comment, 'wp:comment_content'),
                    $this->value($comment, 'wp:comment_author_IP'), $this->value($comment, 'wp:comment_approved'),
                    $this->value($comment, 'wp:comment_date')
                );
            }
        }
        $package['warnings'][] = 'На сервере нет ext-simplexml: использован безопасный резервный WXR-разборщик. Перед публикацией выборочно проверьте сложные записи WordPress.';
        return $this->finishPackage($package, $attachments);
    }

    private function appendAuthor(array &$package, string $id, string $login, string $email, string $displayName): void
    {
        $row = ['name' => $displayName ?: $login, 'username' => $login ?: ('wp-user-' . $id), 'email' => $email];
        $package['users'][] = ['source_id' => $login ?: $id] + $row;
        if ($id !== '' && $id !== $login) $package['users'][] = ['source_id' => $id] + $row;
    }

    private function appendCategories(array &$package, array $rows, array $categoryBySlug): void
    {
        foreach ($rows as $row) {
            $row['parent_source_id'] = $categoryBySlug[(string)($row['parent_slug'] ?? '')] ?? '';
            unset($row['parent_slug']);
            $package['categories'][] = $row;
        }
    }

    private function commentRow(string $id, string $postId, string $parentId, string $userId, string $author, string $email, string $content, string $ip, string $approved, string $date): array
    {
        return ['source_id' => $id, 'post_source_id' => $postId, 'parent_source_id' => $parentId, 'user_source_id' => $userId, 'author_name' => $author, 'author_email' => $email, 'content' => $content, 'ip_address' => $ip, 'status' => $approved === '1' ? 'approved' : 'pending', 'created_at' => $date];
    }

    private function finishPackage(array $package, array $attachments): array
    {
        if ($attachments) $package['warnings'][] = 'Ссылки на изображения WordPress разобраны. Файлы uploads не скачиваются автоматически: перенесите каталог uploads отдельно, чтобы сохранить локальные медиа.';
        return $package;
    }

    /** @return string[] */
    private function blocks(string $raw, string $tag): array
    {
        $quoted = preg_quote($tag, '/');
        if (!preg_match_all('/<' . $quoted . '\b[^>]*>(.*?)<\/' . $quoted . '>/si', $raw, $matches)) return [];
        return array_values(array_map('strval', $matches[1]));
    }

    private function value(string $raw, string $tag): string
    {
        $quoted = preg_quote($tag, '/');
        if (!preg_match('/<' . $quoted . '\b[^>]*>(.*?)<\/' . $quoted . '>/si', $raw, $match)) return '';
        return $this->decoded((string)$match[1]);
    }

    private function attribute(string $raw, string $name): string
    {
        $quoted = preg_quote($name, '/');
        if (!preg_match('/\b' . $quoted . '\s*=\s*(["\'])(.*?)\1/si', $raw, $match)) return '';
        return $this->decoded((string)$match[2]);
    }

    private function decoded(string $value): string
    {
        $value = trim($value);
        if (str_starts_with($value, '<![CDATA[') && str_ends_with($value, ']]>')) $value = substr($value, 9, -3);
        return html_entity_decode(trim($value), ENT_QUOTES | ENT_XML1, 'UTF-8');
    }
}
