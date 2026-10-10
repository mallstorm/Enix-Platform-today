<?php
namespace Enix\Import\Adapters;

use RuntimeException;

class GhostJsonAdapter extends AbstractImportAdapter
{
    public function key(): string { return 'ghost'; }
    public function label(): string { return 'Ghost'; }
    public function group(): string { return 'cms'; }
    public function description(): string { return 'Импорт JSON-экспорта Ghost: записи, страницы, теги и авторы.'; }
    public function icon(): string { return 'G'; }
    public function sourceKind(): string { return 'file'; }
    public function acceptedExtensions(): array { return ['json']; }
    public function extract(array $source, array $options = []): array
    {
        $json = $this->readJsonFile($source);
        $data = $json['db'][0]['data'] ?? $json['data'] ?? $json;
        if (!is_array($data)) throw new RuntimeException('Не найдена секция data в экспорте Ghost.');
        $limit = $this->limit($options);
        $p = $this->package(['format' => 'ghost-json']);
        $users = [];
        foreach (array_slice((array)($data['users'] ?? []), 0, $limit) as $row) {
            if (!is_array($row)) continue; $id = (string)($row['id'] ?? $row['slug'] ?? $row['email'] ?? uniqid('ghost-user-', true)); $users[$id] = $row;
            $p['users'][] = ['source_id' => $id, 'name' => $row['name'] ?? $row['slug'] ?? 'Автор Ghost', 'username' => $row['slug'] ?? $row['name'] ?? 'ghost-user', 'email' => $row['email'] ?? '', 'avatar' => $row['profile_image'] ?? '', 'bio' => $row['bio'] ?? '', 'website' => $row['website'] ?? '', 'registered_at' => $row['created_at'] ?? null];
        }
        foreach (array_slice((array)($data['tags'] ?? []), 0, $limit) as $row) {
            if (!is_array($row)) continue; $p['tags'][] = ['source_id' => (string)($row['id'] ?? $row['slug'] ?? $row['name'] ?? uniqid('tag-', true)), 'name' => $row['name'] ?? '', 'slug' => $row['slug'] ?? '', 'description' => $row['description'] ?? ''];
        }
        $postTags = [];
        foreach ((array)($data['posts_tags'] ?? []) as $row) if (is_array($row)) $postTags[(string)($row['post_id'] ?? '')][] = (string)($row['tag_id'] ?? '');
        $postAuthors = [];
        foreach ((array)($data['posts_authors'] ?? []) as $row) if (is_array($row) && empty($postAuthors[(string)($row['post_id'] ?? '')])) $postAuthors[(string)($row['post_id'] ?? '')] = (string)($row['author_id'] ?? '');
        foreach (array_slice((array)($data['posts'] ?? []), 0, $limit) as $row) {
            if (!is_array($row)) continue; $id = (string)($row['id'] ?? uniqid('ghost-post-', true));
            $item = ['source_id' => $id, 'title' => $row['title'] ?? '', 'slug' => $row['slug'] ?? '', 'content' => $row['html'] ?? $row['mobiledoc'] ?? '', 'short_content' => $row['custom_excerpt'] ?? '', 'image' => $row['feature_image'] ?? '', 'status' => ($row['status'] ?? '') === 'published' ? 'published' : 'draft', 'created_at' => $row['created_at'] ?? null, 'updated_at' => $row['updated_at'] ?? null, 'published_at' => $row['published_at'] ?? null, 'user_source_id' => $postAuthors[$id] ?? null, 'tag_source_ids' => $postTags[$id] ?? [], 'meta_title' => $row['meta_title'] ?? '', 'meta_description' => $row['meta_description'] ?? '', 'old_url' => !empty($row['slug']) ? '/' . trim((string)$row['slug'], '/') . '/' : ''];
            if (($row['type'] ?? 'post') === 'page') $p['pages'][] = ['source_id' => $id, 'title' => $item['title'], 'slug' => $item['slug'], 'content' => $item['content'], 'status' => $item['status'], 'created_at' => $item['created_at'], 'updated_at' => $item['updated_at'], 'meta_title' => $item['meta_title'], 'meta_description' => $item['meta_description']];
            else $p['posts'][] = $item;
        }
        return $p;
    }
}
