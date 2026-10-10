<?php
/**
 * Enix Platform - контроллер комментариев в админке
 */

class CommentsController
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
        $status = $this->normalizeStatus((string)($_GET['status'] ?? ''));
        $search = trim((string)($_GET['search'] ?? ''));
        $postId = max(0, (int)($_GET['post_id'] ?? 0));

        $comments = $this->getComments($page, $perPage, $status, $search, $postId);
        $total = $this->countComments($status, $search, $postId);

        return [
            'comments' => $comments,
            'stats' => $this->getStats(),
            'posts' => $this->getPostOptions(),
            'pagination' => [
                'current' => $page,
                'total' => (int)ceil($total / $perPage),
                'total_items' => $total,
            ],
            'filters' => [
                'status' => $status,
                'search' => $search,
                'post_id' => $postId,
            ],
        ];
    }

    public function approve($id = null): void
    {
        $id = (int)($id ?? ($_GET['id'] ?? 0));
        $this->db->update('comments', ['status' => 'approved'], 'id', $id);
        $this->updatePostCommentsCount($id);

        $redirect = (string)($_GET['redirect'] ?? 'comments');
        header('Location: ?page=' . $redirect . '&approved=1');
        exit;
    }

    public function reject($id = null): void
    {
        $id = (int)($id ?? ($_GET['id'] ?? 0));
        $this->db->update('comments', ['status' => 'spam'], 'id', $id);
        $this->updatePostCommentsCount($id);

        header('Location: ?page=comments&rejected=1');
        exit;
    }

    public function delete($id = null): void
    {
        $id = (int)($id ?? ($_GET['id'] ?? 0));
        $comment = $this->db->selectOne('comments', 'id', $id);
        if ($comment) {
            $this->db->delete('comments', 'id', $id);
            $this->updatePostCommentsCount(null, (int)($comment['post_id'] ?? 0));
        }

        header('Location: ?page=comments&deleted=1');
        exit;
    }

    public function edit($id = null): array
    {
        $id = (int)($id ?? ($_GET['id'] ?? 0));
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            return $this->save($id);
        }

        $comment = $this->getComment($id);
        if (!$comment) {
            return ['error' => 'Комментарий не найден'];
        }

        return ['comment' => $comment];
    }

    public function bulk($id = null): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            return;
        }

        $ids = array_values(array_unique(array_filter(
            array_map('intval', (array)($_POST['ids'] ?? [])),
            static function (int $rowId): bool {
                return $rowId > 0;
            }
        )));
        $action = (string)($_POST['bulk_action'] ?? '');
        $allowedActions = ['approve', 'reject', 'delete'];

        if (!in_array($action, $allowedActions, true)) {
            header('Location: ?page=comments&bulk_error=action');
            exit;
        }

        if (empty($ids)) {
            header('Location: ?page=comments&bulk_error=empty');
            exit;
        }

        $affected = 0;
        foreach ($ids as $rowId) {
            if ($action === 'approve') {
                $this->db->update('comments', ['status' => 'approved'], 'id', $rowId);
                $this->updatePostCommentsCount($rowId);
                $affected++;
            } elseif ($action === 'reject') {
                $this->db->update('comments', ['status' => 'spam'], 'id', $rowId);
                $this->updatePostCommentsCount($rowId);
                $affected++;
            } elseif ($action === 'delete') {
                $comment = $this->db->selectOne('comments', 'id', $rowId);
                if ($comment) {
                    $this->db->delete('comments', 'id', $rowId);
                    $this->updatePostCommentsCount(null, (int)($comment['post_id'] ?? 0));
                    $affected++;
                }
            }
        }

        if ($affected <= 0) {
            header('Location: ?page=comments&bulk_error=empty');
            exit;
        }

        header('Location: ?page=comments&bulk=1&affected=' . $affected);
        exit;
    }

    private function save(int $id): array
    {
        $status = $this->normalizeStatus((string)($_POST['status'] ?? 'pending'));
        if ($status === '') {
            $status = 'pending';
        }

        $data = [
            'content' => trim((string)($_POST['content'] ?? '')),
            'author_name' => trim((string)($_POST['author_name'] ?? '')),
            'author_email' => trim((string)($_POST['author_email'] ?? '')),
            'status' => $status,
        ];

        if ($data['content'] === '') {
            return [
                'comment' => array_merge(['id' => $id], $data),
                'error' => 'Введите текст комментария',
            ];
        }

        $this->db->update('comments', $data, 'id', $id);
        $this->updatePostCommentsCount($id);

        header('Location: ?page=comments&saved=1');
        exit;
    }

    private function getComments(int $page, int $perPage, string $status, string $search, int $postId): array
    {
        $offset = ($page - 1) * $perPage;

        if (method_exists($this->db, 'query')) {
            $sql = "SELECT c.*, p.title AS post_title, p.slug AS post_slug, u.username AS user_name\n                    FROM {comments} c\n                    LEFT JOIN {posts} p ON c.post_id = p.id\n                    LEFT JOIN {users} u ON c.user_id = u.id\n                    WHERE 1=1";
            $params = [];

            if ($status !== '') {
                $sql .= ' AND c.status = ?';
                $params[] = $status;
            }
            if ($postId > 0) {
                $sql .= ' AND c.post_id = ?';
                $params[] = $postId;
            }
            if ($search !== '') {
                $sql .= ' AND (c.content LIKE ? OR c.author_name LIKE ? OR c.author_email LIKE ? OR p.title LIKE ?)';
                $like = '%' . $search . '%';
                $params[] = $like;
                $params[] = $like;
                $params[] = $like;
                $params[] = $like;
            }

            $sql .= ' ORDER BY c.created_at DESC LIMIT ' . (int)$offset . ', ' . (int)$perPage;
            return $this->db->query($sql, $params)->fetchAll();
        }

        $comments = $this->db->select('comments', $status !== '' ? ['status' => $status] : [], 'created_at DESC');
        foreach ($comments as &$comment) {
            $post = $this->db->selectOne('posts', 'id', $comment['post_id']);
            $comment['post_title'] = $post['title'] ?? 'Удалённый пост';
            $comment['post_slug'] = $post['slug'] ?? '';

            if (!empty($comment['user_id'])) {
                $user = $this->db->selectOne('users', 'id', $comment['user_id']);
                $comment['user_name'] = $user['username'] ?? '';
            }
        }
        unset($comment);

        if ($postId > 0) {
            $comments = array_values(array_filter($comments, static fn(array $comment): bool => (int)($comment['post_id'] ?? 0) === $postId));
        }
        if ($search !== '') {
            $searchLower = mb_strtolower($search, 'UTF-8');
            $comments = array_values(array_filter($comments, static function (array $comment) use ($searchLower): bool {
                $haystack = mb_strtolower(
                    (string)(($comment['content'] ?? '') . ' ' . ($comment['author_name'] ?? '') . ' ' . ($comment['author_email'] ?? '') . ' ' . ($comment['post_title'] ?? '')),
                    'UTF-8'
                );
                return mb_strpos($haystack, $searchLower) !== false;
            }));
        }

        return array_slice($comments, $offset, $perPage);
    }

    private function countComments(string $status, string $search, int $postId): int
    {
        if (method_exists($this->db, 'query')) {
            $sql = 'SELECT COUNT(*) AS cnt FROM {comments} c LEFT JOIN {posts} p ON c.post_id = p.id WHERE 1=1';
            $params = [];
            if ($status !== '') {
                $sql .= ' AND c.status = ?';
                $params[] = $status;
            }
            if ($postId > 0) {
                $sql .= ' AND c.post_id = ?';
                $params[] = $postId;
            }
            if ($search !== '') {
                $sql .= ' AND (c.content LIKE ? OR c.author_name LIKE ? OR c.author_email LIKE ? OR p.title LIKE ?)';
                $like = '%' . $search . '%';
                $params[] = $like;
                $params[] = $like;
                $params[] = $like;
                $params[] = $like;
            }

            $result = $this->db->query($sql, $params)->fetch();
            return (int)($result['cnt'] ?? 0);
        }

        return count($this->getComments(1, PHP_INT_MAX, $status, $search, $postId));
    }

    private function getStats(): array
    {
        $stats = [
            'total' => 0,
            'pending' => 0,
            'approved' => 0,
            'spam' => 0,
            'trash' => 0,
            'rejected' => 0,
        ];

        if (method_exists($this->db, 'query')) {
            $stats['total'] = (int)($this->db->query('SELECT COUNT(*) AS cnt FROM {comments}')->fetch()['cnt'] ?? 0);
            $stats['pending'] = (int)($this->db->query("SELECT COUNT(*) AS cnt FROM {comments} WHERE status = 'pending'")->fetch()['cnt'] ?? 0);
            $stats['approved'] = (int)($this->db->query("SELECT COUNT(*) AS cnt FROM {comments} WHERE status = 'approved'")->fetch()['cnt'] ?? 0);
            $stats['spam'] = (int)($this->db->query("SELECT COUNT(*) AS cnt FROM {comments} WHERE status = 'spam'")->fetch()['cnt'] ?? 0);
            $stats['trash'] = (int)($this->db->query("SELECT COUNT(*) AS cnt FROM {comments} WHERE status = 'trash'")->fetch()['cnt'] ?? 0);
            $stats['rejected'] = $stats['spam'];
            return $stats;
        }

        $all = $this->db->select('comments');
        $stats['total'] = count($all);
        foreach ($all as $row) {
            $key = (string)($row['status'] ?? 'pending');
            if (isset($stats[$key])) {
                $stats[$key]++;
            }
        }
        $stats['rejected'] = $stats['spam'];

        return $stats;
    }

    private function getPostOptions(): array
    {
        if (method_exists($this->db, 'query')) {
            return $this->db->query(
                "SELECT p.id, p.title,\n                        (SELECT COUNT(*) FROM {comments} c WHERE c.post_id = p.id) AS comments_count\n                 FROM {posts} p\n                 ORDER BY comments_count DESC, p.created_at DESC\n                 LIMIT 100"
            )->fetchAll();
        }

        $posts = $this->db->select('posts', [], 'created_at DESC');
        foreach ($posts as &$post) {
            $post['comments_count'] = count($this->db->select('comments', ['post_id' => $post['id']]));
        }
        unset($post);
        usort($posts, static function (array $left, array $right): int {
            return ((int)($right['comments_count'] ?? 0) <=> (int)($left['comments_count'] ?? 0));
        });

        return array_slice($posts, 0, 100);
    }

    private function getComment(int $id): ?array
    {
        if ($id <= 0) {
            return null;
        }

        if (method_exists($this->db, 'query')) {
            $sql = "SELECT c.*, p.title AS post_title, p.slug AS post_slug\n                    FROM {comments} c\n                    LEFT JOIN {posts} p ON c.post_id = p.id\n                    WHERE c.id = ?";
            return $this->db->query($sql, [$id])->fetch();
        }

        $comment = $this->db->selectOne('comments', 'id', $id);
        if ($comment) {
            $post = $this->db->selectOne('posts', 'id', $comment['post_id']);
            $comment['post_title'] = $post['title'] ?? 'Удалённый пост';
            $comment['post_slug'] = $post['slug'] ?? '';
        }

        return $comment;
    }

    private function updatePostCommentsCount(?int $commentId, int $postId = 0): void
    {
        if ($postId <= 0 && $commentId) {
            $comment = $this->db->selectOne('comments', 'id', $commentId);
            $postId = (int)($comment['post_id'] ?? 0);
        }
        if ($postId <= 0) {
            return;
        }

        if (method_exists($this->db, 'query')) {
            $count = $this->db->query(
                "SELECT COUNT(*) AS cnt FROM {comments} WHERE post_id = ? AND status = 'approved'",
                [$postId]
            )->fetch();
            $this->db->update('posts', ['comments_count' => (int)($count['cnt'] ?? 0)], 'id', $postId);
        } else {
            $comments = $this->db->select('comments', ['post_id' => $postId, 'status' => 'approved']);
            $this->db->update('posts', ['comments_count' => count($comments)], 'id', $postId);
        }
    }

    private function normalizeStatus(string $status): string
    {
        if ($status === 'rejected') {
            $status = 'spam';
        }
        return in_array($status, ['', 'pending', 'approved', 'spam', 'trash'], true) ? $status : '';
    }

    private function ensureSchema(): void
    {
        if (!method_exists($this->db, 'query')) {
            return;
        }

        try {
            $this->db->query(
                "CREATE TABLE IF NOT EXISTS {comments} (\n                    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,\n                    post_id INT UNSIGNED NOT NULL,\n                    user_id INT UNSIGNED NULL,\n                    parent_id INT UNSIGNED NULL,\n                    author_name VARCHAR(100) NULL,\n                    author_email VARCHAR(255) NULL,\n                    content TEXT NOT NULL,\n                    ip_address VARCHAR(45) NULL,\n                    user_agent VARCHAR(500) NULL,\n                    status ENUM('pending','approved','spam','trash') DEFAULT 'pending',\n                    rating INT DEFAULT 0,\n                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP\n                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
            );

            if (!$this->columnExists('comments', 'author_name') && $this->columnExists('comments', 'name')) {
                $this->db->query('ALTER TABLE {comments} CHANGE name author_name VARCHAR(100) NULL');
            }
            if (!$this->columnExists('comments', 'author_email') && $this->columnExists('comments', 'email')) {
                $this->db->query('ALTER TABLE {comments} CHANGE email author_email VARCHAR(255) NULL');
            }
            if (!$this->columnExists('comments', 'ip_address') && $this->columnExists('comments', 'ip')) {
                $this->db->query('ALTER TABLE {comments} CHANGE ip ip_address VARCHAR(45) NULL');
            }
            if (!$this->columnExists('comments', 'status')) {
                $this->db->query("ALTER TABLE {comments} ADD COLUMN status ENUM('pending','approved','spam','trash') DEFAULT 'pending'");
            }
        } catch (Throwable $e) {
            // Игнорируем ошибки совместимости, чтобы не ломать интерфейс.
        }
    }

    private function columnExists(string $table, string $column): bool
    {
        try {
            $row = $this->db->query(
                "SHOW COLUMNS FROM {" . $table . "} LIKE ?",
                [$column]
            )->fetch();
            return is_array($row) && !empty($row);
        } catch (Throwable $e) {
            return false;
        }
    }
}
