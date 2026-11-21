<?php
declare(strict_types=1);

$root = dirname(__DIR__);
define('DATA_DIR', sys_get_temp_dir() . '/enix_rate_limit_regression_' . bin2hex(random_bytes(4)));
@mkdir(DATA_DIR . '/logs', 0755, true);
require_once $root . '/core/Security/RateLimitingService.php';

use Enix\Security\RateLimitingService;

$assertions = 0;
$assert = static function (bool $condition, string $message) use (&$assertions): void {
    $assertions++;
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
    echo "PASS: {$message}\n";
};

final class FakeRawResult
{
    /** @var list<array<string,mixed>> */
    private array $rows;
    private int $offset = 0;

    /** @param list<array<string,mixed>> $rows */
    public function __construct(array $rows)
    {
        $this->rows = array_values($rows);
    }

    public function fetch_assoc(): ?array
    {
        if (!isset($this->rows[$this->offset])) {
            return null;
        }
        return $this->rows[$this->offset++];
    }
}

final class FakeLegacyMysqli
{
    /** @var list<array<string,mixed>> */
    public array $rows = [];
    /** @var list<string> */
    public array $queries = [];
    private int $nextId = 1;

    public function real_escape_string(string $value): string
    {
        return addslashes($value);
    }

    public function query(string $sql): mixed
    {
        $this->queries[] = $sql;
        $normalized = trim($sql);
        if (str_starts_with($normalized, 'CREATE TABLE IF NOT EXISTS')) {
            return true;
        }
        if (preg_match("/^DELETE FROM `([^`]+)` WHERE created_at < '([^']+)'$/", $normalized, $m)) {
            $cutoff = strtotime(stripslashes($m[2]));
            $this->rows = array_values(array_filter($this->rows, static fn(array $row): bool => strtotime((string)$row['created_at']) >= $cutoff));
            return true;
        }
        if (preg_match("/^DELETE FROM `([^`]+)` WHERE action = '([^']*)' AND identifier = '([^']*)'$/", $normalized, $m)) {
            $action = stripslashes($m[2]);
            $identifier = stripslashes($m[3]);
            $this->rows = array_values(array_filter($this->rows, static fn(array $row): bool => !((string)$row['action'] === $action && (string)$row['identifier'] === $identifier)));
            return true;
        }
        if (preg_match("/^INSERT INTO `([^`]+)` \(`action`, `identifier`, `ip_address`, `created_at`\) VALUES \('([^']*)', '([^']*)', '([^']*)', '([^']*)'\)$/", $normalized, $m)) {
            $this->rows[] = [
                'id' => $this->nextId++,
                'action' => stripslashes($m[2]),
                'identifier' => stripslashes($m[3]),
                'ip_address' => stripslashes($m[4]),
                'created_at' => stripslashes($m[5]),
            ];
            return true;
        }
        if (preg_match("/^SELECT `id`, `created_at` FROM `([^`]+)` WHERE action = '([^']*)' AND identifier = '([^']*)' AND created_at > '([^']*)' ORDER BY created_at ASC$/", $normalized, $m)) {
            $action = stripslashes($m[2]);
            $identifier = stripslashes($m[3]);
            $cutoff = strtotime(stripslashes($m[4]));
            $rows = array_values(array_filter($this->rows, static fn(array $row): bool => (string)$row['action'] === $action && (string)$row['identifier'] === $identifier && strtotime((string)$row['created_at']) > $cutoff));
            usort($rows, static fn(array $a, array $b): int => strcmp((string)$a['created_at'], (string)$b['created_at']));
            return new FakeRawResult(array_map(static fn(array $row): array => ['id' => $row['id'], 'created_at' => $row['created_at']], $rows));
        }
        throw new RuntimeException('Unexpected fake raw SQL: ' . $normalized);
    }
}

final class FakeRowStore
{
    /** @var list<array<string,mixed>> */
    public array $rows = [];
    private int $nextId = 1;

    public function getType(): string
    {
        return 'file';
    }

    public function query(string $sql, array $params = []): bool
    {
        return true;
    }

    public function findAll(string $table, array $conditions = [], array $options = []): array
    {
        return array_values(array_filter($this->rows, static function (array $row) use ($conditions): bool {
            foreach ($conditions as $key => $value) {
                if (($row[$key] ?? null) != $value) {
                    return false;
                }
            }
            return true;
        }));
    }

    public function insert(string $table, array $data): int
    {
        $data['id'] = $this->nextId++;
        $this->rows[] = $data;
        return (int)$data['id'];
    }

    public function delete(string $table, array $conditions): int
    {
        $before = count($this->rows);
        $this->rows = array_values(array_filter($this->rows, static function (array $row) use ($conditions): bool {
            foreach ($conditions as $key => $value) {
                if (($row[$key] ?? null) != $value) {
                    return true;
                }
            }
            return false;
        }));
        return $before - count($this->rows);
    }
}

$_SERVER['REMOTE_ADDR'] = '127.0.0.1';

// Legacy raw mysqli compatibility: this reproduces the PostsController path.
$legacy = new FakeLegacyMysqli();
$legacy->rows[] = ['id' => 100, 'action' => 'post_create', 'identifier' => '7', 'ip_address' => '127.0.0.1', 'created_at' => date('Y-m-d H:i:s', time() - 7200)];
$legacyLimiter = new RateLimitingService($legacy, 'enix_');
$first = $legacyLimiter->checkPostCreation('7', 2);
$assert($first['allowed'] === true, 'raw mysqli-style connection no longer crashes post publishing');
$assert((int)$first['attempts'] === 1, 'attempts outside the one-hour post window are ignored');
$assert((int)$first['reset_in'] > 3500, 'reset timer is calculated from the active sliding window');
$second = $legacyLimiter->checkPostCreation('7', 2);
$assert($second['allowed'] === true && (int)$second['attempts'] === 2, 'second post inside the window is accepted at the configured limit');
$third = $legacyLimiter->checkPostCreation('7', 2);
$assert($third['allowed'] === false && (int)$third['attempts'] === 3, 'third post inside the window is rejected');
$assert((bool)array_filter($legacy->queries, static fn(string $sql): bool => str_contains($sql, '`enix_rate_limiting_log`')), 'legacy mysqli mode applies the configured table prefix');
$assert($legacyLimiter->reset('post_create', '7') === true, 'legacy mysqli rate limit can be reset');
$assert($legacyLimiter->getStatus('post_create', '7')['attempts'] === 0, 'legacy reset removes active attempts');

// Portable row-store compatibility and the marketplace limit that was missing.
$rowStore = new FakeRowStore();
$rowLimiter = new RateLimitingService($rowStore);
for ($i = 0; $i < 5; $i++) {
    $result = $rowLimiter->checkForumAction('marketplace_review_create', '42');
    $assert($result['allowed'] === true, 'marketplace review ' . ($i + 1) . ' is accepted inside its configured limit');
}
$blockedReview = $rowLimiter->checkForumAction('marketplace_review_create', '42');
$assert($blockedReview['allowed'] === false, 'marketplace sixth review is blocked by rate limiting');

// Static regression: PostsController must pass its raw mysqli table prefix.
$postsSource = (string)file_get_contents($root . '/admin/controllers/PostsController.php');
$assert(str_contains($postsSource, 'RateLimitingService($this->db, $this->prefix)'), 'PostsController passes the legacy mysqli table prefix to RateLimitingService');
$serviceSource = (string)file_get_contents($root . '/core/Security/RateLimitingService.php');
$assert(!str_contains($serviceSource, '->count($this->table,'), 'service no longer calls unsupported mysqli::count()');
$assert(!str_contains($serviceSource, "'user_agent' =>"), 'rate-limit insert matches the installed schema and does not write the absent user_agent column');

echo "RATE LIMITING 2.1.0 SMOKE: PASS ({$assertions} assertions)\n";
