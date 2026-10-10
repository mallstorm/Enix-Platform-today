<?php
namespace Enix\Import\Adapters;

class DrupalJsonApiAdapter extends AbstractImportAdapter
{
    public function key(): string { return 'drupal'; }
    public function label(): string { return 'Drupal JSON:API'; }
    public function group(): string { return 'cms'; }
    public function description(): string { return 'Импорт JSON:API-экспорта Drupal 8+: материалы, страницы, таксономии, пользователи и комментарии.'; }
    public function icon(): string { return 'D'; }
    public function sourceKind(): string { return 'file'; }
    public function acceptedExtensions(): array { return ['json']; }
    public function extract(array $source, array $options = []): array
    {
        $json = $this->readJsonFile($source); $resources = isset($json['data']) && is_array($json['data']) ? $json['data'] : $json; if (isset($resources['type'])) $resources = [$resources]; if (!empty($json['included']) && is_array($json['included'])) $resources = array_merge((array)$resources, $json['included']);
        $p = $this->package(['format' => 'drupal-jsonapi']); $limit = $this->limit($options); $seen = 0;
        foreach ((array)$resources as $r) {
            if (!is_array($r) || ++$seen > $limit) continue; $type = (string)($r['type'] ?? ''); $id = (string)($r['id'] ?? uniqid('drupal-', true)); $a = (array)($r['attributes'] ?? []); $rel = (array)($r['relationships'] ?? []);
            if (str_starts_with($type, 'taxonomy_term--')) $p['categories'][] = ['source_id' => $id, 'name' => $a['name'] ?? '', 'slug' => $a['drupal_internal__tid'] ?? $a['name'] ?? '', 'description' => is_array($a['description'] ?? null) ? ($a['description']['processed'] ?? '') : ($a['description'] ?? '')];
            elseif ($type === 'user--user') $p['users'][] = ['source_id' => $id, 'name' => $a['display_name'] ?? $a['name'] ?? 'Drupal user', 'username' => $a['name'] ?? 'drupal-user', 'email' => $a['mail'] ?? ''];
            elseif (str_starts_with($type, 'node--')) {
                $body = is_array($a['body'] ?? null) ? ($a['body']['processed'] ?? $a['body']['value'] ?? '') : ($a['body'] ?? ''); $row = ['source_id' => $id, 'title' => $a['title'] ?? '', 'slug' => trim((string)($a['path']['alias'] ?? ''), '/'), 'content' => $body, 'status' => !empty($a['status']) ? 'published' : 'draft', 'created_at' => $a['created'] ?? null, 'updated_at' => $a['changed'] ?? null, 'user_source_id' => $rel['uid']['data']['id'] ?? null, 'category_source_id' => $this->firstRelationshipId($rel), 'old_url' => $a['path']['alias'] ?? '']; if (str_contains($type, 'page')) $p['pages'][] = $row; else $p['posts'][] = $row;
            } elseif (str_starts_with($type, 'comment--')) $p['comments'][] = ['source_id' => $id, 'post_source_id' => $rel['entity_id']['data']['id'] ?? null, 'user_source_id' => $rel['uid']['data']['id'] ?? null, 'parent_source_id' => $rel['pid']['data']['id'] ?? null, 'author_name' => $a['name'] ?? '', 'author_email' => $a['mail'] ?? '', 'content' => is_array($a['comment_body'] ?? null) ? ($a['comment_body']['processed'] ?? '') : ($a['comment_body'] ?? ''), 'status' => !empty($a['status']) ? 'approved' : 'pending', 'created_at' => $a['created'] ?? null];
        }
        $p['warnings'][] = 'Drupal JSON:API переносит стандартные поля. Произвольные поля модулей требуют подготовки JSON Enix Import с ручным сопоставлением.';
        return $p;
    }
    private function firstRelationshipId(array $rel): ?string { foreach ($rel as $key => $value) { if (str_contains((string)$key, 'category') || str_contains((string)$key, 'term')) { $d = $value['data'] ?? null; if (is_array($d) && isset($d['id'])) return (string)$d['id']; if (is_array($d) && isset($d[0]['id'])) return (string)$d[0]['id']; } } return null; }
}
