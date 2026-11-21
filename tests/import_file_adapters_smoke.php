<?php
/** Enix Platform 2.1.0 file-adapter smoke fixtures. */
define('ROOT_DIR', dirname(__DIR__));
define('DATA_DIR', ROOT_DIR . '/data');
define('CORE_DIR', ROOT_DIR . '/core');
require CORE_DIR . '/Autoloader.php';
\Enix\Core\Autoloader::register();

$dir = sys_get_temp_dir() . '/enix_file_adapters_' . bin2hex(random_bytes(4));
mkdir($dir, 0755, true);

$ghostData = [
    'db' => [[
        'data' => [
            'users' => [[
                'id' => 'u1',
                'name' => 'Ghost Author',
                'slug' => 'ghost-author',
                'email' => 'a@example.test',
            ]],
            'tags' => [[
                'id' => 't1',
                'name' => 'Tech',
                'slug' => 'tech',
            ]],
            'posts_tags' => [[
                'post_id' => 'p1',
                'tag_id' => 't1',
            ]],
            'posts_authors' => [[
                'post_id' => 'p1',
                'author_id' => 'u1',
            ]],
            'posts' => [[
                'id' => 'p1',
                'type' => 'post',
                'title' => 'Ghost post',
                'slug' => 'ghost-post',
                'html' => '<p>Hello</p>',
                'status' => 'published',
            ]],
        ],
    ]],
];
file_put_contents($dir . '/ghost.json', json_encode($ghostData, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
$ghost = (new \Enix\Import\Adapters\GhostJsonAdapter())->extract(['file' => $dir . '/ghost.json']);
assertSame(1, count($ghost['posts']), 'ghost posts');
assertSame(1, count($ghost['tags']), 'ghost tags');

$drupalData = [
    'data' => [[
        'type' => 'node--article',
        'id' => 'n1',
        'attributes' => [
            'title' => 'Drupal article',
            'body' => ['processed' => '<p>Body</p>'],
            'status' => true,
            'path' => ['alias' => '/drupal-article'],
        ],
        'relationships' => [
            'uid' => ['data' => ['id' => 'u1']],
            'field_category' => ['data' => ['id' => 'c1']],
        ],
    ]],
    'included' => [
        [
            'type' => 'taxonomy_term--categories',
            'id' => 'c1',
            'attributes' => ['name' => 'Новости'],
        ],
        [
            'type' => 'user--user',
            'id' => 'u1',
            'attributes' => [
                'name' => 'drupal',
                'display_name' => 'Drupal User',
                'mail' => 'd@example.test',
            ],
        ],
    ],
];
file_put_contents($dir . '/drupal.json', json_encode($drupalData, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
$drupal = (new \Enix\Import\Adapters\DrupalJsonApiAdapter())->extract(['file' => $dir . '/drupal.json']);
assertSame(1, count($drupal['posts']), 'drupal posts');
assertSame('c1', (string)$drupal['posts'][0]['category_source_id'], 'drupal category');

file_put_contents(
    $dir . '/woocommerce.csv',
    "ID,Name,Categories,Regular price,Published,Images\n10,Product One,Extensions,99.50,1,https://example.test/p.png\n"
);
$woo = (new \Enix\Import\Adapters\WooCommerceCsvAdapter())->extract(['file' => $dir . '/woocommerce.csv']);
assertSame(1, count($woo['products']), 'woo products');
assertSame('Extensions', (string)$woo['products'][0]['category'], 'woo category');

$enixManifest = [
    'version' => '1',
    'posts' => [['source_id' => 'json-post', 'title' => 'JSON post', 'content' => 'Body']],
    'products' => [['source_id' => 'json-product', 'title' => 'JSON product', 'category' => 'JSON']],
    'forum_sections' => [['source_id' => 'json-section', 'type' => 'forum', 'name' => 'JSON forum']],
];
file_put_contents($dir . '/enix-import.json', json_encode($enixManifest, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
$enix = (new \Enix\Import\Adapters\EnixJsonAdapter())->extract(['file' => $dir . '/enix-import.json']);
assertSame(1, count($enix['posts']), 'enix json posts');
assertSame(1, count($enix['products']), 'enix json products');
assertSame(1, count($enix['forum_sections']), 'enix json forum sections');

if (class_exists(\PharData::class)) {
    $hugoZip = $dir . '/hugo.zip';
    $archive = new \PharData($hugoZip);
    $archive['content/posts/hello.md'] = "---\ntitle: Hello Hugo\ntags: [one, two]\n---\nMarkdown body";
    unset($archive);
    $hugo = (new \Enix\Import\Adapters\HugoArchiveAdapter())->extract(['file' => $hugoZip]);
    assertSame(1, count($hugo['posts']), 'hugo archive posts');
    assertSame('Hello Hugo', (string)$hugo['posts'][0]['title'], 'hugo title');
    assertSame(['one', 'two'], $hugo['posts'][0]['tag_names'], 'hugo tags');
}

$wp = <<<'XML'
<?xml version="1.0" encoding="UTF-8" ?>
<rss version="2.0" xmlns:excerpt="http://wordpress.org/export/1.2/excerpt/" xmlns:content="http://purl.org/rss/1.0/modules/content/" xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:wp="http://wordpress.org/export/1.2/">
<channel>
<wp:author><wp:author_id>7</wp:author_id><wp:author_login>wpuser</wp:author_login><wp:author_email>w@example.test</wp:author_email><wp:author_display_name>WP User</wp:author_display_name></wp:author>
<wp:category><wp:term_id>11</wp:term_id><wp:category_nicename>news</wp:category_nicename><wp:cat_name>News</wp:cat_name><wp:category_parent></wp:category_parent></wp:category>
<wp:tag><wp:term_id>12</wp:term_id><wp:tag_slug>tag</wp:tag_slug><wp:tag_name>Tag</wp:tag_name></wp:tag>
<item><title>Attachment</title><wp:post_id>90</wp:post_id><wp:post_type>attachment</wp:post_type><wp:attachment_url>https://example.test/image.jpg</wp:attachment_url></item>
<item><title>WP Post</title><link>https://example.test/wp-post</link><dc:creator>wpuser</dc:creator><content:encoded><![CDATA[<p>Body</p>]]></content:encoded><excerpt:encoded><![CDATA[Short]]></excerpt:encoded><category domain="category" nicename="news"><![CDATA[News]]></category><category domain="post_tag" nicename="tag"><![CDATA[Tag]]></category><wp:post_id>20</wp:post_id><wp:post_date>2024-01-01 10:00:00</wp:post_date><wp:post_name>wp-post</wp:post_name><wp:status>publish</wp:status><wp:post_type>post</wp:post_type><wp:postmeta><wp:meta_key>_thumbnail_id</wp:meta_key><wp:meta_value>90</wp:meta_value></wp:postmeta><wp:comment><wp:comment_id>5</wp:comment_id><wp:comment_author>A</wp:comment_author><wp:comment_author_email>a@example.test</wp:comment_author_email><wp:comment_content>Hi</wp:comment_content><wp:comment_approved>1</wp:comment_approved><wp:comment_parent>0</wp:comment_parent><wp:comment_user_id>7</wp:comment_user_id><wp:comment_date>2024-01-02 10:00:00</wp:comment_date></wp:comment></item>
</channel></rss>
XML;
file_put_contents($dir . '/wp.xml', $wp);
$wordpress = (new \Enix\Import\Adapters\WordPressWxrAdapter())->extract(['file' => $dir . '/wp.xml']);
assertSame(1, count($wordpress['posts']), 'wp posts');
assertSame(1, count($wordpress['comments']), 'wp comments');
assertSame('11', (string)$wordpress['posts'][0]['category_source_id'], 'wp cat');
assertSame('https://example.test/image.jpg', (string)$wordpress['posts'][0]['image'], 'wp thumbnail');

rrmdir($dir);
echo "OK import_file_adapters_regression_smoke\n";

function assertSame($expected, $actual, string $message): void
{
    if ($expected !== $actual) {
        fail("{$message} expected " . var_export($expected, true) . " actual " . var_export($actual, true));
    }
}

function fail(string $message): void
{
    fwrite(STDERR, "FAIL {$message}\n");
    exit(1);
}

function rrmdir(string $dir): void
{
    if (!is_dir($dir)) {
        return;
    }
    foreach (scandir($dir) ?: [] as $file) {
        if ($file === '.' || $file === '..') {
            continue;
        }
        $path = $dir . '/' . $file;
        is_dir($path) ? rrmdir($path) : unlink($path);
    }
    rmdir($dir);
}
