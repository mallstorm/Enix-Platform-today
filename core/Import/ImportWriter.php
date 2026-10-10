<?php
namespace Enix\Import;

use Enix\Database\DatabaseInterface;
use Enix\Services\Marketplace\MarketplaceStorageService;
use Enix\Services\Forum\ForumSchemaService;
use Enix\Services\Forum\ForumStatsService;
use Enix\Services\RedirectService;
use Throwable;

class ImportWriter
{
    private DatabaseInterface $db;
    private ImportStateService $state;
    private MarketplaceStorageService $marketplace;
    private string $rootDir;
    private int $runId = 0;
    private string $sourceKey = '';
    private array $stats = [];

    public function __construct(DatabaseInterface $db, string $rootDir)
    {
        $this->db = $db;
        $this->rootDir = rtrim($rootDir, '/\\');
        $this->state = new ImportStateService($db);
        $this->marketplace = new MarketplaceStorageService($db, $this->rootDir);
    }

    public function preview(array $package): array
    {
        $summary = [];
        foreach ($this->entityKeys() as $key) $summary[$key] = count((array)($package[$key] ?? []));
        $summary['post_category_links'] = 0;
        $summary['entity_extra_fields'] = 0;
        foreach ((array)($package['posts'] ?? []) as $row) {
            if (!is_array($row)) continue;
            $ids = array_values(array_unique(array_filter(array_map('strval', (array)($row['category_source_ids'] ?? [])))));
            if (!$ids && !empty($row['category_source_id'])) $ids[] = (string)$row['category_source_id'];
            $summary['post_category_links'] += count($ids);
            $summary['entity_extra_fields'] += count((array)($row['extra_fields'] ?? []));
        }
        foreach ((array)($package['pages'] ?? []) as $row) {
            if (is_array($row)) $summary['entity_extra_fields'] += count((array)($row['extra_fields'] ?? []));
        }
        return [
            'summary' => $summary,
            'warnings' => array_values((array)($package['warnings'] ?? [])),
            'samples' => $this->samples($package),
            'copy_directories' => array_values((array)($package['copy_directories'] ?? [])),
            'metadata' => (array)($package['metadata'] ?? []),
        ];
    }

    public function import(string $sourceKey, string $sourceName, array $package, array $options = []): array
    {
        $this->sourceKey = $sourceKey;
        $this->stats = array_fill_keys(array_merge($this->entityKeys(), ['skipped']), 0);
        $this->runId = $this->state->createRun($sourceKey, $sourceName, $options);
        $warnings = array_values((array)($package['warnings'] ?? []));
        $this->db->beginTransaction();
        try {
            $this->importCategories((array)($package['categories'] ?? []));
            $this->importUsers((array)($package['users'] ?? []));
            $this->importTags((array)($package['tags'] ?? []));
            $this->importPages((array)($package['pages'] ?? []));
            $this->importPosts((array)($package['posts'] ?? []));
            $this->importComments((array)($package['comments'] ?? []));
            $this->importCopyDirectories((array)($package['copy_directories'] ?? []));
            $this->importMediaManifest((array)($package['media_manifest'] ?? []));
            $this->importProducts((array)($package['products'] ?? []));
            $this->importForum((array)($package['forum_sections'] ?? []), (array)($package['forum_topics'] ?? []), (array)($package['forum_posts'] ?? []));
            $this->importRedirects((array)($package['redirects'] ?? []));
            $this->db->commit();
            $this->state->finishRun($this->runId, $this->stats, $warnings);
        } catch (Throwable $e) {
            $this->db->rollback();
            $this->state->failRun($this->runId, $e->getMessage());
            throw $e;
        }
        return [
            'run_id' => $this->runId,
            'stats' => $this->stats,
            'warnings' => $warnings,
            'copy_directories' => array_values((array)($package['copy_directories'] ?? [])),
            'metadata' => (array)($package['metadata'] ?? []),
        ];
    }

    private function importCategories(array $items): void
    {
        $pendingParents = [];
        foreach ($items as $row) {
            if (!is_array($row)) continue;
            $sourceId = $this->sourceId($row);
            if ($this->skipMapped('category', $sourceId)) continue;
            $name = $this->clean($row['name'] ?? $row['title'] ?? '');
            if ($name === '') continue;
            $slug = $this->uniqueSlug('categories', $this->slug((string)($row['slug'] ?? $name), 'category'));
            $existing = $this->db->findOne('categories', ['slug' => $slug]);
            if ($existing) {
                $id = (int)$existing['id']; $created = false;
            } else {
                $parent = $this->mappedId('category', $row['parent_source_id'] ?? null);
                $id = $this->db->insert('categories', [
                    'parent_id' => $parent ?: null, 'name' => $name, 'slug' => $slug,
                    'description' => $this->clean($row['description'] ?? ''), 'icon' => null,
                    'image' => $this->clean($row['image'] ?? ''), 'meta_title' => $this->clean($row['meta_title'] ?? ''),
                    'meta_description' => $this->clean($row['meta_description'] ?? ''), 'meta_keywords' => $this->clean($row['meta_keywords'] ?? ''),
                    'sort_order' => (int)($row['sort_order'] ?? 0), 'posts_count' => 0, 'status' => 'active', 'created_at' => $this->date($row['created_at'] ?? null),
                ]); $created = true;
            }
            $this->map('category', $sourceId, 'categories', $id, $created, $row); $this->stats['categories']++;
            if (!empty($row['parent_source_id'])) $pendingParents[$id] = (string)$row['parent_source_id'];
        }
        foreach ($pendingParents as $id => $parentSourceId) {
            $parentId = $this->mappedId('category', $parentSourceId);
            if ($parentId > 0 && $parentId !== (int)$id) $this->db->update('categories', ['parent_id' => $parentId], ['id' => (int)$id]);
        }
    }

    private function importUsers(array $items): void
    {
        foreach ($items as $row) {
            if (!is_array($row)) continue;
            $sourceId = $this->sourceId($row);
            if ($this->skipMapped('user', $sourceId)) continue;
            $name = $this->clean($row['name'] ?? $row['username'] ?? 'Пользователь');
            $username = $this->uniqueUsername($this->clean($row['username'] ?? $name));
            $email = $this->clean($row['email'] ?? '') ?: ($username . '@import.local');
            $existing = $this->db->findOne('users', ['email' => $email]);
            if ($existing) { $id = (int)$existing['id']; $created = false; }
            else {
                $id = $this->db->insert('users', [
                    'name' => $name, 'email' => $email, 'username' => $username,
                    'password' => password_hash(bin2hex(random_bytes(24)), PASSWORD_DEFAULT),
                    'group_id' => max(1, (int)($row['group_id'] ?? 4)), 'status' => 'active',
                    'avatar' => $this->clean($row['avatar'] ?? ''), 'bio' => $this->clean($row['bio'] ?? ''),
                    'website' => $this->clean($row['website'] ?? ''), 'registered_at' => $this->date($row['registered_at'] ?? null),
                    'updated_at' => $this->date($row['updated_at'] ?? null),
                ]); $created = true;
            }
            $this->map('user', $sourceId, 'users', $id, $created, $row); $this->stats['users']++;
        }
    }

    private function importTags(array $items): void
    {
        foreach ($items as $row) {
            if (is_string($row)) $row = ['name' => $row, 'source_id' => $row];
            if (!is_array($row)) continue;
            $sourceId = $this->sourceId($row);
            if ($this->skipMapped('tag', $sourceId)) continue;
            $name = $this->clean($row['name'] ?? ''); if ($name === '') continue;
            $slug = $this->slug((string)($row['slug'] ?? $name), 'tag');
            $existing = $this->db->findOne('tags', ['slug' => $slug]);
            if ($existing) { $id = (int)$existing['id']; $created = false; }
            else { $id = $this->db->insert('tags', ['name' => $name, 'slug' => $this->uniqueSlug('tags', $slug), 'posts_count' => 0]); $created = true; }
            $this->map('tag', $sourceId, 'tags', $id, $created, $row); $this->stats['tags']++;
        }
    }

    private function importPages(array $items): void
    {
        foreach ($items as $row) {
            if (!is_array($row)) continue;
            $sourceId = $this->sourceId($row); if ($this->skipMapped('page', $sourceId)) continue;
            $title = $this->clean($row['title'] ?? ''); if ($title === '') continue;
            $slug = $this->uniqueSlug('pages', $this->slug((string)($row['slug'] ?? $title), 'page'));
            $existing = $this->db->findOne('pages', ['slug' => $slug]);
            if ($existing) { $id = (int)$existing['id']; $created = false; }
            else {
                $id = $this->db->insert('pages', [
                    'slug' => $slug, 'title' => $title, 'content' => (string)($row['content'] ?? $row['full_content'] ?? ''),
                    'meta_title' => $this->clean($row['meta_title'] ?? ''), 'meta_description' => \Enix\Content\EditorPlaceholderSanitizer::sanitizePlainField((string)($row['meta_description'] ?? '')),
                    'meta_keywords' => $this->clean($row['meta_keywords'] ?? ''), 'template' => $this->clean($row['template'] ?? 'default') ?: 'default',
                    'status' => ($row['status'] ?? '') === 'published' ? 'published' : 'draft', 'sort_order' => (int)($row['sort_order'] ?? 0),
                    'created_at' => $this->date($row['created_at'] ?? null), 'updated_at' => $this->date($row['updated_at'] ?? null),
                ]); $created = true;
            }
            $this->map('page', $sourceId, 'pages', $id, $created, $row); $this->attachExtraFields('page', $id, $row); $this->stats['pages']++;
            if (!empty($row['old_url'])) {
                $redirectId = $this->saveRedirect((string)$row['old_url'], '/page/' . $slug);
                if ($redirectId > 0) { $this->map('redirect', 'page:' . $sourceId, 'redirects', $redirectId, true, ['from_url' => (string)$row['old_url'], 'to_url' => '/page/' . $slug]); $this->stats['redirects']++; }
            }
        }
    }

    private function importPosts(array $items): void
    {
        foreach ($items as $row) {
            if (!is_array($row)) continue;
            $sourceId = $this->sourceId($row); if ($this->skipMapped('post', $sourceId)) continue;
            $title = $this->clean($row['title'] ?? ''); if ($title === '') continue;
            $categoryId = $this->mappedId('category', $row['category_source_id'] ?? null) ?: $this->fallbackCategoryId();
            $userId = $this->mappedId('user', $row['user_source_id'] ?? null) ?: $this->fallbackUserId();
            $slug = $this->uniquePostSlug($this->slug((string)($row['slug'] ?? $title), 'post'));
            $id = $this->db->insert('posts', [
                'category_id' => $categoryId, 'user_id' => $userId, 'title' => $title, 'slug' => $slug,
                'content_type' => 'post', 'show_on_home' => 1, 'short_content' => \Enix\Content\EditorPlaceholderSanitizer::sanitizePlainField((string)($row['short_content'] ?? $row['excerpt'] ?? '')),
                'full_content' => (string)($row['full_content'] ?? $row['content'] ?? ''), 'image' => $this->clean($row['image'] ?? ''),
                'gallery' => is_array($row['gallery'] ?? null) ? json_encode($row['gallery'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : $this->clean($row['gallery'] ?? ''),
                'views' => max(0, (int)($row['views'] ?? 0)), 'rating' => 0, 'votes_count' => 0, 'comments_count' => 0,
                'meta_title' => $this->clean($row['meta_title'] ?? ''), 'meta_description' => $this->clean($row['meta_description'] ?? ''),
                'meta_keywords' => \Enix\Content\EditorPlaceholderSanitizer::sanitizeKeywordField((string)($row['meta_keywords'] ?? '')), 'status' => $this->postStatus($row['status'] ?? 'draft'),
                'allow_comments' => isset($row['allow_comments']) ? (!empty($row['allow_comments']) ? 1 : 0) : 1,
                'is_fixed' => !empty($row['is_fixed']) ? 1 : 0, 'is_featured' => !empty($row['is_featured']) ? 1 : 0,
                'published_at' => $this->date($row['published_at'] ?? $row['created_at'] ?? null), 'created_at' => $this->date($row['created_at'] ?? null),
                'updated_at' => $this->date($row['updated_at'] ?? null),
            ]);
            $this->map('post', $sourceId, 'posts', $id, true, $row); $this->attachTags($id, $row); $this->attachPostCategories($id, $categoryId, $row); $this->attachExtraFields('post', $id, $row); $this->stats['posts']++;
            if (!empty($row['old_url'])) {
                $redirectId = $this->saveRedirect((string)$row['old_url'], '/post/' . $slug);
                if ($redirectId > 0) { $this->map('redirect', 'post:' . $sourceId, 'redirects', $redirectId, true, ['from_url' => (string)$row['old_url'], 'to_url' => '/post/' . $slug]); $this->stats['redirects']++; }
            }
        }
    }

    private function importComments(array $items): void
    {
        $pendingParents = [];
        foreach ($items as $row) {
            if (!is_array($row)) continue;
            $sourceId = $this->sourceId($row); if ($this->skipMapped('comment', $sourceId)) continue;
            $postId = $this->mappedId('post', $row['post_source_id'] ?? null); if ($postId <= 0) { $this->stats['skipped']++; continue; }
            $userId = $this->mappedId('user', $row['user_source_id'] ?? null);
            $parentId = $this->mappedId('comment', $row['parent_source_id'] ?? null);
            $id = $this->db->insert('comments', [
                'post_id' => $postId, 'user_id' => $userId ?: null, 'parent_id' => $parentId ?: null,
                'author_name' => $this->clean($row['author_name'] ?? ''), 'author_email' => $this->clean($row['author_email'] ?? ''),
                'content' => (string)($row['content'] ?? ''), 'ip_address' => $this->clean($row['ip_address'] ?? ''),
                'user_agent' => $this->clean($row['user_agent'] ?? ''), 'status' => $this->commentStatus($row['status'] ?? 'approved'),
                'rating' => (int)($row['rating'] ?? 0), 'created_at' => $this->date($row['created_at'] ?? null),
            ]);
            $this->map('comment', $sourceId, 'comments', $id, true, $row); $this->stats['comments']++;
            if (!empty($row['parent_source_id']) && $parentId <= 0) $pendingParents[$id] = (string)$row['parent_source_id'];
        }
        foreach ($pendingParents as $id => $parentSourceId) {
            $parentId = $this->mappedId('comment', $parentSourceId);
            if ($parentId > 0 && $parentId !== (int)$id) $this->db->update('comments', ['parent_id' => $parentId], ['id' => (int)$id]);
        }
    }


    private function attachPostCategories(int $postId, int $primaryCategoryId, array $row): void
    {
        $sourceIds = array_values(array_unique(array_filter(array_map('strval', (array)($row['category_source_ids'] ?? [])))));
        if (!$sourceIds && !empty($row['category_source_id'])) $sourceIds[] = (string)$row['category_source_id'];
        $categoryIds = [];
        foreach ($sourceIds as $sourceId) {
            $categoryId = $this->mappedId('category', $sourceId);
            if ($categoryId > 0) $categoryIds[] = $categoryId;
        }
        if ($primaryCategoryId > 0) array_unshift($categoryIds, $primaryCategoryId);
        foreach (array_values(array_unique($categoryIds)) as $categoryId) {
            if ($this->db->findOne('post_category_links', ['post_id' => $postId, 'category_id' => $categoryId])) continue;
            $id = $this->db->insert('post_category_links', [
                'post_id' => $postId, 'category_id' => $categoryId, 'is_primary' => $categoryId === $primaryCategoryId ? 1 : 0,
                'source_key' => $this->sourceKey, 'created_at' => date('Y-m-d H:i:s'),
            ]);
            $this->map('post_category_link', $postId . ':' . $categoryId, 'post_category_links', $id, true, ['post_id' => $postId, 'category_id' => $categoryId]);
            $this->stats['post_category_links']++;
        }
    }

    private function attachExtraFields(string $entityType, int $targetId, array $row): void
    {
        foreach ((array)($row['extra_fields'] ?? []) as $key => $value) {
            $fieldKey = $this->clean($key); if ($fieldKey === '') continue;
            $fieldValue = is_scalar($value) || $value === null ? (string)$value : (json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '');
            $id = $this->db->insert('import_entity_extra_fields', [
                'run_id' => $this->runId, 'source_key' => $this->sourceKey, 'entity_type' => $entityType, 'target_id' => $targetId,
                'field_key' => $fieldKey, 'field_value' => $fieldValue, 'created_at' => date('Y-m-d H:i:s'),
            ]);
            $this->map('entity_extra_field', $entityType . ':' . $targetId . ':' . $fieldKey, 'import_entity_extra_fields', $id, true, ['entity_type' => $entityType, 'target_id' => $targetId, 'field_key' => $fieldKey]);
            $this->stats['entity_extra_fields']++;
        }
    }

    private function importCopyDirectories(array $items): void
    {
        foreach ($items as $row) {
            if (!is_array($row)) continue;
            $sourceDirectory = $this->clean($row['source_directory'] ?? '');
            if ($sourceDirectory === '') continue;
            $sourceId = $this->clean($row['source_id'] ?? $sourceDirectory);
            if ($this->skipMapped('copy_directory', $sourceId)) continue;
            $id = $this->db->insert('import_copy_directories', [
                'run_id' => $this->runId,
                'source_key' => $this->sourceKey,
                'source_directory' => $sourceDirectory,
                'destination_directory' => $this->clean($row['destination_directory'] ?? $sourceDirectory) ?: $sourceDirectory,
                'status' => in_array((string)($row['status'] ?? ''), ['required_copy','recommended_check','copied','ignored'], true) ? (string)$row['status'] : 'required_copy',
                'detected_count' => max(0, (int)($row['detected_count'] ?? 0)),
                'details_json' => json_encode([
                    'nested_directories' => array_values((array)($row['nested_directories'] ?? [])),
                    'sample_paths' => array_values((array)($row['sample_paths'] ?? [])),
                    'origins' => array_values((array)($row['origins'] ?? [])),
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'created_at' => date('Y-m-d H:i:s'),
            ]);
            $this->map('copy_directory', $sourceId, 'import_copy_directories', $id, true, $row);
            $this->stats['copy_directories']++;
        }
    }

    private function importMediaManifest(array $items): void
    {
        foreach ($items as $row) {
            if (!is_array($row)) continue;
            $sourceId = $this->sourceId($row); if ($this->skipMapped('media_manifest', $sourceId)) continue;
            $relationType = $this->clean($row['relation_type'] ?? 'post');
            if (!in_array($relationType, ['post','page'], true)) { $this->stats['skipped']++; continue; }
            $targetId = $this->mappedId($relationType, $row['relation_source_id'] ?? null);
            if ($targetId <= 0) { $this->stats['skipped']++; continue; }
            $targetTable = $relationType === 'page' ? 'pages' : 'posts';
            $path = $this->clean($row['source_path'] ?? ''); if ($path === '') continue;
            $id = $this->db->insert('import_media_manifest', [
                'run_id' => $this->runId, 'source_key' => $this->sourceKey, 'relation_type' => $relationType,
                'relation_source_id' => $this->clean($row['relation_source_id'] ?? ''), 'target_table' => $targetTable, 'target_id' => $targetId,
                'media_type' => $this->clean($row['media_type'] ?? 'file') ?: 'file', 'source_path' => $path,
                'original_name' => $this->clean($row['original_name'] ?? basename($path)),
                'meta_json' => json_encode((array)($row['meta'] ?? []), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'status' => 'pending_copy', 'created_at' => date('Y-m-d H:i:s'),
            ]);
            $this->map('media_manifest', $sourceId, 'import_media_manifest', $id, true, $row); $this->stats['media_manifest']++;
        }
    }

    private function importProducts(array $items): void
    {
        if (!$items) return;
        $this->marketplace->ensureSchema();
        foreach ($items as $row) {
            if (!is_array($row)) continue;
            $sourceId = $this->sourceId($row); if ($this->skipMapped('product', $sourceId)) continue;
            $id = $this->marketplace->saveProduct($row + ['status' => $row['status'] ?? 'published']);
            if ($id <= 0) { $this->stats['skipped']++; continue; }
            $this->map('product', $sourceId, 'marketplace_products', $id, true, $row); $this->stats['products']++;
        }
    }

    private function importForum(array $sections, array $topics, array $posts): void
    {
        if (!$sections && !$topics && !$posts) return;
        (new ForumSchemaService($this->db))->ensure();
        $pendingSectionParents = [];
        foreach ($sections as $row) {
            if (!is_array($row)) continue; $sourceId = $this->sourceId($row); if ($this->skipMapped('forum_section', $sourceId)) continue;
            $slug = $this->uniqueSlug('forum_sections', $this->slug((string)($row['slug'] ?? $row['name'] ?? ''), 'forum'));
            $id = $this->db->insert('forum_sections', [
                'parent_id' => $this->mappedId('forum_section', $row['parent_source_id'] ?? null) ?: null,
                'type' => in_array(($row['type'] ?? 'forum'), ['category','forum','link'], true) ? $row['type'] : 'forum',
                'name' => $this->clean($row['name'] ?? 'Раздел'), 'slug' => $slug, 'description' => $this->clean($row['description'] ?? ''),
                'external_url' => $this->clean($row['external_url'] ?? ''), 'access_level' => 'public', 'status' => 'active',
                'rules_title' => null, 'rules_text' => null, 'require_topic_prefix' => 0, 'sort_order' => (int)($row['sort_order'] ?? 0),
                'topics_count' => 0, 'posts_count' => 0, 'last_topic_id' => null, 'last_post_id' => null, 'last_post_at' => null,
                'created_at' => $this->date($row['created_at'] ?? null), 'updated_at' => $this->date($row['updated_at'] ?? null),
            ]);
            $this->map('forum_section', $sourceId, 'forum_sections', $id, true, $row); $this->stats['forum_sections']++;
            if (!empty($row['parent_source_id'])) $pendingSectionParents[$id] = (string)$row['parent_source_id'];
        }
        foreach ($pendingSectionParents as $id => $parentSourceId) {
            $parentId = $this->mappedId('forum_section', $parentSourceId);
            if ($parentId > 0 && $parentId !== (int)$id) $this->db->update('forum_sections', ['parent_id' => $parentId], ['id' => (int)$id]);
        }
        foreach ($topics as $row) {
            if (!is_array($row)) continue; $sourceId = $this->sourceId($row); if ($this->skipMapped('forum_topic', $sourceId)) continue;
            $sectionId = $this->mappedId('forum_section', $row['section_source_id'] ?? null); if ($sectionId <= 0) { $this->stats['skipped']++; continue; }
            $userId = $this->mappedId('user', $row['user_source_id'] ?? null) ?: $this->fallbackUserId();
            $id = $this->db->insert('forum_topics', [
                'section_id' => $sectionId, 'user_id' => $userId, 'title' => $this->clean($row['title'] ?? 'Тема'),
                'slug' => $this->slug((string)($row['slug'] ?? $row['title'] ?? ''), 'topic'), 'prefix_id' => null,
                'status' => 'published', 'is_closed' => !empty($row['is_closed']) ? 1 : 0, 'is_pinned' => !empty($row['is_pinned']) ? 1 : 0,
                'views' => max(0, (int)($row['views'] ?? 0)), 'replies_count' => 0, 'first_post_id' => null, 'last_post_id' => null,
                'last_post_user_id' => null, 'last_post_at' => $this->date($row['last_post_at'] ?? $row['created_at'] ?? null),
                'created_at' => $this->date($row['created_at'] ?? null), 'updated_at' => $this->date($row['updated_at'] ?? null),
            ]);
            $this->map('forum_topic', $sourceId, 'forum_topics', $id, true, $row); $this->stats['forum_topics']++;
        }
        $touchedTopics = [];
        $pendingReplies = [];
        foreach ($posts as $row) {
            if (!is_array($row)) continue; $sourceId = $this->sourceId($row); if ($this->skipMapped('forum_post', $sourceId)) continue;
            $topicId = $this->mappedId('forum_topic', $row['topic_source_id'] ?? null); if ($topicId <= 0) { $this->stats['skipped']++; continue; }
            $topic = $this->db->findOne('forum_topics', ['id' => $topicId]) ?: [];
            $userId = $this->mappedId('user', $row['user_source_id'] ?? null) ?: $this->fallbackUserId();
            $replyToId = $this->mappedId('forum_post', $row['reply_to_source_id'] ?? null);
            $id = $this->db->insert('forum_posts', [
                'topic_id' => $topicId, 'section_id' => (int)($topic['section_id'] ?? 0), 'user_id' => $userId,
                'reply_to_id' => $replyToId ?: null,
                'author_name' => $this->clean($row['author_name'] ?? ''), 'content' => (string)($row['content'] ?? ''),
                'status' => 'published', 'edit_reason' => null, 'edited_by' => null, 'edited_at' => null,
                'created_at' => $this->date($row['created_at'] ?? null), 'updated_at' => $this->date($row['updated_at'] ?? null),
            ]);
            $this->map('forum_post', $sourceId, 'forum_posts', $id, true, $row); $this->stats['forum_posts']++; $touchedTopics[$topicId] = true;
            if (!empty($row['reply_to_source_id']) && $replyToId <= 0) $pendingReplies[$id] = (string)$row['reply_to_source_id'];
        }
        foreach ($pendingReplies as $id => $replySourceId) {
            $replyId = $this->mappedId('forum_post', $replySourceId);
            if ($replyId > 0 && $replyId !== (int)$id) $this->db->update('forum_posts', ['reply_to_id' => $replyId], ['id' => (int)$id]);
        }
        $this->syncForumStatsCrud(array_keys($touchedTopics));
        if ($this->db->getType() === 'mysql') {
            $stats = new ForumStatsService($this->db);
            foreach (array_keys($touchedTopics) as $topicId) $stats->syncTopic((int)$topicId);
        }
    }


    /**
     * Пересчёт статистики без SQL-специфики: нужен SQLite standalone и FileDatabase.
     * В MySQL поверх него запускается штатный ForumStatsService.
     */
    private function syncForumStatsCrud(array $topicIds): void
    {
        $sectionIds = [];
        foreach ($topicIds as $topicId) {
            $topicId = (int)$topicId;
            if ($topicId <= 0) continue;
            $topic = $this->db->findOne('forum_topics', ['id' => $topicId]);
            if (!$topic) continue;
            $posts = $this->db->findAll('forum_posts', ['topic_id' => $topicId, 'status' => 'published'], ['order' => 'id ASC']);
            $first = $posts[0] ?? [];
            $last = $posts ? $posts[count($posts) - 1] : [];
            $this->db->update('forum_topics', [
                'replies_count' => max(0, count($posts) - 1),
                'first_post_id' => (int)($first['id'] ?? 0) ?: null,
                'last_post_id' => (int)($last['id'] ?? 0) ?: null,
                'last_post_user_id' => (int)($last['user_id'] ?? 0) ?: null,
                'last_post_at' => $last['created_at'] ?? null,
            ], ['id' => $topicId]);
            $sectionIds[(int)($topic['section_id'] ?? 0)] = true;
        }
        foreach (array_keys($sectionIds) as $sectionId) {
            $sectionId = (int)$sectionId;
            if ($sectionId <= 0) continue;
            $topics = $this->db->findAll('forum_topics', ['section_id' => $sectionId, 'status' => 'published'], ['order' => 'id ASC']);
            $posts = $this->db->findAll('forum_posts', ['section_id' => $sectionId, 'status' => 'published'], ['order' => 'id ASC']);
            $lastTopic = $topics ? $topics[count($topics) - 1] : [];
            $lastPost = $posts ? $posts[count($posts) - 1] : [];
            $this->db->update('forum_sections', [
                'topics_count' => count($topics), 'posts_count' => count($posts),
                'last_topic_id' => (int)($lastTopic['id'] ?? 0) ?: null,
                'last_post_id' => (int)($lastPost['id'] ?? 0) ?: null,
                'last_post_at' => $lastPost['created_at'] ?? null,
            ], ['id' => $sectionId]);
        }
    }

    private function importRedirects(array $items): void
    {
        foreach ($items as $row) {
            if (!is_array($row)) continue;
            $from = $this->clean($row['from_url'] ?? $row['from'] ?? ''); $to = $this->clean($row['to_url'] ?? $row['to'] ?? '');
            if ($from === '' || $to === '') continue;
            $sourceId = $this->sourceId($row); if ($this->skipMapped('redirect', $sourceId)) continue;
            $id = $this->saveRedirect($from, $to); if ($id <= 0) continue;
            $this->map('redirect', $sourceId, 'redirects', $id, true, $row); $this->stats['redirects']++;
        }
    }

    private function attachTags(int $postId, array $row): void
    {
        $tagNames = (array)($row['tag_names'] ?? []);
        foreach ((array)($row['tag_source_ids'] ?? []) as $sourceId) {
            $tagId = $this->mappedId('tag', $sourceId); if ($tagId > 0 && !$this->db->findOne('post_tags', ['post_id' => $postId, 'tag_id' => $tagId])) $this->db->insert('post_tags', ['post_id' => $postId, 'tag_id' => $tagId]);
        }
        foreach ($tagNames as $name) {
            $name = $this->clean($name); if ($name === '') continue; $slug = $this->slug($name, 'tag');
            $tag = $this->db->findOne('tags', ['slug' => $slug]); $tagId = $tag ? (int)$tag['id'] : $this->db->insert('tags', ['name' => $name, 'slug' => $this->uniqueSlug('tags', $slug), 'posts_count' => 0]);
            if (!$this->db->findOne('post_tags', ['post_id' => $postId, 'tag_id' => $tagId])) $this->db->insert('post_tags', ['post_id' => $postId, 'tag_id' => $tagId]);
        }
    }

    private function saveRedirect(string $from, string $to): int
    {
        try { return (new RedirectService($this->db))->save(['type' => 'exact', 'from_url' => $from, 'to_url' => $to, 'is_enabled' => 1]); }
        catch (Throwable $e) { return 0; }
    }

    private function fallbackCategoryId(): int
    {
        $row = $this->db->findOne('categories', ['slug' => 'imported']); if ($row) return (int)$row['id'];
        return $this->db->insert('categories', ['parent_id' => null, 'name' => 'Импортированные материалы', 'slug' => $this->uniqueSlug('categories', 'imported'), 'description' => '', 'icon' => null, 'image' => null, 'meta_title' => '', 'meta_description' => '', 'meta_keywords' => '', 'sort_order' => 900, 'posts_count' => 0, 'status' => 'active', 'created_at' => date('Y-m-d H:i:s')]);
    }

    private function fallbackUserId(): int
    {
        $row = $this->db->findOne('users', ['username' => 'import-bot']); if ($row) return (int)$row['id'];
        return $this->db->insert('users', ['name' => 'Импорт Enix Platform', 'email' => 'import-bot@local.invalid', 'username' => $this->uniqueUsername('import-bot'), 'password' => password_hash(bin2hex(random_bytes(24)), PASSWORD_DEFAULT), 'group_id' => 4, 'status' => 'active', 'avatar' => '', 'bio' => '', 'website' => '', 'registered_at' => date('Y-m-d H:i:s'), 'updated_at' => date('Y-m-d H:i:s')]);
    }

    private function sourceId(array $row): string { return (string)($row['source_id'] ?? $row['id'] ?? hash('sha256', json_encode($row, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: uniqid('', true))); }
    private function skipMapped(string $entity, string $sourceId): bool { if ($this->state->findMap($this->sourceKey, $entity, $sourceId)) { $this->stats['skipped']++; return true; } return false; }
    private function mappedId(string $entity, mixed $sourceId): int { return $this->state->targetId($this->sourceKey, $entity, $sourceId === null ? null : (string)$sourceId); }
    private function map(string $entity, string $sourceId, string $table, int $id, bool $created, array $payload): void { $this->state->recordMap($this->runId, $this->sourceKey, $entity, $sourceId, $table, $id, $created, $payload); }
    private function clean(mixed $value): string { return is_scalar($value) ? trim((string)$value) : ''; }
    private function date(mixed $value): string { $raw = $this->clean($value); $ts = $raw !== '' ? strtotime($raw) : false; return $ts !== false ? date('Y-m-d H:i:s', $ts) : date('Y-m-d H:i:s'); }
    private function postStatus(mixed $v): string { $v = strtolower($this->clean($v)); return in_array($v, ['published','publish','approved','active','1'], true) ? 'published' : (in_array($v, ['pending','moderation'], true) ? 'pending' : 'draft'); }
    private function commentStatus(mixed $v): string { $v = strtolower($this->clean($v)); return in_array($v, ['approved','published','active','1'], true) ? 'approved' : (in_array($v, ['spam','trash'], true) ? $v : 'pending'); }
    private function slug(string $v, string $fallback): string { $v = function_exists('mb_strtolower') ? mb_strtolower(trim($v), 'UTF-8') : strtolower(trim($v)); if (function_exists('iconv')) { $x = @iconv('UTF-8','ASCII//TRANSLIT//IGNORE',$v); if (is_string($x) && $x !== '') $v = $x; } $v = trim((string)preg_replace('/[^a-z0-9]+/i','-',$v), '-'); return substr($v !== '' ? $v : $fallback, 0, 180); }
    private function uniqueSlug(string $table, string $base): string { $slug = $base; $i = 2; while ($this->db->findOne($table, ['slug' => $slug])) $slug = substr($base, 0, 165) . '-' . $i++; return $slug; }
    private function uniquePostSlug(string $base): string { $slug = $base; $i = 2; while ($this->db->findOne('posts', ['slug' => $slug])) $slug = substr($base, 0, 165) . '-' . $i++; return $slug; }
    private function uniqueUsername(string $base): string { $base = preg_replace('/[^A-Za-z0-9_.-]+/', '-', trim($base)) ?: 'import-user'; $base = substr(trim($base, '-'), 0, 42) ?: 'import-user'; $name = $base; $i = 2; while ($this->db->findOne('users', ['username' => $name])) $name = substr($base, 0, 40) . '-' . $i++; return $name; }
    private function entityKeys(): array { return ['categories','users','tags','pages','posts','comments','post_category_links','entity_extra_fields','copy_directories','media_manifest','products','forum_sections','forum_topics','forum_posts','redirects']; }
    private function samples(array $package): array { $out = []; foreach ($this->entityKeys() as $key) $out[$key] = array_slice((array)($package[$key] ?? []), 0, 3); return $out; }
}
