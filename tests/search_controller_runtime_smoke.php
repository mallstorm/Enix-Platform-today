<?php
declare(strict_types=1);

define('CORE_DIR', dirname(__DIR__) . '/core');
require CORE_DIR . '/Autoloader.php';
\Enix\Core\Autoloader::register();
require CORE_DIR . '/helpers/functions.php';

use Enix\Controllers\SearchController;
use Enix\Core\Application;

$app = new class extends Application {
    public function __construct() {}
    public function getConfig(?string $key = null, $default = null)
    {
        return $key === 'search_results_per_page' ? 2 : $default;
    }
};
$db = new class {
    public bool $limited = false;
    public int $reads = 0;
    public function getType(): string { return 'sqlite'; }
    public function insert(string $table, array $data): int { return 1; }
    public function findAll(string $table, array $conditions = [], array $options = []): array
    {
        if ($table === 'rate_limiting_log') {
            return $this->limited ? array_fill(0, 1000, ['created_at' => date('Y-m-d H:i:s')]) : [];
        }
        if ($table === 'posts' && !isset($options['limit'])) {
            $this->reads++;
            return [['title' => 'Тест 1'], ['title' => 'Тест 2'], ['title' => 'Тест 3']];
        }
        return [];
    }
};
$controller = new class($app, $db) extends SearchController {
    public array $rendered = [];
    public function __construct(Application $app, object $db) { $this->app = $app; $this->db = $db; }
    protected function buildSeoMeta(string $entity, array $defaults = [], array $tokens = []): array { return []; }
    protected function setMeta(array $meta): void {}
    protected function render(string $template, array $data = []): void { $this->rendered = $data; }
};
function checkSearch(bool $ok, string $message): void
{
    if (!$ok) { throw new RuntimeException($message); }
}

$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
$_GET = ['q' => 'тест', 'page' => (string)PHP_INT_MAX];
$controller->indexAction();
checkSearch($controller->rendered['page'] === 2, 'Out-of-range page was not clamped');
checkSearch($controller->rendered['totalResults'] === 3 && $controller->rendered['results'] === [['title' => 'Тест 3']], 'Last page has the wrong rows');

$_GET = ['q' => ['malformed'], 'page' => ['malformed']];
$controller->indexAction();
checkSearch($controller->rendered['query'] === '' && $controller->rendered['page'] === 1, 'Malformed inputs were accepted');

$db->limited = true;
$_GET = ['q' => 'тест'];
$reads = $db->reads;
ob_start();
$controller->indexAction();
$body = ob_get_clean();
checkSearch(http_response_code() === 429 && $db->reads === $reads && $body !== '', 'Rate-limited search still queried the posts');

echo "search controller runtime: OK (4 checks)\n";
