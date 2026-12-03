<?php
/**
 * Enix Platform - Контроллер постов/статей
 */

namespace Enix\Controllers;

class PostController extends BaseController
{
    /**
     * Просмотр статьи
     */
    public function viewAction(): void
    {
        $post = $this->resolvePost();
        if (!$post) {
            http_response_code(404);
            $this->render('404');
            return;
        }

        if (!$this->app->getConfig('news_show_future_posts', false) && !empty($post['published_at'])) {
            $publishedTs = strtotime((string)$post['published_at']);
            if ($publishedTs !== false && $publishedTs > time()) {
                http_response_code(404);
                $this->render('404');
                return;
            }
        }

        if ($this->shouldRedirectToCanonicalPost((array)$post)) {
            $this->redirect(post_url((array)$post), 301);
        }

        // Legacy editor placeholders such as [id_xxx] and current [imgXXXX]
        // are implementation details. They must never reach public excerpts or SEO.
        $post['short_content'] = \Enix\Content\EditorPlaceholderSanitizer::sanitizePlainField((string)($post['short_content'] ?? ''));
        $post['meta_description'] = \Enix\Content\EditorPlaceholderSanitizer::sanitizePlainField((string)($post['meta_description'] ?? ''));
        $post['meta_keywords'] = \Enix\Content\EditorPlaceholderSanitizer::sanitizeKeywordField((string)($post['meta_keywords'] ?? ''));

        $post['full_content'] = $this->replaceGalleryTokensInContent(
            (string)($post['full_content'] ?? ''),
            (string)($post['gallery'] ?? '')
        );
        $post['full_content'] = $this->replaceMediaCenterTokensInContent((string)$post['full_content']);
        $post['full_content'] = $this->replaceMediaEmbedsInContent((string)$post['full_content']);
        $post['full_content'] = $this->enhanceInlineImagesInHtml((string)$post['full_content']);

        $this->incrementViews('posts', (int)$post['id']);

        $category = null;
        if (!empty($post['category_id'])) {
            $category = $this->db->findOne('categories', ['id' => $post['category_id']]);
            if ($category) {
                $post['category_name'] = $category['name'] ?? '';
                $post['category_slug'] = $category['slug'] ?? '';
            }
        }

        $author = null;
        if (!empty($post['user_id'])) {
            $author = $this->db->findOne('users', ['id' => $post['user_id']]);
            if ($author) {
                $post['author_name'] = $author['name'] ?? ($author['username'] ?? 'Admin');
            }
        }

        $tags = $this->db->findAll('post_tags', ['post_id' => $post['id']]);
        $tagIds = array_column($tags, 'tag_id');
        if (!empty($tagIds)) {
            $tags = $this->db->findAll('tags', ['id' => $tagIds]);
            $post['tags'] = implode(', ', array_column($tags, 'name'));
        } else {
            $tags = [];
            $post['tags'] = '';
        }

        $relatedPosts = [];
        $relatedLimit = max(0, (int)$this->app->getConfig('related_news_count', 4));
        if ($category && $relatedLimit > 0) {
            $relatedConditions = ['status' => 'published', 'content_type' => 'post'];
            if ($this->app->getConfig('news_related_in_same_category', true)) {
                $relatedConditions['category_id'] = $category['id'];
            }
            $relatedPosts = $this->db->findAll('posts', $relatedConditions, [
                'order' => 'created_at DESC',
                'limit' => $relatedLimit + 8
            ]);
            $relatedPosts = array_values(array_filter($relatedPosts, static fn($p): bool => (int)($p['id'] ?? 0) !== (int)($post['id'] ?? 0)));
            $relatedPosts = array_slice($relatedPosts, 0, $relatedLimit);
        }

        $comments = [];
        $commentPagination = null;
        $commentsOpen = $this->isCommentsOpen((array)$post);
        if ($this->app->getConfig('comments_enabled', true)) {
            $comments = $this->loadCommentsForPost((array)$post, $commentPagination, max(1, (int)get('comments_page', 1)));
        }

        $this->addBreadcrumb('Главная', url('/'));
        if ($category) {
            $this->addBreadcrumb($category['name'], url((string)$category['slug']));
        }
        $this->addBreadcrumb((string)$post['title'], '');

        $seoEntity = ((string)($post['content_type'] ?? 'post') === 'page') ? 'page' : 'post';
        $this->setMeta($this->buildSeoMeta($seoEntity, [
            'title' => ($post['meta_title'] ?? '') ?: $post['title'],
            'description' => ($post['meta_description'] ?? '') ?: generate_description($post['full_content'] ?? ($post['short_content'] ?? '')),
            'keywords' => ($post['meta_keywords'] ?? '') ?: generate_keywords($post['full_content'] ?? ($post['short_content'] ?? '')),
            'canonical' => post_url((array)$post),
            'og_type' => 'article',
            'og_image' => (string)($post['image'] ?? ''),
            'twitter_card' => !empty($post['image']) ? 'summary_large_image' : 'summary',
        ], [
            'title' => (string)($post['title'] ?? ''),
            'description' => (string)($post['meta_description'] ?: generate_description($post['full_content'] ?? ($post['short_content'] ?? ''))),
            'keywords' => (string)($post['meta_keywords'] ?: generate_keywords($post['full_content'] ?? ($post['short_content'] ?? ''))),
            'category_name' => (string)($category['name'] ?? ''),
        ]));

        $antiSpamQuestion = $this->getCurrentUser() ? null : $this->getAntiSpamQuestion('comments');
        [$prevPost, $nextPost] = $this->findAdjacentPosts((array)$post);

        $this->render('post', [
            'post' => $post,
            'category' => $category,
            'author' => $author,
            'tags' => $tags,
            'related' => $relatedPosts,
            'related_posts' => $relatedPosts,
            'comments' => $comments,
            'comments_enabled' => $this->app->getConfig('comments_enabled', true),
            'comments_open' => $commentsOpen,
            'comments_pagination' => $commentPagination,
            'comments_subscription_enabled' => (bool)$this->app->getConfig('comments_allow_subscribe', false),
            'comments_tree_enabled' => (bool)$this->app->getConfig('comments_tree_enabled', false),
            'comments_rating_enabled' => (bool)$this->app->getConfig('comments_rating_enabled', false),
            'comments_dynamic_loading' => (bool)$this->app->getConfig('comments_dynamic_loading', false),
            'anti_spam_question' => $antiSpamQuestion,
            'prev_post' => $prevPost,
            'next_post' => $nextPost,
            'can_quick_edit' => $this->canQuickEditPost((array)$post),
            'quick_edit_saved' => get('edited') === '1',
            'flash' => $this->getFlash(),
            'hide_sidebar' => false,
            'current_page' => 'post',
            'layout_context' => 'post',
        ]);
    }

    public function quickEditAction(): void
    {
        $isAjax = strtolower((string)($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest'
            || strpos((string)($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json') !== false;

        if (!is_post() || !$this->verifyCsrf()) {
            if ($isAjax) {
                $this->json(['success' => false, 'error' => 'Недопустимый запрос редактирования'], 403);
            }
            http_response_code(403);
            $this->flash('error', 'Недопустимый запрос редактирования');
            $this->redirect(url('/'));
        }

        $postId = (int)$this->param('id', 0);
        $post = $this->db->findOne('posts', ['id' => $postId]);
        if (!$post) {
            if ($isAjax) {
                $this->json(['success' => false, 'error' => 'Новость не найдена'], 404);
            }
            http_response_code(404);
            $this->flash('error', 'Новость не найдена');
            $this->redirect(url('/'));
        }

        if (!$this->canQuickEditPost((array)$post)) {
            if ($isAjax) {
                $this->json(['success' => false, 'error' => 'Недостаточно прав для быстрой правки'], 403);
            }
            http_response_code(403);
            $this->flash('error', 'Недостаточно прав для быстрой правки');
            $this->redirect(post_url((array)$post));
        }

        $title = trim((string)post('title', ''));
        $fullContent = trim((string)post('full_content', ''));
        $galleryJson = $this->normalizeQuickEditGalleryJson((string)post('gallery_json', (string)($post['gallery'] ?? '')));

        if ($title === '' || $fullContent === '') {
            if ($isAjax) {
                $this->json(['success' => false, 'error' => 'Заголовок и полный текст обязательны'], 422);
            }
            $this->flash('error', 'Заголовок и полный текст обязательны');
            $this->redirect(post_url((array)$post) . '?quick_edit=1#quick-edit');
        }

        $this->db->update('posts', [
            'title' => mb_substr($title, 0, 255),
            'full_content' => $fullContent,
            'gallery' => $galleryJson !== '' ? $galleryJson : null,
            'updated_at' => date('Y-m-d H:i:s'),
        ], ['id' => $postId]);

        $post['title'] = $title;
        $post['full_content'] = $fullContent;
        $post['gallery'] = $galleryJson;

        if ($isAjax) {
            $renderedContent = $this->renderQuickEditContent((array)$post);
            $this->json([
                'success' => true,
                'message' => 'Новость сохранена',
                'title' => $title,
                'content_html' => $renderedContent,
                'gallery_json' => $galleryJson,
                'post_url' => post_url((array)$post),
            ]);
        }

        $this->flash('success', 'Новость сохранена');
        $this->redirect(post_url((array)$post) . '?edited=1');
    }

    public function quickUploadAction(): void
    {
        if (!is_post() || !$this->verifyCsrf()) {
            $this->json(['success' => false, 'error' => 'Недопустимый запрос загрузки'], 403);
        }

        $postId = (int)$this->param('id', 0);
        $post = $this->db->findOne('posts', ['id' => $postId]);
        if (!$post) {
            $this->json(['success' => false, 'error' => 'Новость не найдена'], 404);
        }

        if (!$this->canQuickEditPost((array)$post)) {
            $this->json(['success' => false, 'error' => 'Недостаточно прав для загрузки'], 403);
        }

        $upload = $this->uploadQuickEditImage((array)($_FILES['media'] ?? []));
        if (empty($upload['success'])) {
            $this->json(['success' => false, 'error' => (string)($upload['error'] ?? 'Ошибка загрузки')], 422);
        }

        $token = $this->generateQuickEditImageToken();
        $path = (string)$upload['path'];

        $this->json([
            'success' => true,
            'token' => $token,
            'path' => $path,
            'url' => url($path),
            'markdown' => '[' . $token . ']',
        ]);
    }

    private function canQuickEditPost(array $post): bool
    {
        $user = $this->getCurrentUser();
        if (!empty($user) && (int)($user['group_id'] ?? 999) === 1) {
            return true;
        }

        $adminUser = is_array($_SESSION['admin_user'] ?? null) ? $_SESSION['admin_user'] : [];
        return !empty($_SESSION['admin_logged_in']) && (int)($adminUser['group_id'] ?? 999) === 1;
    }

    private function normalizeQuickEditGalleryJson(string $raw): string
    {
        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            return '';
        }

        $items = [];
        foreach ($decoded as $item) {
            if (!is_array($item)) {
                continue;
            }

            $token = trim((string)($item['token'] ?? ''));
            $path = trim((string)($item['path'] ?? ''));
            if (!\Enix\Content\EditorPlaceholderSanitizer::isSupportedToken($token)) {
                continue;
            }
            if (!preg_match('/^uploads\/posts\/[a-zA-Z0-9._-]+$/', $path)) {
                continue;
            }

            $items[$token] = [
                'token' => $token,
                'path' => $path,
            ];
            if (count($items) >= 50) {
                break;
            }
        }

        if (empty($items)) {
            return '';
        }

        return (string)json_encode(array_values($items), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    private function renderQuickEditContent(array $post): string
    {
        $content = (string)($post['full_content'] ?? '');
        $content = $this->replaceGalleryTokensInContent($content, (string)($post['gallery'] ?? ''));
        $content = $this->replaceMediaCenterTokensInContent($content);
        $content = $this->replaceMediaEmbedsInContent($content);
        $content = $this->enhanceInlineImagesInHtml($content);
        return $this->stripDuplicateContentTitle($content, (string)($post['title'] ?? ''));
    }

    private function stripDuplicateContentTitle(string $content, string $title): string
    {
        $title = trim($title);
        if ($title === '' || $content === '') {
            return $content;
        }

        $normalize = static function (string $value): string {
            $value = html_entity_decode(strip_tags($value), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $value = trim((string)preg_replace('/\s+/u', ' ', $value));
            return mb_strtolower($value, 'UTF-8');
        };

        $normalizedTitle = $normalize($title);
        return preg_replace_callback('/^\s*<h[1-3]\b[^>]*>.*?<\/h[1-3]>\s*/isu', static function (array $match) use ($normalize, $normalizedTitle): string {
            return $normalize((string)($match[0] ?? '')) === $normalizedTitle ? '' : (string)($match[0] ?? '');
        }, $content, 1) ?? $content;
    }

    private function uploadQuickEditImage(array $file): array
    {
        $allowedTypes = [
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/gif' => 'gif',
            'image/webp' => 'webp',
        ];
        $maxUploadKb = max(0, (int)$this->app->getConfig('image_upload_max_kb', 10240));
        $validated = \Enix\Security\ImageUploadService::validateImageUpload(
            $file,
            $allowedTypes,
            $maxUploadKb > 0 ? $maxUploadKb * 1024 : 0,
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

        $uploadDir = dirname(__DIR__, 2) . '/uploads/posts/';
        if (!\Enix\Security\ImageUploadService::ensureDirectory($uploadDir)) {
            return ['success' => false, 'error' => 'Не удалось создать папку загрузки'];
        }

        $filename = \Enix\Security\ImageUploadService::generateFileName('post', (string)$validated['extension']);
        $path = $uploadDir . $filename;
        if (!\Enix\Security\ImageUploadService::moveUploadedFile((string)$validated['tmp_name'], $path)) {
            return ['success' => false, 'error' => 'Ошибка перемещения файла'];
        }

        return ['success' => true, 'path' => 'uploads/posts/' . $filename];
    }

    private function generateQuickEditImageToken(): string
    {
        return 'img' . strtoupper(bin2hex(random_bytes(3)));
    }

    /**
     * Добавление комментария
     */
    public function addCommentAction(): void
    {
        $isAjax = strtolower((string)($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest'
            || strpos((string)($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json') !== false;

        if (!is_post() || !$this->verifyCsrf()) {
            if ($isAjax) {
                $this->json(['error' => 'Недопустимый запрос'], 403);
            }
            $this->flash('error', 'Недопустимый запрос');
            $this->redirect(url('/'));
        }

        $postId = (int)post('post_id');
        if ($postId <= 0) {
            $routeId = (int)$this->param('id', 0);
            if ($routeId > 0) {
                $postId = $routeId;
            } else {
                $routeSlug = (string)$this->param('slug', '');
                if ($routeSlug !== '') {
                    $postBySlug = $this->db->findOne('posts', ['slug' => $routeSlug, 'status' => 'published']);
                    $postId = (int)($postBySlug['id'] ?? 0);
                }
            }
        }

        $post = $this->db->findOne('posts', ['id' => $postId, 'status' => 'published']);
        if (!$post) {
            if ($isAjax) {
                $this->json(['error' => 'Статья не найдена'], 404);
            }
            $this->flash('error', 'Статья не найдена');
            $this->redirect(url('/'));
        }

        $returnUrl = post_url((array)$post);
        if (!$this->isCommentsOpen((array)$post)) {
            $message = 'Комментарии к этой публикации закрыты.';
            if ($isAjax) {
                $this->json(['error' => $message], 403);
            }
            $this->flash('error', $message);
            $this->redirect($returnUrl);
        }

        $ip = get_user_ip();
        $user = $this->getCurrentUser();
        
        // Проверка rate limiting для комментариев
        $rateLimiter = new \Enix\Security\RateLimitingService($this->db);
        if ($user) {
            // Для авторизованных пользователей - ограничение по user_id
            $commentCheckResult = $rateLimiter->checkCommentCreation((int)$user['id']);
            if (!$commentCheckResult['allowed']) {
                $message = 'Слишком много комментариев. Повторите попытку через ' . $commentCheckResult['reset_in'] . ' сек.';
                if ($isAjax) {
                    $this->json(['error' => $message], 429);
                }
                $this->flash('error', $message);
                $this->redirect($returnUrl);
            }
        } else {
            // Для гостей - проверка по IP адресу (простая флуд-защита)
            $floodTime = (int)$this->app->getConfig(
                'comments_flood_protection',
                $this->app->getConfig('comment_flood_time', 60)
            );
            $lastComment = $this->db->findOne('comments', ['ip_address' => $ip]);
            if ($lastComment && strtotime($lastComment['created_at']) > time() - $floodTime) {
                $message = 'Подождите перед отправкой следующего комментария';
                if ($isAjax) {
                    $this->json(['error' => $message], 429);
                }
                $this->flash('error', $message);
                $this->redirect($returnUrl);
            }
        }
        
        // Старая переменная $user для совместимости с остальным кодом
        if (!$user) {
            $user = null;
        }

        $parentId = (int)post('parent_id', 0);
        if (!$this->app->getConfig('comments_tree_enabled', false)) {
            $parentId = 0;
        }

        if ($parentId > 0) {
            $parentComment = $this->db->findOne('comments', ['id' => $parentId, 'post_id' => $postId, 'status' => 'approved']);
            if (!$parentComment) {
                $message = 'Родительский комментарий не найден.';
                if ($isAjax) {
                    $this->json(['error' => $message], 404);
                }
                $this->flash('error', $message);
                $this->redirect($returnUrl);
            }

            $depth = $this->getCommentDepth((int)$parentComment['id']);
            $maxDepth = max(1, (int)$this->app->getConfig('comments_tree_max_depth', 8));
            if ($depth >= $maxDepth) {
                $message = 'Достигнута максимальная глубина ветки комментариев.';
                if ($isAjax) {
                    $this->json(['error' => $message], 400);
                }
                $this->flash('error', $message);
                $this->redirect($returnUrl);
            }
        }

        // Валидация
        $name = trim(post('author_name', post('name', '')));
        $email = trim(post('author_email', post('email', '')));
        $content = trim(post('content', ''));

        if (!$user) {
            $antiSpamCheck = $this->validateAntiSpam('comments');
            if (!$antiSpamCheck['ok']) {
                if ($isAjax) {
                    $this->json(['error' => $antiSpamCheck['error']], 400);
                }
                $this->flash('error', $antiSpamCheck['error']);
                $this->redirect($returnUrl);
            }

            if (function_exists('should_use_turnstile') && should_use_turnstile('comments')) {
                $turnstileResponse = trim((string)post('cf-turnstile-response', ''));
                $turnstileSettings = function_exists('cloudflare_turnstile_settings') ? cloudflare_turnstile_settings() : [];
                $turnstileSecret = trim((string)($turnstileSettings['turnstile_secret_key'] ?? ''));
                if (!function_exists('verify_turnstile') || !verify_turnstile($turnstileResponse, $turnstileSecret)) {
                    $message = 'Подтвердите защиту Turnstile.';
                    if ($isAjax) {
                        $this->json(['error' => $message], 400);
                    }
                    $this->flash('error', $message);
                    $this->redirect($returnUrl);
                }
            }

            if (should_use_recaptcha('comments')) {
                $captchaResponse = trim((string)post('g-recaptcha-response', ''));
                $captchaSecret = trim((string)$this->app->getConfig('recaptcha_secret_key', ''));
                if (!verify_recaptcha($captchaResponse, $captchaSecret)) {
                    $message = 'Подтвердите, что вы не робот.';
                    if ($isAjax) {
                        $this->json(['error' => $message], 400);
                    }
                    $this->flash('error', $message);
                    $this->redirect($returnUrl);
                }
            }

            if ($name === '') {
                if ($isAjax) {
                    $this->json(['error' => 'Укажите ваше имя'], 400);
                }
                $this->flash('error', 'Укажите ваше имя');
                $this->redirect($returnUrl);
            }
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                if ($isAjax) {
                    $this->json(['error' => 'Укажите корректный email'], 400);
                }
                $this->flash('error', 'Укажите корректный email');
                $this->redirect($returnUrl);
            }
        } else {
            $minRegistrationDays = max(0, (int)$this->app->getConfig('comments_after_registration_days', 0));
            if ($minRegistrationDays > 0 && !empty($user['registered_at'])) {
                $registeredTs = strtotime((string)$user['registered_at']);
                if ($registeredTs !== false && $registeredTs > strtotime('-' . $minRegistrationDays . ' days')) {
                    $message = 'Комментирование станет доступно позже для новых аккаунтов.';
                    if ($isAjax) {
                        $this->json(['error' => $message], 403);
                    }
                    $this->flash('error', $message);
                    $this->redirect($returnUrl);
                }
            }
        }

        $minCommentLength = max(0, (int)$this->app->getConfig('comments_min_length', 10));
        if (mb_strlen($content) < $minCommentLength) {
            if ($isAjax) {
                $this->json(['error' => 'Комментарий слишком короткий'], 400);
            }
            $this->flash('error', 'Комментарий слишком короткий');
            $this->redirect($returnUrl);
        }

        $maxCommentLength = max($minCommentLength > 0 ? $minCommentLength : 1, (int)$this->app->getConfig('comments_max_length', 5000));
        if (mb_strlen($content) > $maxCommentLength) {
            if ($isAjax) {
                $this->json(['error' => 'Комментарий слишком длинный'], 400);
            }
            $this->flash('error', 'Комментарий слишком длинный');
            $this->redirect($returnUrl);
        }

        // Модерация
        $status = $this->app->getConfig('comments_moderation', false) ? 'pending' : 'approved';

        $authorName = $user ? ($user['name'] ?? $user['username']) : $name;
        $authorEmail = $user ? (string)($user['email'] ?? '') : $email;
        $commentData = [
            'post_id' => $postId,
            'user_id' => $user ? $user['id'] : null,
            'parent_id' => $parentId > 0 ? $parentId : null,
            'author_name' => $authorName,
            'author_email' => $authorEmail,
            'content' => strip_tags($content),
            'ip_address' => $ip,
            'user_agent' => (string)($_SERVER['HTTP_USER_AGENT'] ?? ''),
            'status' => $status,
            'created_at' => date('Y-m-d H:i:s')
        ];

        $commentResult = $this->insertOrMergeComment($commentData, $user ? (int)$user['id'] : null);
        $commentId = (int)($commentResult['id'] ?? 0);

        if ($status === 'approved' && empty($commentResult['merged'])) {
            $this->db->query(
                "UPDATE {posts} SET comments_count = comments_count + 1 WHERE id = ?",
                [$postId]
            );
        }

        if (!empty($this->app->getConfig('comments_allow_subscribe')) && !empty(post('subscribe_to_replies'))) {
            $this->saveCommentSubscription($postId, $user ? (int)$user['id'] : null, $authorEmail);
        }

        if (!empty($this->app->getConfig('comments_email_notify_admin'))) {
            $this->notifyAdminAboutComment((array)$post, (string)$authorName, (string)$authorEmail, $status);
        }
        if ($this->app->getConfig('security_full_audit', true) && function_exists('security_log_action')) {
            \security_log_action('comment_created', [
                'comment_id' => $commentId,
                'post_id' => $postId,
                'status' => $status,
                'parent_id' => $parentId > 0 ? $parentId : null,
                'user_id' => $user ? (int)$user['id'] : null,
                'ip' => $ip,
                'merged' => !empty($commentResult['merged']),
            ]);
        }

        if ($status === 'approved') {
            $this->notifyCommentSubscribers((array)$post, $commentId, (string)$authorEmail, (string)$authorName);
            $message = 'Комментарий добавлен';
        } else {
            $message = 'Комментарий отправлен на модерацию';
        }

        if ($isAjax) {
            $this->json(['success' => true, 'message' => $message]);
        }

        $this->flash('success', $message);
        $this->redirect($returnUrl);
    }

    public function commentsAction(): void
    {
        $post = $this->resolvePost();
        if (!$post) {
            $this->json(['success' => false, 'error' => 'Публикация не найдена'], 404);
        }

        $page = max(1, (int)get('comments_page', 1));
        $pagination = null;
        $comments = $this->loadCommentsForPost((array)$post, $pagination, $page);

        $this->json([
            'success' => true,
            'comments' => $comments,
            'pagination' => $pagination,
            'comments_open' => $this->isCommentsOpen((array)$post),
            'rating_enabled' => (bool)$this->app->getConfig('comments_rating_enabled', false),
        ]);
    }

    public function rateCommentAction(): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST' || !$this->verifyCsrf()) {
            $this->json(['success' => false, 'error' => 'Недопустимый запрос'], 403);
        }

        $payload = json_decode((string)file_get_contents('php://input'), true);
        if (!is_array($payload)) {
            $payload = $_POST;
        }

        $commentId = max(1, (int)($payload['comment_id'] ?? 0));
        $vote = (int)($payload['vote'] ?? 0);
        if (!in_array($vote, [-1, 1], true) || $commentId <= 0) {
            $this->json(['success' => false, 'error' => 'Некорректные данные'], 400);
        }

        $ratingType = strtolower((string)$this->app->getConfig('comments_rating_type', 'likes_dislikes'));
        if ($ratingType === 'likes' && $vote < 0) {
            $this->json(['success' => false, 'error' => 'Для комментариев включён только положительный рейтинг'], 400);
        }

        $comment = $this->db->findOne('comments', ['id' => $commentId, 'status' => 'approved']);
        if (!$comment) {
            $this->json(['success' => false, 'error' => 'Комментарий не найден'], 404);
        }

        $this->ensureCommentVotesSchema();

        $user = $this->getCurrentUser();
        $userId = $user ? (int)$user['id'] : 0;
        $ip = get_user_ip();
        $existing = $this->findExistingCommentVote($commentId, $userId, $ip);
        if ($existing) {
            $previous = (int)($existing['vote'] ?? 0);
            if ($previous === $vote) {
                $this->json(['success' => true, 'rating' => (int)($comment['rating'] ?? 0), 'message' => 'Голос уже учтён']);
            }

            $this->db->update('comment_votes', ['vote' => $vote], ['id' => (int)$existing['id']]);
            $delta = $vote - $previous;
        } else {
            $this->db->insert('comment_votes', [
                'comment_id' => $commentId,
                'user_id' => $userId > 0 ? $userId : null,
                'ip_address' => $ip,
                'vote' => $vote,
                'created_at' => date('Y-m-d H:i:s'),
            ]);
            $delta = $vote;
        }

        $newRating = (int)($comment['rating'] ?? 0) + $delta;
        $this->db->update('comments', ['rating' => $newRating], ['id' => $commentId]);
        if ($this->app->getConfig('security_full_audit', true) && function_exists('security_log_action')) {
            \security_log_action('comment_vote', [
                'comment_id' => $commentId,
                'post_id' => (int)($comment['post_id'] ?? 0),
                'vote' => $vote,
                'rating' => $newRating,
                'user_id' => $userId > 0 ? $userId : null,
                'ip' => $ip,
            ]);
        }

        $this->json(['success' => true, 'rating' => $newRating, 'message' => 'Голос учтён']);
    }

    private function resolvePost(): ?array
    {
        $post = $this->param('post');
        if ($post) {
            return is_array($post) ? $post : null;
        }

        $type = strtolower((string)$this->param('content_type', ''));
        if (!in_array($type, ['post', 'page'], true)) {
            $type = '';
        }

        $id = (int)$this->param('id', 0);
        if ($id > 0) {
            $conditions = ['id' => $id, 'status' => 'published'];
            if ($type !== '') {
                $conditions['content_type'] = $type;
            }
            return $this->db->findOne('posts', $conditions);
        }

        $slug = (string)$this->param('slug', '');
        if ($slug !== '') {
            $conditions = ['slug' => $slug, 'status' => 'published'];
            if ($type !== '') {
                $conditions['content_type'] = $type;
            }
            return $this->db->findOne('posts', $conditions);
        }

        return null;
    }

    private function shouldRedirectToCanonicalPost(array $post): bool
    {
        if (!$this->app->getConfig('seo_fix_broken_urls', false)) {
            return false;
        }

        $expected = parse_url(post_url($post), PHP_URL_PATH);
        $current = parse_url((string)($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);
        if (!is_string($expected) || !is_string($current)) {
            return false;
        }

        $basePath = str_replace('\\', '/', dirname((string)($_SERVER['SCRIPT_NAME'] ?? '/')));
        $basePath = ($basePath === '.' || $basePath === '/') ? '' : rtrim($basePath, '/');
        if ($basePath !== '' && str_starts_with($current, $basePath)) {
            $current = substr($current, strlen($basePath));
        }

        return rtrim($expected, '/') !== rtrim('/' . ltrim($current, '/'), '/');
    }

    private function isCommentsOpen(array $post): bool
    {
        if (empty($post['allow_comments']) || !$this->app->getConfig('comments_enabled', true)) {
            return false;
        }

        $autoCloseDays = max(0, (int)$this->app->getConfig('comments_auto_close_days', 0));
        if ($autoCloseDays <= 0) {
            return true;
        }

        $baseDate = (string)($post['published_at'] ?? $post['created_at'] ?? '');
        $timestamp = strtotime($baseDate);
        if ($timestamp === false) {
            return true;
        }

        return $timestamp >= strtotime('-' . $autoCloseDays . ' days');
    }

    private function buildCommentsTree(array $comments, int $page, int $perPage, int $maxDepth, ?array &$pagination = null): array
    {
        $byParent = [];
        foreach ($comments as $comment) {
            $parentId = (int)($comment['parent_id'] ?? 0);
            $byParent[$parentId][] = $comment;
        }

        $rootComments = $byParent[0] ?? $byParent['0'] ?? [];
        $totalRoots = count($rootComments);
        $totalPages = max(1, (int)ceil($totalRoots / max(1, $perPage)));
        $page = min(max(1, $page), $totalPages);
        $offset = ($page - 1) * $perPage;
        $visibleRoots = array_slice($rootComments, $offset, $perPage);

        $pagination = [
            'current' => $page,
            'total_pages' => $totalPages,
            'has_prev' => $page > 1,
            'has_next' => $page < $totalPages,
        ];

        $attach = function (array $nodes, int $depth) use (&$attach, $byParent, $maxDepth): array {
            foreach ($nodes as &$node) {
                $node['depth'] = $depth;
                $children = $byParent[(int)($node['id'] ?? 0)] ?? [];
                $node['children'] = $depth < $maxDepth ? $attach($children, $depth + 1) : [];
            }
            unset($node);
            return $nodes;
        };

        return $attach($visibleRoots, 1);
    }

    private function formatCommentContent(string $content): string
    {
        $html = nl2br(htmlspecialchars($content, ENT_QUOTES, 'UTF-8'));
        $html = preg_replace_callback('/(https?:\/\/[^\s<]+)/iu', function (array $matches): string {
            $url = trim((string)$matches[1]);
            $safeUrl = htmlspecialchars($url, ENT_QUOTES, 'UTF-8');
            $rel = 'ugc noopener';
            if ($this->app->getConfig('comments_noindex_links', false)) {
                $rel = 'nofollow ugc noopener';
            }
            return '<a href="' . $safeUrl . '" rel="' . $rel . '" target="_blank">' . $safeUrl . '</a>';
        }, $html) ?? $html;

        return $html;
    }

    private function formatCommentDate(string $date): string
    {
        $format = trim((string)$this->app->getConfig('comments_date_format', 'd.m.Y H:i'));
        if ($format === '') {
            $format = 'd.m.Y H:i';
        }

        $timestamp = strtotime($date);
        return $timestamp !== false ? date($format, $timestamp) : $date;
    }

    private function getCommentDepth(int $commentId): int
    {
        $depth = 1;
        $currentId = $commentId;

        while ($currentId > 0) {
            $current = $this->db->findOne('comments', ['id' => $currentId]);
            if (!$current || empty($current['parent_id'])) {
                break;
            }
            $currentId = (int)$current['parent_id'];
            $depth++;
            if ($depth > 50) {
                break;
            }
        }

        return $depth;
    }

    private function insertOrMergeComment(array $commentData, ?int $userId): array
    {
        $this->ensureCommentSubscriptionSchema();
        $mergeEnabled = (bool)$this->app->getConfig('comments_merge_enabled', false);
        if (!$mergeEnabled) {
            return ['id' => $this->db->insert('comments', $commentData), 'merged' => false];
        }

        $latest = $this->db->findAll('comments', [
            'post_id' => $commentData['post_id'],
            'status' => $commentData['status'],
        ], [
            'order' => 'created_at DESC',
            'limit' => 10
        ]);

        foreach ($latest as $candidate) {
            $sameParent = (int)($candidate['parent_id'] ?? 0) === (int)($commentData['parent_id'] ?? 0);
            $sameUser = $userId !== null
                ? (int)($candidate['user_id'] ?? 0) === $userId
                : trim((string)($candidate['author_email'] ?? '')) === trim((string)($commentData['author_email'] ?? ''));
            $recent = !empty($candidate['created_at']) && strtotime((string)$candidate['created_at']) >= strtotime('-15 minutes');

            if ($sameParent && $sameUser && $recent) {
                $mergedContent = trim((string)($candidate['content'] ?? '')) . "\n\n" . trim((string)($commentData['content'] ?? ''));
                $this->db->update('comments', [
                    'content' => $mergedContent,
                    'created_at' => $commentData['created_at'],
                ], ['id' => (int)$candidate['id']]);
                return ['id' => (int)$candidate['id'], 'merged' => true];
            }
        }

        return ['id' => $this->db->insert('comments', $commentData), 'merged' => false];
    }

    private function saveCommentSubscription(int $postId, ?int $userId, string $email): void
    {
        $email = trim($email);
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return;
        }

        $this->ensureCommentSubscriptionSchema();
        $existing = $this->db->findOne('comment_subscriptions', ['post_id' => $postId, 'email' => $email]);
        if ($existing) {
            if ((int)($existing['status'] ?? 0) !== 1) {
                $this->db->update('comment_subscriptions', ['status' => 1], ['id' => (int)$existing['id']]);
            }
            return;
        }

        $this->db->insert('comment_subscriptions', [
            'post_id' => $postId,
            'user_id' => $userId,
            'email' => $email,
            'hash' => hash('sha256', $postId . '|' . $email . '|' . microtime(true)),
            'status' => 1,
            'created_at' => date('Y-m-d H:i:s'),
        ]);
    }

    private function notifyAdminAboutComment(array $post, string $authorName, string $authorEmail, string $status): void
    {
        $adminEmail = trim((string)$this->app->getConfig('admin_email', ''));
        if ($adminEmail === '' || !filter_var($adminEmail, FILTER_VALIDATE_EMAIL)) {
            return;
        }

        $mail = $this->app->getService('mail');
        if (!is_object($mail) || !method_exists($mail, 'send')) {
            return;
        }

        $body = "Новый комментарий к публикации: " . (string)($post['title'] ?? '') . "\n\n";
        $body .= "Автор: {$authorName}\n";
        $body .= "Email: {$authorEmail}\n";
        $body .= "Статус: {$status}\n";
        $body .= "Ссылка: " . post_url($post) . "\n";

        $mail->send([
            'to' => $adminEmail,
            'subject' => 'Новый комментарий на сайте',
            'body' => $body,
            'is_html' => false,
        ]);
    }

    private function notifyCommentSubscribers(array $post, int $commentId, string $authorEmail, string $authorName): void
    {
        if ($commentId <= 0) {
            return;
        }

        $mail = $this->app->getService('mail');
        if (!is_object($mail) || !method_exists($mail, 'send')) {
            return;
        }

        $subscriptions = $this->db->findAll('comment_subscriptions', ['post_id' => (int)$post['id'], 'status' => 1]);
        foreach ($subscriptions as $subscription) {
            $to = trim((string)($subscription['email'] ?? ''));
            if ($to === '' || !filter_var($to, FILTER_VALIDATE_EMAIL) || strcasecmp($to, $authorEmail) === 0) {
                continue;
            }

            $mail->send([
                'to' => $to,
                'subject' => 'Новый комментарий: ' . (string)($post['title'] ?? 'Публикация'),
                'body' => "Пользователь {$authorName} оставил новый комментарий.\n\nПерейти: " . post_url($post) . "#comment-" . $commentId,
                'is_html' => false,
            ]);
        }
    }

    private function ensureCommentSubscriptionSchema(): void
    {
        try {
            $this->db->query("CREATE TABLE IF NOT EXISTS {comment_subscriptions} (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, post_id INT UNSIGNED NOT NULL, user_id INT UNSIGNED NULL, email VARCHAR(255) NOT NULL, hash VARCHAR(64) NOT NULL, status TINYINT(1) DEFAULT 1, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, INDEX idx_post (post_id), INDEX idx_email (email)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        } catch (\Throwable $e) {
        }
    }

    private function findAdjacentPosts(array $post): array
    {
        $postId = (int)($post['id'] ?? 0);
        if ($postId <= 0) {
            return [null, null];
        }

        $conditions = ['status' => 'published'];
        $contentType = trim((string)($post['content_type'] ?? ''));
        if ($contentType !== '') {
            $conditions['content_type'] = $contentType;
        }

        $rows = $this->db->findAll('posts', $conditions, ['order' => 'id ASC']);
        $prev = null;
        $next = null;
        foreach ($rows as $row) {
            $rowId = (int)($row['id'] ?? 0);
            if ($rowId < $postId) {
                $prev = $row;
                continue;
            }
            if ($rowId > $postId) {
                $next = $row;
                break;
            }
        }

        return [$prev, $next];
    }

    private function loadCommentsForPost(array $post, ?array &$pagination = null, int $page = 1): array
    {
        $commentsOrder = strtolower((string)$this->app->getConfig('comments_sort_order', $this->app->getConfig('comments_order', 'asc')));
        $commentsOrder = $commentsOrder === 'desc' ? 'DESC' : 'ASC';
        $commentsPerPage = max(1, (int)$this->app->getConfig('comments_per_page', 30));
        $allComments = $this->db->findAll('comments', [
            'post_id' => $post['id'],
            'status' => 'approved'
        ], [
            'order' => 'created_at ' . $commentsOrder
        ]);

        foreach ($allComments as &$comment) {
            if (!empty($comment['user_id'])) {
                $comment['user'] = $this->db->findOne('users', ['id' => $comment['user_id']]);
            }
            $comment['author_name'] = $comment['author_name'] ?? ($comment['name'] ?? ($comment['user']['name'] ?? 'Гость'));
            $comment['author_email'] = $comment['author_email'] ?? ($comment['email'] ?? '');
            $comment['content_html'] = $this->formatCommentContent((string)($comment['content'] ?? ''));
            $comment['created_label'] = $this->formatCommentDate((string)($comment['created_at'] ?? ''));
            $comment['rating'] = (int)($comment['rating'] ?? 0);
        }
        unset($comment);

        if ($this->app->getConfig('comments_tree_enabled', false)) {
            $maxDepth = max(1, (int)$this->app->getConfig('comments_tree_max_depth', 8));
            return $this->buildCommentsTree($allComments, $page, $commentsPerPage, $maxDepth, $pagination);
        }

        $totalComments = count($allComments);
        $totalPages = max(1, (int)ceil($totalComments / $commentsPerPage));
        $offset = ($page - 1) * $commentsPerPage;
        $pagination = [
            'current' => $page,
            'total_pages' => $totalPages,
            'has_prev' => $page > 1,
            'has_next' => $page < $totalPages,
        ];

        return array_slice($allComments, $offset, $commentsPerPage);
    }

    private function ensureCommentVotesSchema(): void
    {
        try {
            $this->db->query("CREATE TABLE IF NOT EXISTS {comment_votes} (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, comment_id INT UNSIGNED NOT NULL, user_id INT UNSIGNED NULL, ip_address VARCHAR(45) NOT NULL, vote TINYINT NOT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, INDEX idx_comment (comment_id), INDEX idx_user (user_id), UNIQUE KEY idx_comment_ip (comment_id, ip_address), UNIQUE KEY idx_comment_user (comment_id, user_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        } catch (\Throwable $e) {
            // ignore
        }
    }

    private function findExistingCommentVote(int $commentId, int $userId, string $ip): ?array
    {
        if ($userId > 0) {
            $row = $this->db->findOne('comment_votes', ['comment_id' => $commentId, 'user_id' => $userId]);
            if ($row) {
                return $row;
            }
        }

        return $this->db->findOne('comment_votes', ['comment_id' => $commentId, 'ip_address' => $ip]);
    }

    private function getAntiSpamQuestion(string $scope): ?array
    {
        $service = $this->app->getService('anti_spam');
        if (!($service instanceof \Enix\Services\AntiSpamService)) {
            return null;
        }

        return $service->getQuestionForScope($scope);
    }

    private function validateAntiSpam(string $scope): array
    {
        $service = $this->app->getService('anti_spam');
        if (!($service instanceof \Enix\Services\AntiSpamService)) {
            return ['ok' => true, 'error' => ''];
        }

        return $service->validateAnswer(
            $scope,
            (int)post('anti_spam_question_id', 0),
            trim((string)post('anti_spam_answer', ''))
        );
    }

    private function replaceGalleryTokensInContent(string $content, string $galleryRaw): string
    {
        if ($content === '') {
            return '';
        }

        $decoded = $galleryRaw !== '' ? json_decode($galleryRaw, true) : [];
        $decoded = is_array($decoded) ? $decoded : [];
        $map = [];
        $lazy = !empty($this->app->getConfig('image_lazy_load')) ? ' loading="lazy"' : '';
        $align = trim((string)$this->app->getConfig('image_default_align', 'center'));
        $zoomClass = trim((string)$this->app->getConfig('image_zoom_style', ''));
        $galleryMode = !empty($this->app->getConfig('image_gallery_mode'));
        $classAttr = 'post-inline-image';
        if ($align !== '') {
            $classAttr .= ' align-' . preg_replace('/[^a-z0-9_-]/i', '', $align);
        }
        if ($zoomClass !== '') {
            $classAttr .= ' zoom-' . preg_replace('/[^a-z0-9_-]/i', '', $zoomClass);
        }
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
            $imageUrl = url($path);
            $safeUrl = htmlspecialchars($imageUrl, ENT_QUOTES, 'UTF-8');
            $imageHtml = '<img src="' . $safeUrl . '" alt="" class="' . htmlspecialchars($classAttr, ENT_QUOTES, 'UTF-8') . '" data-gallery-bound="1"' . $lazy . ' style="max-width:100%;height:auto;border-radius:8px;">';
            if ($galleryMode) {
                $imageHtml = '<a href="' . $safeUrl . '" class="post-inline-image-link" data-gallery="post-gallery" target="_blank" rel="noopener">' . $imageHtml . '</a>';
            }
            $map['[' . $token . ']'] = $imageHtml;
        }

        if (!empty($map)) {
            $content = strtr($content, $map);
        }

        // Unknown or orphaned tokens must disappear instead of leaking as text.
        return \Enix\Content\EditorPlaceholderSanitizer::strip($content);
    }

    private function enhanceInlineImagesInHtml(string $content): string
    {
        if ($content === '' || stripos($content, '<img') === false) {
            return $content;
        }

        $lazyEnabled = !empty($this->app->getConfig('image_lazy_load'));
        $galleryMode = !empty($this->app->getConfig('image_gallery_mode'));
        $align = trim((string)$this->app->getConfig('image_default_align', 'center'));
        $zoomClass = trim((string)$this->app->getConfig('image_zoom_style', ''));
        $remoteMaxWidth = max(0, (int)$this->app->getConfig('image_remote_max_width', 0));

        return preg_replace_callback('/<img\b[^>]*>/iu', function (array $matches) use ($lazyEnabled, $galleryMode, $align, $zoomClass, $remoteMaxWidth): string {
            $imgTag = (string)($matches[0] ?? '');
            $src = '';
            if (preg_match('/\bsrc\s*=\s*([\"\'])(.*?)\1/iu', $imgTag, $srcMatch)) {
                $src = trim((string)($srcMatch[2] ?? ''));
            }
            if ($src !== '' && !preg_match('#^(https?:)?//#i', $src) && !str_starts_with($src, '/') && preg_match('#^uploads/#i', $src)) {
                $normalizedSrc = url($src);
                $imgTag = preg_replace('/\bsrc\s*=\s*([\"\'])(.*?)\1/iu', 'src="' . htmlspecialchars($normalizedSrc, ENT_QUOTES, 'UTF-8') . '"', $imgTag, 1) ?? $imgTag;
                $src = $normalizedSrc;
            }

            $classes = [];
            if (preg_match('/\bclass\s*=\s*([\"\'])(.*?)\1/iu', $imgTag, $classMatch)) {
                $classes = preg_split('/\s+/u', trim((string)($classMatch[2] ?? '')), -1, PREG_SPLIT_NO_EMPTY) ?: [];
            }
            if (!in_array('post-inline-image', $classes, true)) {
                $classes[] = 'post-inline-image';
            }
            if ($align !== '') {
                $classes[] = 'align-' . preg_replace('/[^a-z0-9_-]/i', '', $align);
            }
            if ($zoomClass !== '') {
                $classes[] = 'zoom-' . preg_replace('/[^a-z0-9_-]/i', '', $zoomClass);
            }
            $classes = array_values(array_unique(array_filter($classes)));
            $classAttr = 'class="' . htmlspecialchars(implode(' ', $classes), ENT_QUOTES, 'UTF-8') . '"';
            if (preg_match('/\bclass\s*=\s*([\"\'])(.*?)\1/iu', $imgTag)) {
                $imgTag = preg_replace('/\bclass\s*=\s*([\"\'])(.*?)\1/iu', $classAttr, $imgTag, 1) ?? $imgTag;
            } else {
                $imgTag = rtrim(substr($imgTag, 0, -1)) . ' ' . $classAttr . '>';
            }

            if ($lazyEnabled && stripos($imgTag, ' loading=') === false) {
                $imgTag = rtrim(substr($imgTag, 0, -1)) . ' loading="lazy">';
            }

            $styleAppend = 'max-width:100%;height:auto;border-radius:8px;';
            if ($remoteMaxWidth > 0 && preg_match('#^https?://#i', $src)) {
                $styleAppend .= 'width:min(100%,' . $remoteMaxWidth . 'px);';
            }
            if (preg_match('/\bstyle\s*=\s*([\"\'])(.*?)\1/iu', $imgTag, $styleMatch)) {
                $styleValue = trim((string)($styleMatch[2] ?? ''));
                if ($styleValue !== '' && !str_ends_with($styleValue, ';')) {
                    $styleValue .= ';';
                }
                $styleValue .= $styleAppend;
                $imgTag = preg_replace('/\bstyle\s*=\s*([\"\'])(.*?)\1/iu', 'style="' . htmlspecialchars($styleValue, ENT_QUOTES, 'UTF-8') . '"', $imgTag, 1) ?? $imgTag;
            } else {
                $imgTag = rtrim(substr($imgTag, 0, -1)) . ' style="' . htmlspecialchars($styleAppend, ENT_QUOTES, 'UTF-8') . '">';
            }

            if (!$galleryMode || $src === '' || stripos($imgTag, 'data-gallery=') !== false || stripos($imgTag, 'data-gallery-bound=') !== false) {
                return $imgTag;
            }

            return '<a href="' . htmlspecialchars($src, ENT_QUOTES, 'UTF-8') . '" class="post-inline-image-link" data-gallery="post-gallery" target="_blank" rel="noopener">' . $imgTag . '</a>';
        }, $content) ?? $content;
    }



    private function replaceMediaCenterTokensInContent(string $content): string
    {
        return \Enix\Content\MediaCenterTokenRenderer::render($content);
    }

    /** @return array{relative:string,url:string,label:string}|null */
    private function findMediaCenterItemById(string $mediaId): ?array
    {
        $mediaId = strtolower(trim($mediaId));
        if (!preg_match('/^id_[a-z0-9_-]{1,128}$/', $mediaId)) {
            return null;
        }

        $root = defined('ROOT_DIR') ? ROOT_DIR : dirname(__DIR__, 2);
        $uploads = rtrim($root, '/\\') . '/uploads';
        $uploadsReal = realpath($uploads);
        if (!$uploadsReal || !is_dir($uploadsReal)) {
            return null;
        }

        try {
            $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($uploadsReal, \FilesystemIterator::SKIP_DOTS));
        } catch (\Throwable $e) {
            return null;
        }

        $dangerous = ['php','phtml','phar','cgi','pl','py','sh','bash','cmd','bat','exe','com','js','html','htm'];
        $uploadsRealSlash = str_replace('\\', '/', $uploadsReal);
        foreach ($iterator as $fileInfo) {
            if (!$fileInfo instanceof \SplFileInfo || !$fileInfo->isFile()) {
                continue;
            }

            $filename = $fileInfo->getFilename();
            if ($filename === '' || str_starts_with($filename, '.')) {
                continue;
            }

            $full = str_replace('\\', '/', $fileInfo->getPathname());
            $relative = ltrim(substr($full, strlen($uploadsRealSlash) + 1), '/');
            if ($relative === '' || str_starts_with($relative, '.') || str_starts_with($relative, 'avatars/') || str_starts_with($relative, '.media_trash/') || str_starts_with($relative, 'media/_variants/')) {
                continue;
            }

            $ext = strtolower((string)$fileInfo->getExtension());
            if (in_array($ext, $dangerous, true)) {
                continue;
            }

            $candidateIds = [
                $this->mediaCenterIdForRelative($relative),
                $this->mediaCenterIdForRelative('uploads/' . ltrim($relative, '/')),
                $this->mediaCenterIdForRelative('/uploads/' . ltrim($relative, '/')),
            ];
            if (!in_array($mediaId, array_unique($candidateIds), true)) {
                continue;
            }

            return [
                'relative' => $relative,
                'url' => url('uploads/' . $relative),
                'label' => $this->mediaCenterDisplayName($relative, $filename),
            ];
        }

        return null;
    }

    private function mediaCenterIdForRelative(string $relative): string
    {
        $relative = str_replace('\\', '/', trim($relative));
        $digits = preg_replace('/\D+/', '', sprintf('%u', crc32($relative))) ?: '0';
        return 'id_' . substr(str_pad($digits, 5, '0', STR_PAD_LEFT), -5);
    }

    private function mediaCenterDisplayName(string $relative, string $fallbackName): string
    {
        $ext = strtolower((string)pathinfo($fallbackName ?: $relative, PATHINFO_EXTENSION));
        if ($ext === '' || !preg_match('/^[a-z0-9]{1,8}$/', $ext)) {
            $ext = 'bin';
        }
        return 'media_' . $this->mediaCenterIdForRelative($relative) . '.' . $ext;
    }

    private function replaceMediaEmbedsInContent(string $content): string
    {
        if ($content === '') {
            return $content;
        }

        $settings = (array)$this->app->getConfig('media_players', []);
        $autoplay = !empty($settings['autoplay']) ? '1' : '0';
        $mute = !empty($settings['mute']) ? '1' : '0';
        $loop = !empty($settings['loop']) ? '1' : '0';
        $controls = !array_key_exists('controls', $settings) || !empty($settings['controls']);
        $lazy = !array_key_exists('lazy_load', $settings) || !empty($settings['lazy_load']) ? 'lazy' : 'eager';
        $preload = trim((string)($settings['preload'] ?? 'metadata'));
        if (!in_array($preload, ['none', 'metadata', 'auto'], true)) {
            $preload = 'metadata';
        }
        $renderModeSetting = (string)($settings['render_mode'] ?? 'replace_link');
        $renderMode = in_array($renderModeSetting, ['replace_link', 'append_player'], true)
            ? $renderModeSetting
            : 'replace_link';
        $iframeMinHeight = max(240, min(1080, (int)($settings['iframe_min_height'] ?? 420)));
        $iframeMaxWidth = max(320, min(2560, (int)($settings['iframe_max_width'] ?? 1280)));
        $iframeRadius = max(0, min(48, (int)($settings['iframe_radius'] ?? 12)));
        $aspectRatioSetting = (string)($settings['aspect_ratio'] ?? '16:9');
        $aspectRatio = in_array($aspectRatioSetting, ['16:9', '4:3', '21:9', '1:1'], true)
            ? $aspectRatioSetting
            : '16:9';
        $audioDownload = empty($settings['audio_download']) ? ' controlslist="nodownload"' : '';
        $embedShadow = !array_key_exists('embed_shadow', $settings) || !empty($settings['embed_shadow']);
        $captionEnabled = !empty($settings['caption_enabled']);
        $showSourceLink = !empty($settings['show_source_link']);
        $sourceLinkTarget = (($settings['source_link_target'] ?? 'new_tab') === 'same_tab') ? '_self' : '_blank';
        $sourceLinkRel = $sourceLinkTarget === '_blank' ? 'noopener' : '';
        $allowedHosts = $this->normalizeAllowedMediaHosts((string)($settings['allowed_hosts'] ?? 'youtube.com,youtu.be,vimeo.com'));
        $youtubeHost = !empty($settings['youtube_nocookie']) ? 'https://www.youtube-nocookie.com/embed/' : 'https://www.youtube.com/embed/';
        $wrapperStyle = 'max-width:' . $iframeMaxWidth . 'px;padding:14px;margin:18px 0;border:1px solid #e2e8f0;border-radius:' . ($iframeRadius + 4) . 'px;background:#fff;';
        if ($embedShadow) {
            $wrapperStyle .= 'box-shadow:0 18px 45px rgba(15,23,42,.12);';
        }
        $frameStyle = 'width:100%;aspect-ratio:' . $aspectRatio . ';min-height:' . $iframeMinHeight . 'px;border:0;border-radius:' . $iframeRadius . 'px;';

        if (!empty($settings['youtube_enabled'])) {
            $content = preg_replace_callback('/https?:\/\/(?:www\.)?(?:youtube\.com\/watch\?v=|youtu\.be\/)([A-Za-z0-9_-]{6,})[^\s\"\']*/i', function (array $matches) use ($youtubeHost, $autoplay, $mute, $loop, $lazy, $controls, $renderMode, $allowedHosts, $wrapperStyle, $frameStyle, $captionEnabled, $showSourceLink, $sourceLinkTarget, $sourceLinkRel): string {
                if (!$this->isAllowedMediaUrl((string)$matches[0], $allowedHosts)) {
                    return (string)$matches[0];
                }
                $id = htmlspecialchars((string)$matches[1], ENT_QUOTES, 'UTF-8');
                $src = $youtubeHost . $id . '?rel=0&autoplay=' . $autoplay . '&mute=' . $mute . '&loop=' . $loop . '&controls=' . ($controls ? '1' : '0');
                if ($loop === '1') {
                    $src .= '&playlist=' . $id;
                }
                $sourceUrl = htmlspecialchars((string)$matches[0], ENT_QUOTES, 'UTF-8');
                $embed = '<div class="post-media-embed post-media-video" style="' . $wrapperStyle . '"><iframe src="' . $src . '" loading="' . $lazy . '" allowfullscreen style="' . $frameStyle . '"></iframe>';
                if ($captionEnabled) {
                    $embed .= '<div class="post-media-caption" style="margin-top:10px;color:#475569;font-size:13px;">Видео-источник встроен автоматически.</div>';
                }
                if ($showSourceLink) {
                    $embed .= '<div class="post-media-source" style="margin-top:8px;"><a href="' . $sourceUrl . '" target="' . $sourceLinkTarget . '" rel="' . $sourceLinkRel . '" style="color:#2563eb;">Открыть источник</a></div>';
                }
                $embed .= '</div>';
                return $renderMode === 'append_player' ? ((string)$matches[0] . $embed) : $embed;
            }, $content) ?? $content;
        }

        if (!empty($settings['vimeo_enabled'])) {
            $content = preg_replace_callback('/https?:\/\/(?:www\.)?vimeo\.com\/(\d+)[^\s\"\']*/i', function (array $matches) use ($autoplay, $mute, $loop, $lazy, $controls, $renderMode, $allowedHosts, $wrapperStyle, $frameStyle, $captionEnabled, $showSourceLink, $sourceLinkTarget, $sourceLinkRel): string {
                if (!$this->isAllowedMediaUrl((string)$matches[0], $allowedHosts)) {
                    return (string)$matches[0];
                }
                $id = htmlspecialchars((string)$matches[1], ENT_QUOTES, 'UTF-8');
                $src = 'https://player.vimeo.com/video/' . $id . '?autoplay=' . $autoplay . '&muted=' . $mute . '&loop=' . $loop . '&title=0&byline=0&portrait=0';
                if (!$controls) {
                    $src .= '&controls=0';
                }
                $sourceUrl = htmlspecialchars((string)$matches[0], ENT_QUOTES, 'UTF-8');
                $embed = '<div class="post-media-embed post-media-video" style="' . $wrapperStyle . '"><iframe src="' . $src . '" loading="' . $lazy . '" allowfullscreen style="' . $frameStyle . '"></iframe>';
                if ($captionEnabled) {
                    $embed .= '<div class="post-media-caption" style="margin-top:10px;color:#475569;font-size:13px;">Видео-источник встроен автоматически.</div>';
                }
                if ($showSourceLink) {
                    $embed .= '<div class="post-media-source" style="margin-top:8px;"><a href="' . $sourceUrl . '" target="' . $sourceLinkTarget . '" rel="' . $sourceLinkRel . '" style="color:#2563eb;">Открыть источник</a></div>';
                }
                $embed .= '</div>';
                return $renderMode === 'append_player' ? ((string)$matches[0] . $embed) : $embed;
            }, $content) ?? $content;
        }

        if (!empty($settings['audio_enabled'])) {
            $content = preg_replace_callback('/https?:\/\/[^\s\"\']+\.(mp3|ogg|wav)(\?[^\s\"\']*)?/i', function (array $matches) use ($preload, $autoplay, $loop, $controls, $audioDownload, $renderMode, $wrapperStyle, $captionEnabled, $showSourceLink, $sourceLinkTarget, $sourceLinkRel): string {
                $src = htmlspecialchars((string)$matches[0], ENT_QUOTES, 'UTF-8');
                $controlsAttr = $controls ? ' controls' : '';
                $embed = '<div class="post-media-embed post-media-audio" style="' . $wrapperStyle . '"><audio' . $controlsAttr . ' preload="' . $preload . '" ' . ($autoplay === '1' ? 'autoplay ' : '') . ($loop === '1' ? 'loop ' : '') . $audioDownload . 'style="width:100%;"><source src="' . $src . '"></audio>';
                if ($captionEnabled) {
                    $embed .= '<div class="post-media-caption" style="margin-top:10px;color:#475569;font-size:13px;">Аудио-источник встроен автоматически.</div>';
                }
                if ($showSourceLink) {
                    $embed .= '<div class="post-media-source" style="margin-top:8px;"><a href="' . $src . '" target="' . $sourceLinkTarget . '" rel="' . $sourceLinkRel . '" style="color:#2563eb;">Открыть источник</a></div>';
                }
                $embed .= '</div>';
                return $renderMode === 'append_player' ? ((string)$matches[0] . $embed) : $embed;
            }, $content) ?? $content;
        }

        return $content;
    }

    private function normalizeAllowedMediaHosts(string $raw): array
    {
        $hosts = preg_split('/[\s,]+/u', trim($raw), -1, PREG_SPLIT_NO_EMPTY);
        if (!is_array($hosts) || empty($hosts)) {
            return ['youtube.com', 'youtu.be', 'vimeo.com'];
        }

        return array_values(array_unique(array_map(static function (string $host): string {
            return ltrim(mb_strtolower(trim($host)), '.');
        }, $hosts)));
    }

    private function isAllowedMediaUrl(string $url, array $allowedHosts): bool
    {
        $host = mb_strtolower((string)parse_url($url, PHP_URL_HOST));
        if ($host === '') {
            return false;
        }

        foreach ($allowedHosts as $allowedHost) {
            $allowedHost = ltrim((string)$allowedHost, '.');
            if ($allowedHost === '') {
                continue;
            }
            if ($host === $allowedHost || str_ends_with($host, '.' . $allowedHost)) {
                return true;
            }
        }

        return false;
    }
}


