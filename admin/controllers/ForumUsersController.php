<?php

use Enix\Services\Forum\ForumSchemaService;

class ForumUsersController
{
    private $db;

    public function __construct($db)
    {
        $this->db = $db;
        (new ForumSchemaService($this->db))->ensure();
    }

    public function index($id = null): array
    {
        $users = $this->db->findAll('users', [], ['order' => 'id DESC', 'limit' => 150]);
        foreach ($users as &$user) {
            $userId = (int)($user['id'] ?? 0);
            $user['forum_topics_count'] = $this->db->count('forum_topics', ['user_id' => $userId]);
            $user['forum_posts_count'] = $this->db->count('forum_posts', ['user_id' => $userId]);
            $user['forum_warnings_count'] = $this->db->count('forum_warnings', ['user_id' => $userId]);
            $user['forum_active_ban'] = $this->db->findOne('forum_bans', ['user_id' => $userId, 'lifted_at' => null]) ? 1 : 0;
            $user['avatar_url'] = $this->adminAvatarUrl((string)($user['avatar'] ?? ''));
            $user['avatar_initial'] = $this->avatarInitial($user);
        }
        unset($user);

        return ['forum_users' => $users];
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
}
