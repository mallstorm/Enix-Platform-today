<?php
namespace Enix\Import\Adapters;

class SmfDbAdapter extends AbstractDbImportAdapter
{
    public function key(): string { return 'smf'; }
    public function label(): string { return 'Simple Machines Forum (SMF)'; }
    public function group(): string { return 'forum'; }
    public function description(): string { return 'База SMF 2.x: пользователи, категории, разделы, темы и сообщения в форум Enix Platform.'; }
    public function icon(): string { return 'SMF'; }
    public function defaultPrefix(): string { return 'smf_'; }

    public function extract(array $source, array $options = []): array
    {
        $db = $this->db($source);
        $limit = $this->limit($options);
        $package = $this->package(['format' => 'smf-db']);

        foreach ($db->rows('members', $limit) as $row) {
            $package['users'][] = [
                'source_id' => (string)($row['id_member'] ?? ''),
                'name' => $row['real_name'] ?? $row['member_name'] ?? '',
                'username' => $row['member_name'] ?? '',
                'email' => $row['email_address'] ?? '',
                'registered_at' => !empty($row['date_registered']) ? date('Y-m-d H:i:s', (int)$row['date_registered']) : null,
            ];
        }

        if ($db->exists('categories')) {
            foreach ($db->rows('categories', $limit) as $row) {
                $id = (string)($row['id_cat'] ?? '');
                $package['forum_sections'][] = [
                    'source_id' => 'cat:' . $id,
                    'type' => 'category',
                    'name' => $row['name'] ?? ('Категория ' . $id),
                    'description' => '',
                    'sort_order' => (int)($row['cat_order'] ?? 0),
                ];
            }
        }

        foreach ($db->rows('boards', $limit) as $row) {
            $parentBoardId = (string)($row['id_parent'] ?? '');
            $categoryId = (string)($row['id_cat'] ?? '');
            $package['forum_sections'][] = [
                'source_id' => (string)($row['id_board'] ?? ''),
                'parent_source_id' => $parentBoardId !== '' && $parentBoardId !== '0' ? $parentBoardId : ($categoryId !== '' ? 'cat:' . $categoryId : ''),
                'type' => 'forum',
                'name' => $row['name'] ?? '',
                'description' => $row['description'] ?? '',
                'sort_order' => (int)($row['board_order'] ?? 0),
            ];
        }

        $messages = $db->rows('messages', $limit * 5);
        $firstSubjectByTopic = [];
        foreach ($messages as $row) {
            $topicId = (string)($row['id_topic'] ?? '');
            if ($topicId !== '' && !isset($firstSubjectByTopic[$topicId]) && trim((string)($row['subject'] ?? '')) !== '') {
                $firstSubjectByTopic[$topicId] = (string)$row['subject'];
            }
        }

        foreach ($db->rows('topics', $limit) as $row) {
            $topicId = (string)($row['id_topic'] ?? '');
            $package['forum_topics'][] = [
                'source_id' => $topicId,
                'section_source_id' => (string)($row['id_board'] ?? ''),
                'user_source_id' => (string)($row['id_member_started'] ?? ''),
                'title' => $firstSubjectByTopic[$topicId] ?? ('Тема #' . $topicId),
                'views' => $row['num_views'] ?? 0,
                'is_closed' => !empty($row['locked']),
                'is_pinned' => !empty($row['is_sticky']),
                'created_at' => null,
            ];
        }

        foreach ($messages as $row) {
            $package['forum_posts'][] = [
                'source_id' => (string)($row['id_msg'] ?? ''),
                'topic_source_id' => (string)($row['id_topic'] ?? ''),
                'user_source_id' => (string)($row['id_member'] ?? ''),
                'author_name' => $row['poster_name'] ?? '',
                'content' => $row['body'] ?? '',
                'created_at' => !empty($row['poster_time']) ? date('Y-m-d H:i:s', (int)$row['poster_time']) : null,
            ];
        }

        $package['warnings'][] = 'Вложения SMF не копируются автоматически. После переноса форума загрузите медиапакет отдельно и проверьте BBCode нестандартных модификаций.';
        return $package;
    }
}
