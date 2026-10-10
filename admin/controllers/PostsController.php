<?php
/**
 * Enix Platform - Posts Controller
 */

class PostsController {
    private $config;
    private $db;
    private $prefix;
    private bool $postsSchemaChecked = false;
    private ?string $runtimeDbType = null;
    
    public function __construct($config) {
        $this->config = $config;
        $this->prefix = $config['database']['prefix'];
        $this->initDatabase();
    }
    
    private function initDatabase() {
        if ($this->getDbType((array)$this->config['database']) === 'mysql') {
            $this->db = new \Enix\Database\LegacyMysqliCompat(\Enix\Database\ActiveDatabaseRegistry::get());
            $this->db->set_charset('utf8mb4');
        }
    }
    
    /**
     */
    public function index($id = null) {
        if ($this->getDbType($this->config['database']) === 'mysql') {
            $this->ensurePostsSchema();
        }
        $page = max(1, (int)($_GET['p'] ?? 1));
        $perPage = 15;
        $offset = ($page - 1) * $perPage;
        $status = $_GET['status'] ?? '';
        $category = $_GET['category'] ?? '';
        $search = $_GET['search'] ?? '';
        $type = $_GET['type'] ?? '';
        
        $posts = $this->getPosts($perPage, $offset, $status, $category, $search, $type);
        $total = $this->countPosts($status, $category, $search, $type);
        $categories = $this->getCategories();
        
        return [
            'posts' => $posts,
            'categories' => $categories,
            'pagination' => [
                'current' => $page,
                'total' => ceil($total / $perPage),
                'perPage' => $perPage,
                'totalItems' => $total
            ],
            'filters' => [
                'status' => $status,
                'category' => $category,
                'search' => $search,
                'type' => $type
            ],
            'actions' => [
                ['url' => '?page=posts&action=create', 'title' => 'Создать публикацию', 'icon' => '+', 'class' => 'btn-primary']
            ]
        ];
    }
    
    /**
     */
    public function create($id = null) {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $result = $this->save($_POST, $_FILES);
            if ($result['success']) {
                header('Location: ?page=posts&saved=1');
                exit;
            }
            return array_merge($result, [
                'categories' => $this->getCategories(),
                'tags' => $this->getTags(),
                'customFields' => $this->getCustomFields(),
                'postCustomValues' => $this->normalizePostedCustomFieldValues((array)($_POST['custom_fields'] ?? []))
            ]);
        }
        
        return [
            'post' => [
                'title' => '',
                'slug' => '',
                'category_id' => '',
                'content_type' => 'post',
                'show_on_home' => 1,
                'short_content' => '',
                'full_content' => '',
                'gallery' => '',
                'status' => 'draft',
                'allow_comments' => 1,
                'meta_title' => '',
                'meta_description' => '',
                'meta_keywords' => ''
            ],
            'categories' => $this->getCategories(),
            'tags' => $this->getTags(),
            'customFields' => $this->getCustomFields(),
            'postCustomValues' => [],
            'isNew' => true
        ];
    }
    
    /**
     */
    public function edit($id) {
        if (!$id) {
            header('Location: ?page=posts');
            exit;
        }
        
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $result = $this->save($_POST, $_FILES, $id);
            if ($result['success']) {
                header('Location: ?page=posts&action=edit&id=' . $id . '&saved=1');
                exit;
            }
            $result['categories'] = $this->getCategories();
            $result['tags'] = $this->getTags();
            $result['customFields'] = $this->getCustomFields();
            $result['postCustomValues'] = $this->normalizePostedCustomFieldValues((array)($_POST['custom_fields'] ?? []));
            return $result;
        }
        
        $post = $this->getPost($id);
        if (!$post) {
            header('Location: ?page=posts');
            exit;
        }
        
        return [
            'post' => $post,
            'categories' => $this->getCategories(),
            'tags' => $this->getTags(),
            'postTags' => $this->getPostTags($id),
            'customFields' => $this->getCustomFields(),
            'postCustomValues' => $this->getCustomFieldValues($id),
            'isNew' => false
        ];
    }
    
    /**
     */
    /**
     */
    public function preview($id = null) {
        $categories = $this->getCategories();
        $categoryMap = [];
        foreach ($categories as $cat) {
            $categoryMap[(int)$cat['id']] = $cat['name'];
        }

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $post = [
                'id' => $id ? (int)$id : null,
                'title' => trim((string)($_POST['title'] ?? '')),
                'slug' => trim((string)($_POST['slug'] ?? '')),
                'category_id' => (int)($_POST['category_id'] ?? 0),
                'short_content' => \Enix\Content\EditorPlaceholderSanitizer::sanitizePlainField((string)($_POST['short_content'] ?? '')),
                'full_content' => (string)($_POST['full_content'] ?? ''),
                'status' => (string)($_POST['status'] ?? 'draft'),
                'content_type' => (string)($_POST['content_type'] ?? 'post'),
                'show_on_home' => isset($_POST['show_on_home']) ? 1 : 0,
                'meta_title' => trim((string)($_POST['meta_title'] ?? '')),
                'meta_description' => trim((string)($_POST['meta_description'] ?? '')),
                'meta_keywords' => trim((string)($_POST['meta_keywords'] ?? '')),
                'image' => trim((string)($_POST['current_image'] ?? '')),
                'gallery' => trim((string)($_POST['gallery_json'] ?? '')),
                'published_at' => trim((string)($_POST['published_at'] ?? ''))
            ];

            return [
                'post' => $post,
                'preview' => [
                    'is_draft' => ($post['status'] !== 'published'),
                    'category_name' => $categoryMap[$post['category_id']] ?? 'Не выбрана',
                    'published_at' => $post['published_at'] !== '' ? $post['published_at'] : date('Y-m-d H:i:s')
                ]
            ];
        }

        if ($id) {
            $post = $this->getPost($id);
            if (!$post) {
                header('Location: ?page=posts');
                exit;
            }

            return [
                'post' => $post,
                'preview' => [
                    'is_draft' => (($post['status'] ?? 'draft') !== 'published'),
                    'category_name' => $categoryMap[(int)($post['category_id'] ?? 0)] ?? 'Не выбрана',
                    'published_at' => $post['published_at'] ?? date('Y-m-d H:i:s')
                ]
            ];
        }

        return [
            'post' => [
                'title' => '',
                'short_content' => '',
                'full_content' => '',
                'status' => 'draft',
                'category_id' => 0
            ],
            'preview' => [
                'is_draft' => true,
                'category_name' => 'Не выбрана',
                'published_at' => date('Y-m-d H:i:s')
            ]
        ];
    }
    public function delete($id) {
        if (!$id) {
            header('Location: ?page=posts');
            exit;
        }
        
        $this->deletePost($id);
        header('Location: ?page=posts&deleted=1');
        exit;
    }

    public function bulk($id = null) {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            header('Location: ?page=posts');
            exit;
        }

        $ids = array_values(array_unique(array_filter(array_map('intval', (array)($_POST['ids'] ?? [])), static fn(int $rowId) => $rowId > 0)));
        if (empty($ids)) {
            header('Location: ?page=posts&bulk_error=1');
            exit;
        }

        $action = trim((string)($_POST['bulk_action'] ?? ''));
        $affected = 0;

        if ($action === 'publish') {
            $affected = $this->bulkUpdateStatus($ids, 'published');
        } elseif ($action === 'unpublish') {
            $affected = $this->bulkUpdateStatus($ids, 'draft');
        } elseif ($action === 'move_category') {
            $categoryId = (int)($_POST['bulk_category_id'] ?? 0);
            if ($categoryId <= 0) {
                header('Location: ?page=posts&bulk_error=category');
                exit;
            }
            $affected = $this->bulkMoveCategory($ids, $categoryId);
        } elseif ($action === 'delete') {
            foreach ($ids as $postId) {
                $this->deletePost($postId);
                $affected++;
            }
        } else {
            header('Location: ?page=posts&bulk_error=action');
            exit;
        }

        $this->recalculateCategoryCounters();
        $this->clearFrontendCache();
        $this->notifyCloudflareStructureChanged('post_bulk_' . $action, ['affected' => $affected]);

        header('Location: ?page=posts&bulk=1&bulk_action=' . urlencode($action) . '&affected=' . $affected);
        exit;
    }
    
    /**
     */
    private function save($data, $files, $id = null) {
        $existingPost = $id ? $this->getPost((int)$id) : null;
        $title = trim((string)($data['title'] ?? ''));
        
        // Проверка rate limiting для новых постов (только для создания, не для редактирования)
        if (!$id && !isset($_SESSION['admin_bypass_rate_limit'])) {
            $userId = (int)($_SESSION['user_id'] ?? 0);
            if ($userId > 0) {
                $rateLimiter = new \Enix\Security\RateLimitingService($this->db, $this->prefix);
                $postCheckResult = $rateLimiter->checkPostCreation($userId);
                if (!$postCheckResult['allowed']) {
                    return ['success' => false, 'error' => 'Слишком много постов создано. Повторите попытку через ' . $postCheckResult['reset_in'] . ' сек.', 'post' => $data];
                }
            }
        }
        
        $slug = trim((string)($data['slug'] ?? ''));
        $categoryId = (int)($data['category_id'] ?? 0);
        $contentType = strtolower(trim((string)($data['content_type'] ?? ($existingPost['content_type'] ?? 'post'))));
        $contentType = $contentType === 'page' ? 'page' : 'post';
        $showOnHome = ($contentType === 'post' && isset($data['show_on_home'])) ? 1 : 0;
        if ($contentType === 'post' && !array_key_exists('show_on_home', (array)$data) && !$id) { $showOnHome = 1; }
        $shortContent = \Enix\Content\EditorPlaceholderSanitizer::sanitizePlainField((string)($data['short_content'] ?? ''));
        $fullContent = trim((string)($data['full_content'] ?? ''));
        $status = (string)($data['status'] ?? 'draft');
        $allowComments = isset($data['allow_comments']) ? 1 : 0;
        $isFixed = isset($data['is_fixed']) ? 1 : 0;
        $isFeatured = isset($data['is_featured']) ? 1 : 0;
        $metaTitle = trim((string)($data['meta_title'] ?? ''));
        $metaDescription = \Enix\Content\EditorPlaceholderSanitizer::sanitizePlainField((string)($data['meta_description'] ?? ''));
        $metaKeywords = \Enix\Content\EditorPlaceholderSanitizer::sanitizeKeywordField((string)($data['meta_keywords'] ?? ''));
        $tags = trim((string)($data['tags'] ?? ''));
        $galleryItems = $this->normalizeGalleryInput((string)($data['gallery_json'] ?? ''));
        $dbConfig = $this->config['database'];
        if ($this->getDbType($dbConfig) === 'mysql') {
            $this->ensurePostsSchema();
        }

        if ($title === '') {
            return ['success' => false, 'error' => 'Введите заголовок публикации', 'post' => $data];
        }

        if ($categoryId <= 0) {
            $categories = $this->getCategories();
            if (!empty($categories)) {
                $categoryId = (int)($categories[0]['id'] ?? 0);
            }
        }
        if ($categoryId <= 0) {
            return ['success' => false, 'error' => 'Выберите категорию или создайте категорию', 'post' => $data];
        }

        if ($slug === '' && !empty($this->config['news_auto_slug'])) {
            $slug = $this->slugify($title);
        } elseif ($slug === '') {
            $slug = $this->slugify($title !== '' ? $title : ('post-' . date('YmdHis')));
        }
        $slug = $this->slugify($slug);
        if ($slug === '') {
            $slug = 'post-' . date('YmdHis');
        }

        $reservedError = $this->validateSlugForMaterial($slug, $contentType, $id ? (int)$id : null);
        if ($reservedError !== '') {
            return ['success' => false, 'error' => $reservedError, 'post' => $data];
        }

        if ($fullContent !== '' && stripos($fullContent, '<h2') === false) {
            $fullContent = '<h2>' . htmlspecialchars($title, ENT_QUOTES, 'UTF-8') . '</h2>' . PHP_EOL . $fullContent;
        }

        if (!empty($this->config['news_auto_linkify'])) {
            $fullContent = $this->autoLinkifyContent($fullContent);
            if ($shortContent !== '') {
                $shortContent = $this->autoLinkifyContent($shortContent);
            }
        }

        if ($shortContent === '') {
            $shortContent = $this->generateDescription($fullContent);
        } else {
            $shortContent = $this->extractPlainText($shortContent);
        }
        if ($metaTitle === '' && !empty($this->config['news_auto_meta'])) {
            $metaTitle = mb_substr($title, 0, 255);
        }
        if ($metaDescription === '' && !empty($this->config['news_auto_meta'])) {
            $metaDescription = $this->generateDescription($fullContent !== '' ? $fullContent : $shortContent);
        }
        if ($metaKeywords === '' && !empty($this->config['news_auto_meta'])) {
            $metaKeywords = $this->generateKeywords($title . ' ' . $fullContent);
        }

        // Final server-side guard: Media Center/editor technical tokens must never be stored in excerpt or SEO fields.
        $shortContent = \Enix\Content\EditorPlaceholderSanitizer::sanitizePlainField($shortContent);
        $metaDescription = \Enix\Content\EditorPlaceholderSanitizer::sanitizePlainField($metaDescription);
        $metaKeywords = \Enix\Content\EditorPlaceholderSanitizer::sanitizeKeywordField($metaKeywords);

        $publishedAt = null;
        if ($status === 'published') {
            $rawPublishedAt = trim((string)($data['published_at'] ?? ''));
            if ($rawPublishedAt !== '') {
                $timestamp = strtotime($rawPublishedAt);
                $publishedAt = $timestamp ? date('Y-m-d H:i:s', $timestamp) : date('Y-m-d H:i:s');
            } else {
                $publishedAt = date('Y-m-d H:i:s');
            }
        }

                $image = trim((string)($data['current_image'] ?? ''));
        if (!empty($files['image']['name'])) {
            $uploadResult = $this->uploadImage($files['image']);
            if (!empty($uploadResult['success'])) {
                $image = (string)$uploadResult['path'];
                $galleryItems[] = [
                    'token' => $this->generateImageToken(),
                    'path' => $image
                ];
            } else {
                return ['success' => false, 'error' => (string)($uploadResult['error'] ?? 'Ошибка загрузки изображения'), 'post' => $data];
            }
        }
        if ($image === '' && !empty($galleryItems)) {
            $image = (string)($galleryItems[0]['path'] ?? '');
        }
        if ($image === '') {
            $image = null;
        }
        $galleryJson = !empty($galleryItems)
            ? json_encode($galleryItems, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
            : null;

        $postId = 0;

        if ($this->getDbType($dbConfig) === 'mysql') {
            $this->ensurePostsSchema();
            if ($id) {
                $stmt = $this->db->prepare("
                    UPDATE {$this->prefix}posts SET
                        title = ?, slug = ?, category_id = ?, short_content = ?, full_content = ?,
                        image = ?, gallery = ?, status = ?, allow_comments = ?, is_fixed = ?, is_featured = ?,
                        meta_title = ?, meta_description = ?, meta_keywords = ?, published_at = ?,
                        content_type = ?, show_on_home = ?, updated_at = NOW()
                    WHERE id = ?
                ");
                if (!$stmt) {
                    return ['success' => false, 'error' => 'Ошибка подготовки SQL-запроса', 'post' => $data];
                }
                $stmt->bind_param(
                    'ssisssssiiisssssii',
                    $title,
                    $slug,
                    $categoryId,
                    $shortContent,
                    $fullContent,
                    $image,
                    $galleryJson,
                    $status,
                    $allowComments,
                    $isFixed,
                    $isFeatured,
                    $metaTitle,
                    $metaDescription,
                    $metaKeywords,
                    $publishedAt,
                    $contentType,
                    $showOnHome,
                    $id
                );
            } else {
                $userId = (int)($_SESSION['admin_user']['id'] ?? 1);
                $stmt = $this->db->prepare("
                    INSERT INTO {$this->prefix}posts
                    (user_id, title, slug, category_id, short_content, full_content, image, gallery, status,
                     allow_comments, is_fixed, is_featured, meta_title, meta_description, meta_keywords, published_at, content_type, show_on_home, created_at)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
                ");
                if (!$stmt) {
                    return ['success' => false, 'error' => 'Ошибка подготовки SQL-запроса', 'post' => $data];
                }
                $stmt->bind_param(
                    'ississsssiiisssssi',
                    $userId,
                    $title,
                    $slug,
                    $categoryId,
                    $shortContent,
                    $fullContent,
                    $image,
                    $galleryJson,
                    $status,
                    $allowComments,
                    $isFixed,
                    $isFeatured,
                    $metaTitle,
                    $metaDescription,
                    $metaKeywords,
                    $publishedAt,
                    $contentType,
                    $showOnHome
                );
            }

            if (!$stmt->execute()) {
                $error = $stmt->error;
                $stmt->close();
                return ['success' => false, 'error' => 'Ошибка сохранения: ' . $error, 'post' => $data];
            }
            $postId = $id ? (int)$id : (int)$this->db->insert_id;
            $stmt->close();
        } else {
            $dataDir = (string)($dbConfig['data_dir'] ?? '');
            $file = rtrim($dataDir, '/\\') . '/' . $this->prefix . 'posts.json';
            $posts = $this->loadJson($file);

            if ($id) {
                foreach ($posts as &$row) {
                    if ((int)($row['id'] ?? 0) === (int)$id) {
                        $row['title'] = $title;
                        $row['slug'] = $slug;
                        $row['category_id'] = $categoryId;
                        $row['content_type'] = $contentType;
                        $row['show_on_home'] = $showOnHome;
                        $row['short_content'] = $shortContent;
                        $row['full_content'] = $fullContent;
                        $row['image'] = $image;
                        $row['gallery'] = $galleryJson;
                        $row['status'] = $status;
                        $row['allow_comments'] = $allowComments;
                        $row['is_fixed'] = $isFixed;
                        $row['is_featured'] = $isFeatured;
                        $row['meta_title'] = $metaTitle;
                        $row['meta_description'] = $metaDescription;
                        $row['meta_keywords'] = $metaKeywords;
                        $row['published_at'] = $publishedAt;
                        $row['updated_at'] = date('Y-m-d H:i:s');
                        break;
                    }
                }
                unset($row);
                $postId = (int)$id;
            } else {
                $postId = count($posts) ? (max(array_column($posts, 'id')) + 1) : 1;
                $posts[] = [
                    'id' => $postId,
                    'user_id' => (int)($_SESSION['admin_user']['id'] ?? 1),
                    'title' => $title,
                    'slug' => $slug,
                    'category_id' => $categoryId,
                    'content_type' => $contentType,
                    'show_on_home' => $showOnHome,
                    'short_content' => $shortContent,
                    'full_content' => $fullContent,
                    'image' => $image,
                    'gallery' => $galleryJson,
                    'views' => 0,
                    'rating' => 0,
                    'votes_count' => 0,
                    'comments_count' => 0,
                    'status' => $status,
                    'allow_comments' => $allowComments,
                    'is_fixed' => $isFixed,
                    'is_featured' => $isFeatured,
                    'meta_title' => $metaTitle,
                    'meta_description' => $metaDescription,
                    'meta_keywords' => $metaKeywords,
                    'published_at' => $publishedAt,
                    'created_at' => date('Y-m-d H:i:s'),
                    'updated_at' => date('Y-m-d H:i:s')
                ];
            }

            file_put_contents($file, json_encode($posts, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        }

        $this->saveTags($postId, $tags);
        $this->saveCustomFieldValues($postId, (array)($data['custom_fields'] ?? []));
        $this->updateCategoryCount($categoryId);
        $this->clearFrontendCache();
        $cloudflarePostPayload = [
            'id' => $postId,
            'title' => $title,
            'slug' => $slug,
            'category_id' => $categoryId,
            'content_type' => $contentType,
            'show_on_home' => $showOnHome,
            'status' => $status,
            'published_at' => $publishedAt,
            'meta_description' => $metaDescription,
        ];
        $this->notifyCloudflareContentChanged($cloudflarePostPayload, is_array($existingPost) ? $existingPost : null, $id ? 'post_update' : 'post_create');
        $this->notifyAboutPublishedPost([
            'id' => $postId,
            'title' => $title,
            'slug' => $slug,
            'category_id' => $categoryId,
            'content_type' => $contentType,
            'show_on_home' => $showOnHome,
            'status' => $status,
            'published_at' => $publishedAt,
            'meta_description' => $metaDescription,
        ], is_array($existingPost) ? $existingPost : null);

        return ['success' => true, 'id' => $postId];
    }


    private function validateSlugForMaterial(string $slug, string $contentType = 'post', ?int $currentPostId = null): string
    {
        $reserved = ['admin', 'api', 'assets', 'auth', 'cache', 'comments', 'data', 'favicon.ico',
            'forum', 'gallery', 'install', 'login', 'logout', 'marketplace', 'messages',
            'news', 'page', 'post', 'profile', 'register', 'robots.txt', 'rss', 'rss.xml',
            'search', 'sitemap', 'sitemap.xml', 'tag', 'templates', 'uploads', 'user', 'verify-email'];
        $normalized = mb_strtolower(trim($slug), 'UTF-8');
        if ($normalized === '') {
            return 'Введите ЧПУ/slug.';
        }
        // Для /news/slug и /page/slug системные слова уже закрыты префиксом, но лучше не давать
        // создавать совсем очевидные служебные slug вроде admin или assets.
        if (in_array($normalized, $reserved, true)) {
            return 'Этот slug зарезервирован системным маршрутом. Выберите другой ЧПУ.';
        }

        $dbConfig = $this->config['database'];
        if ($this->getDbType($dbConfig) === 'mysql') {
            $stmt = $this->db->prepare("SELECT id FROM {$this->prefix}posts WHERE slug = ? AND content_type = ? LIMIT 1");
            if ($stmt) {
                $stmt->bind_param('ss', $slug, $contentType);
                $stmt->execute();
                $result = $stmt->get_result();
                $row = $result ? $result->fetch_assoc() : null;
                $stmt->close();
                if ($row && (int)($row['id'] ?? 0) !== (int)$currentPostId) {
                    return ($contentType === 'page')
                        ? 'Страница с таким slug уже существует. Адрес /page/' . $slug . ' должен быть уникальным.'
                        : 'Новость с таким slug уже существует. Адрес /news/' . $slug . ' должен быть уникальным.';
                }
            }
        } else {
            $dataDir = rtrim((string)($dbConfig['data_dir'] ?? ''), '/\\');
            $posts = $this->loadJson($dataDir . '/' . $this->prefix . 'posts.json');
            foreach ($posts as $post) {
                $rowType = (string)($post['content_type'] ?? 'post');
                if ((string)($post['slug'] ?? '') === $slug && $rowType === $contentType && (int)($post['id'] ?? 0) !== (int)$currentPostId) {
                    return ($contentType === 'page')
                        ? 'Страница с таким slug уже существует. Адрес /page/' . $slug . ' должен быть уникальным.'
                        : 'Новость с таким slug уже существует. Адрес /news/' . $slug . ' должен быть уникальным.';
                }
            }
        }

        return '';
    }

    private function notifyAboutPublishedPost(array $post, ?array $existingPost = null): void
    {
        if (empty($this->config['news_email_notify_news'])) {
            return;
        }
        if (($post['status'] ?? '') !== 'published') {
            return;
        }

        $wasPublished = is_array($existingPost) && (($existingPost['status'] ?? '') === 'published');
        if ($wasPublished) {
            return;
        }

        $recipient = trim((string)($this->config['admin_email'] ?? ''));
        if ($recipient === '' || !filter_var($recipient, FILTER_VALIDATE_EMAIL)) {
            return;
        }

        $link = function_exists('post_url')
            ? post_url(['id' => (int)($post['id'] ?? 0), 'slug' => (string)($post['slug'] ?? ''), 'content_type' => (string)($post['content_type'] ?? 'post')])
            : rtrim((string)($this->config['site_url'] ?? ''), '/') . (!empty($post['slug']) ? '/' . ltrim((string)$post['slug'], '/') : '/post/' . (int)($post['id'] ?? 0));
        $author = (string)($_SESSION['admin_user']['username'] ?? $_SESSION['admin_user']['name'] ?? 'admin');
        $body = "Опубликована новая публикация.\n\n"
            . "Заголовок: " . (string)($post['title'] ?? '') . "\n"
            . "Автор: " . $author . "\n"
            . "Дата: " . (string)($post['published_at'] ?? date('Y-m-d H:i:s')) . "\n"
            . "Ссылка: " . $link . "\n";

        if (trim((string)($post['meta_description'] ?? '')) !== '') {
            $body .= "\nОписание: " . trim((string)$post['meta_description']);
        }

        try {
            $mail = new \Enix\Services\MailService($this->config);
            $mail->send([
                'to' => $recipient,
                'subject' => 'Новая публикация: ' . (string)($post['title'] ?? 'Без названия'),
                'body' => $body,
                'is_html' => false,
            ]);
        } catch (\Throwable $e) {
            // Не прерываем сохранение публикации из-за сбоя уведомления.
        }
    }
    
    /**
     */
    private function getPosts($limit, $offset, $status = '', $category = '', $search = '', $type = '') {
        $dbConfig = $this->config['database'];
        
        if ($this->getDbType($dbConfig) === 'mysql') {
            $where = [];
            $params = [];
            $types = '';
            
            if ($status) {
                $where[] = "p.status = ?";
                $params[] = $status;
                $types .= 's';
            }
            
            if ($category) {
                $where[] = "p.category_id = ?";
                $params[] = (int)$category;
                $types .= 'i';
            }

            if ($type === 'post' || $type === 'page') {
                $where[] = "p.content_type = ?";
                $params[] = $type;
                $types .= 's';
            }
            
            if ($search) {
                $where[] = "(p.title LIKE ? OR p.short_content LIKE ?)";
                $searchTerm = '%' . $search . '%';
                $params[] = $searchTerm;
                $params[] = $searchTerm;
                $types .= 'ss';
            }
            
            $whereClause = $where ? 'WHERE ' . implode(' AND ', $where) : '';
            
            $sql = "
                SELECT p.*, c.name as category_name, u.name as author_name
                FROM {$this->prefix}posts p
                LEFT JOIN {$this->prefix}categories c ON p.category_id = c.id
                LEFT JOIN {$this->prefix}users u ON p.user_id = u.id
                $whereClause
                ORDER BY p.created_at DESC
                LIMIT $limit OFFSET $offset
            ";
            
            if ($params) {
                $stmt = $this->db->prepare($sql);
                $stmt->bind_param($types, ...$params);
                $stmt->execute();
                $result = $stmt->get_result();
            } else {
                $result = $this->db->query($sql);
            }
            
            $posts = [];
            while ($row = $result->fetch_assoc()) {
                $posts[] = $row;
            }
            return $posts;
        } else {
            $dataDir = $dbConfig['data_dir'];
            $posts = $this->loadJson($dataDir . '/' . $this->prefix . 'posts.json');
            $categories = $this->loadJson($dataDir . '/' . $this->prefix . 'categories.json');
            
            if ($status) {
                $posts = array_filter($posts, fn($p) => $p['status'] === $status);
            }
            if ($category) {
                $posts = array_filter($posts, fn($p) => $p['category_id'] == $category);
            }
            if ($type === 'post' || $type === 'page') {
                $posts = array_filter($posts, fn($p) => (string)($p['content_type'] ?? 'post') === $type);
            }
            if ($search) {
                $posts = array_filter($posts, fn($p) => 
                    stripos($p['title'], $search) !== false || 
                    stripos($p['short_content'] ?? '', $search) !== false
                );
            }
            
            usort($posts, fn($a, $b) => strtotime($b['created_at'] ?? 0) - strtotime($a['created_at'] ?? 0));
            
            $catMap = array_column($categories, 'name', 'id');
            foreach ($posts as &$p) {
                $p['category_name'] = $catMap[$p['category_id']] ?? '';
            }
            
            return array_slice($posts, $offset, $limit);
        }
    }
    
    /**
     */
    private function countPosts($status = '', $category = '', $search = '', $type = '') {
        $dbConfig = $this->config['database'];
        
        if ($this->getDbType($dbConfig) === 'mysql') {
            $where = [];
            
            if ($status) $where[] = "status = '" . $this->db->real_escape_string($status) . "'";
            if ($category) $where[] = "category_id = " . (int)$category;
            if ($type === 'post' || $type === 'page') $where[] = "content_type = '" . $this->db->real_escape_string($type) . "'";
            if ($search) {
                $s = $this->db->real_escape_string($search);
                $where[] = "(title LIKE '%$s%' OR short_content LIKE '%$s%')";
            }
            
            $whereClause = $where ? 'WHERE ' . implode(' AND ', $where) : '';
            
            $result = $this->db->query("SELECT COUNT(*) as cnt FROM {$this->prefix}posts $whereClause");
            return $result ? $result->fetch_assoc()['cnt'] : 0;
        } else {
            $dataDir = $dbConfig['data_dir'];
            $posts = $this->loadJson($dataDir . '/' . $this->prefix . 'posts.json');
            
            if ($status) $posts = array_filter($posts, fn($p) => $p['status'] === $status);
            if ($category) $posts = array_filter($posts, fn($p) => $p['category_id'] == $category);
            if ($type === 'post' || $type === 'page') $posts = array_filter($posts, fn($p) => (string)($p['content_type'] ?? 'post') === $type);
            if ($search) {
                $posts = array_filter($posts, fn($p) => 
                    stripos($p['title'], $search) !== false || 
                    stripos($p['short_content'] ?? '', $search) !== false
                );
            }
            
            return count($posts);
        }
    }
    
    /**
     */
    private function getPost($id) {
        $dbConfig = $this->config['database'];
        
        if ($this->getDbType($dbConfig) === 'mysql') {
            $stmt = $this->db->prepare("SELECT * FROM {$this->prefix}posts WHERE id = ?");
            $stmt->bind_param('i', $id);
            $stmt->execute();
            $result = $stmt->get_result();
            return $result->fetch_assoc();
        } else {
            $dataDir = $dbConfig['data_dir'];
            $posts = $this->loadJson($dataDir . '/' . $this->prefix . 'posts.json');
            
            foreach ($posts as $post) {
                if ($post['id'] == $id) return $post;
            }
            return null;
        }
    }
    
    /**
     */
    private function deletePost($id) {
        $existingPost = $this->getPost((int)$id);
        $dbConfig = $this->config['database'];
        
        if ($this->getDbType($dbConfig) === 'mysql') {
            $stmt = $this->db->prepare("DELETE FROM {$this->prefix}posts WHERE id = ?");
            $stmt->bind_param('i', $id);
            $stmt->execute();
            
            $stmt = $this->db->prepare("DELETE FROM {$this->prefix}post_tags WHERE post_id = ?");
            $stmt->bind_param('i', $id);
            $stmt->execute();
        } else {
            $dataDir = $dbConfig['data_dir'];
            $file = $dataDir . '/' . $this->prefix . 'posts.json';
            $posts = $this->loadJson($file);
            
            $posts = array_filter($posts, fn($p) => $p['id'] != $id);
            file_put_contents($file, json_encode(array_values($posts), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        }

        $this->clearFrontendCache();
        if (is_array($existingPost)) {
            $deletedPost = $existingPost;
            $deletedPost['status'] = 'deleted';
            $this->notifyCloudflareContentChanged($deletedPost, $existingPost, 'post_delete');
        }
    }

    private function normalizePublishedAt($value): string {
        $raw = trim((string)$value);
        if ($raw === '' || substr($raw, 0, 10) === '0000-00-00') {
            return date('Y-m-d H:i:s');
        }
        if (preg_match('/^[0-9]+$/D', $raw) === 1) {
            $timestamp = (int)$raw;
            return $timestamp > 0 ? date('Y-m-d H:i:s', $timestamp) : date('Y-m-d H:i:s');
        }
        $timestamp = strtotime($raw);
        return $timestamp ? date('Y-m-d H:i:s', $timestamp) : date('Y-m-d H:i:s');
    }

    private function bulkUpdateStatus(array $ids, string $status): int {
        if (empty($ids)) {
            return 0;
        }

        $dbConfig = $this->config['database'];
        if ($this->getDbType($dbConfig) === 'mysql') {
            $idsSql = implode(',', array_map('intval', $ids));
            if ($status === 'published') {
                // Старые DLE/дампы могут хранить нулевую дату. В строгом SQL-режиме
                // MySQL/MariaDB падает даже на сравнении DATETIME с литералом
                // '0000-00-00 00:00:00', поэтому сравниваем через CAST(... AS CHAR).
                $repairSql = "
                    UPDATE {$this->prefix}posts
                    SET published_at = NOW(),
                        updated_at = NOW()
                    WHERE id IN ({$idsSql})
                      AND (published_at IS NULL OR CAST(published_at AS CHAR) = '0000-00-00 00:00:00')
                ";
                $this->db->query($repairSql);

                $sql = "
                    UPDATE {$this->prefix}posts
                    SET status = 'published',
                        updated_at = NOW()
                    WHERE id IN ({$idsSql})
                ";
            } else {
                $sql = "
                    UPDATE {$this->prefix}posts
                    SET status = '" . $this->db->real_escape_string($status) . "',
                        published_at = NULL,
                        updated_at = NOW()
                    WHERE id IN ({$idsSql})
                ";
            }

            $this->db->query($sql);
            return (int)$this->db->affected_rows;
        }

        $dataDir = (string)($dbConfig['data_dir'] ?? '');
        $file = rtrim($dataDir, '/\\') . '/' . $this->prefix . 'posts.json';
        $posts = $this->loadJson($file);
        $idMap = array_fill_keys($ids, true);
        $updated = 0;

        foreach ($posts as &$post) {
            $postId = (int)($post['id'] ?? 0);
            if ($postId <= 0 || !isset($idMap[$postId])) {
                continue;
            }
            $post['status'] = $status;
            $post['published_at'] = ($status === 'published') ? $this->normalizePublishedAt($post['published_at'] ?? null) : null;
            $post['updated_at'] = date('Y-m-d H:i:s');
            $updated++;
        }
        unset($post);

        file_put_contents($file, json_encode($posts, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        return $updated;
    }

    private function bulkMoveCategory(array $ids, int $categoryId): int {
        if (empty($ids) || $categoryId <= 0) {
            return 0;
        }

        $dbConfig = $this->config['database'];
        if ($this->getDbType($dbConfig) === 'mysql') {
            $idsSql = implode(',', array_map('intval', $ids));
            $sql = "
                UPDATE {$this->prefix}posts
                SET category_id = " . (int)$categoryId . ", updated_at = NOW()
                WHERE id IN ({$idsSql})
            ";
            $this->db->query($sql);
            return (int)$this->db->affected_rows;
        }

        $dataDir = (string)($dbConfig['data_dir'] ?? '');
        $file = rtrim($dataDir, '/\\') . '/' . $this->prefix . 'posts.json';
        $posts = $this->loadJson($file);
        $idMap = array_fill_keys($ids, true);
        $updated = 0;

        foreach ($posts as &$post) {
            $postId = (int)($post['id'] ?? 0);
            if ($postId <= 0 || !isset($idMap[$postId])) {
                continue;
            }
            $post['category_id'] = $categoryId;
            $post['updated_at'] = date('Y-m-d H:i:s');
            $updated++;
        }
        unset($post);

        file_put_contents($file, json_encode($posts, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        return $updated;
    }

    private function recalculateCategoryCounters(): void {
        $dbConfig = $this->config['database'];
        if ($this->getDbType($dbConfig) !== 'mysql') {
            return;
        }

        $this->db->query("
            UPDATE {$this->prefix}categories c
            SET posts_count = (
                SELECT COUNT(*) FROM {$this->prefix}posts p
                WHERE p.category_id = c.id AND p.status = 'published' AND COALESCE(p.content_type, 'post') = 'post'
            )
        ");
    }
    
    /**
     */
    private function getCategories() {
        $dbConfig = $this->config['database'];
        
        if ($this->getDbType($dbConfig) === 'mysql') {
            $result = $this->db->query("SELECT * FROM {$this->prefix}categories ORDER BY name");
            $cats = [];
            while ($row = $result->fetch_assoc()) {
                $cats[] = $row;
            }
            return $cats;
        } else {
            $dataDir = $dbConfig['data_dir'];
            return $this->loadJson($dataDir . '/' . $this->prefix . 'categories.json');
        }
    }
    
    /**
     */
    private function getTags() {
        $dbConfig = $this->config['database'];
        
        if ($this->getDbType($dbConfig) === 'mysql') {
            $result = $this->db->query("SELECT * FROM {$this->prefix}tags ORDER BY name");
            $tags = [];  
            while ($row = $result->fetch_assoc()) {
                $tags[] = $row;
            }
            return $tags;
        } else {
            $dataDir = $dbConfig['data_dir'];
            return $this->loadJson($dataDir . '/' . $this->prefix . 'tags.json');
        }
    }
    
    /**
     */
    private function getPostTags($postId) {
        $dbConfig = $this->config['database'];
        
        if ($this->getDbType($dbConfig) === 'mysql') {
            $postId = (int)$postId;
            $stmt = $this->db->prepare("
                SELECT t.* FROM {$this->prefix}tags t
                INNER JOIN {$this->prefix}post_tags pt ON t.id = pt.tag_id
                WHERE pt.post_id = ?
            ");
            $stmt->bind_param('i', $postId);
            $stmt->execute();
            $result = $stmt->get_result();
            $tags = [];
            while ($row = $result->fetch_assoc()) {
                $tags[] = $row;
            }
            return $tags;
        }
        
        return [];
    }
    
    /**
     */
    private function saveTags($postId, $tagsString) {
        if (empty($tagsString)) return;
        
        $tags = array_map('trim', explode(',', $tagsString));
        $tags = array_filter($tags);
        
        $dbConfig = $this->config['database'];
        
        if ($this->getDbType($dbConfig) === 'mysql') {
            $postId = (int)$postId;
            $stmtDelete = $this->db->prepare("DELETE FROM {$this->prefix}post_tags WHERE post_id = ?");
            $stmtDelete->bind_param('i', $postId);
            $stmtDelete->execute();
            $stmtLink = $this->db->prepare("INSERT IGNORE INTO {$this->prefix}post_tags (post_id, tag_id) VALUES (?, ?)");
            
            foreach ($tags as $tagName) {
                $stmt = $this->db->prepare("SELECT id FROM {$this->prefix}tags WHERE name = ?");
                $stmt->bind_param('s', $tagName);
                $stmt->execute();
                $result = $stmt->get_result();
                $tag = $result->fetch_assoc();
                
                if ($tag) {
                    $tagId = $tag['id'];
                } else {
                    $slug = $this->slugify($tagName);
                    $stmt = $this->db->prepare("INSERT INTO {$this->prefix}tags (name, slug) VALUES (?, ?)");
                    $stmt->bind_param('ss', $tagName, $slug);
                    $stmt->execute();
                    $tagId = $this->db->insert_id;
                }
                
                $tagId = (int)$tagId;
                $stmtLink->bind_param('ii', $postId, $tagId);
                $stmtLink->execute();
            }
        }
    }

    /**
     */
    private function getCustomFields(): array
    {
        $dbConfig = $this->config['database'];
        if ($this->getDbType($dbConfig) !== 'mysql') {
            return [];
        }

        $this->ensureCustomFieldsSchema();
        $result = $this->db->query(
            "SELECT * FROM {$this->prefix}post_custom_fields
             WHERE status = 'active'
             ORDER BY sort_order ASC, id ASC"
        );
        if (!(is_object($result) && method_exists($result, 'fetch_assoc'))) {
            return [];
        }

        $rows = [];
        while ($row = $result->fetch_assoc()) {
            $rows[] = $row;
        }
        return $rows;
    }

    /**
     */
    private function getCustomFieldValues($postId): array
    {
        $dbConfig = $this->config['database'];
        if ($this->getDbType($dbConfig) !== 'mysql' || (int)$postId <= 0) {
            return [];
        }

        $this->ensureCustomFieldsSchema();
        $result = $this->db->query(
            "SELECT f.field_key, v.field_value
             FROM {$this->prefix}post_custom_values v
             INNER JOIN {$this->prefix}post_custom_fields f ON f.id = v.field_id
             WHERE v.post_id = " . (int)$postId
        );
        if (!(is_object($result) && method_exists($result, 'fetch_assoc'))) {
            return [];
        }

        $map = [];
        while ($row = $result->fetch_assoc()) {
            $map[(string)$row['field_key']] = (string)($row['field_value'] ?? '');
        }
        return $map;
    }

    /**
     */
    private function normalizePostedCustomFieldValues(array $values): array
    {
        $normalized = [];
        foreach ($values as $key => $value) {
            $key = (string)$key;
            if ($key === '') {
                continue;
            }
            if (is_array($value)) {
                $normalized[$key] = implode(',', array_map('strval', $value));
            } else {
                $normalized[$key] = (string)$value;
            }
        }
        return $normalized;
    }

    /**
     */
    private function saveCustomFieldValues($postId, array $values): void
    {
        $dbConfig = $this->config['database'];
        if ($this->getDbType($dbConfig) !== 'mysql' || (int)$postId <= 0) {
            return;
        }

        $this->ensureCustomFieldsSchema();
        $values = $this->normalizePostedCustomFieldValues($values);

        $result = $this->db->query(
            "SELECT id, field_key, field_type FROM {$this->prefix}post_custom_fields
             ORDER BY id ASC"
        );
        if (!(is_object($result) && method_exists($result, 'fetch_assoc'))) {
            return;
        }

        $fieldMap = [];
        while ($row = $result->fetch_assoc()) {
            $fieldMap[(string)$row['field_key']] = [
                'id' => (int)$row['id'],
                'type' => (string)($row['field_type'] ?? 'text')
            ];
        }

        $savedFieldIds = [];
        foreach ($fieldMap as $fieldKey => $meta) {
            $fieldId = (int)$meta['id'];
            if ($fieldId <= 0) {
                continue;
            }

            $rawValue = $values[$fieldKey] ?? '';
            if ($meta['type'] === 'checkbox') {
                $prepared = in_array((string)$rawValue, ['1', 'on', 'yes', 'true'], true) ? '1' : '0';
            } elseif ($meta['type'] === 'number') {
                $prepared = is_numeric($rawValue) ? (string)$rawValue : '';
            } elseif ($meta['type'] === 'date') {
                $prepared = mb_substr((string)$rawValue, 0, 10);
            } else {
                $prepared = trim((string)$rawValue);
            }

            $stmt = $this->db->prepare(
                "INSERT INTO {$this->prefix}post_custom_values
                    (post_id, field_id, field_value, created_at, updated_at)
                 VALUES (?, ?, ?, NOW(), NOW())
                 ON DUPLICATE KEY UPDATE field_value = VALUES(field_value), updated_at = NOW()"
            );
            $postIdInt = (int)$postId;
            $stmt->bind_param('iis', $postIdInt, $fieldId, $prepared);
            $stmt->execute();
            $stmt->close();

            $savedFieldIds[] = $fieldId;
        }

        if (!empty($savedFieldIds)) {
            $ids = implode(',', array_map('intval', $savedFieldIds));
            $this->db->query(
                "DELETE FROM {$this->prefix}post_custom_values
                 WHERE post_id = " . (int)$postId . " AND field_id NOT IN ({$ids})"
            );
        } else {
            $this->db->query(
                "DELETE FROM {$this->prefix}post_custom_values
                 WHERE post_id = " . (int)$postId
            );
        }
    }

    /**
     */
    private function ensureCustomFieldsSchema(): void
    {
        $this->db->query(
            "CREATE TABLE IF NOT EXISTS {$this->prefix}post_custom_fields (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                name VARCHAR(150) NOT NULL,
                field_key VARCHAR(150) NOT NULL UNIQUE,
                field_type ENUM('text','textarea','number','date','select','checkbox','url') DEFAULT 'text',
                options TEXT NULL,
                is_required TINYINT(1) DEFAULT 0,
                status ENUM('active','hidden') DEFAULT 'active',
                sort_order INT DEFAULT 0,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
        );

        $this->db->query(
            "CREATE TABLE IF NOT EXISTS {$this->prefix}post_custom_values (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                post_id INT UNSIGNED NOT NULL,
                field_id INT UNSIGNED NOT NULL,
                field_value LONGTEXT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY idx_post_field (post_id, field_id),
                INDEX idx_post (post_id),
                INDEX idx_field (field_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
        );
    }

    private function ensurePostsSchema(): void
    {
        if ($this->postsSchemaChecked) {
            return;
        }

        $this->postsSchemaChecked = true;

        $result = $this->db->query("SHOW COLUMNS FROM {$this->prefix}posts LIKE 'gallery'");
        if (!(is_object($result) && method_exists($result, 'fetch_assoc')) || $result->num_rows === 0) {
            $this->db->query("ALTER TABLE {$this->prefix}posts ADD COLUMN gallery LONGTEXT NULL AFTER image");
        }

        $result = $this->db->query("SHOW COLUMNS FROM {$this->prefix}posts LIKE 'content_type'");
        if (!(is_object($result) && method_exists($result, 'fetch_assoc')) || $result->num_rows === 0) {
            $this->db->query("ALTER TABLE {$this->prefix}posts ADD COLUMN content_type ENUM('post','page') NOT NULL DEFAULT 'post' AFTER slug");
        }

        $result = $this->db->query("SHOW COLUMNS FROM {$this->prefix}posts LIKE 'show_on_home'");
        if (!(is_object($result) && method_exists($result, 'fetch_assoc')) || $result->num_rows === 0) {
            $this->db->query("ALTER TABLE {$this->prefix}posts ADD COLUMN show_on_home TINYINT(1) NOT NULL DEFAULT 1 AFTER content_type");
        }
    }

    private function normalizeGalleryInput(string $raw): array
    {
        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            return [];
        }

        $items = [];
        foreach ($decoded as $item) {
            if (!is_array($item)) {
                continue;
            }

            $token = trim((string)($item['token'] ?? ''));
            $path = trim((string)($item['path'] ?? ''));
            if ($token === '' || $path === '') {
                continue;
            }
            if (!\Enix\Content\EditorPlaceholderSanitizer::isSupportedToken($token)) {
                continue;
            }
            if (!preg_match('/^uploads\/posts\/[a-zA-Z0-9._-]+$/', $path)) {
                continue;
            }
            $items[$token] = ['token' => $token, 'path' => $path];
            if (count($items) >= 14) {
                break;
            }
        }

        return array_values($items);
    }

    private function generateImageToken(): string
    {
        return 'img' . strtoupper(bin2hex(random_bytes(3)));
    }
    
    /**
     */
    private function updateCategoryCount($categoryId) {
        $dbConfig = $this->config['database'];
        
        if ($this->getDbType($dbConfig) === 'mysql') {
            $this->db->query("
                UPDATE {$this->prefix}categories c
                SET posts_count = (
                    SELECT COUNT(*) FROM {$this->prefix}posts 
                    WHERE category_id = c.id AND status = 'published' AND COALESCE(content_type, 'post') = 'post'
                )
                WHERE id = $categoryId
            ");
        }
    }

    public function upload_image($id = null)
    {
        header('Content-Type: application/json; charset=UTF-8');

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            echo json_encode(['success' => false, 'error' => 'Метод не поддерживается'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $operation = trim((string)($_POST['operation'] ?? 'upload'));
        if ($operation === 'delete') {
            $relativePath = trim((string)($_POST['path'] ?? ''));
            if (!preg_match('/^uploads\/posts\/[a-zA-Z0-9._-]+$/', $relativePath)) {
                echo json_encode(['success' => false, 'error' => 'Некорректный путь файла'], JSON_UNESCAPED_UNICODE);
                exit;
            }

            $absolutePath = dirname(__DIR__, 2) . '/' . $relativePath;
            if (is_file($absolutePath)) {
                @unlink($absolutePath);
            }

            echo json_encode(['success' => true], JSON_UNESCAPED_UNICODE);
            exit;
        }

        if (empty($_FILES['image']) || !is_array($_FILES['image'])) {
            echo json_encode(['success' => false, 'error' => 'Файл не загружен'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $result = $this->uploadImage($_FILES['image']);
        if (!empty($result['success'])) {
            $existingToken = trim((string)($_POST['existing_token'] ?? ''));
            if ($existingToken !== '' && \Enix\Content\EditorPlaceholderSanitizer::isSupportedToken($existingToken)) {
                $result['token'] = $existingToken;
            } else {
                $result['token'] = $this->generateImageToken();
            }
        }

        echo json_encode($result, JSON_UNESCAPED_UNICODE);
        exit;
    }
    private function generateDescription(string $source, int $maxLength = 220): string
    {
        $text = $this->extractPlainText($source);
        if ($text === '') {
            return '';
        }

        if (mb_strlen($text, 'UTF-8') <= $maxLength) {
            return $text;
        }

        $candidate = mb_substr($text, 0, $maxLength, 'UTF-8');
        $lastDot = mb_strrpos($candidate, '. ', 0, 'UTF-8');
        if ($lastDot !== false && $lastDot > 100) {
            $candidate = mb_substr($candidate, 0, $lastDot + 1, 'UTF-8');
        } else {
            $lastSpace = mb_strrpos($candidate, ' ', 0, 'UTF-8');
            if ($lastSpace !== false && $lastSpace > 100) {
                $candidate = mb_substr($candidate, 0, $lastSpace, 'UTF-8');
            }
        }

        return trim($candidate) . '...';
    }

    private function generateKeywords(string $source, int $limit = 10): string
    {
        $text = mb_strtolower($this->extractPlainText($source), 'UTF-8');
        if ($text === '') {
            return '';
        }

        $stopWords = [
            'и', 'в', 'во', 'на', 'по', 'с', 'со', 'к', 'ко', 'из', 'от', 'до', 'у', 'о', 'об', 'за',
            'не', 'ни', 'для', 'что', 'как', 'это', 'или', 'но', 'а', 'же', 'ли', 'бы', 'мы', 'вы'
        ];
        $stopWordMap = array_fill_keys($stopWords, true);

        $words = preg_split('/\s+/u', $text, -1, PREG_SPLIT_NO_EMPTY);
        if (!is_array($words)) {
            return '';
        }

        $frequencies = [];
        foreach ($words as $word) {
            $word = preg_replace('/[^\p{L}\p{N}_-]+/u', '', $word);
            if ($word === null || $word === '') {
                continue;
            }
            if (mb_strlen($word, 'UTF-8') < 3) {
                continue;
            }
            if (isset($stopWordMap[$word])) {
                continue;
            }
            $frequencies[$word] = ($frequencies[$word] ?? 0) + 1;
        }

        if (empty($frequencies)) {
            return '';
        }

        arsort($frequencies);
        $keywords = array_slice(array_keys($frequencies), 0, $limit);
        return implode(', ', $keywords);
    }
    private function extractPlainText(string $source): string
    {
        return \Enix\Content\EditorPlaceholderSanitizer::plainText($source);
    }

    private function notifyCloudflareContentChanged(array $post, ?array $existingPost = null, string $source = 'post_save'): void
    {
        try {
            $serviceFile = dirname(__DIR__) . '/services/CloudflareAutoPurgeService.php';
            if (is_file($serviceFile)) {
                require_once $serviceFile;
            }
            if (class_exists('CloudflareAutoPurgeService')) {
                CloudflareAutoPurgeService::contentChanged($this->config, $post, $existingPost, $source);
            }
        } catch (Throwable $e) {
            // CDN-автоочистка не должна прерывать сохранение публикации.
        }
    }

    private function notifyCloudflareStructureChanged(string $source, array $extra = []): void
    {
        try {
            $serviceFile = dirname(__DIR__) . '/services/CloudflareAutoPurgeService.php';
            if (is_file($serviceFile)) {
                require_once $serviceFile;
            }
            if (class_exists('CloudflareAutoPurgeService')) {
                CloudflareAutoPurgeService::structureChanged($this->config, $source, $extra);
            }
        } catch (Throwable $e) {
            // CDN-автоочистка не должна прерывать массовые операции.
        }
    }

    private function clearFrontendCache(): void
    {
        $cacheRoot = dirname(__DIR__, 2) . '/cache';
        $dataRoot = $cacheRoot . '/data';
        $templatesRoot = $cacheRoot . '/templates';

        if (is_dir($dataRoot)) {
            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($dataRoot, FilesystemIterator::SKIP_DOTS)
            );
            foreach ($iterator as $item) {
                if ($item->isFile() && str_ends_with($item->getFilename(), '.cache')) {
                    @unlink($item->getPathname());
                }
            }
        }

        if (is_dir($templatesRoot)) {
            foreach ((array)glob($templatesRoot . '/*.html') as $file) {
                @unlink($file);
            }
        }
    }
    
    /**
     */
    private function uploadImage($file) {
        return $this->uploadImageSecure(is_array($file) ? $file : []);
    }

    private function uploadImageSecure(array $file): array {
        $allowedTypes = [
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/gif' => 'gif',
            'image/webp' => 'webp'
        ];

        $maxUploadKb = (int)($this->config['image_max_upload_kb'] ?? 800);
        $maxUploadBytes = $maxUploadKb > 0 ? $maxUploadKb * 1024 : 0;

        $validated = \Enix\Security\ImageUploadService::validateImageUpload(
            $file,
            $allowedTypes,
            $maxUploadBytes,
            [
                'missing' => 'Файл изображения не найден',
                'empty' => 'Пустой файл изображения',
                'too_large' => $maxUploadKb > 0 ? 'Файл больше допустимого размера (' . $maxUploadKb . ' KB)' : 'Файл больше допустимого размера',
                'invalid_type' => 'Недопустимый тип файла',
            ]
        );
        if (empty($validated['success'])) {
            return ['success' => false, 'error' => (string)($validated['error'] ?? 'Ошибка загрузки изображения')];
        }

        $dimensions = @getimagesize((string)$validated['tmp_name']);
        if (!is_array($dimensions)) {
            return ['success' => false, 'error' => 'Не удалось определить размеры изображения'];
        }

        $width = (int)($dimensions[0] ?? 0);
        $height = (int)($dimensions[1] ?? 0);
        $minCheck = $this->validateMinImageDimensions($width, $height);
        if (!$minCheck['success']) {
            return ['success' => false, 'error' => (string)$minCheck['error']];
        }

        $uploadDir = dirname(__DIR__, 2) . '/uploads/posts/';
        if (!\Enix\Security\ImageUploadService::ensureDirectory($uploadDir)) {
            return ['success' => false, 'error' => 'Не удалось создать папку загрузки'];
        }

        $filename = \Enix\Security\ImageUploadService::generateFileName('post', (string)$validated['extension']);
        $path = $uploadDir . $filename;

        if (!\Enix\Security\ImageUploadService::moveUploadedFile((string)$validated['tmp_name'], $path)) {
            return ['success' => false, 'error' => 'Ошибка перемещения файла'];
        }

        $this->resizeOriginalImageIfNeeded($path, (string)$validated['mime']);
        $this->applyWatermarkIfNeeded($path, (string)$validated['mime']);
        $this->generateThumbnailVariants($path, (string)$validated['mime']);

        return ['success' => true, 'path' => 'uploads/posts/' . $filename];
    }

    /**
     * @return array{success:bool,error?:string}
     */
    private function validateMinImageDimensions(int $width, int $height): array {
        $mode = (string)($this->config['image_min_size_mode'] ?? 'dimensions');
        if ($mode === 'side') {
            $minSide = (int)($this->config['image_min_side'] ?? 0);
            if ($minSide > 0 && ($width < $minSide || $height < $minSide)) {
                return ['success' => false, 'error' => 'Минимальная сторона изображения: ' . $minSide . ' px'];
            }
            return ['success' => true];
        }

        $minWidth = (int)($this->config['image_min_width'] ?? 0);
        $minHeight = (int)($this->config['image_min_height'] ?? 0);
        if ($minWidth > 0 && $width < $minWidth) {
            return ['success' => false, 'error' => 'Минимальная ширина изображения: ' . $minWidth . ' px'];
        }
        if ($minHeight > 0 && $height < $minHeight) {
            return ['success' => false, 'error' => 'Минимальная высота изображения: ' . $minHeight . ' px'];
        }

        return ['success' => true];
    }

    private function resizeOriginalImageIfNeeded(string $path, string $mime): void {
        $bounds = $this->resolveMaxImageBounds();
        $maxWidth = $bounds['width'];
        $maxHeight = $bounds['height'];
        if ($maxWidth <= 0 && $maxHeight <= 0) {
            return;
        }

        $size = @getimagesize($path);
        if (!is_array($size)) {
            return;
        }

        $srcWidth = (int)($size[0] ?? 0);
        $srcHeight = (int)($size[1] ?? 0);
        if ($srcWidth <= 0 || $srcHeight <= 0) {
            return;
        }

        $resizeMode = (string)($this->config['image_original_resize_mode'] ?? 'max_side');
        $target = $this->calculateResizeTarget($srcWidth, $srcHeight, $maxWidth, $maxHeight, $resizeMode);
        if ($target['width'] === $srcWidth && $target['height'] === $srcHeight) {
            return;
        }

        if (!function_exists('imagecreatetruecolor') || !function_exists('imagecopyresampled')) {
            return;
        }

        $source = $this->loadGdImageByMime($path, $mime);
        if (!$source) {
            return;
        }

        $targetImage = imagecreatetruecolor($target['width'], $target['height']);
        if (!$targetImage) {
            imagedestroy($source);
            return;
        }

        if (in_array($mime, ['image/png', 'image/webp', 'image/gif'], true)) {
            imagealphablending($targetImage, false);
            imagesavealpha($targetImage, true);
            $transparent = imagecolorallocatealpha($targetImage, 0, 0, 0, 127);
            imagefilledrectangle($targetImage, 0, 0, $target['width'], $target['height'], $transparent);
        }

        imagecopyresampled(
            $targetImage,
            $source,
            0,
            0,
            0,
            0,
            $target['width'],
            $target['height'],
            $srcWidth,
            $srcHeight
        );

        $jpegQuality = max(0, min(100, (int)($this->config['image_jpeg_quality'] ?? 90)));
        $this->saveGdImageByMime($targetImage, $path, $mime, $jpegQuality);

        imagedestroy($targetImage);
        imagedestroy($source);
    }

    /**
     * @return array{width:int,height:int}
     */
    private function resolveMaxImageBounds(): array {
        $mode = (string)($this->config['image_max_size_mode'] ?? 'side');
        if ($mode === 'dimensions') {
            return [
                'width' => max(0, (int)($this->config['image_max_width'] ?? 0)),
                'height' => max(0, (int)($this->config['image_max_height'] ?? 0)),
            ];
        }

        $side = max(0, (int)($this->config['image_max_side'] ?? 0));
        return ['width' => $side, 'height' => $side];
    }

    /**
     * @return array{width:int,height:int}
     */
    private function calculateResizeTarget(int $srcWidth, int $srcHeight, int $maxWidth, int $maxHeight, string $mode = 'fit'): array {
        $mode = in_array($mode, ['max_side', 'width', 'height', 'fit'], true) ? $mode : 'fit';
        if ($mode === 'width' && $maxWidth > 0) {
            $ratio = min($maxWidth / $srcWidth, 1);
        } elseif ($mode === 'height' && $maxHeight > 0) {
            $ratio = min($maxHeight / $srcHeight, 1);
        } elseif ($mode === 'max_side') {
            $largestSide = max($srcWidth, $srcHeight);
            $limit = max($maxWidth, $maxHeight);
            $ratio = ($largestSide > 0 && $limit > 0) ? min($limit / $largestSide, 1) : 1;
        } else {
            $ratioW = $maxWidth > 0 ? ($maxWidth / $srcWidth) : 1;
            $ratioH = $maxHeight > 0 ? ($maxHeight / $srcHeight) : 1;
            $ratio = min($ratioW, $ratioH, 1);
        }

        return [
            'width' => max(1, (int)floor($srcWidth * $ratio)),
            'height' => max(1, (int)floor($srcHeight * $ratio)),
        ];
    }

    /**
     * @return resource|false
     */
    private function loadGdImageByMime(string $path, string $mime) {
        return match ($mime) {
            'image/jpeg' => function_exists('imagecreatefromjpeg') ? @imagecreatefromjpeg($path) : false,
            'image/png' => function_exists('imagecreatefrompng') ? @imagecreatefrompng($path) : false,
            'image/gif' => function_exists('imagecreatefromgif') ? @imagecreatefromgif($path) : false,
            'image/webp' => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($path) : false,
            default => false,
        };
    }

    /**
     * @param resource $image
     */
    private function saveGdImageByMime($image, string $path, string $mime, int $jpegQuality): void {
        switch ($mime) {
            case 'image/jpeg':
                if (function_exists('imagejpeg')) {
                    @imagejpeg($image, $path, $jpegQuality);
                }
                break;
            case 'image/png':
                if (function_exists('imagepng')) {
                    $pngLevel = (int)round((100 - $jpegQuality) * 9 / 100);
                    @imagepng($image, $path, max(0, min(9, $pngLevel)));
                }
                break;
            case 'image/gif':
                if (function_exists('imagegif')) {
                    @imagegif($image, $path);
                }
                break;
            case 'image/webp':
                if (function_exists('imagewebp')) {
                    @imagewebp($image, $path, $jpegQuality);
                }
                break;
        }
    }

    private function autoLinkifyContent(string $content): string
    {
        if ($content === '') {
            return $content;
        }

        return preg_replace_callback(
            '/(?<!["\'>])(https?:\/\/[^\s<]+)/iu',
            static function (array $matches): string {
                $url = trim((string)($matches[1] ?? ''));
                $safe = htmlspecialchars($url, ENT_QUOTES, 'UTF-8');
                return '<a href="' . $safe . '" target="_blank" rel="noopener noreferrer">' . $safe . '</a>';
            },
            $content
        ) ?? $content;
    }

    private function applyWatermarkIfNeeded(string $path, string $mime): void
    {
        if (empty($this->config['image_watermark_enabled'])) {
            return;
        }
        if (!function_exists('imagestring')) {
            return;
        }

        $size = @getimagesize($path);
        if (!is_array($size)) {
            return;
        }

        $width = (int)($size[0] ?? 0);
        $height = (int)($size[1] ?? 0);
        $minSize = max(0, (int)($this->config['image_watermark_min_size'] ?? 150));
        if ($width < $minSize || $height < $minSize) {
            return;
        }

        $image = $this->loadGdImageByMime($path, $mime);
        if (!$image) {
            return;
        }

        $label = trim((string)($this->config['site_short_title'] ?? $this->config['site_title'] ?? 'Enix Platform'));
        if ($label === '') {
            $label = 'Enix Platform';
        }

        $font = 5;
        $padding = 14;
        $textWidth = imagefontwidth($font) * mb_strlen($label);
        $textHeight = imagefontheight($font);
        [$x, $y] = $this->resolveWatermarkPosition(
            (string)($this->config['image_watermark_position'] ?? 'bottom_right'),
            $width,
            $height,
            $textWidth,
            $textHeight,
            $padding
        );

        $shadow = imagecolorallocatealpha($image, 0, 0, 0, 72);
        $color = imagecolorallocatealpha($image, 255, 255, 255, 55);
        imagestring($image, $font, $x + 1, $y + 1, $label, $shadow);
        imagestring($image, $font, $x, $y, $label, $color);

        $jpegQuality = max(0, min(100, (int)($this->config['image_jpeg_quality'] ?? 90)));
        $this->saveGdImageByMime($image, $path, $mime, $jpegQuality);
        imagedestroy($image);
    }

    private function generateThumbnailVariants(string $path, string $mime): void
    {
        if (!function_exists('imagecreatetruecolor') || !function_exists('imagecopyresampled')) {
            return;
        }

        $size = @getimagesize($path);
        if (!is_array($size)) {
            return;
        }

        $srcWidth = (int)($size[0] ?? 0);
        $srcHeight = (int)($size[1] ?? 0);
        if ($srcWidth <= 0 || $srcHeight <= 0) {
            return;
        }

        $source = $this->loadGdImageByMime($path, $mime);
        if (!$source) {
            return;
        }

        foreach (['small', 'medium'] as $variant) {
            $bounds = $this->resolveThumbnailBounds($variant);
            if ($bounds['width'] <= 0 && $bounds['height'] <= 0) {
                continue;
            }

            $target = $this->calculateResizeTarget(
                $srcWidth,
                $srcHeight,
                $bounds['width'],
                $bounds['height'],
                (string)($this->config['image_thumb_resize_mode'] ?? 'max_side')
            );

            if ($target['width'] <= 0 || $target['height'] <= 0) {
                continue;
            }

            $thumb = imagecreatetruecolor($target['width'], $target['height']);
            if (!$thumb) {
                continue;
            }

            if (in_array($mime, ['image/png', 'image/webp', 'image/gif'], true)) {
                imagealphablending($thumb, false);
                imagesavealpha($thumb, true);
                $transparent = imagecolorallocatealpha($thumb, 0, 0, 0, 127);
                imagefilledrectangle($thumb, 0, 0, $target['width'], $target['height'], $transparent);
            }

            imagecopyresampled(
                $thumb,
                $source,
                0,
                0,
                0,
                0,
                $target['width'],
                $target['height'],
                $srcWidth,
                $srcHeight
            );

            $variantPath = $this->buildVariantPath($path, $variant);
            $jpegQuality = max(0, min(100, (int)($this->config['image_jpeg_quality'] ?? 90)));
            $this->saveGdImageByMime($thumb, $variantPath, $mime, $jpegQuality);
            imagedestroy($thumb);
        }

        imagedestroy($source);
    }

    private function resolveThumbnailBounds(string $variant): array
    {
        $modeKey = 'image_thumb_' . $variant . '_mode';
        $mode = (string)($this->config[$modeKey] ?? 'side');
        if ($mode === 'dimensions') {
            return [
                'width' => max(0, (int)($this->config['image_thumb_' . $variant . '_width'] ?? 0)),
                'height' => max(0, (int)($this->config['image_thumb_' . $variant . '_height'] ?? 0)),
            ];
        }

        $side = max(0, (int)($this->config['image_thumb_' . $variant . '_side'] ?? 0));
        return ['width' => $side, 'height' => $side];
    }

    private function buildVariantPath(string $path, string $variant): string
    {
        $dotPos = strrpos($path, '.');
        if ($dotPos === false) {
            return $path;
        }

        return substr($path, 0, $dotPos) . '__' . $variant . substr($path, $dotPos);
    }

    private function resolveWatermarkPosition(string $position, int $imageWidth, int $imageHeight, int $textWidth, int $textHeight, int $padding): array
    {
        return match ($position) {
            'top_left' => [$padding, $padding],
            'top_right' => [max($padding, $imageWidth - $textWidth - $padding), $padding],
            'bottom_left' => [$padding, max($padding, $imageHeight - $textHeight - $padding)],
            'center' => [max($padding, (int)(($imageWidth - $textWidth) / 2)), max($padding, (int)(($imageHeight - $textHeight) / 2))],
            default => [max($padding, $imageWidth - $textWidth - $padding), max($padding, $imageHeight - $textHeight - $padding)],
        };
    }

    /**
     */
    private function slugify($text) {
        $rus = ['а','б','в','г','д','е','ё','ж','з','и','й','к','л','м','н','о','п','р','с','т','у','ф','х','ц','ч','ш','щ','ь','ы','ъ','э','ю','я',' '];
        $lat = ['a','b','v','g','d','e','e','zh','z','i','y','k','l','m','n','o','p','r','s','t','u','f','h','c','ch','sh','sch','','y','','e','yu','ya','-'];

        $text = mb_strtolower((string)$text, 'UTF-8');
        $text = str_replace($rus, $lat, $text);
        $text = preg_replace('/[^a-z0-9\-]/', '', (string)$text);
        $text = preg_replace('/-+/', '-', (string)$text);
        return trim((string)$text, '-');
    }

    private function loadJson($file) {
        if (!file_exists($file)) return [];
        return json_decode(file_get_contents($file), true) ?: [];
    }

    private function getDbType(array $dbConfig): string {
        if ($this->runtimeDbType !== null) {
            return $this->runtimeDbType;
        }
        try {
            $runtimeDb = \Enix\Database\ActiveDatabaseRegistry::has()
                ? \Enix\Database\ActiveDatabaseRegistry::get()
                : \Enix\Database\DatabaseFactory::create($dbConfig);
            $mode = method_exists($runtimeDb, 'getRuntimeMode') ? (string)$runtimeDb->getRuntimeMode(false) : (string)$runtimeDb->getType();
            $this->runtimeDbType = $mode === 'file' ? 'file' : 'mysql';
        } catch (Throwable $e) {
            $this->runtimeDbType = 'file';
        }
        return $this->runtimeDbType;
    }
    
    public function __destruct() {
        if ($this->db instanceof \Enix\Database\LegacyMysqliCompat) {
            $this->db->close();
        }
    }
}





