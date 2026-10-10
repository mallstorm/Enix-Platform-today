<?php

use Enix\Services\Forum\ForumSchemaService;

class ForumPollsController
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
            header('Location: ?page=forum_polls&saved=1');
            exit;
        }

        $polls = $this->db->findAll('forum_polls', [], ['order' => 'id DESC', 'limit' => 200]);
        foreach ($polls as &$poll) {
            $topic = $this->db->findOne('forum_topics', ['id' => (int)($poll['topic_id'] ?? 0)]) ?: [];
            $poll['topic_title'] = (string)($topic['title'] ?? '');
            $poll['options'] = $this->db->findAll('forum_poll_options', ['poll_id' => (int)$poll['id']], ['order' => 'sort_order ASC, id ASC']);
            $poll['votes_count'] = (int)$this->db->count('forum_poll_votes', ['poll_id' => (int)$poll['id']]);
        }
        unset($poll);

        return ['polls' => $polls];
    }

    private function handlePost(): void
    {
        $action = (string)($_POST['forum_poll_action'] ?? '');
        $pollId = (int)($_POST['poll_id'] ?? 0);
        if ($action === 'save_poll' && $pollId > 0) {
            $this->db->update('forum_polls', [
                'question' => trim((string)($_POST['question'] ?? '')),
                'allow_multiple' => !empty($_POST['allow_multiple']) ? 1 : 0,
                'is_public' => !empty($_POST['is_public']) ? 1 : 0,
                'is_closed' => !empty($_POST['is_closed']) ? 1 : 0,
                'closes_at' => trim((string)($_POST['closes_at'] ?? '')) ?: null,
            ], ['id' => $pollId]);
        } elseif ($action === 'add_option' && $pollId > 0) {
            $text = trim((string)($_POST['option_text'] ?? ''));
            if ($text !== '') {
                $this->db->insert('forum_poll_options', [
                    'poll_id' => $pollId,
                    'option_text' => $text,
                    'votes_count' => 0,
                    'sort_order' => (int)($_POST['sort_order'] ?? 0),
                ]);
            }
        } elseif ($action === 'delete_option') {
            $optionId = (int)($_POST['option_id'] ?? 0);
            if ($optionId > 0) {
                $this->db->delete('forum_poll_votes', ['option_id' => $optionId]);
                $this->db->delete('forum_poll_options', ['id' => $optionId]);
            }
        } elseif ($action === 'delete_poll' && $pollId > 0) {
            $this->db->delete('forum_poll_votes', ['poll_id' => $pollId]);
            $this->db->delete('forum_poll_options', ['poll_id' => $pollId]);
            $this->db->delete('forum_polls', ['id' => $pollId]);
        }
    }
}
