<?php
/**
 * Enix Platform - контроллер пользователей в админке
 */

class UsersController
{
    private $db;

    public function __construct($db)
    {
        $this->db = $db;
        $this->ensureSchema();
    }

    public function index($id = null): array
    {
        $page = max(1, (int)($_GET['p'] ?? 1));
        $perPage = 20;
        $filters = [
            'search' => trim((string)($_GET['search'] ?? '')),
            'group' => trim((string)($_GET['group'] ?? '')),
            'ip' => trim((string)($_GET['ip'] ?? '')),
            'status' => trim((string)($_GET['status'] ?? '')),
            'provider' => trim((string)($_GET['provider'] ?? '')),
            'activity' => trim((string)($_GET['activity'] ?? '')),
            'registered_from' => trim((string)($_GET['registered_from'] ?? '')),
            'registered_to' => trim((string)($_GET['registered_to'] ?? '')),
            'last_login_from' => trim((string)($_GET['last_login_from'] ?? '')),
            'last_login_to' => trim((string)($_GET['last_login_to'] ?? '')),
        ];

        $users = $this->getUsers($page, $perPage, $filters);
        $total = $this->countUsers($filters);

        return [
            'users' => $users,
            'groups' => $this->getGroups(),
            'providers' => $this->getProviders(),
            'pagination' => [
                'current' => $page,
                'total' => (int)ceil(max(1, $total) / $perPage),
                'per_page' => $perPage,
                'total_items' => $total
            ],
            'filters' => $filters,
            'actions' => [
                ['url' => '?page=users&action=create', 'title' => 'Добавить пользователя', 'icon' => '+', 'class' => 'btn-primary']
            ]
        ];
    }

    public function create($id = null): array
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            return $this->save();
        }

        return ['user' => [], 'groups' => $this->getGroups()];
    }

    public function edit($id = null): array
    {
        $id = (int)($id ?? ($_GET['id'] ?? 0));
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            return $this->save($id);
        }

        $user = $this->getUser($id);
        if (!$user) {
            return ['error' => 'Пользователь не найден'];
        }

        return ['user' => $user, 'groups' => $this->getGroups()];
    }

    public function delete($id = null): void
    {
        $id = (int)($id ?? ($_GET['id'] ?? 0));
        $currentId = (int)($_SESSION['admin_user']['id'] ?? ($_SESSION['user_id'] ?? 0));

        if ($id <= 0) {
            $this->redirectToUsers(['delete_error' => 'invalid']);
        }
        if ($id === $currentId) {
            $this->redirectToUsers(['error' => 'self']);
        }

        // Delete is intentionally idempotent. A double click, browser retry or
        // repeated POST after a successful deletion must not fall through to a
        // non-existent users/delete.php view.
        if ($this->getUser($id) === null) {
            $this->redirectToUsers(['deleted' => 'already']);
        }

        try {
            if ($this->deleteUser($id, $currentId)) {
                $this->redirectToUsers(['deleted' => '1']);
            }

            // The row may have been removed by a concurrent request between the
            // initial read and DELETE. Treat that as a successful idempotent result.
            if ($this->getUser($id) === null) {
                $this->redirectToUsers(['deleted' => 'already']);
            }

            $_SESSION['users_flash_error'] = 'Не удалось удалить пользователя. Запись осталась в базе; подробности сохранены в журнале.';
            $this->logUserManagementError('delete returned zero affected rows', $id);
            $this->redirectToUsers(['delete_error' => 'failed']);
        } catch (Throwable $e) {
            $_SESSION['users_flash_error'] = 'Удаление пользователя не выполнено. Проверьте журнал управления пользователями.';
            $this->logUserManagementError($e->getMessage(), $id, $e);
            $this->redirectToUsers(['delete_error' => 'exception']);
        }
    }

    public function ban($id = null): void
    {
        $id = (int)($id ?? ($_GET['id'] ?? 0));
        $user = $this->getUser($id);
        if ($user) {
            $newStatus = (($user['status'] ?? 'active') === 'banned') ? 'active' : 'banned';
            $this->db->update('users', ['status' => $newStatus], 'id', $id);
            header('Location: ?page=users&action=edit&id=' . $id . '&toggled=1');
            exit;
        }

        header('Location: ?page=users');
        exit;
    }

    public function bulk($id = null): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            header('Location: ?page=users');
            exit;
        }

        $ids = array_values(array_unique(array_filter(array_map('intval', (array)($_POST['ids'] ?? [])), static fn(int $value): bool => $value > 0)));
        if (empty($ids)) {
            header('Location: ?page=users&bulk_error=ids');
            exit;
        }

        $currentId = (int)($_SESSION['admin_user']['id'] ?? ($_SESSION['user_id'] ?? 0));
        $action = trim((string)($_POST['bulk_action'] ?? ''));
        $affected = 0;

        if ($action === 'ban' || $action === 'unban') {
            $status = ($action === 'ban') ? 'banned' : 'active';
            foreach ($ids as $userId) {
                if ($userId === $currentId) {
                    continue;
                }
                $updated = $this->db->update('users', ['status' => $status, 'updated_at' => date('Y-m-d H:i:s')], 'id', $userId);
                if ($updated > 0) {
                    $affected += $updated;
                }
            }
        } elseif ($action === 'delete') {
            foreach ($ids as $userId) {
                if ($userId === $currentId) {
                    continue;
                }
                if ($this->deleteUser($userId)) {
                    $affected++;
                }
            }
        } elseif ($action === 'change_group') {
            $groupId = max(1, (int)($_POST['bulk_group_id'] ?? 0));
            if ($groupId <= 0) {
                header('Location: ?page=users&bulk_error=group');
                exit;
            }
            foreach ($ids as $userId) {
                $updated = $this->db->update('users', ['group_id' => $groupId, 'updated_at' => date('Y-m-d H:i:s')], 'id', $userId);
                if ($updated > 0) {
                    $affected += $updated;
                }
            }
        } else {
            header('Location: ?page=users&bulk_error=action');
            exit;
        }

        header('Location: ?page=users&bulk=1&bulk_action=' . urlencode($action) . '&affected=' . $affected);
        exit;
    }

    private function save(?int $id = null): array
    {
        $data = [
            'username' => trim((string)($_POST['username'] ?? '')),
            'email' => trim((string)($_POST['email'] ?? '')),
            'name' => trim((string)($_POST['name'] ?? ($_POST['full_name'] ?? ''))),
            'group_id' => max(1, (int)($_POST['group_id'] ?? 4)),
            'bio' => trim((string)($_POST['bio'] ?? '')),
            'website' => trim((string)($_POST['website'] ?? '')),
            'status' => isset($_POST['is_banned']) ? 'banned' : (string)($_POST['status'] ?? 'active'),
            'updated_at' => date('Y-m-d H:i:s')
        ];

        if ($data['name'] === '') {
            $data['name'] = $data['username'];
        }
        if (!in_array($data['status'], ['pending', 'active', 'banned'], true)) {
            $data['status'] = 'active';
        }

        $errors = $this->validateUser($data, $id);
        if (!empty($errors)) {
            return [
                'user' => array_merge(['id' => $id], $data),
                'groups' => $this->getGroups(),
                'errors' => $errors
            ];
        }

        $password = (string)($_POST['password'] ?? '');
        if ($password !== '') {
            if ($password !== (string)($_POST['password_confirm'] ?? '')) {
                return ['user' => array_merge(['id' => $id], $data), 'groups' => $this->getGroups(), 'errors' => ['Пароли не совпадают']];
            }
            if (mb_strlen($password) < 12) {
                return ['user' => array_merge(['id' => $id], $data), 'groups' => $this->getGroups(), 'errors' => ['Минимальная длина пароля: 12 символов']];
            }
            $data['password'] = password_hash($password, PASSWORD_DEFAULT);
        } elseif (!$id) {
            return ['user' => $data, 'groups' => $this->getGroups(), 'errors' => ['Укажите пароль']];
        }

        if (!empty($_FILES['avatar']['name'])) {
            $uploadResult = $this->uploadAvatar($_FILES['avatar']);
            if (!empty($uploadResult['success'])) {
                $data['avatar'] = $uploadResult['path'];
            }
        }

        if ($id) {
            $this->db->update('users', $data, 'id', $id);
        } else {
            $data['registered_at'] = date('Y-m-d H:i:s');
            $data['ip_address'] = function_exists('admin_current_ip')
                ? (string)admin_current_ip((array)($GLOBALS['config'] ?? []))
                : (function_exists('get_user_ip') ? (string)get_user_ip() : (string)($_SERVER['REMOTE_ADDR'] ?? ''));
            $id = $this->db->insert('users', $data);
        }

        header('Location: ?page=users&saved=1');
        exit;
    }

    private function validateUser(array $data, ?int $id = null): array
    {
        $errors = [];
        if ($data['username'] === '') {
            $errors[] = 'Укажите логин';
        } elseif (!preg_match('/^[a-zA-Z0-9_]{3,30}$/', $data['username'])) {
            $errors[] = 'Логин: 3-30 символов (a-z, 0-9, _)';
        } else {
            $existing = $this->db->selectOne('users', 'username', $data['username']);
            if ($existing && (!$id || (int)$existing['id'] !== (int)$id)) {
                $errors[] = 'Логин уже занят';
            }
        }

        if ($data['email'] === '') {
            $errors[] = 'Укажите email';
        } elseif (!filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Некорректный email';
        } else {
            $existing = $this->db->selectOne('users', 'email', $data['email']);
            if ($existing && (!$id || (int)$existing['id'] !== (int)$id)) {
                $errors[] = 'Email уже используется';
            }
        }

        return $errors;
    }

    private function getUsers(int $page, int $perPage, array $filters): array
    {
        $offset = ($page - 1) * $perPage;
        if (method_exists($this->db, 'query')) {
            $sql = "SELECT u.*, g.name AS group_name FROM {users} u LEFT JOIN {user_groups} g ON u.group_id = g.id WHERE 1=1";
            $params = [];
            $this->applySqlFilters($sql, $params, $filters);
            $sql .= ' ORDER BY u.id DESC LIMIT ' . (int)$offset . ', ' . (int)$perPage;
            $rows = $this->db->query($sql, $params)->fetchAll();
            foreach ($rows as &$row) {
                $row = $this->normalizeUserRow($row);
            }
            unset($row);
            return $rows;
        }

        $users = $this->db->select('users', [], 'id DESC');
        $groupMap = array_column($this->getGroups(), 'name', 'id');
        $users = array_values(array_filter($users, fn(array $u): bool => $this->matchesFilters($u, $filters)));
        foreach ($users as &$user) {
            $user['group_name'] = $groupMap[$user['group_id']] ?? 'Без группы';
            $user = $this->normalizeUserRow($user);
        }
        unset($user);
        return array_slice($users, $offset, $perPage);
    }

    private function countUsers(array $filters): int
    {
        if (method_exists($this->db, 'query')) {
            $sql = 'SELECT COUNT(*) AS cnt FROM {users} u WHERE 1=1';
            $params = [];
            $this->applySqlFilters($sql, $params, $filters);
            $result = $this->db->query($sql, $params)->fetch();
            return (int)($result['cnt'] ?? 0);
        }

        return count(array_filter($this->db->select('users', [], 'id DESC'), fn(array $u): bool => $this->matchesFilters($u, $filters)));
    }

    private function applySqlFilters(string &$sql, array &$params, array $filters): void
    {
        if ($filters['search'] !== '') {
            $sql .= ' AND (u.username LIKE ? OR u.email LIKE ? OR u.name LIKE ?)';
            $searchLike = '%' . $filters['search'] . '%';
            $params[] = $searchLike;
            $params[] = $searchLike;
            $params[] = $searchLike;
        }
        if ($filters['group'] !== '') {
            $sql .= ' AND u.group_id = ?';
            $params[] = (int)$filters['group'];
        }
        if ($filters['ip'] !== '') {
            $sql .= ' AND u.ip_address LIKE ?';
            $params[] = '%' . $filters['ip'] . '%';
        }
        if ($filters['status'] !== '') {
            $sql .= ' AND u.status = ?';
            $params[] = $filters['status'];
        }
        if ($filters['provider'] !== '') {
            if ($filters['provider'] === 'local') {
                $sql .= ' AND (u.auth_provider IS NULL OR u.auth_provider = \'\')';
            } else {
                $sql .= ' AND u.auth_provider = ?';
                $params[] = $filters['provider'];
            }
        }
        if ($filters['activity'] === 'online') {
            $sql .= ' AND u.last_seen_at >= ?';
            $params[] = date('Y-m-d H:i:s', time() - 900);
        } elseif ($filters['activity'] === 'offline') {
            $sql .= ' AND (u.last_seen_at IS NULL OR u.last_seen_at < ?)';
            $params[] = date('Y-m-d H:i:s', time() - 900);
        }
        if ($filters['registered_from'] !== '') {
            $sql .= ' AND DATE(u.registered_at) >= ?';
            $params[] = $filters['registered_from'];
        }
        if ($filters['registered_to'] !== '') {
            $sql .= ' AND DATE(u.registered_at) <= ?';
            $params[] = $filters['registered_to'];
        }
        if ($filters['last_login_from'] !== '') {
            $sql .= ' AND DATE(COALESCE(u.last_seen_at, u.last_login)) >= ?';
            $params[] = $filters['last_login_from'];
        }
        if ($filters['last_login_to'] !== '') {
            $sql .= ' AND DATE(COALESCE(u.last_seen_at, u.last_login)) <= ?';
            $params[] = $filters['last_login_to'];
        }
    }

    private function matchesFilters(array $u, array $filters): bool
    {
        if ($filters['group'] !== '' && (string)($u['group_id'] ?? '') !== (string)$filters['group']) {
            return false;
        }
        if ($filters['search'] !== '') {
            $haystack = mb_strtolower((string)(($u['username'] ?? '') . ' ' . ($u['email'] ?? '') . ' ' . ($u['name'] ?? '')));
            if (mb_strpos($haystack, mb_strtolower($filters['search'])) === false) {
                return false;
            }
        }
        if ($filters['ip'] !== '' && mb_stripos((string)($u['ip_address'] ?? ''), $filters['ip']) === false) {
            return false;
        }
        if ($filters['status'] !== '' && (string)($u['status'] ?? '') !== $filters['status']) {
            return false;
        }
        $provider = trim((string)($u['auth_provider'] ?? ''));
        if ($filters['provider'] === 'local' && $provider !== '') {
            return false;
        }
        if ($filters['provider'] !== '' && $filters['provider'] !== 'local' && $provider !== $filters['provider']) {
            return false;
        }
        $lastSeenTs = !empty($u['last_seen_at']) ? strtotime((string)$u['last_seen_at']) : false;
        $lastLoginTs = !empty($u['last_seen_at']) ? strtotime((string)$u['last_seen_at']) : (!empty($u['last_login']) ? strtotime((string)$u['last_login']) : false);
        if ($filters['activity'] === 'online' && !($lastSeenTs !== false && $lastSeenTs > time() - 900)) {
            return false;
        }
        if ($filters['activity'] === 'offline' && ($lastSeenTs !== false && $lastSeenTs > time() - 900)) {
            return false;
        }
        $registeredTs = !empty($u['registered_at']) ? strtotime((string)$u['registered_at']) : false;
        if ($filters['registered_from'] !== '' && ($registeredTs === false || $registeredTs < strtotime($filters['registered_from'] . ' 00:00:00'))) {
            return false;
        }
        if ($filters['registered_to'] !== '' && ($registeredTs === false || $registeredTs > strtotime($filters['registered_to'] . ' 23:59:59'))) {
            return false;
        }
        if ($filters['last_login_from'] !== '' && ($lastLoginTs === false || $lastLoginTs < strtotime($filters['last_login_from'] . ' 00:00:00'))) {
            return false;
        }
        if ($filters['last_login_to'] !== '' && ($lastLoginTs === false || $lastLoginTs > strtotime($filters['last_login_to'] . ' 23:59:59'))) {
            return false;
        }
        return true;
    }

    private function getUser(int $id): ?array
    {
        if ($id <= 0) {
            return null;
        }
        $user = $this->db->selectOne('users', 'id', $id);
        return $user ? $this->normalizeUserRow($user) : null;
    }

    private function normalizeUserRow(array $row): array
    {
        $row['is_banned'] = (($row['status'] ?? '') === 'banned') ? 1 : 0;
        $row['full_name'] = $row['name'] ?? '';
        $row['registration_ip'] = $row['ip_address'] ?? '';
        $row['last_visit'] = $row['last_seen_at'] ?? ($row['last_login'] ?? null);
        $row['created_at'] = $row['registered_at'] ?? ($row['created_at'] ?? null);
        $row['auth_provider'] = trim((string)($row['auth_provider'] ?? ''));
        $row['avatar_url'] = $this->adminAvatarUrl((string)($row['avatar'] ?? ''));
        $row['avatar_initial'] = $this->avatarInitial($row);
        return $row;
    }

    private function adminAvatarUrl(string $avatar): string
    {
        $avatar = trim(str_replace('\\', '/', $avatar));
        if ($avatar === '') {
            return '';
        }

        if (preg_match('#^https?://#i', $avatar)) {
            return $avatar;
        }

        $avatar = ltrim($avatar, '/');
        if (!preg_match('#^uploads/avatars/[A-Za-z0-9._/-]+$#', $avatar)) {
            return '';
        }

        $fullPath = rtrim((string)(defined('ROOT_DIR') ? ROOT_DIR : dirname(__DIR__, 2)), '/\\') . '/' . $avatar;
        if (!is_file($fullPath)) {
            return '';
        }

        return '../' . $avatar;
    }

    private function avatarInitial(array $user): string
    {
        $name = trim((string)($user['name'] ?? $user['username'] ?? ''));
        if ($name === '') {
            return '?';
        }

        return function_exists('mb_strtoupper')
            ? mb_strtoupper(mb_substr($name, 0, 1, 'UTF-8'), 'UTF-8')
            : strtoupper(substr($name, 0, 1));
    }

    private function getGroups(): array
    {
        $this->repairDefaultGroupNames();
        $groups = $this->db->select('user_groups', [], 'id ASC');
        if (!empty($groups)) {
            return $groups;
        }
        return [
            ['id' => 1, 'name' => 'Администраторы'],
            ['id' => 2, 'name' => 'Модераторы'],
            ['id' => 3, 'name' => 'Редакторы'],
            ['id' => 4, 'name' => 'Пользователи'],
            ['id' => 5, 'name' => 'Гости']
        ];
    }

    private function getProviders(): array
    {
        return [
            'local' => 'Локальная',
            'vk' => 'VK',
            'google' => 'Google',
            'yandex' => 'Yandex',
            'telegram' => 'Telegram',
            'facebook' => 'Facebook',
            'mailru' => 'Mail.ru',
            'ok' => 'Одноклассники',
        ];
    }

    private function deleteUser(int $id, int $preferredFallbackAuthor = 0): bool
    {
        $coreDb = method_exists($this->db, 'getCoreDb') ? $this->db->getCoreDb() : null;
        $transactionStarted = false;

        if (is_object($coreDb) && method_exists($coreDb, 'beginTransaction')) {
            $transactionStarted = (bool)$coreDb->beginTransaction();
        }

        try {
            $fallbackAuthor = $this->resolveFallbackAuthor($id, $preferredFallbackAuthor);
            if ($fallbackAuthor > 0) {
                $this->db->update('posts', ['user_id' => $fallbackAuthor], 'user_id', $id);
            }
            $this->db->update('comments', ['user_id' => null], 'user_id', $id);

            $deleted = $this->db->delete('users', 'id', $id) > 0;
            if ($transactionStarted && is_object($coreDb) && method_exists($coreDb, 'commit')) {
                $coreDb->commit();
            }

            return $deleted;
        } catch (Throwable $e) {
            if ($transactionStarted && is_object($coreDb) && method_exists($coreDb, 'rollback')) {
                try {
                    $coreDb->rollback();
                } catch (Throwable $rollbackError) {
                }
            }
            throw $e;
        }
    }

    private function resolveFallbackAuthor(int $deletedUserId, int $preferredUserId): int
    {
        if ($preferredUserId > 0 && $preferredUserId !== $deletedUserId && $this->getUser($preferredUserId) !== null) {
            return $preferredUserId;
        }

        try {
            $row = $this->db->query(
                'SELECT id FROM {users} WHERE id <> ? ORDER BY CASE WHEN group_id <= 2 THEN 0 ELSE 1 END, id ASC LIMIT 1',
                [$deletedUserId]
            )->fetch();
            return (int)($row['id'] ?? 0);
        } catch (Throwable $e) {
            return 0;
        }
    }

    private function redirectToUsers(array $params = []): never
    {
        $query = http_build_query(array_merge(['page' => 'users'], $params));
        header('Location: ?' . $query, true, 303);
        exit;
    }

    private function logUserManagementError(string $message, int $userId, ?Throwable $error = null): void
    {
        $root = defined('DATA_DIR') ? DATA_DIR : dirname(__DIR__, 2) . '/data';
        $logDir = rtrim((string)$root, "/\\") . '/logs';
        if (!is_dir($logDir)) {
            @mkdir($logDir, 0755, true);
        }

        $line = sprintf(
            "[%s] action=delete user_id=%d admin_id=%d message=%s%s\n",
            date('c'),
            $userId,
            (int)($_SESSION['admin_user']['id'] ?? ($_SESSION['user_id'] ?? 0)),
            str_replace(["\r", "\n"], ' ', $message),
            $error !== null ? ' error_class=' . get_class($error) . ' error_code=' . (int)$error->getCode() : ''
        );
        @file_put_contents($logDir . '/user_management_errors.log', $line, FILE_APPEND | LOCK_EX);
    }

    private function ensureSchema(): void
    {
        if (!method_exists($this->db, 'query')) {
            return;
        }

        try {
            $this->db->query("CREATE TABLE IF NOT EXISTS {user_groups} (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, name VARCHAR(100) NOT NULL, permissions TEXT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
            $this->db->query("CREATE TABLE IF NOT EXISTS {users} (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, name VARCHAR(100) NOT NULL, email VARCHAR(255) NOT NULL, username VARCHAR(50) NOT NULL UNIQUE, password VARCHAR(255) NOT NULL, group_id INT UNSIGNED NOT NULL DEFAULT 4, status ENUM('pending','active','banned') DEFAULT 'pending', avatar VARCHAR(255) NULL, bio TEXT NULL, website VARCHAR(255) NULL, ip_address VARCHAR(45) NULL, auth_provider VARCHAR(50) NULL, auth_provider_id VARCHAR(120) NULL, last_login DATETIME NULL, last_seen_at DATETIME NULL, registered_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
            if (!$this->columnExists('users', 'auth_provider')) { $this->db->query("ALTER TABLE {users} ADD COLUMN auth_provider VARCHAR(50) NULL"); }
            if (!$this->columnExists('users', 'auth_provider_id')) { $this->db->query("ALTER TABLE {users} ADD COLUMN auth_provider_id VARCHAR(120) NULL"); }
            if (!$this->columnExists('users', 'status')) { $this->db->query("ALTER TABLE {users} ADD COLUMN status ENUM('pending','active','banned') DEFAULT 'active'"); }
            if (!$this->columnExists('users', 'ip_address')) { $this->db->query("ALTER TABLE {users} ADD COLUMN ip_address VARCHAR(45) NULL"); }
            if (!$this->columnExists('users', 'last_login')) { $this->db->query("ALTER TABLE {users} ADD COLUMN last_login DATETIME NULL"); }
            if (!$this->columnExists('users', 'last_seen_at')) { $this->db->query("ALTER TABLE {users} ADD COLUMN last_seen_at DATETIME NULL AFTER last_login"); }
            if (!$this->columnExists('users', 'registered_at')) { $this->db->query("ALTER TABLE {users} ADD COLUMN registered_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP"); }
            $count = $this->db->query('SELECT COUNT(*) AS cnt FROM {user_groups}')->fetch();
            if ((int)($count['cnt'] ?? 0) === 0) {
                $this->db->query("INSERT INTO {user_groups} (id, name, permissions) VALUES (1, 'Администраторы', 'all'), (2, 'Модераторы', 'moderate_comments,edit_posts,delete_comments'), (3, 'Редакторы', 'create_posts,edit_own_posts,upload_files'), (4, 'Пользователи', 'create_comments,rate_posts'), (5, 'Гости', 'view_posts')");
            }
        } catch (Throwable $e) {
        }
    }

    private function repairDefaultGroupNames(): void
    {
        $defaults = [
            1 => 'Администраторы',
            2 => 'Модераторы',
            3 => 'Редакторы',
            4 => 'Пользователи',
            5 => 'Гости',
        ];

        foreach ($defaults as $id => $name) {
            try {
                $this->db->update('user_groups', ['name' => $name], 'id', $id);
            } catch (Throwable $e) {
            }
        }
    }

    private function columnExists(string $table, string $column): bool
    {
        try {
            $row = $this->db->query("SHOW COLUMNS FROM {" . $table . "} LIKE ?", [$column])->fetch();
            return is_array($row) && !empty($row);
        } catch (Throwable $e) {
            return false;
        }
    }

    private function uploadAvatar(array $file): array
    {
        $allowedTypes = [
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/gif' => 'gif',
            'image/webp' => 'webp',
        ];

        $validated = \Enix\Security\ImageUploadService::validateImageUpload(
            $file,
            $allowedTypes,
            2 * 1024 * 1024,
            [
                'missing' => 'Файл аватара не найден',
                'empty' => 'Пустой файл аватара',
                'too_large' => 'Размер аватара превышает 2MB',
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
}
