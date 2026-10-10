<?php

use Enix\Services\Forum\ForumSchemaService;

class ForumPermissionsController
{
    private $db;

    public function __construct($db)
    {
        $this->db = $db;
        (new ForumSchemaService($this->db))->ensure();
    }

    public function index($id = null): array
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            $this->handlePost();
            header('Location: ?page=forum_permissions&saved=1');
            exit;
        }

        return [
            'sections' => $this->db->findAll('forum_sections', [], ['order' => 'sort_order ASC, name ASC']),
            'groups' => $this->groups(),
            'permissions' => $this->permissions(),
            'moderators' => $this->moderators(),
            'memberships' => $this->groupMemberships(),
            'users' => $this->db->findAll('users', [], ['order' => 'username ASC, name ASC', 'limit' => 500]),
        ];
    }

    public function delete_moderator($id = null): void
    {
        $id = (int)($id ?? ($_GET['id'] ?? 0));
        if ($id > 0) {
            $this->db->delete('forum_moderators', ['id' => $id]);
        }
        header('Location: ?page=forum_permissions&saved=1');
        exit;
    }

    private function handlePost(): void
    {
        $action = (string)($_POST['matrix_action'] ?? 'save_matrix');
        if ($action === 'add_moderator') {
            $sectionId = (int)($_POST['section_id'] ?? 0);
            $userId = (int)($_POST['user_id'] ?? 0);
            if ($sectionId > 0 && $userId > 0) {
                $existing = $this->db->findOne('forum_moderators', ['section_id' => $sectionId, 'user_id' => $userId]);
                $data = [
                    'section_id' => $sectionId,
                    'user_id' => $userId,
                    'is_super' => !empty($_POST['is_super']) ? 1 : 0,
                    'permissions_json' => json_encode((array)($_POST['moderator_permissions'] ?? []), JSON_UNESCAPED_UNICODE),
                    'created_by' => (int)($_SESSION['admin_user']['id'] ?? 0) ?: null,
                ];
                if ($existing) {
                    $this->db->update('forum_moderators', $data, ['id' => (int)$existing['id']]);
                } else {
                    $data['created_at'] = date('Y-m-d H:i:s');
                    $this->db->insert('forum_moderators', $data);
                }
            }
            return;
        }

        if ($action === 'save_membership') {
            $userId = (int)($_POST['user_id'] ?? 0);
            $groupId = (int)($_POST['group_id'] ?? 0);
            $type = in_array((string)($_POST['membership_type'] ?? 'secondary'), ['primary', 'secondary', 'display'], true)
                ? (string)$_POST['membership_type']
                : 'secondary';
            $expiresAt = trim((string)($_POST['expires_at'] ?? '')) ?: null;
            if ($userId > 0 && $groupId > 0) {
                if ($type === 'primary') {
                    $this->db->update('users', ['group_id' => $groupId, 'updated_at' => date('Y-m-d H:i:s')], ['id' => $userId]);
                } elseif ($type === 'display') {
                    $this->db->update('users', ['forum_display_group_id' => $groupId, 'updated_at' => date('Y-m-d H:i:s')], ['id' => $userId]);
                }
                $this->db->query(
                    "INSERT INTO {forum_group_memberships} (user_id, group_id, membership_type, is_active, expires_at, created_at)
                     VALUES (?, ?, ?, 1, ?, ?)
                     ON DUPLICATE KEY UPDATE is_active = 1, expires_at = VALUES(expires_at), updated_at = VALUES(created_at)",
                    [$userId, $groupId, $type, $expiresAt, date('Y-m-d H:i:s')]
                );
            }
            return;
        }

        if ($action === 'delete_membership') {
            $this->db->delete('forum_group_memberships', ['id' => (int)($_POST['id'] ?? 0)]);
            return;
        }

        $allowed = ['can_view', 'can_view_topics', 'can_create_topics', 'can_reply', 'can_upload', 'can_download', 'can_moderate'];
        foreach ((array)($_POST['permissions'] ?? []) as $sectionIdRaw => $groups) {
            $sectionId = (int)$sectionIdRaw;
            if ($sectionId <= 0 || !is_array($groups)) {
                continue;
            }
            foreach ($groups as $groupIdRaw => $row) {
                $groupId = (int)$groupIdRaw;
                if ($groupId <= 0 || !is_array($row)) {
                    continue;
                }
                $data = ['section_id' => $sectionId, 'group_id' => $groupId];
                foreach ($allowed as $key) {
                    $data[$key] = !empty($row[$key]) ? 1 : 0;
                }
                $existing = $this->db->findOne('forum_section_permissions', ['section_id' => $sectionId, 'group_id' => $groupId]);
                if ($existing) {
                    $this->db->update('forum_section_permissions', $data, ['id' => (int)$existing['id']]);
                } else {
                    $data['created_at'] = date('Y-m-d H:i:s');
                    $this->db->insert('forum_section_permissions', $data);
                }
            }
        }
    }

    private function groups(): array
    {
        try {
            $groups = $this->db->findAll('user_groups', [], ['order' => 'id ASC']);
            if (!empty($groups)) {
                return $groups;
            }
        } catch (Throwable $e) {
        }

        return [
            ['id' => 1, 'name' => 'Администраторы'],
            ['id' => 2, 'name' => 'Модераторы'],
            ['id' => 3, 'name' => 'Авторы'],
            ['id' => 4, 'name' => 'Пользователи'],
            ['id' => 5, 'name' => 'Гости'],
        ];
    }

    private function permissions(): array
    {
        $indexed = [];
        foreach ($this->db->findAll('forum_section_permissions') as $row) {
            $indexed[(int)($row['section_id'] ?? 0)][(int)($row['group_id'] ?? 0)] = $row;
        }
        return $indexed;
    }

    private function moderators(): array
    {
        $rows = $this->db->findAll('forum_moderators', [], ['order' => 'id DESC']);
        foreach ($rows as &$row) {
            $section = $this->db->findOne('forum_sections', ['id' => (int)($row['section_id'] ?? 0)]) ?: [];
            $user = $this->db->findOne('users', ['id' => (int)($row['user_id'] ?? 0)]) ?: [];
            $row['section_name'] = (string)($section['name'] ?? '');
            $row['user_name'] = (string)($user['username'] ?? $user['name'] ?? '');
        }
        unset($row);
        return $rows;
    }

    private function groupMemberships(): array
    {
        if (!method_exists($this->db, 'query')) {
            return [];
        }

        try {
            $result = $this->db->query(
                "SELECT m.*, u.username, u.name, g.name AS group_name
                 FROM {forum_group_memberships} m
                 LEFT JOIN {users} u ON u.id = m.user_id
                 LEFT JOIN {user_groups} g ON g.id = m.group_id
                 ORDER BY m.id DESC
                 LIMIT 200"
            );
        } catch (Throwable $e) {
            $result = $this->db->query(
                "SELECT m.*, u.username, u.name, CONCAT('#', m.group_id) AS group_name
                 FROM {forum_group_memberships} m
                 LEFT JOIN {users} u ON u.id = m.user_id
                 ORDER BY m.id DESC
                 LIMIT 200"
            );
        }

        if (is_object($result) && method_exists($result, 'fetch_assoc')) {
            $rows = [];
            while ($row = $result->fetch_assoc()) {
                $rows[] = $row;
            }
            return $rows;
        }
        if (is_object($result) && method_exists($result, 'fetchAll')) {
            $rows = $result->fetchAll();
            return is_array($rows) ? $rows : [];
        }
        return [];
    }
}
