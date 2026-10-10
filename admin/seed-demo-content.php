<?php
/**
 * Demo content seeder for Enix Platform.
 *
 * Adds synthetic forum topics and marketplace products inspired by the structure
 * of public forums/marketplaces, without copying third-party content.
 *
 * Usage:
 *  1) Log in to /admin.
 *  2) Open /admin/seed-demo-content.php
 *  3) Click the button.
 */

define('ENIX_CMS', true);
define('ROOT_DIR', dirname(__DIR__));
define('CORE_DIR', ROOT_DIR . '/core');
define('DATA_DIR', ROOT_DIR . '/data');
define('CACHE_DIR', ROOT_DIR . '/cache');
define('UPLOADS_DIR', ROOT_DIR . '/uploads');
define('TEMPLATES_DIR', ROOT_DIR . '/templates');
define('ASSETS_DIR', ROOT_DIR . '/assets');

session_start();

require_once CORE_DIR . '/Core/ConfigVault.php';
$config = \Enix\Core\ConfigVault::load(DATA_DIR);
date_default_timezone_set((string)($config['timezone'] ?? 'Europe/Moscow'));
mb_internal_encoding('UTF-8');

require_once CORE_DIR . '/Autoloader.php';
\Enix\Core\Autoloader::register();
require_once CORE_DIR . '/helpers/functions.php';

$app = new \Enix\Core\Application($config);
$db = $app->getDatabase();

$isAdmin = !empty($_SESSION['admin_logged_in']) || ((int)($_SESSION['user_group_id'] ?? 999) === 1) || ((int)($_SESSION['user_id'] ?? 0) > 0 && (int)($_SESSION['group_id'] ?? 999) === 1);
if (!$isAdmin) {
    http_response_code(403);
    echo '<h1>403</h1><p>Откройте этот сидер после входа в админку.</p>';
    exit;
}

$done = false;
$result = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $result = seedDemoContent($app, $db, $config);
        $done = true;
    } catch (Throwable $e) {
        $result = ['error' => $e->getMessage()];
    }
}

function seedDemoContent($app, $db, array $config): array
{
    (new \Enix\Services\Forum\ForumSchemaService($db))->ensure();

    $admin = $db->findOne('users', ['group_id' => 1]) ?: $db->findOne('users') ?: [
        'id' => 1,
        'name' => 'Администратор',
        'username' => 'admin',
        'email' => (string)($config['admin_email'] ?? 'admin@example.local'),
        'group_id' => 1,
        'status' => 'active',
    ];

    $createdUsers = seedDemoUsers($db);
    $siteResult = seedSiteArticles($db, $admin);
    $forumResult = seedForum($db, $config, $admin, $createdUsers);
    $marketResult = seedMarketplace($db, $admin);

    return [
        'users' => count($createdUsers),
        'site' => $siteResult,
        'forum' => $forumResult,
        'marketplace' => $marketResult,
    ];
}

function seedDemoUsers($db): array
{
    $users = [
        ['name' => 'Алексей Трейдер', 'username' => 'alex_trader', 'email' => 'alex.trader@example.local'],
        ['name' => 'Мария Dev', 'username' => 'maria_dev', 'email' => 'maria.dev@example.local'],
        ['name' => 'Игорь SEO', 'username' => 'igor_seo', 'email' => 'igor.seo@example.local'],
        ['name' => 'Кирилл Shop', 'username' => 'kirill_shop', 'email' => 'kirill.shop@example.local'],
    ];

    $result = [];
    foreach ($users as $row) {
        $existing = $db->findOne('users', ['username' => $row['username']]);
        if ($existing) {
            $result[] = $existing;
            continue;
        }

        $id = $db->insert('users', [
            'name' => $row['name'],
            'email' => $row['email'],
            'username' => $row['username'],
            'password' => password_hash(bin2hex(random_bytes(8)), PASSWORD_DEFAULT),
            'group_id' => 4,
            'status' => 'active',
            'avatar' => null,
            'bio' => 'Демо-пользователь для наполнения форума и маркетплейса.',
            'website' => null,
            'ip_address' => '127.0.0.1',
            'last_login' => null,
            'last_seen_at' => date('Y-m-d H:i:s'),
            'registered_at' => date('Y-m-d H:i:s', time() - random_int(86400, 86400 * 90)),
        ]);
        $row['id'] = $id;
        $row['group_id'] = 4;
        $result[] = $row;
    }

    return $result;
}


function seedSiteArticles($db, array $admin): array
{
    $categories = [
        ['name' => 'CMS и разработка', 'slug' => 'cms-development', 'description' => 'Практические материалы по настройке CMS, модулей и шаблонов.', 'sort_order' => 10],
        ['name' => 'Маркетплейс', 'slug' => 'marketplace-guides', 'description' => 'Цифровые товары, карточки, платежи и безопасность продаж.', 'sort_order' => 20],
        ['name' => 'Форум и сообщество', 'slug' => 'forum-community', 'description' => 'Модерация, антиспам, темы, участники и развитие сообщества.', 'sort_order' => 30],
        ['name' => 'Торговые роботы', 'slug' => 'trading-robots-blog', 'description' => 'MQL4/MQL5, индикаторы, уровни сессий и риск-менеджмент.', 'sort_order' => 40],
        ['name' => 'Безопасность', 'slug' => 'security-notes', 'description' => 'Защита файлов, логирование, права доступа и чистая установка.', 'sort_order' => 50],
    ];

    $categoryRows = [];
    foreach ($categories as $category) {
        $existing = $db->findOne('categories', ['slug' => $category['slug']]);
        if ($existing) {
            $categoryRows[$category['slug']] = $existing;
            continue;
        }

        $id = $db->insert('categories', [
            'parent_id' => null,
            'name' => $category['name'],
            'slug' => $category['slug'],
            'description' => $category['description'],
            'icon' => null,
            'image' => demoArticleImage($category['name'], 'Раздел', '#334155'),
            'meta_title' => $category['name'],
            'meta_description' => $category['description'],
            'meta_keywords' => '',
            'sort_order' => $category['sort_order'],
            'posts_count' => 0,
            'status' => 'active',
        ]);
        $category['id'] = $id;
        $categoryRows[$category['slug']] = $category;
    }

    $articles = demoArticles();
    $created = 0;
    $tagLinks = 0;

    foreach ($articles as $i => $article) {
        if ($db->findOne('posts', ['slug' => $article['slug']])) {
            continue;
        }

        $category = $categoryRows[$article['category_slug']] ?? reset($categoryRows);
        $accent = $article['accent'] ?? '#2f8fa3';
        $publishedAt = date('Y-m-d H:i:s', time() - (($i + 1) * 86400));

        $postId = $db->insert('posts', [
            'category_id' => (int)($category['id'] ?? 1),
            'user_id' => (int)($admin['id'] ?? 1),
            'title' => $article['title'],
            'slug' => $article['slug'],
            'content_type' => 'post',
            'show_on_home' => 1,
            'short_content' => $article['short'],
            'full_content' => $article['content'],
            'image' => demoArticleImage($article['title'], (string)($category['name'] ?? 'Статья'), $accent),
            'gallery' => null,
            'views' => random_int(80, 2400),
            'rating' => round(random_int(42, 50) / 10, 2),
            'votes_count' => random_int(3, 32),
            'comments_count' => 0,
            'meta_title' => $article['title'],
            'meta_description' => mb_substr(strip_tags($article['short']), 0, 220),
            'meta_keywords' => implode(', ', $article['tags']),
            'status' => 'published',
            'allow_comments' => 1,
            'is_fixed' => $i < 2 ? 1 : 0,
            'is_featured' => $i < 5 ? 1 : 0,
            'published_at' => $publishedAt,
            'created_at' => $publishedAt,
            'updated_at' => $publishedAt,
        ]);

        $created++;

        foreach ($article['tags'] as $tagName) {
            $tagId = ensureDemoTag($db, $tagName);
            if ($tagId > 0) {
                try {
                    $db->insert('post_tags', ['post_id' => $postId, 'tag_id' => $tagId]);
                    $tagLinks++;
                } catch (Throwable $e) {
                }
            }
        }

        try {
            $db->query("UPDATE {categories} SET posts_count = posts_count + 1 WHERE id = ?", [(int)($category['id'] ?? 0)]);
        } catch (Throwable $e) {
        }
    }

    return ['articles' => $created, 'categories' => count($categoryRows), 'tag_links' => $tagLinks];
}

function ensureDemoTag($db, string $name): int
{
    $name = trim($name);
    if ($name === '') {
        return 0;
    }

    $slug = demoSlug($name);
    $existing = $db->findOne('tags', ['slug' => $slug]);
    if ($existing) {
        return (int)$existing['id'];
    }

    try {
        return (int)$db->insert('tags', [
            'name' => $name,
            'slug' => $slug,
            'posts_count' => 0,
        ]);
    } catch (Throwable $e) {
        $existing = $db->findOne('tags', ['name' => $name]);
        return (int)($existing['id'] ?? 0);
    }
}

function demoSlug(string $text): string
{
    $map = [
        'а'=>'a','б'=>'b','в'=>'v','г'=>'g','д'=>'d','е'=>'e','ё'=>'e','ж'=>'zh','з'=>'z','и'=>'i','й'=>'y',
        'к'=>'k','л'=>'l','м'=>'m','н'=>'n','о'=>'o','п'=>'p','р'=>'r','с'=>'s','т'=>'t','у'=>'u','ф'=>'f',
        'х'=>'h','ц'=>'c','ч'=>'ch','ш'=>'sh','щ'=>'sch','ъ'=>'','ы'=>'y','ь'=>'','э'=>'e','ю'=>'yu','я'=>'ya',
    ];
    $text = function_exists('mb_strtolower') ? mb_strtolower($text, 'UTF-8') : strtolower($text);
    $text = strtr($text, $map);
    $text = preg_replace('/[^a-z0-9]+/i', '-', $text) ?: '';
    return trim($text, '-') ?: ('demo-' . substr(md5($text), 0, 8));
}

function demoArticleImage(string $title, string $category, string $accent): string
{
    $title = htmlspecialchars($title, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $category = htmlspecialchars($category, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $accent = preg_match('/^#[0-9a-fA-F]{6}$/', $accent) ? $accent : '#2f8fa3';

    $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="1100" height="620" viewBox="0 0 1100 620">'
        . '<defs><linearGradient id="g" x1="0" y1="0" x2="1" y2="1"><stop stop-color="' . $accent . '"/><stop offset="1" stop-color="#020617"/></linearGradient><pattern id="p" width="42" height="42" patternUnits="userSpaceOnUse"><path d="M42 0H0v42" fill="none" stroke="rgba(255,255,255,.08)" stroke-width="1"/></pattern></defs>'
        . '<rect width="1100" height="620" rx="44" fill="url(#g)"/>'
        . '<rect width="1100" height="620" fill="url(#p)"/>'
        . '<circle cx="930" cy="120" r="145" fill="rgba(255,255,255,.11)"/>'
        . '<circle cx="120" cy="530" r="180" fill="rgba(255,255,255,.08)"/>'
        . '<rect x="70" y="70" width="960" height="480" rx="34" fill="rgba(255,255,255,.10)" stroke="rgba(255,255,255,.25)"/>'
        . '<text x="110" y="145" fill="#ffffff" font-family="Arial, sans-serif" font-size="28" font-weight="700">DEMO ARTICLE</text>'
        . '<text x="110" y="232" fill="#ffffff" font-family="Arial, sans-serif" font-size="46" font-weight="800">' . $title . '</text>'
        . '<text x="110" y="304" fill="rgba(255,255,255,.82)" font-family="Arial, sans-serif" font-size="26">' . $category . '</text>'
        . '<rect x="110" y="405" width="240" height="58" rx="29" fill="rgba(255,255,255,.18)"/>'
        . '<text x="142" y="442" fill="#ffffff" font-family="Arial, sans-serif" font-size="21">Enix Platform demo</text>'
        . '</svg>';

    return 'data:image/svg+xml;base64,' . base64_encode($svg);
}

function demoArticles(): array
{
    return [
        [
            'title' => 'Как подготовить CMS к чистой установке без сюрпризов',
            'slug' => 'clean-install-cms-checklist',
            'category_slug' => 'cms-development',
            'accent' => '#0f4661',
            'short' => 'Чек-лист проверки установщика: таблицы, директории, кодировка, первый вход и дефолтные настройки.',
            'tags' => ['CMS', 'установка', 'чек-лист'],
            'content' => "<p>Чистая установка — лучший тест качества CMS. На обновлённой базе часть проблем маскируется миграциями, а на пустой базе сразу видно, какие таблицы, поля или директории забыты.</p><h2>Что проверить</h2><ul><li>создание всех таблиц;</li><li>кодировку стартовых данных;</li><li>права на директории uploads и cache;</li><li>первый вход администратора;</li><li>работу маршрутов /login, /forum и /marketplace.</li></ul><p>Хорошая практика — держать отдельный install-аудит после каждой крупной доработки.</p>",
        ],
        [
            'title' => 'Почему футер лучше хранить в управляемых секциях',
            'slug' => 'footer-builder-managed-sections',
            'category_slug' => 'cms-development',
            'accent' => '#8a5a20',
            'short' => 'Футер удобнее редактировать через секции: ссылки, контакты, текстовые блоки и отдельные строки.',
            'tags' => ['футер', 'шаблоны', 'админка'],
            'content' => "<p>Футер часто кажется мелочью, пока сайт не начинает расти. Управляемые секции позволяют менять ссылки и текст без правки шаблонов.</p><h2>Структура</h2><p>Оптимально иметь секции ссылок, текстовые блоки, контакты и отдельные строки вроде “Связь с редакцией”. Тогда футер остаётся стабильным, а промо-блоки можно включать отдельно.</p>",
        ],
        [
            'title' => 'Marketplace в CMS: минимальный набор для цифровых товаров',
            'slug' => 'marketplace-minimum-digital-products',
            'category_slug' => 'marketplace-guides',
            'accent' => '#7b4ab8',
            'short' => 'Каталог, карточка, файл, заказ, токен скачивания и журнал действий — база цифрового магазина.',
            'tags' => ['marketplace', 'цифровые товары', 'заказы'],
            'content' => "<p>Цифровой магазин должен не просто показывать карточки товаров. Он обязан безопасно принимать оплату и выдавать файл только покупателю.</p><h2>База</h2><ul><li>товары и категории;</li><li>файлы и версии;</li><li>заказы;</li><li>токены скачивания;</li><li>журнал платежей;</li><li>журнал скачиваний.</li></ul>",
        ],
        [
            'title' => 'Как оформить карточку товара, чтобы ей доверяли',
            'slug' => 'trusted-product-card-structure',
            'category_slug' => 'marketplace-guides',
            'accent' => '#2f8fa3',
            'short' => 'Версия, совместимость, лицензия, дата обновления и понятное описание повышают доверие.',
            'tags' => ['карточка товара', 'доверие', 'UX'],
            'content' => "<p>Карточка товара должна отвечать на вопросы покупателя до покупки. Чем меньше неопределённости, тем выше конверсия.</p><h2>Что добавить</h2><p>Цена, версия, совместимость, лицензия, скриншоты, инструкция, отзывы и условия поддержки. Для цифровых файлов важны также размер архива и дата обновления.</p>",
        ],
        [
            'title' => 'Форум после установки: как не оставить его пустым',
            'slug' => 'forum-demo-content-after-install',
            'category_slug' => 'forum-community',
            'accent' => '#be5b1f',
            'short' => 'Демо-разделы и первые темы помогают увидеть реальный внешний вид форума.',
            'tags' => ['форум', 'демо-контент', 'сообщество'],
            'content' => "<p>Пустой форум выглядит мёртвым даже при хорошем дизайне. Демо-темы помогают проверить списки, карточки, пагинацию и стили сообщений.</p><p>Важно, чтобы демо-контент запускался вручную и не смешивался с боевой базой без контроля администратора.</p>",
        ],
        [
            'title' => 'Anti-Spam: базовая защита: простые меры, которые реально помогают',
            'slug' => 'forum-antispam-basic-rules-basic-rules',
            'category_slug' => 'forum-community',
            'accent' => '#b45309',
            'short' => 'Honeypot, лимит ссылок, стоп-слова и премодерация новичков закрывают большую часть спама.',
            'tags' => ['антиспам', 'модерация', 'форум'],
            'content' => "<p>Первый уровень антиспама не обязан быть сложным. Даже простые правила резко снижают поток мусора.</p><ul><li>скрытое поле honeypot;</li><li>лимит ссылок;</li><li>стоп-слова;</li><li>премодерация первых сообщений;</li><li>лог срабатываний.</li></ul>",
        ],
        [
            'title' => 'Безопасная выдача файлов после оплаты',
            'slug' => 'secure-paid-file-delivery',
            'category_slug' => 'security-notes',
            'accent' => '#111827',
            'short' => 'Платные файлы нельзя отдавать напрямую из uploads. Нужны токены и проверка заказа.',
            'tags' => ['безопасность', 'скачивание', 'токены'],
            'content' => "<p>Прямая ссылка на файл в uploads — слабое место цифрового магазина. Файл должен отдаваться через контроллер, который проверяет пользователя, заказ, статус оплаты, токен и лимит скачиваний.</p><p>Журнал скачиваний помогает разбирать спорные ситуации и видеть злоупотребления.</p>",
        ],
        [
            'title' => 'Платёжный callback: что обязательно проверять',
            'slug' => 'payment-callback-validation',
            'category_slug' => 'security-notes',
            'accent' => '#991b1b',
            'short' => 'Подписи мало. Нужно проверять сумму, валюту, статус и повторные уведомления.',
            'tags' => ['платежи', 'callback', 'безопасность'],
            'content' => "<p>Callback платёжной системы — критическая точка. Нельзя переводить заказ в оплаченные только потому, что пришёл запрос.</p><h2>Проверки</h2><ul><li>подпись;</li><li>ID заказа;</li><li>сумма;</li><li>валюта;</li><li>статус;</li><li>повторный callback.</li></ul>",
        ],
        [
            'title' => 'MQL4-робот как цифровой товар: что указать в описании',
            'slug' => 'mql4-robot-product-description',
            'category_slug' => 'trading-robots-blog',
            'accent' => '#1d4ed8',
            'short' => 'Для торгового робота нужны таймфреймы, риски, совместимость, инструкция и предупреждение.',
            'tags' => ['MQL4', 'роботы', 'маркетплейс'],
            'content' => "<p>Покупатель торгового робота хочет понять не только цену, но и принцип работы. В описании стоит указать тип стратегии, таймфрейм, риски, лимиты спреда, поддерживаемые брокеры и инструкцию установки.</p><p>Обязательно добавляйте дисклеймер: торговля связана с риском.</p>",
        ],
        [
            'title' => 'Индикатор сессий: зачем отмечать диапазон времени на графике',
            'slug' => 'session-range-indicator-mt4',
            'category_slug' => 'trading-robots-blog',
            'accent' => '#2563eb',
            'short' => 'Диапазоны сессий помогают визуально видеть high-low зоны и реакцию цены.',
            'tags' => ['MT4', 'индикатор', 'сессии'],
            'content' => "<p>Индикатор сессий отмечает диапазон выбранного времени: например, high-low американского открытия или лондонского часа.</p><p>Такой инструмент удобен для визуальной разметки, но не является самостоятельной торговой системой.</p>",
        ],
        [
            'title' => 'Как делать отключаемые блоки шаблона',
            'slug' => 'toggleable-template-blocks',
            'category_slug' => 'cms-development',
            'accent' => '#475569',
            'short' => 'Лучше не удалять HTML из шаблона, а управлять блоками через настройки.',
            'tags' => ['шаблоны', 'настройки', 'CMS'],
            'content' => "<p>Отключаемые блоки — хороший способ держать шаблон гибким. Администратор может включить быстрые темы, теги или контактную строку без правки файлов.</p><p>Лучший вариант — хранить флаги в конфиге и не рендерить блок, если он выключен.</p>",
        ],
        [
            'title' => 'Почему демо-сидер лучше ручного наполнения',
            'slug' => 'demo-seeder-vs-manual-content',
            'category_slug' => 'cms-development',
            'accent' => '#0f766e',
            'short' => 'Сидер позволяет быстро проверить сайт, форум и маркетплейс после установки.',
            'tags' => ['сидер', 'демо', 'установка'],
            'content' => "<p>Ручное наполнение занимает время и часто получается неполным. Сидер за один запуск создаёт статьи, темы форума, товары, отзывы и тестовых пользователей.</p><p>Так проще увидеть реальные отступы, сетки, карточки и ошибки шаблона.</p>",
        ],
        [
            'title' => 'Права продавцов: только админ или открытый маркет',
            'slug' => 'marketplace-seller-mode-admin-only',
            'category_slug' => 'marketplace-guides',
            'accent' => '#4c1d95',
            'short' => 'Режим продавцов должен быть настройкой: только админ или админ и другие продавцы.',
            'tags' => ['продавцы', 'маркетплейс', 'права'],
            'content' => "<p>Не каждому сайту нужен полноценный маркетплейс с внешними продавцами. Иногда это просто магазин администратора.</p><p>Поэтому правильный режим: “Только админ” или “Админ и другие продавцы”. Это снижает риск случайных публикаций.</p>",
        ],
        [
            'title' => 'Какой статус заказа считать финальным',
            'slug' => 'order-statuses-marketplace',
            'category_slug' => 'marketplace-guides',
            'accent' => '#166534',
            'short' => 'pending_payment, paid, completed, refunded и manual_access закрывают основные сценарии.',
            'tags' => ['заказы', 'статусы', 'оплата'],
            'content' => "<p>Статусы заказа должны быть понятны администратору и коду. pending_payment означает ожидание оплаты, paid — подтверждение платежа, completed — доступ выдан, refunded — возврат, manual_access — ручная выдача.</p>",
        ],
        [
            'title' => 'Зачем нужен журнал скачиваний вложений форума',
            'slug' => 'forum-attachment-download-logs',
            'category_slug' => 'forum-community',
            'accent' => '#92400e',
            'short' => 'Лог скачиваний показывает, кто и когда забирал файл, и помогает расследовать жалобы.',
            'tags' => ['форум', 'вложения', 'логи'],
            'content' => "<p>Если форум разрешает вложения, стоит логировать скачивания. Это помогает видеть ошибки доступа, отсутствующие файлы и подозрительную активность.</p><p>Особенно важно закрыть прямой доступ к папке uploads/forum.</p>",
        ],
        [
            'title' => 'Как настроить премодерацию новых пользователей',
            'slug' => 'new-user-premoderation-forum',
            'category_slug' => 'forum-community',
            'accent' => '#dc2626',
            'short' => 'Первые сообщения новичков можно отправлять на проверку, не мешая постоянным участникам.',
            'tags' => ['премодерация', 'новички', 'форум'],
            'content' => "<p>Премодерация первых сообщений — мягкий способ защиты форума. Новички проходят фильтр, а активные участники продолжают общаться без задержек.</p><p>Настройка должна быть числом: сколько опубликованных сообщений нужно до свободной публикации.</p>",
        ],
        [
            'title' => 'Обложки статей: зачем они нужны даже в технической CMS',
            'slug' => 'article-cover-images-cms',
            'category_slug' => 'cms-development',
            'accent' => '#0891b2',
            'short' => 'Картинки помогают проверить карточки материалов и делают главную страницу живее.',
            'tags' => ['обложки', 'статьи', 'дизайн'],
            'content' => "<p>Даже технический сайт выигрывает от обложек. Они позволяют проверить пропорции карточек, сетку, ленивую загрузку и внешний вид ленты.</p><p>Для демо можно использовать SVG-заглушки, чтобы не зависеть от внешних файлов.</p>",
        ],
        [
            'title' => 'Что должно быть в админке обслуживания форума',
            'slug' => 'forum-maintenance-admin-tools',
            'category_slug' => 'forum-community',
            'accent' => '#334155',
            'short' => 'Перестройка статистики, поиск, очистка вложений и автозакрытие старых тем.',
            'tags' => ['обслуживание', 'форум', 'админка'],
            'content' => "<p>Форум со временем накапливает технический долг: счётчики, поисковый индекс, старые темы, сиротские вложения.</p><p>В админке обслуживания полезны кнопки: перестроить статистику, перестроить поиск, очистить вложения, закрыть старые темы.</p>",
        ],
        [
            'title' => 'Как не сломать старую базу при добавлении новых модулей',
            'slug' => 'safe-module-migrations',
            'category_slug' => 'security-notes',
            'accent' => '#1f2937',
            'short' => 'Новые поля должны добавляться страховочными миграциями и присутствовать в чистом install.',
            'tags' => ['миграции', 'база данных', 'обновления'],
            'content' => "<p>Когда модуль развивается, база должна обновляться в двух сценариях: старая установка и чистый install.</p><p>Ошибка часто появляется там, где поле добавили через ALTER для старых баз, но забыли добавить в первичный CREATE TABLE.</p>",
        ],
        [
            'title' => 'Какие файлы разрешать в цифровом магазине',
            'slug' => 'allowed-digital-product-extensions',
            'category_slug' => 'security-notes',
            'accent' => '#0f172a',
            'short' => 'ZIP, PDF, TXT, MQ4/MQ5 можно разрешить, но исполняемые форматы лучше блокировать.',
            'tags' => ['файлы', 'безопасность', 'магазин'],
            'content' => "<p>Для цифрового магазина важно ограничить расширения. ZIP, PDF, TXT, MQ4 и MQ5 подходят для большинства сценариев. А вот PHP, JS, HTML, EXE и SH лучше блокировать или хранить только внутри архива.</p>",
        ],
        [
            'title' => 'Почему 404 после логина часто означает SQL-ошибку',
            'slug' => 'login-404-sql-error-debug',
            'category_slug' => 'security-notes',
            'accent' => '#7f1d1d',
            'short' => 'Если общий обработчик ошибок маскирует исключение, пользователь видит 404 вместо причины.',
            'tags' => ['логин', '404', 'debug'],
            'content' => "<p>Иногда после отправки формы входа пользователь видит 404, хотя маршрут существует. Причина может быть в исключении внутри авторизации: например, код обновляет поле, которого нет в чистой таблице users.</p><p>Поэтому при чистом install важно проверять не только страницы, но и POST-сценарии.</p>",
        ],
    ];
}

function seedForum($db, array $config, array $admin, array $demoUsers): array
{
    $stats = new \Enix\Services\Forum\ForumStatsService($db);
    $topicService = new \Enix\Services\Forum\ForumTopicService($db, $stats, array_merge($config, [
        'forum_require_moderation_topics' => false,
        'forum_require_moderation_posts' => false,
        'forum_new_user_moderation_posts' => 0,
        'forum_flood_seconds' => 0,
        'forum_max_links_per_post' => 0,
    ]));

    $sections = [
        ['name' => 'Инвестиции и платежные системы', 'slug' => 'invest-payments', 'description' => 'Обсуждение цифровых товаров, оплат, рисков и сервисов.', 'sort_order' => 20],
        ['name' => 'Вебмастерская и CMS', 'slug' => 'webmaster-cms', 'description' => 'Практика по CMS, модулям, шаблонам, безопасности и монетизации.', 'sort_order' => 30],
        ['name' => 'Торговые роботы и автоматизация', 'slug' => 'trading-robots', 'description' => 'MQL, торговые роботы, риск-менеджмент и тестирование стратегий.', 'sort_order' => 40],
    ];

    $sectionRows = [];
    foreach ($sections as $section) {
        $existing = $db->findOne('forum_sections', ['slug' => $section['slug']]);
        if ($existing) {
            $sectionRows[$section['slug']] = $existing;
            continue;
        }

        $id = $db->insert('forum_sections', [
            'parent_id' => null,
            'type' => 'forum',
            'name' => $section['name'],
            'slug' => $section['slug'],
            'description' => $section['description'],
            'external_url' => null,
            'access_level' => 'public',
            'status' => 'active',
            'rules_title' => 'Правила раздела',
            'rules_text' => 'Публикуйте только оригинальные описания, не копируйте чужие карточки и не размещайте сомнительные предложения.',
            'require_topic_prefix' => 0,
            'sort_order' => $section['sort_order'],
            'topics_count' => 0,
            'posts_count' => 0,
            'last_topic_id' => null,
            'last_post_id' => null,
            'last_post_at' => null,
            'created_at' => date('Y-m-d H:i:s'),
            'updated_at' => date('Y-m-d H:i:s'),
        ]);
        $section['id'] = $id;
        $sectionRows[$section['slug']] = $section;
    }

    $topics = demoForumTopics();
    $created = 0;
    $replies = 0;

    foreach ($topics as $i => $topic) {
        if ($db->findOne('forum_topics', ['title' => $topic['title']])) {
            continue;
        }

        $section = $sectionRows[$topic['section']] ?? reset($sectionRows);
        $user = $i % 4 === 0 ? $admin : ($demoUsers[$i % max(1, count($demoUsers))] ?? $admin);

        $topicId = $topicService->createTopic($section, $user, [
            'title' => $topic['title'],
            'content' => $topic['content'],
            'prefix_id' => 0,
            'save_draft' => false,
        ]);

        if ($topicId <= 0) {
            continue;
        }

        $created++;
        $topicRow = $db->findOne('forum_topics', ['id' => $topicId]);
        if ($topicRow) {
            foreach ($topic['replies'] as $r => $reply) {
                $replyUser = $demoUsers[($i + $r) % max(1, count($demoUsers))] ?? $admin;
                $postId = $topicService->createReply($topicRow, $replyUser, [
                    'content' => $reply,
                    'reply_to_id' => 0,
                    'save_draft' => false,
                ]);
                if ($postId > 0) {
                    $replies++;
                }
            }
        }
    }

    foreach ($sectionRows as $section) {
        $stats->syncSection((int)$section['id']);
    }

    return ['topics' => $created, 'replies' => $replies, 'sections' => count($sectionRows)];
}

function demoForumTopics(): array
{
    return [
        [
            'section' => 'invest-payments',
            'title' => 'Как безопасно покупать цифровые товары на маркетплейсе: чек-лист перед оплатой',
            'content' => "Собрал базовый чек-лист для покупателя цифровых товаров:\n\n1. Смотреть дату обновления товара.\n2. Проверять описание лицензии.\n3. Не покупать без понятного способа получения файла.\n4. Сохранять номер заказа и чек.\n5. Читать отзывы, но не верить им вслепую.\n\nВ нашем маркетплейсе особенно важно показывать версию, дату обновления и условия поддержки — это сразу повышает доверие.",
            'replies' => [
                'Я бы ещё добавил пункт про лимит скачиваний и срок действия ссылки. Покупатель должен видеть это до оплаты.',
                'Для файлов с роботами и скриптами полезно показывать хеш архива, чтобы исключить подмену.'
            ],
        ],
        [
            'section' => 'webmaster-cms',
            'title' => 'Какие блоки нужны на главной CMS, чтобы сайт не выглядел пустым после установки',
            'content' => "После чистой установки CMS часто выглядит слишком стерильно. Минимальный набор блоков, который оживляет сайт:\n\n- последние материалы;\n- быстрые темы;\n- карточки разделов;\n- форумная активность;\n- товары из маркетплейса;\n- связь с редакцией.\n\nГлавное — не дублировать одну и ту же ленту в пяти местах.",
            'replies' => [
                'Согласен. Особенно хорошо работает блок “последние обсуждения”, если форум уже включен по умолчанию.',
                'Быстрые темы лучше делать отключаемыми, иначе через пару месяцев они превращаются в визуальный шум.'
            ],
        ],
        [
            'section' => 'trading-robots',
            'title' => 'MQL4 советник: как оформить карточку товара, чтобы покупатель понял логику робота',
            'content' => "Для торгового робота в карточке товара нужны не только скриншоты. Я бы добавил:\n\n- таймфреймы;\n- тип стратегии;\n- риск на сделку;\n- ограничение по спреду;\n- описание сетки/усреднения;\n- тест на истории;\n- инструкцию установки.\n\nБез этого карточка выглядит как обычный архив без доверия.",
            'replies' => [
                'Да, и обязательно предупреждение: прошлые результаты не гарантируют прибыль.',
                'Хорошо бы показывать поддерживаемые терминалы: MT4, MT5, RoboForex, Alpari и т.д.'
            ],
        ],
        [
            'section' => 'invest-payments',
            'title' => 'Как бороться с фейковыми отзывами в магазине цифровых товаров',
            'content' => "Вижу три рабочих варианта:\n\n1. Отзыв только после покупки.\n2. Премодерация первого отзыва пользователя.\n3. Ответ продавца на отзыв.\n\nЕсли оставить отзывы полностью открытыми, маркет быстро превращается в свалку рекламы.",
            'replies' => [
                'Ещё полезно показывать значок “покупатель подтверждён”.',
                'На старте можно включить премодерацию всех отзывов, а потом ослабить.'
            ],
        ],
        [
            'section' => 'webmaster-cms',
            'title' => 'Форум как модуль CMS: какие функции нужны в первую очередь',
            'content' => "На мой взгляд, первые функции форума:\n\n- разделы;\n- темы;\n- ответы;\n- модерация;\n- жалобы;\n- вложения;\n- антиспам;\n- уведомления.\n\nКрасивые бейджи и реакции можно делать потом, а вот вложения и антиспам лучше не откладывать.",
            'replies' => [
                'Полностью. Без антиспама публичный форум долго не живёт.',
                'Ещё важна кнопка “перестроить статистику”, иначе после импортов счётчики часто врут.'
            ],
        ],
        [
            'section' => 'trading-robots',
            'title' => 'Нужна ли привязка лицензии торгового робота к домену или терминалу',
            'content' => "Для CMS-плагина логично привязывать к домену, а для торгового робота — к счёту или железу. Но слишком жёсткая лицензия раздражает покупателя.\n\nКомпромисс: 2–3 активации и ручной сброс через поддержку.",
            'replies' => [
                'Да, сброс активации в админке маркетплейса обязателен.',
                'Для MQL ещё можно добавить проверку номера счёта и названия брокера.'
            ],
        ],
        [
            'section' => 'invest-payments',
            'title' => 'Что лучше показывать в карточке заказа после оплаты',
            'content' => "После оплаты покупатель должен видеть:\n\n- статус заказа;\n- ссылку на скачивание;\n- срок действия ссылки;\n- лимит скачиваний;\n- лицензионный ключ;\n- историю скачиваний;\n- контакты поддержки.\n\nЭто снижает количество вопросов “где мой файл?”.",
            'replies' => [
                'История скачиваний очень помогает при спорных ситуациях.',
                'Хорошо бы рядом показывать кнопку “обновить токен”, но только для админа.'
            ],
        ],
        [
            'section' => 'webmaster-cms',
            'title' => 'Демо-контент после установки: нужен или лишний?',
            'content' => "Я считаю, что демо-контент нужен, но только отключаемый. Пустая CMS не показывает возможностей шаблонов, а заполненная сразу раскрывает сетки, карточки, форум и маркет.\n\nГлавное — не пихать демо в боевую установку без кнопки очистки.",
            'replies' => [
                'Да, демо должно запускаться вручную из админки.',
                'И желательно помечать все записи префиксом DEMO, чтобы потом легко удалить.'
            ],
        ],
        [
            'section' => 'trading-robots',
            'title' => 'Какой формат архива лучше для цифрового товара: zip, rar или 7z',
            'content' => "Для маркетплейса проще всего zip: открывается везде, нормально индексируется антивирусами и меньше вопросов у пользователей.\n\nRAR и 7z можно оставить как дополнительные, но zip должен быть основным форматом.",
            'replies' => [
                'Согласен. Ещё нужно запрещать исполняемые файлы в публичных загрузках.',
                'Для MQL-файлов лучше архивировать вместе с инструкцией install.txt.'
            ],
        ],
        [
            'section' => 'webmaster-cms',
            'title' => 'Какие статусы товара нужны в маркетплейсе CMS',
            'content' => "Минимальный набор статусов:\n\n- draft;\n- pending;\n- published;\n- hidden;\n- rejected;\n- archived.\n\nДля заказов отдельно нужны pending_payment, paid, completed, refunded и manual_access.",
            'replies' => [
                'manual_access — полезная штука, если оплату приняли вне сайта.',
                'archived лучше не удалять физически, чтобы не ломать старые заказы.'
            ],
        ],
    ];
}

function seedMarketplace($db, array $admin): array
{
    $storage = new \Enix\Services\Marketplace\MarketplaceStorageService($db, ROOT_DIR);
    $storage->ensureSchema();

    $settings = [
        'currency' => 'RUB',
        'moderate_products' => false,
        'allowed_extensions' => 'zip,rar,7z,pdf,txt,mq4,mq5,ex4,ex5',
    ];

    $products = demoProducts();
    $created = 0;
    $files = 0;
    $images = 0;
    $reviews = 0;

    foreach ($products as $product) {
        if ($db->findOne('marketplace_products', ['title' => $product['title']])) {
            continue;
        }

        $productId = $storage->saveProduct(array_merge($product, [
            'status' => 'published',
            'is_active' => 1,
            'author_name' => $product['author_name'] ?? 'Demo Market',
            'rating_avg' => $product['rating_avg'] ?? 4.7,
            'rating_count' => $product['rating_count'] ?? random_int(3, 24),
            'sales_count' => $product['sales_count'] ?? random_int(4, 86),
            'downloads_count' => $product['downloads_count'] ?? random_int(6, 120),
            'views_count' => $product['views_count'] ?? random_int(120, 2200),
            'published_at' => date('Y-m-d H:i:s', time() - random_int(86400, 86400 * 60)),
        ]), $settings);

        if ($productId <= 0) {
            continue;
        }

        $created++;

        $image = demoSvgDataUri($product['title'], $product['category'], $product['accent'] ?? '#2f8fa3');
        $storage->addProductImage($productId, $image, 'Демо-обложка', 'Синтетическая обложка товара', true);
        $images++;

        $detailImage = demoSvgDataUri($product['title'] . ' • preview', 'Галерея / ' . $product['category'], $product['accent'] ?? '#2f8fa3');
        $storage->addProductImage($productId, $detailImage, 'Галерея товара', 'Дополнительное демо-изображение карточки товара', false);
        $images++;

        $fileName = ($product['file_slug'] ?? ('demo-product-' . $productId)) . '.zip';
        $storage->addFile($productId, (string)($product['version'] ?? '2.1.0'), 'Основной архив', '/uploads/marketplace/files/' . $fileName, $fileName, random_int(450000, 8500000), 'application/zip', true);
        $files++;

        $storage->addReview(['id' => $productId], $admin, 5, 'Демо-отзыв', 'Карточка добавлена для проверки внешнего вида маркетплейса: описание, рейтинг, файл, версия и цена отображаются корректно.', false);
        $reviews++;
    }

    return ['products' => $created, 'files' => $files, 'images' => $images, 'reviews' => $reviews];
}

function demoProducts(): array
{
    return [
        [
            'title' => 'MQL4 Grid Risk Panel Pro',
            'category' => 'Торговые роботы',
            'category_slug' => 'trading-robots',
            'short_description' => 'Панель контроля сетки, просадки, общего лота и аварийного закрытия.',
            'description' => "Демо-карточка цифрового товара для проверки маркетплейса.\n\nВозможности:\n- контроль общей просадки;\n- лимит открытых ордеров;\n- аварийное закрытие корзины;\n- визуальная панель на графике;\n- инструкция по установке.\n\nТовар синтетический, не является реальным продуктом с внешних площадок.",
            'price' => 1490,
            'version' => '1.4.2',
            'compatibility' => 'MetaTrader 4',
            'license' => '1 пользователь / 3 активации',
            'accent' => '#0f4661',
            'file_slug' => 'mql4-grid-risk-panel-pro',
            'is_featured' => 1,
        ],
        [
            'title' => 'SEO Quick Audit Kit для CMS',
            'category' => 'Вебмастеру',
            'category_slug' => 'webmaster-tools',
            'short_description' => 'Набор чек-листов и шаблонов для быстрой проверки сайта перед запуском.',
            'description' => "В комплекте:\n- чек-лист технического SEO;\n- карта редиректов;\n- шаблон аудита мета-тегов;\n- рекомендации по sitemap и robots.txt;\n- пример отчёта для клиента.\n\nПодходит для демо-раздела маркетплейса CMS.",
            'price' => 590,
            'version' => '2.1.0',
            'compatibility' => 'Любая CMS',
            'license' => 'Personal',
            'accent' => '#7b4ab8',
            'file_slug' => 'seo-quick-audit-kit',
        ],
        [
            'title' => 'Enix Platform Footer Builder Pack',
            'category' => 'Модули CMS',
            'category_slug' => 'cms-modules',
            'short_description' => 'Шаблоны секций футера: ссылки, контакты, дисклеймеры и редакционная строка.',
            'description' => "Пакет демонстрирует, как может выглядеть товар-модуль:\n- секции ссылок;\n- блок связи с редакцией;\n- быстрые контакты;\n- JSON-конфигурация;\n- инструкция внедрения.\n\nСодержимое демо, создано специально для проверки интерфейса.",
            'price' => 790,
            'version' => '1.0.3',
            'compatibility' => 'Enix Platform 1.x',
            'license' => 'Standard',
            'accent' => '#8a5a20',
            'file_slug' => 'enix-platform-footer-builder-pack',
            'is_featured' => 1,
        ],
        [
            'title' => 'Telegram Notify Bridge',
            'category' => 'Интеграции',
            'category_slug' => 'integrations',
            'short_description' => 'Заготовка для уведомлений о заказах, комментариях и новых темах в Telegram.',
            'description' => "Демо-интеграция для карточки маркетплейса:\n- уведомление о новом заказе;\n- уведомление о регистрации;\n- уведомление о жалобе на форуме;\n- шаблоны сообщений;\n- пример настройки токена бота.",
            'price' => 1190,
            'version' => '0.9.8',
            'compatibility' => 'PHP 8.1+',
            'license' => 'Developer',
            'accent' => '#2f8fa3',
            'file_slug' => 'telegram-notify-bridge',
        ],
        [
            'title' => 'Marketplace Hardening Checklist',
            'category' => 'Безопасность',
            'category_slug' => 'security',
            'short_description' => 'PDF-чеклист для проверки платежей, скачиваний, токенов и логов.',
            'description' => "Чеклист помогает проверить цифровой магазин перед запуском:\n- callback платежей;\n- проверка суммы и валюты;\n- токены скачиваний;\n- закрытие прямого доступа к файлам;\n- журнал скачиваний;\n- ручная выдача доступа.",
            'price' => 390,
            'version' => '1.2',
            'compatibility' => 'PDF / DOCX',
            'license' => 'Personal',
            'accent' => '#111827',
            'file_slug' => 'marketplace-hardening-checklist',
        ],
        [
            'title' => 'Forum Anti-Spam Ruleset',
            'category' => 'Форум',
            'category_slug' => 'forum',
            'short_description' => 'Набор правил антиспама: стоп-слова, лимиты ссылок, премодерация новичков.',
            'description' => "Демо-набор правил для форумного модуля:\n- honeypot;\n- лимит ссылок;\n- стоп-слова;\n- премодерация первых сообщений;\n- журнал срабатываний;\n- рекомендации для модераторов.",
            'price' => 490,
            'version' => '1.1.0',
            'compatibility' => 'Enix Platform Forum',
            'license' => 'Standard',
            'accent' => '#be5b1f',
            'file_slug' => 'forum-antispam-ruleset',
        ],
        [
            'title' => 'Landing Blocks Minimal UI',
            'category' => 'Шаблоны',
            'category_slug' => 'templates',
            'short_description' => 'Минималистичные блоки для лендинга: герой, тарифы, FAQ, отзывы.',
            'description' => "Пакет UI-блоков для проверки карточек шаблонов:\n- hero-блок;\n- секция тарифов;\n- FAQ;\n- отзывы;\n- CTA;\n- адаптивная сетка.\n\nВсе тексты и макеты демонстрационные.",
            'price' => 990,
            'version' => '3.0.0',
            'compatibility' => 'HTML / CSS',
            'license' => 'Commercial',
            'accent' => '#475569',
            'file_slug' => 'landing-blocks-minimal-ui',
        ],
        [
            'title' => 'Content Import Cleaner',
            'category' => 'Импорт',
            'category_slug' => 'import',
            'short_description' => 'Утилита нормализации дат, тегов и категорий после импорта старой базы.',
            'description' => "Сценарий товара для CMS-админов:\n- чистка нулевых дат;\n- нормализация slug;\n- маппинг категорий;\n- импорт тегов;\n- лог ошибок;\n- режим предпросмотра.",
            'price' => 1290,
            'version' => '1.7.5',
            'compatibility' => 'Enix Platform / DLE import',
            'license' => '1 сайт',
            'accent' => '#166534',
            'file_slug' => 'content-import-cleaner',
            'is_featured' => 1,
        ],
        [
            'title' => 'Payment Callback Tester',
            'category' => 'Платежи',
            'category_slug' => 'payments',
            'short_description' => 'Тестовый набор для проверки callback-ов: сумма, валюта, подпись, дубль.',
            'description' => "Демо-набор для разработчика маркетплейса:\n- тест успешного callback;\n- тест неверной подписи;\n- тест другой валюты;\n- тест повторного callback;\n- логирование payload;\n- инструкция проверки.",
            'price' => 690,
            'version' => '2.1.0',
            'compatibility' => 'PHP 8.1+',
            'license' => 'Developer',
            'accent' => '#b45309',
            'file_slug' => 'payment-callback-tester',
        ],
        [
            'title' => 'MT4 Session Levels Indicator',
            'category' => 'Торговые роботы',
            'category_slug' => 'trading-robots',
            'short_description' => 'Индикатор зон сессий: Лондон, Америка, азиатский диапазон.',
            'description' => "Демо-карточка для торгового раздела:\n- отметка диапазона сессии;\n- прямоугольники high-low;\n- настройки времени терминала;\n- цвета зон;\n- инструкция по установке в MT4.\n\nНе является финансовой рекомендацией.",
            'price' => 890,
            'version' => '1.3.1',
            'compatibility' => 'MetaTrader 4',
            'license' => 'Personal',
            'accent' => '#1d4ed8',
            'file_slug' => 'mt4-session-levels-indicator',
        ],
    ];
}

function demoSvgDataUri(string $title, string $category, string $accent): string
{
    $title = htmlspecialchars($title, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $category = htmlspecialchars($category, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $accent = preg_match('/^#[0-9a-fA-F]{6}$/', $accent) ? $accent : '#2f8fa3';
    $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="900" height="520" viewBox="0 0 900 520">'
        . '<defs><linearGradient id="g" x1="0" y1="0" x2="1" y2="1"><stop stop-color="' . $accent . '"/><stop offset="1" stop-color="#111827"/></linearGradient></defs>'
        . '<rect width="900" height="520" rx="38" fill="url(#g)"/>'
        . '<circle cx="780" cy="100" r="90" fill="rgba(255,255,255,.12)"/>'
        . '<circle cx="120" cy="430" r="130" fill="rgba(255,255,255,.08)"/>'
        . '<rect x="58" y="60" width="784" height="400" rx="28" fill="rgba(255,255,255,.10)" stroke="rgba(255,255,255,.25)"/>'
        . '<text x="88" y="130" fill="#ffffff" font-family="Arial, sans-serif" font-size="30" font-weight="700">DEMO MARKET</text>'
        . '<text x="88" y="210" fill="#ffffff" font-family="Arial, sans-serif" font-size="42" font-weight="700">' . $title . '</text>'
        . '<text x="88" y="272" fill="rgba(255,255,255,.82)" font-family="Arial, sans-serif" font-size="24">' . $category . '</text>'
        . '<rect x="88" y="340" width="210" height="54" rx="27" fill="rgba(255,255,255,.18)"/>'
        . '<text x="116" y="374" fill="#ffffff" font-family="Arial, sans-serif" font-size="20">digital product</text>'
        . '</svg>';

    return 'data:image/svg+xml;base64,' . base64_encode($svg);
}

?>
<!doctype html>
<html lang="ru">
<head>
    <meta charset="utf-8">
    <title>Демо-наполнение CMS</title>
    <style>
        body{font-family:Arial,sans-serif;background:#f6f7fb;margin:0;padding:40px;color:#111827}
        .card{max-width:880px;margin:0 auto;background:#fff;border:1px solid #e5e7eb;border-radius:16px;padding:28px;box-shadow:0 10px 30px rgba(15,23,42,.08)}
        h1{margin:0 0 10px}
        p{line-height:1.55;color:#475569}
        button{border:0;border-radius:10px;background:#111827;color:#fff;padding:13px 18px;font-weight:700;cursor:pointer}
        .ok{background:#ecfdf5;border:1px solid #bbf7d0;color:#14532d;padding:14px;border-radius:12px;margin:16px 0}
        .err{background:#fef2f2;border:1px solid #fecaca;color:#7f1d1d;padding:14px;border-radius:12px;margin:16px 0}
        code{background:#f1f5f9;padding:2px 6px;border-radius:6px}
        ul{line-height:1.7}
    </style>
</head>
<body>
<div class="card">
    <h1>Демо-наполнение Enix Platform</h1>
    <p>Сидер добавляет синтетические темы форума и карточки товаров маркетплейса. Контент создан специально для демо и не копирует сторонние сайты.</p>

    <?php if ($result && !empty($result['error'])): ?>
        <div class="err"><?= htmlspecialchars((string)$result['error']) ?></div>
    <?php elseif ($done): ?>
        <div class="ok">
            <strong>Готово.</strong><br>
            Пользователей: <?= (int)$result['users'] ?><br>
            Сайт: <?= (int)$result['site']['articles'] ?> статей, <?= (int)$result['site']['categories'] ?> категорий, <?= (int)$result['site']['tag_links'] ?> связей с тегами<br>
            Форум: <?= (int)$result['forum']['topics'] ?> тем, <?= (int)$result['forum']['replies'] ?> ответов, <?= (int)$result['forum']['sections'] ?> раздела<br>
            Marketplace: <?= (int)$result['marketplace']['products'] ?> товаров, <?= (int)$result['marketplace']['files'] ?> файлов, <?= (int)$result['marketplace']['images'] ?> картинок, <?= (int)$result['marketplace']['reviews'] ?> отзывов
        </div>
        <p><a href="../forum">Открыть форум</a> · <a href="../marketplace">Открыть marketplace</a> · <a href="index.php">В админку</a></p>
    <?php else: ?>
        <ul>
            <li>Будет создано минимум 20 статей сайта с SVG-обложками.</li>
            <li>Каждый товар маркетплейса получит минимум 2 сгенерированные картинки.</li>
            <li>Будет создано минимум 10 тем форума.</li>
            <li>Будет создано 10 карточек товаров маркетплейса.</li>
            <li>Если сидер уже запускался, дубли по названиям не создаются.</li>
            <li>Демо-пользователи имеют email вида <code>@example.local</code>.</li>
        </ul>
        <form method="post">
            <button type="submit">Заполнить демо-контентом</button>
        </form>
    <?php endif; ?>
</div>
</body>
</html>
