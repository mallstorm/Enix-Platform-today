<?php
declare(strict_types=1);

$root = dirname(__DIR__);
require_once $root . '/core/Content/EditorPlaceholderSanitizer.php';

use Enix\Content\EditorPlaceholderSanitizer;

$assertions = 0;
$assert = static function (bool $condition, string $message) use (&$assertions): void {
    $assertions++;
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
    echo "PASS: {$message}\n";
};

$assert(EditorPlaceholderSanitizer::plainText('<p>[id_legacy_42] Основной <b>текст</b> [imgA1B2C3]</p>') === 'Основной текст', 'legacy and current editor placeholders disappear from generated plain text');
$assert(EditorPlaceholderSanitizer::sanitizePlainField('[id_image_777] Анонс статьи') === 'Анонс статьи', 'legacy image id disappears from stored announcement');
$assert(EditorPlaceholderSanitizer::sanitizeKeywordField('новости, [id_image_777], cms') === 'новости, cms', 'legacy image id disappears cleanly from keyword field');
$assert(EditorPlaceholderSanitizer::strip('&#91;id_encoded_1&#93; Текст') === '  Текст', 'HTML-encoded legacy token is removed without decoding unrelated article markup');
$assert(EditorPlaceholderSanitizer::plainText('[quote] Обычный BBCode') === '[quote] Обычный BBCode', 'unrelated bracket notation is preserved');
$assert(EditorPlaceholderSanitizer::isSupportedToken('id_legacy_42'), 'legacy id token is accepted for gallery compatibility');
$assert(EditorPlaceholderSanitizer::isSupportedToken('imgA1B2C3'), 'current image token is accepted');
$assert(!EditorPlaceholderSanitizer::isSupportedToken('quote'), 'unrelated BBCode token is not treated as editor placeholder');

final class FakePostsMigrationDb
{
    /** @var list<array<string,mixed>> */
    public array $posts = [];
    /** @var list<array{table:string,data:array<string,mixed>,where:array<string,mixed>}> */
    public array $updates = [];

    public function findAll(string $table): array
    {
        if ($table !== 'posts') {
            throw new RuntimeException('Unexpected table: ' . $table);
        }
        return $this->posts;
    }

    public function update(string $table, array $data, array $where): bool
    {
        $this->updates[] = ['table' => $table, 'data' => $data, 'where' => $where];
        foreach ($this->posts as &$post) {
            if ((int)($post['id'] ?? 0) === (int)($where['id'] ?? 0)) {
                $post = array_merge($post, $data);
            }
        }
        unset($post);
        return true;
    }
}

$db = new FakePostsMigrationDb();
$db->posts[] = [
    'id' => 7,
    'short_content' => '[id_image_777] Краткий текст',
    'full_content' => '<p>[id_image_777] Полный текст</p>',
    'meta_description' => '[imgA1B2C3] Описание',
    'meta_keywords' => 'новости, [id_image_777], тест',
];
require $root . '/data/migrations/051_strip_editor_placeholders_from_post_summaries.php';
$assert(count($db->updates) === 1, 'migration updates contaminated post summary fields');
$assert(($db->posts[0]['short_content'] ?? '') === 'Краткий текст', 'migration cleans stored short_content');
$assert(($db->posts[0]['meta_description'] ?? '') === 'Описание', 'migration cleans stored meta_description');
$assert(!str_contains((string)($db->posts[0]['meta_keywords'] ?? ''), '[id_'), 'migration cleans stored meta_keywords');
$assert(($db->posts[0]['full_content'] ?? '') === '<p>[id_image_777] Полный текст</p>', 'migration preserves full_content so known inline images can still render');

$create = (string)file_get_contents($root . '/admin/views/posts/create.php');
$assert(str_contains($create, 'stripEditorPlaceholders'), 'browser auto-announcement strips editor placeholders before filling the field');
$assert(str_contains($create, 'id_[a-z0-9_-]'), 'browser auto-announcement recognizes legacy id tokens');
$postsController = (string)file_get_contents($root . '/admin/controllers/PostsController.php');
$assert(str_contains($postsController, 'sanitizePlainField'), 'server sanitizes short announcement during save');
$postController = (string)file_get_contents($root . '/core/Controllers/PostController.php');
$assert(str_contains($postController, 'EditorPlaceholderSanitizer::strip($content)'), 'article rendering strips unresolved orphan placeholders');
$home = (string)file_get_contents($root . '/core/Controllers/HomeController.php');
$assert(str_contains($home, 'EditorPlaceholderSanitizer::plainText'), 'homepage excerpts use centralized sanitizer');
$rss = (string)file_get_contents($root . '/core/Controllers/RssController.php');
$assert(str_contains($rss, 'EditorPlaceholderSanitizer::strip'), 'RSS output strips editor placeholders');
$writer = (string)file_get_contents($root . '/core/Import/ImportWriter.php');
$assert(str_contains($writer, 'EditorPlaceholderSanitizer::sanitizePlainField'), 'imports sanitize announcements before storing posts');

$dashboard = (string)file_get_contents($root . '/admin/controllers/DashboardController.php');
$assert(str_contains($dashboard, 'EditorPlaceholderSanitizer::strip($content)'), 'dashboard previews strip legacy placeholders');

echo "EDITOR PLACEHOLDER SANITIZATION 2.1.0 SMOKE: PASS ({$assertions} assertions)\n";
