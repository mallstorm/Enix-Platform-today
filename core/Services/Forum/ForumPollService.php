<?php

namespace Enix\Services\Forum;

class ForumPollService
{
    private $db;

    public function __construct($db)
    {
        $this->db = $db;
    }

    public function createForTopic(int $topicId, array $payload): int
    {
        $question = trim((string)($payload['poll_question'] ?? ''));
        $options = $this->normalizeOptions((string)($payload['poll_options'] ?? ''));
        if ($topicId <= 0 || $question === '' || count($options) < 2) {
            return 0;
        }

        $pollId = (int)$this->db->insert('forum_polls', [
            'topic_id' => $topicId,
            'question' => mb_substr($question, 0, 255, 'UTF-8'),
            'allow_multiple' => !empty($payload['poll_allow_multiple']) ? 1 : 0,
            'is_public' => !empty($payload['poll_is_public']) ? 1 : 0,
            'closes_at' => $this->resolveClosesAt((int)($payload['poll_days'] ?? 0)),
            'is_closed' => 0,
            'created_at' => date('Y-m-d H:i:s'),
        ]);

        $sort = 10;
        foreach ($options as $option) {
            $this->db->insert('forum_poll_options', [
                'poll_id' => $pollId,
                'option_text' => mb_substr($option, 0, 255, 'UTF-8'),
                'votes_count' => 0,
                'sort_order' => $sort,
            ]);
            $sort += 10;
        }

        return $pollId;
    }

    public function getForTopic(int $topicId, ?array $user = null): ?array
    {
        if ($topicId <= 0) {
            return null;
        }

        $poll = $this->db->findOne('forum_polls', ['topic_id' => $topicId]);
        if (!$poll) {
            return null;
        }

        $pollId = (int)$poll['id'];
        $options = $this->db->findAll('forum_poll_options', ['poll_id' => $pollId], [
            'order' => 'sort_order ASC, id ASC',
        ]);
        $votes = $this->db->findAll('forum_poll_votes', ['poll_id' => $pollId], ['order' => 'id ASC']);
        $totalVotes = count($votes);
        $userId = (int)($user['id'] ?? 0);
        $userVotes = [];

        foreach ($votes as $vote) {
            if ($userId > 0 && (int)($vote['user_id'] ?? 0) === $userId) {
                $userVotes[(int)($vote['option_id'] ?? 0)] = true;
            }
        }

        foreach ($options as &$option) {
            $count = (int)($option['votes_count'] ?? 0);
            $option['percent'] = $totalVotes > 0 ? round(($count / $totalVotes) * 100, 1) : 0;
            $option['is_voted_by_user'] = !empty($userVotes[(int)($option['id'] ?? 0)]);
        }
        unset($option);

        $poll['options'] = $options;
        $poll['total_votes'] = $totalVotes;
        $poll['has_user_voted'] = !empty($userVotes);
        $poll['is_expired'] = $this->isExpired($poll);
        $poll['can_vote'] = $userId > 0 && empty($poll['is_closed']) && empty($poll['is_expired']) && empty($poll['has_user_voted']);

        return $poll;
    }

    public function vote(int $pollId, array $optionIds, array $user): bool
    {
        $userId = (int)($user['id'] ?? 0);
        if ($pollId <= 0 || $userId <= 0) {
            return false;
        }

        $poll = $this->db->findOne('forum_polls', ['id' => $pollId]);
        if (!$poll || !empty($poll['is_closed']) || $this->isExpired($poll)) {
            return false;
        }

        if ($this->db->findOne('forum_poll_votes', ['poll_id' => $pollId, 'user_id' => $userId])) {
            return false;
        }

        $allowedOptions = $this->db->findAll('forum_poll_options', ['poll_id' => $pollId], [
            'order' => 'sort_order ASC, id ASC',
        ]);
        $allowedIds = [];
        foreach ($allowedOptions as $option) {
            $allowedIds[(int)($option['id'] ?? 0)] = true;
        }

        $optionIds = array_values(array_unique(array_filter(array_map('intval', $optionIds), static fn(int $id): bool => $id > 0)));
        $optionIds = array_values(array_filter($optionIds, static fn(int $id): bool => isset($allowedIds[$id])));
        if (empty($optionIds)) {
            return false;
        }

        if (empty($poll['allow_multiple'])) {
            $optionIds = [reset($optionIds)];
        }

        foreach ($optionIds as $optionId) {
            $this->db->insert('forum_poll_votes', [
                'poll_id' => $pollId,
                'option_id' => $optionId,
                'user_id' => $userId,
                'ip_address' => function_exists('get_user_ip') ? get_user_ip() : null,
                'created_at' => date('Y-m-d H:i:s'),
            ]);
        }

        $this->syncVotesCount($pollId);
        return true;
    }

    private function syncVotesCount(int $pollId): void
    {
        $options = $this->db->findAll('forum_poll_options', ['poll_id' => $pollId], [
            'order' => 'id ASC',
        ]);

        foreach ($options as $option) {
            $optionId = (int)($option['id'] ?? 0);
            if ($optionId <= 0) {
                continue;
            }
            $this->db->update('forum_poll_options', [
                'votes_count' => (int)$this->db->count('forum_poll_votes', ['option_id' => $optionId]),
            ], ['id' => $optionId]);
        }
    }

    private function normalizeOptions(string $raw): array
    {
        $lines = preg_split('/\R/u', $raw) ?: [];
        $options = [];
        foreach ($lines as $line) {
            $line = trim((string)$line);
            if ($line === '') {
                continue;
            }
            $options[$line] = $line;
        }

        return array_slice(array_values($options), 0, 12);
    }

    private function resolveClosesAt(int $days): ?string
    {
        if ($days <= 0) {
            return null;
        }

        return date('Y-m-d H:i:s', time() + min($days, 365) * 86400);
    }

    private function isExpired(array $poll): bool
    {
        $closesAt = trim((string)($poll['closes_at'] ?? ''));
        if ($closesAt === '') {
            return false;
        }

        $ts = strtotime($closesAt);
        return $ts !== false && $ts <= time();
    }
}
