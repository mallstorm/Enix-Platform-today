<?php
/**
 * Enix Platform - контроллер профиля пользователя.
 */

namespace Enix\Controllers;

use Enix\Services\Forum\ForumSchemaService;
use Enix\Services\Marketplace\MarketplaceStorageService;

class UserController extends BaseController
{
    private bool $schemaChecked = false;

    public function profileAction(): void
    {
        $this->ensureProfileSchema();

        $current = $this->getCurrentUser();
        if (!$current) {
            $_SESSION['return_url'] = url('profile');
            $this->redirect(url('login'));
        }

        if (is_post()) {
            $this->handleProfileUpdate($current);
            return;
        }

        $current = $this->db->findOne('users', ['id' => $current['id']]) ?? $current;
        $posts = $this->db->findAll('posts', ['user_id' => $current['id']], ['order' => 'created_at DESC', 'limit' => 20]);
        $comments = $this->db->findAll('comments', ['user_id' => $current['id']], ['order' => 'created_at DESC', 'limit' => 20]);
        $forumData = $this->buildForumProfileData((int)$current['id']);
        $marketplaceData = $this->buildMarketplaceProfileData((int)$current['id']);
        $profileStats = $this->buildProfileDashboardStats($current, $posts, $comments, $forumData, $marketplaceData);

        foreach ($comments as &$comment) {
            $post = $this->db->findOne('posts', ['id' => $comment['post_id'] ?? 0]);
            $comment['post_title'] = $post['title'] ?? 'Запись';
            $comment['post_slug'] = $post['slug'] ?? '';
        }
        unset($comment);

        $this->setMeta($this->buildSeoMeta('profile', [
            'title' => '',
            'description' => '',
            'keywords' => '',
        ], [
            'username' => (string)($current['username'] ?? $current['name'] ?? ''),
        ]));

        $this->render('user', [
            'profile' => $current,
            'posts' => $posts,
            'comments' => $comments,
            'profile_stats' => $profileStats,
            'forum_profile_data' => $forumData,
            'marketplace_profile_data' => $marketplaceData,
            'flash' => $this->getFlash(),
            'allow_theme_switch' => !empty($this->app->getConfig('users_allow_theme_switch')),
            'theme_options' => $this->getThemeOptions(),
            'is_admin_user' => (int)($current['group_id'] ?? 999) <= 2,
            'is_online' => !empty($this->app->getConfig('online_status_enabled')) && !empty($current['show_online_status']) && !empty($current['last_seen_at']) && strtotime((string)$current['last_seen_at']) > (time() - 900),
            'hide_sidebar' => true,
            'skip_layout_builder' => true,
            'layout_context' => 'profile',
            'current_page' => 'profile',
        ]);
    }

    public function messagesAction(): void
    {
        $this->ensureMessagesSchema();

        $current = $this->getCurrentUser();
        if (!$current) {
            $_SESSION['return_url'] = url('messages');
            $this->redirect(url('login'));
        }

        if (is_post()) {
            if (!$this->verifyCsrf()) {
                $this->flash('error', 'Ошибка безопасности');
                $this->redirect(url('messages'));
            }

            $action = trim((string)post('message_action', 'send'));
            if ($action === 'delete') {
                $messageId = max(1, (int)post('message_id', 0));
                $message = $this->db->findOne('messages', ['id' => $messageId]);
                if ($message && ((int)($message['from_user_id'] ?? 0) === (int)$current['id'] || (int)($message['to_user_id'] ?? 0) === (int)$current['id'])) {
                    $this->db->delete('messages', ['id' => $messageId]);
                    if (!empty($this->app->getConfig('security_full_audit')) && function_exists('security_log_action')) {
                        security_log_action('private_message_deleted', [
                            'user_id' => (int)$current['id'],
                            'message_id' => $messageId,
                        ]);
                    }
                    $this->flash('success', 'Сообщение удалено');
                } else {
                    $this->flash('error', 'Сообщение не найдено');
                }
                $this->redirect(url('messages'));
            }

            $toUserId = max(1, (int)post('to_user_id', 0));
            $subject = trim((string)post('subject', ''));
            $content = trim((string)post('content', ''));
            if ($toUserId <= 0 || $content === '') {
                $this->flash('error', 'Укажите получателя и текст сообщения');
                $this->redirect(url('messages'));
            }
            if ($toUserId === (int)$current['id']) {
                $this->flash('error', 'Нельзя отправить сообщение самому себе');
                $this->redirect(url('messages'));
            }

            $recipient = $this->db->findOne('users', ['id' => $toUserId]);
            if (!$recipient) {
                $this->flash('error', 'Получатель не найден');
                $this->redirect(url('messages'));
            }

            $this->db->insert('messages', [
                'from_user_id' => (int)$current['id'],
                'to_user_id' => $toUserId,
                'subject' => $subject !== '' ? $subject : null,
                'content' => $content,
                'is_read' => 0,
                'deleted_by_sender' => 0,
                'deleted_by_recipient' => 0,
                'created_at' => date('Y-m-d H:i:s'),
            ]);

            if (!empty($this->app->getConfig('security_full_audit')) && function_exists('security_log_action')) {
                security_log_action('private_message_sent', [
                    'from_user_id' => (int)$current['id'],
                    'to_user_id' => $toUserId,
                ]);
            }

            $this->flash('success', 'Сообщение отправлено');
            $this->redirect(url('messages'));
        }

        $this->db->update('messages', ['is_read' => 1], ['to_user_id' => $current['id'], 'is_read' => 0]);
        $users = $this->db->findAll('users', [], ['order' => 'username ASC']);
        $userMap = [];
        $recipients = [];
        foreach ($users as $user) {
            $userMap[(int)$user['id']] = $user;
            if ((int)$user['id'] !== (int)$current['id'] && ($user['status'] ?? 'active') !== 'banned') {
                $recipients[] = $user;
            }
        }

        $inbox = $this->db->findAll('messages', ['to_user_id' => $current['id']], ['order' => 'created_at DESC', 'limit' => 100]);
        $sent = $this->db->findAll('messages', ['from_user_id' => $current['id']], ['order' => 'created_at DESC', 'limit' => 100]);

        $this->setMeta($this->buildSeoMeta('messages', [
            'title' => '',
            'description' => '',
            'keywords' => '',
        ]));
        $this->render('user_messages', [
            'flash' => $this->getFlash(),
            'inbox_messages' => $this->hydrateMessages($inbox, $userMap),
            'sent_messages' => $this->hydrateMessages($sent, $userMap),
            'recipients' => $recipients,
            'hide_sidebar' => true,
            'skip_layout_builder' => true,
            'layout_context' => 'profile',
            'current_page' => 'messages',
        ]);
    }

    private function buildProfileDashboardStats(array $profile, array $posts, array $comments, array $forumData, array $marketplaceData): array
    {
        return [
            'posts' => count($posts),
            'comments' => count($comments),
            'forum_topics' => (int)($forumData['stats']['topics_count'] ?? 0),
            'forum_posts' => (int)($forumData['stats']['posts_count'] ?? 0),
            'forum_reactions' => (int)($forumData['stats']['reactions_received'] ?? 0),
            'marketplace_orders' => count((array)($marketplaceData['orders'] ?? [])),
            'marketplace_favorites' => count((array)($marketplaceData['favorites'] ?? [])),
            'marketplace_author_products' => count((array)($marketplaceData['author_products'] ?? [])),
            'registered_at' => (string)($profile['created_at'] ?? $profile['registered_at'] ?? ''),
        ];
    }

    private function buildForumProfileData(int $userId): array
    {
        try {
            (new ForumSchemaService($this->db))->ensure();
        } catch (\Throwable $e) {
            return ['stats' => [], 'topics' => [], 'posts' => [], 'subscriptions' => []];
        }

        $topics = $this->db->findAll('forum_topics', ['user_id' => $userId, 'status' => 'published'], [
            'order' => 'created_at DESC, id DESC',
            'limit' => 8,
        ]);
        foreach ($topics as &$topic) {
            $section = $this->db->findOne('forum_sections', ['id' => (int)($topic['section_id'] ?? 0)]) ?: [];
            $topic['section'] = $section;
            $topic['section_slug'] = (string)($section['slug'] ?? '');
        }
        unset($topic);

        $posts = $this->db->findAll('forum_posts', ['user_id' => $userId, 'status' => 'published'], [
            'order' => 'created_at DESC, id DESC',
            'limit' => 8,
        ]);
        foreach ($posts as &$post) {
            $topic = $this->db->findOne('forum_topics', ['id' => (int)($post['topic_id'] ?? 0)]) ?: [];
            $section = $this->db->findOne('forum_sections', ['id' => (int)($post['section_id'] ?? 0)]) ?: [];
            $topic['section'] = $section;
            $topic['section_slug'] = (string)($section['slug'] ?? '');
            $post['topic'] = $topic;
        }
        unset($post);

        $subscriptions = [
            'topics' => $this->safeFindAll('forum_topic_subscriptions', ['user_id' => $userId], 'created_at DESC', 20),
            'sections' => $this->safeFindAll('forum_section_subscriptions', ['user_id' => $userId], 'created_at DESC', 20),
        ];

        return [
            'stats' => [
                'topics_count' => (int)$this->safeCount('forum_topics', ['user_id' => $userId, 'status' => 'published']),
                'posts_count' => (int)$this->safeCount('forum_posts', ['user_id' => $userId, 'status' => 'published']),
                'reactions_received' => $this->countForumReactionsReceived($userId),
                'subscriptions_count' => count($subscriptions['topics']) + count($subscriptions['sections']),
            ],
            'topics' => $topics,
            'posts' => $posts,
            'subscriptions' => $subscriptions,
        ];
    }

    private function buildMarketplaceProfileData(int $userId): array
    {
        $modules = (array)$this->app->getConfig('modules', []);
        $marketplace = (array)($modules['marketplace'] ?? []);
        if (array_key_exists('enabled', $marketplace) && empty($marketplace['enabled'])) {
            return ['enabled' => false, 'orders' => [], 'favorites' => [], 'author_products' => [], 'product_map' => []];
        }

        try {
            $storage = new MarketplaceStorageService($this->db, ROOT_DIR);
            $storage->ensureSchema();
            $products = $this->loadMarketplaceProductsForProfile();
            $productMap = [];
            foreach ($products as $product) {
                $productMap[(int)($product['id'] ?? 0)] = $product;
            }

            $favoriteIds = $storage->userFavoriteIds($userId);
            $favorites = array_values(array_filter($products, static fn(array $product): bool => in_array((int)($product['id'] ?? 0), $favoriteIds, true)));
            $authorRows = $this->safeFindAll('marketplace_authors', ['user_id' => $userId], 'id DESC', 20);
            $authorIds = array_map(static fn(array $row): int => (int)($row['id'] ?? 0), $authorRows);
            $authorProducts = array_values(array_filter($products, static fn(array $product): bool => in_array((int)($product['author_id'] ?? 0), $authorIds, true)));

            return [
                'enabled' => true,
                'orders' => $storage->userOrders($userId),
                'favorites' => $favorites,
                'author_products' => $authorProducts,
                'product_map' => $productMap,
            ];
        } catch (\Throwable $e) {
            return ['enabled' => false, 'orders' => [], 'favorites' => [], 'author_products' => [], 'product_map' => []];
        }
    }

    private function loadMarketplaceProductsForProfile(): array
    {
        $settingsFile = ROOT_DIR . '/data/marketplace_settings.php';
        $settings = is_file($settingsFile) ? (array)require $settingsFile : [];
        $legacyFile = ROOT_DIR . '/data/marketplace_products.php';
        $legacy = is_file($legacyFile) ? (array)require $legacyFile : [];
        $storage = new MarketplaceStorageService($this->db, ROOT_DIR);
        $storage->importLegacyCatalogOnce($legacy, $settings);
        return $storage->allProducts($settings);
    }

    private function countForumReactionsReceived(int $userId): int
    {
        $posts = $this->safeFindAll('forum_posts', ['user_id' => $userId, 'status' => 'published'], 'id DESC', 500);
        $total = 0;
        foreach ($posts as $post) {
            $total += $this->safeCount('forum_post_reactions', ['post_id' => (int)($post['id'] ?? 0)]);
        }

        return $total;
    }

    private function safeCount(string $table, array $conditions = []): int
    {
        try {
            return (int)$this->db->count($table, $conditions);
        } catch (\Throwable $e) {
            return 0;
        }
    }

    private function safeFindAll(string $table, array $conditions, string $order, int $limit): array
    {
        try {
            return $this->db->findAll($table, $conditions, ['order' => $order, 'limit' => $limit]);
        } catch (\Throwable $e) {
            return [];
        }
    }

    private function handleProfileUpdate(array $current): void
    {
        if (!$this->verifyCsrf()) {
            $this->flash('error', 'Ошибка безопасности');
            $this->redirect(url('profile'));
        }

        $name = trim((string)post('name', ''));
        $email = trim((string)post('email', ''));
        $bio = trim((string)post('bio', ''));
        $website = trim((string)post('website', ''));
        $birthYearRaw = trim((string)post('birth_year', ''));
        $birthYear = null;
        $allowThemeSwitch = !empty($this->app->getConfig('users_allow_theme_switch'));
        $themeOptions = $this->getThemeOptions();
        $profileVisibility = trim((string)post('profile_visibility', (string)($current['profile_visibility'] ?? 'public')));
        $emailForumNotifications = !empty($_POST['email_forum_notifications']) ? 1 : 0;
        $emailMarketplaceNotifications = !empty($_POST['email_marketplace_notifications']) ? 1 : 0;
        $showOnlineStatus = !empty($_POST['show_online_status']) ? 1 : 0;
        $preferredTheme = $allowThemeSwitch
            ? trim((string)post('preferred_theme', (string)($current['preferred_theme'] ?? '')))
            : (string)($current['preferred_theme'] ?? '');

        $errors = [];
        if ($name === '' || mb_strlen($name) < 2) {
            $errors[] = 'Имя должно содержать минимум 2 символа';
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Введите корректный email';
        }
        if ($website !== '' && !filter_var($website, FILTER_VALIDATE_URL)) {
            $errors[] = 'Сайт должен быть корректным URL';
        }
        if ($birthYearRaw !== '') {
            if (!preg_match('/^\d{4}$/', $birthYearRaw)) {
                $errors[] = 'Год рождения укажите в формате YYYY';
            } else {
                $birthYear = (int)$birthYearRaw;
                $currentYear = (int)date('Y');
                if ($birthYear < 1900 || $birthYear > $currentYear) {
                    $errors[] = 'Некорректный год рождения';
                }
            }
        }

        if ($allowThemeSwitch && $preferredTheme !== '' && !in_array($preferredTheme, $themeOptions, true)) {
            $errors[] = 'Выбран недоступный шаблон профиля';
        }
        if (!in_array($profileVisibility, ['public', 'users', 'private'], true)) {
            $errors[] = 'Выбран некорректный режим приватности профиля';
        }

        $exists = $this->db->findOne('users', ['email' => $email]);
        if ($exists && (int)$exists['id'] !== (int)$current['id']) {
            $errors[] = 'Этот email уже используется';
        }

        if (!empty($errors)) {
            foreach ($errors as $error) {
                $this->flash('error', $error);
            }
            $this->redirect(url('profile'));
        }

        $avatar = trim((string)($current['avatar'] ?? ''));
        if (!empty($_FILES['avatar']['name'])) {
            $upload = $this->uploadAvatar($_FILES['avatar']);
            if (!empty($upload['success'])) {
                $avatar = (string)$upload['path'];
            } else {
                $this->flash('error', (string)($upload['error'] ?? 'Ошибка загрузки аватара'));
                $this->redirect(url('profile'));
            }
        } elseif ($avatar === '' && !empty($current['social_avatar'])) {
            $avatar = (string)$current['social_avatar'];
        }

        $this->db->update('users', [
            'name' => $name,
            'email' => $email,
            'bio' => $bio,
            'website' => $website !== '' ? $website : null,
            'birth_year' => $birthYear,
            'avatar' => $avatar,
            'preferred_theme' => $allowThemeSwitch && $preferredTheme !== '' ? $preferredTheme : null,
            'profile_visibility' => $profileVisibility,
            'email_forum_notifications' => $emailForumNotifications,
            'email_marketplace_notifications' => $emailMarketplaceNotifications,
            'show_online_status' => $showOnlineStatus,
        ], ['id' => $current['id']]);

        if (!empty($this->app->getConfig('security_full_audit')) && function_exists('security_log_action')) {
            security_log_action('profile_updated', [
                'user_id' => (int)$current['id'],
                'email' => $email,
                'preferred_theme' => $allowThemeSwitch && $preferredTheme !== '' ? $preferredTheme : null,
            ]);
        }

        $this->clearFrontendTemplateCache();
        $this->flash('success', 'Профиль обновлён');
        $this->redirect(url('profile'));
    }

    private function clearFrontendTemplateCache(): void
    {
        $cacheDir = (defined('CACHE_DIR') ? CACHE_DIR : dirname(__DIR__, 2) . '/cache') . '/templates';
        if (!is_dir($cacheDir)) {
            return;
        }

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($cacheDir, \FilesystemIterator::SKIP_DOTS)
        );
        foreach ($iterator as $item) {
            if (!$item->isFile()) {
                continue;
            }
            $ext = strtolower(pathinfo($item->getFilename(), PATHINFO_EXTENSION));
            if (in_array($ext, ['html', 'php', 'cache'], true)) {
                @unlink($item->getPathname());
            }
        }
    }

    private function hydrateMessages(array $rows, array $userMap): array
    {
        foreach ($rows as &$row) {
            $fromId = (int)($row['from_user_id'] ?? 0);
            $toId = (int)($row['to_user_id'] ?? 0);
            $row['from_user'] = $userMap[$fromId] ?? null;
            $row['to_user'] = $userMap[$toId] ?? null;
            $row['from_name'] = (string)(($row['from_user']['name'] ?? $row['from_user']['username'] ?? 'Система'));
            $row['to_name'] = (string)(($row['to_user']['name'] ?? $row['to_user']['username'] ?? 'Пользователь'));
        }
        unset($row);

        return $rows;
    }

    private function uploadAvatar(array $file): array
    {
        $allowed = [
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/gif' => 'gif',
            'image/webp' => 'webp',
        ];

        $avatarLimitKb = (int)$this->app->getConfig('image_avatar_max_kb', 3072);
        $avatarLimitBytes = $avatarLimitKb < 0 ? 0 : $avatarLimitKb * 1024;

        $validated = \Enix\Security\ImageUploadService::validateImageUpload(
            $file,
            $allowed,
            $avatarLimitBytes,
            [
                'missing' => 'Файл аватара не найден',
                'empty' => 'Пустой файл аватара',
                'too_large' => 'Размер аватара превышает лимит',
                'invalid_type' => 'Недопустимый тип файла',
            ]
        );
        if (empty($validated['success'])) {
            return ['success' => false, 'error' => (string)($validated['error'] ?? 'Ошибка загрузки')];
        }

        $fileName = \Enix\Security\ImageUploadService::generateFileName('avatar', (string)$validated['extension']);
        $uploadDir = ROOT_DIR . '/uploads/avatars/';
        if (!\Enix\Security\ImageUploadService::ensureDirectory($uploadDir)) {
            return ['success' => false, 'error' => 'Не удалось создать директорию загрузки'];
        }

        $target = $uploadDir . $fileName;
        if (!\Enix\Security\ImageUploadService::moveUploadedFile((string)$validated['tmp_name'], $target)) {
            return ['success' => false, 'error' => 'Не удалось сохранить файл'];
        }

        return ['success' => true, 'path' => 'uploads/avatars/' . $fileName];
    }

    private function ensureProfileSchema(): void
    {
        if ($this->schemaChecked || $this->db->getType() !== 'mysql') {
            $this->schemaChecked = true;
            return;
        }

        try {
            $columns = [];
            $result = $this->db->query('SHOW COLUMNS FROM {users}');
            if (is_object($result) && method_exists($result, 'fetch_assoc')) {
                while ($row = $result->fetch_assoc()) {
                    $columns[(string)($row['Field'] ?? '')] = true;
                }
            }

            $sql = [];
            if (!isset($columns['birth_year'])) {
                $sql[] = 'ALTER TABLE {users} ADD COLUMN birth_year INT NULL';
            }
            if (!isset($columns['social_avatar'])) {
                $sql[] = 'ALTER TABLE {users} ADD COLUMN social_avatar VARCHAR(500) NULL';
            }
            if (!isset($columns['preferred_theme'])) {
                $sql[] = 'ALTER TABLE {users} ADD COLUMN preferred_theme VARCHAR(120) NULL';
            }
            if (!isset($columns['last_seen_at'])) {
                $sql[] = 'ALTER TABLE {users} ADD COLUMN last_seen_at DATETIME NULL';
            }
            if (!isset($columns['profile_visibility'])) {
                $sql[] = "ALTER TABLE {users} ADD COLUMN profile_visibility ENUM('public','users','private') NOT NULL DEFAULT 'public'";
            }
            if (!isset($columns['email_forum_notifications'])) {
                $sql[] = 'ALTER TABLE {users} ADD COLUMN email_forum_notifications TINYINT(1) NOT NULL DEFAULT 0';
            }
            if (!isset($columns['email_marketplace_notifications'])) {
                $sql[] = 'ALTER TABLE {users} ADD COLUMN email_marketplace_notifications TINYINT(1) NOT NULL DEFAULT 0';
            }
            if (!isset($columns['show_online_status'])) {
                $sql[] = 'ALTER TABLE {users} ADD COLUMN show_online_status TINYINT(1) NOT NULL DEFAULT 1';
            }

            foreach ($sql as $query) {
                $this->db->query($query);
            }
        } catch (\Throwable $e) {
            log_message('User profile schema sync error: ' . $e->getMessage(), 'error');
        } finally {
            $this->schemaChecked = true;
        }
    }

    private function ensureMessagesSchema(): void
    {
        if ($this->db->getType() !== 'mysql') {
            return;
        }

        try {
            $this->db->query(
                "CREATE TABLE IF NOT EXISTS {messages} (
                    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                    from_user_id INT UNSIGNED NOT NULL,
                    to_user_id INT UNSIGNED NOT NULL,
                    subject VARCHAR(255) DEFAULT NULL,
                    content TEXT NOT NULL,
                    is_read TINYINT(1) DEFAULT 0,
                    deleted_by_sender TINYINT(1) DEFAULT 0,
                    deleted_by_recipient TINYINT(1) DEFAULT 0,
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    INDEX idx_to (to_user_id),
                    INDEX idx_from (from_user_id)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
            );
        } catch (\Throwable $e) {
            log_message('User messages schema sync error: ' . $e->getMessage(), 'error');
        }
    }

    private function getThemeOptions(): array
    {
        $templatesDir = ROOT_DIR . '/templates';
        if (!is_dir($templatesDir)) {
            return ['default'];
        }

        $themes = [];
        foreach ((array)scandir($templatesDir) as $dir) {
            if ($dir === '.' || $dir === '..' || $dir === 'errors' || str_starts_with($dir, '_')) {
                continue;
            }

            if (is_dir($templatesDir . '/' . $dir) && is_file($templatesDir . '/' . $dir . '/layout.php')) {
                $themes[] = $dir;
            }
        }

        if (!in_array('default', $themes, true)) {
            $themes[] = 'default';
        }

        sort($themes);
        return array_values(array_unique($themes));
    }
}
