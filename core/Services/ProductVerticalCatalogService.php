<?php
namespace Enix\Services;

use Enix\Core\ConfigVault;
use Enix\Security\ClientIpResolver;
use Throwable;

/**
 * ENIX 2.3.46n16: единый продуктовый слой профильных вертикалей.
 *
 * Сервис не подменяет существующие профильные модули. Он даёт общий каталог,
 * fallback-публичные страницы, единый lead-flow и данные для QA так, чтобы
 * активная вертикаль была не только шаблоном, а завершённым пользовательским
 * сценарием: список → карточка → форма → заявка → админский контроль.
 */
final class ProductVerticalCatalogService
{
    private $db;
    private string $rootDir;
    private array $config = [];

    /** @var array<string,array<string,mixed>> */
    private array $definitions;

    public function __construct($db = null, ?string $rootDir = null)
    {
        $this->db = $db;
        $this->rootDir = rtrim($rootDir ?: (defined('ROOT_DIR') ? ROOT_DIR : dirname(__DIR__, 2)), '/\\');
        try {
            $this->config = ConfigVault::load($this->rootDir . '/data');
        } catch (Throwable $e) {
            $this->config = (array)($GLOBALS['config'] ?? []);
        }
        $this->definitions = $this->buildDefinitions();
    }

    /** @return array<string,array<string,mixed>> */
    public function definitions(): array
    {
        return $this->definitions;
    }

    /** @return array<string,mixed> */
    public function get(string $slug): array
    {
        $slug = $this->normalizeSlug($slug);
        return $this->definitions[$slug] ?? [];
    }

    /** @return array<string,mixed> */
    public function byRoute(string $route): array
    {
        $route = trim($route, '/');
        foreach ($this->definitions as $slug => $definition) {
            foreach ((array)($definition['routes'] ?? []) as $candidate) {
                if (trim((string)$candidate, '/') === $route) {
                    return $definition + ['slug' => $slug];
                }
            }
        }
        return [];
    }

    /** @return array<int,array<string,mixed>> */
    public function items(string $slug, int $limit = 24): array
    {
        $slug = $this->normalizeSlug($slug);
        $definition = $this->get($slug);
        if (!$definition) {
            return [];
        }

        $table = (string)($definition['table'] ?? '');
        $statusColumn = (string)($definition['status_column'] ?? 'status');
        $items = [];
        if ($this->db !== null && $table !== '') {
            try {
                $conditions = [];
                if ($statusColumn !== '') {
                    $conditions[$statusColumn] = 'published';
                }
                $rows = $this->db->findAll($table, $conditions, ['order' => 'id DESC', 'limit' => max(1, $limit)]);
                foreach ((array)$rows as $row) {
                    if (is_array($row)) {
                        $items[] = $this->normalizeItem($slug, $row, $definition);
                    }
                }
            } catch (Throwable $e) {
                $items = [];
            }
        }

        if (!$items) {
            $items = (array)($definition['sample_items'] ?? []);
        }

        return array_values(array_slice($items, 0, max(1, $limit)));
    }

    /** @return array<string,mixed>|null */
    public function item(string $slug, string $itemSlugOrId): ?array
    {
        $slug = $this->normalizeSlug($slug);
        $definition = $this->get($slug);
        if (!$definition) {
            return null;
        }
        $value = trim($itemSlugOrId);
        if ($value === '') {
            return null;
        }

        $table = (string)($definition['table'] ?? '');
        if ($this->db !== null && $table !== '') {
            foreach ($this->lookupConditions($value) as $conditions) {
                try {
                    $row = $this->db->findOne($table, $conditions);
                    if (is_array($row) && $row) {
                        return $this->normalizeItem($slug, $row, $definition);
                    }
                } catch (Throwable $e) {
                    break;
                }
            }
        }

        foreach ($this->items($slug, 50) as $item) {
            if ((string)($item['slug'] ?? '') === $value || (string)($item['id'] ?? '') === $value) {
                return $item;
            }
        }
        return null;
    }

    /** @return array<string,mixed> */
    public function saveLead(string $slug, array $payload): array
    {
        $slug = $this->normalizeSlug($slug);
        $definition = $this->get($slug);
        if (!$definition) {
            return ['ok' => false, 'message' => 'Неизвестная вертикаль.'];
        }

        $name = trim((string)($payload['name'] ?? $payload['client_name'] ?? ''));
        $email = trim((string)($payload['email'] ?? ''));
        $phone = trim((string)($payload['phone'] ?? ''));
        $message = trim((string)($payload['message'] ?? $payload['comment'] ?? ''));
        $itemId = (int)($payload['item_id'] ?? 0);
        $itemTitle = trim((string)($payload['item_title'] ?? ''));
        $workflow = trim((string)($payload['workflow'] ?? 'lead')) ?: 'lead';

        if ($name === '' || ($email === '' && $phone === '')) {
            return ['ok' => false, 'message' => 'Укажите имя и телефон или email.'];
        }
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['ok' => false, 'message' => 'Некорректный email.'];
        }

        $lead = [
            'vertical' => $slug,
            'vertical_title' => (string)($definition['title'] ?? \Enix\Modules\TemplateDisplayCatalog::title((string)$slug, $this->rootDir . '/templates', 'Профильная вертикаль')),
            'workflow' => $workflow,
            'item_id' => $itemId,
            'item_title' => $itemTitle,
            'client_name' => $name,
            'client_email' => $email,
            'client_phone' => $phone,
            'message' => $message,
            'status' => 'new',
            'source_url' => (string)($_SERVER['REQUEST_URI'] ?? ''),
            'ip_address' => $this->clientIp(),
            'user_agent' => substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255),
            'created_at' => date('Y-m-d H:i:s'),
            'updated_at' => date('Y-m-d H:i:s'),
        ];

        if ($this->db !== null) {
            try {
                $id = $this->db->insert('product_vertical_leads', $lead);
                $this->logEvent('lead_created', ['id' => $id, 'vertical' => $slug, 'workflow' => $workflow]);
                return ['ok' => true, 'id' => $id, 'message' => 'Заявка сохранена. Администратор увидит её в центре вертикалей.'];
            } catch (Throwable $e) {
                // Ни одна публичная форма не должна ломаться из-за не применённой миграции.
            }
        }

        $id = $this->appendLeadFallback($lead);
        $this->logEvent('lead_created_fallback', ['id' => $id, 'vertical' => $slug, 'workflow' => $workflow]);
        return ['ok' => true, 'id' => $id, 'message' => 'Заявка сохранена в резервном файловом журнале.'];
    }

    /** @return array<int,array<string,mixed>> */
    public function recentLeads(int $limit = 50): array
    {
        if ($this->db !== null) {
            try {
                $rows = $this->db->findAll('product_vertical_leads', [], ['order' => 'id DESC', 'limit' => max(1, $limit)]);
                if (is_array($rows) && $rows) {
                    return $rows;
                }
            } catch (Throwable $e) {
                // fallback below
            }
        }
        $rows = $this->readFallbackLeads();
        usort($rows, static fn(array $a, array $b): int => ((int)($b['id'] ?? 0) <=> (int)($a['id'] ?? 0)));
        return array_slice($rows, 0, max(1, $limit));
    }

    /** @return array<string,mixed> */
    public function leadSummary(): array
    {
        $rows = $this->recentLeads(500);
        $byVertical = [];
        $new = 0;
        foreach ($rows as $row) {
            $vertical = (string)($row['vertical'] ?? 'unknown');
            $byVertical[$vertical] = ($byVertical[$vertical] ?? 0) + 1;
            if ((string)($row['status'] ?? 'new') === 'new') {
                $new++;
            }
        }
        return [
            'total' => count($rows),
            'new' => $new,
            'by_vertical' => $byVertical,
        ];
    }

    /** @return array<int,array<string,mixed>> */
    private function lookupConditions(string $value): array
    {
        $conditions = [['slug' => $value]];
        if (preg_match('/^[0-9]+$/D', $value) === 1) {
            $conditions[] = ['id' => (int)$value];
        }
        return $conditions;
    }

    /** @param array<string,mixed> $row @param array<string,mixed> $definition @return array<string,mixed> */
    private function normalizeItem(string $slug, array $row, array $definition): array
    {
        $title = (string)($row['title'] ?? $row['name'] ?? $row['subject'] ?? $row['address'] ?? $row['headline'] ?? ('Позиция #' . (int)($row['id'] ?? 0)));
        $itemSlug = trim((string)($row['slug'] ?? ''));
        if ($itemSlug === '') {
            $itemSlug = $this->slugify($title !== '' ? $title : (string)($row['id'] ?? 'item'));
        }
        $description = (string)($row['description'] ?? $row['excerpt'] ?? $row['summary'] ?? $row['content'] ?? '');
        $image = (string)($row['image_url'] ?? $row['cover_url'] ?? $row['poster_url'] ?? $row['thumbnail'] ?? $row['featured_image'] ?? '');
        $price = $row['price'] ?? $row['base_price'] ?? $row['price_from'] ?? $row['budget'] ?? null;
        return [
            'id' => (int)($row['id'] ?? 0),
            'slug' => $itemSlug,
            'title' => $title,
            'description' => $description,
            'image_url' => $image,
            'price' => $price,
            'meta' => $row,
            'vertical' => $slug,
            'url' => $this->itemUrl($slug, $itemSlug, $definition),
        ];
    }

    /** @param array<string,mixed> $definition */
    private function itemUrl(string $slug, string $itemSlug, array $definition): string
    {
        $detailPrefix = (string)($definition['detail_prefix'] ?? trim((string)($definition['base_url'] ?? ('/' . $slug)), '/'));
        $detailPrefix = '/' . trim($detailPrefix, '/');
        return $detailPrefix . '/' . rawurlencode($itemSlug);
    }

    private function slugify(string $value): string
    {
        $value = mb_strtolower(trim($value), 'UTF-8');
        $value = preg_replace('/[^a-z0-9а-яё]+/iu', '-', $value) ?: 'item';
        return trim($value, '-') ?: 'item';
    }

    private function normalizeSlug(string $slug): string
    {
        return preg_replace('/[^a-z0-9_-]/i', '', trim($slug)) ?: '';
    }

    private function appendLeadFallback(array $lead): int
    {
        $dir = $this->rootDir . '/data/leads';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        $path = $dir . '/product_vertical_leads.json';
        $rows = $this->readFallbackLeads();
        $id = 1;
        foreach ($rows as $row) {
            $id = max($id, (int)($row['id'] ?? 0) + 1);
        }
        $lead['id'] = $id;
        $rows[] = $lead;
        @file_put_contents($path, json_encode($rows, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), LOCK_EX);
        return $id;
    }

    /** @return array<int,array<string,mixed>> */
    private function readFallbackLeads(): array
    {
        $path = $this->rootDir . '/data/leads/product_vertical_leads.json';
        if (!is_file($path)) {
            return [];
        }
        $raw = file_get_contents($path);
        $json = json_decode(is_string($raw) ? $raw : '', true);
        return is_array($json) ? array_values(array_filter($json, 'is_array')) : [];
    }

    /** @param array<string,mixed> $context */
    private function logEvent(string $event, array $context): void
    {
        $dir = $this->rootDir . '/data/logs';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        @file_put_contents($dir . '/product_verticals.log', '[' . date('c') . '] ' . $event . ' ' . json_encode($context, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n", FILE_APPEND | LOCK_EX);
    }

    private function clientIp(): string
    {
        return (new ClientIpResolver($this->config))->resolve($_SERVER);
    }

    /** @return array<string,array<string,mixed>> */
    private function buildDefinitions(): array
    {
        return [
            'realty' => [
                'title' => 'Недвижимость',
                'legacy_slug' => 'aurea_architecture',
                'base_url' => '/realty',
                'detail_prefix' => '/realty/object',
                'routes' => ['/realty','/realty/object/{slug}','/realty/category/{slug}'],
                'admin_page' => 'properties',
                'table' => 'realty_objects',
                'lead_workflows' => ['realty_inquiry','realty_viewing','realty_mortgage'],
                'action_label' => 'Оставить заявку',
                'schema_org' => 'Residence',
                'filters' => ['Тип','Цена','Комнаты','Площадь','Район'],
                'sample_items' => [
                    ['id'=>7001,'slug'=>'city-apartment','title'=>'Квартира в центре','description'=>'Светлая квартира рядом с инфраструктурой, готова к просмотру.','price'=>'12 500 000','image_url'=>''],
                    ['id'=>7002,'slug'=>'family-house','title'=>'Семейный дом','description'=>'Дом с участком, парковкой и зоной отдыха.','price'=>'28 900 000','image_url'=>''],
                    ['id'=>7003,'slug'=>'business-office','title'=>'Коммерческое помещение','description'=>'Помещение под офис или сервис в активном районе.','price'=>'9 800 000','image_url'=>''],
                ],
            ],
            'cinema' => [
                'title' => 'Кино / Медиа-каталог',
                'legacy_slug' => 'cinema_catalog',
                'base_url' => '/cinema',
                'detail_prefix' => '/cinema/movie',
                'routes' => ['/cinema','/cinema/movie/{slug}','/cinema/series/{slug}','/cinema/genre/{slug}'],
                'admin_page' => 'cinema_catalog',
                'table' => 'cinema_movies',
                'lead_workflows' => ['cinema_feedback','cinema_watchlist'],
                'action_label' => 'Сообщить об интересе',
                'schema_org' => 'Movie',
                'filters' => ['Жанр','Год','Фильм/сериал','Поиск'],
                'sample_items' => [
                    ['id'=>7101,'slug'=>'atlas-station','title'=>'Станция Атлас','description'=>'Фантастический фильм о дальнем рубеже и выборе экипажа.','price'=>null,'image_url'=>''],
                    ['id'=>7102,'slug'=>'northern-lights','title'=>'Северный свет','description'=>'Драматический сериал с двумя сезонами и сильной визуальной палитрой.','price'=>null,'image_url'=>''],
                    ['id'=>7103,'slug'=>'city-case','title'=>'Дело города','description'=>'Детективный мини-сериал с закрытым сезоном.','price'=>null,'image_url'=>''],
                ],
            ],
            'catalog' => [
                'title' => 'Каталог товаров / услуг',
                'legacy_slug' => 'eco_artisan',
                'base_url' => '/catalog',
                'detail_prefix' => '/catalog/item',
                'routes' => ['/catalog','/catalog/category/{slug}','/catalog/item/{slug}'],
                'admin_page' => 'marketplace',
                'table' => 'marketplace_products',
                'lead_workflows' => ['catalog_order','catalog_question'],
                'action_label' => 'Заказать / запросить',
                'schema_org' => 'Product',
                'filters' => ['Категория','Цена','Наличие','Характеристики'],
                'sample_items' => [
                    ['id'=>7201,'slug'=>'service-package','title'=>'Пакет услуги','description'=>'Готовый пакет с понятным результатом и сроками.','price'=>'от 19 000','image_url'=>''],
                    ['id'=>7202,'slug'=>'digital-product','title'=>'Цифровой продукт','description'=>'Товар с лицензией, файлами и быстрым заказом.','price'=>'4 900','image_url'=>''],
                    ['id'=>7203,'slug'=>'consulting','title'=>'Консультация эксперта','description'=>'Услуга с быстрым запросом и последующим контактом менеджера.','price'=>'от 7 500','image_url'=>''],
                ],
            ],
            'company' => [
                'title' => 'Бизнес / компания',
                'legacy_slug' => 'company_directory',
                'base_url' => '/company',
                'detail_prefix' => '/company/service',
                'routes' => ['/company','/company/services','/company/contacts','/companies'],
                'admin_page' => 'company_directory',
                'table' => 'directory_companies',
                'lead_workflows' => ['company_contact','service_request'],
                'action_label' => 'Связаться',
                'schema_org' => 'Organization',
                'filters' => ['Услуги','Команда','Контакты','Кейсы'],
                'sample_items' => [
                    ['id'=>7301,'slug'=>'audit','title'=>'Аудит и стратегия','description'=>'Диагностика, план улучшений и приоритеты внедрения.','price'=>null,'image_url'=>''],
                    ['id'=>7302,'slug'=>'implementation','title'=>'Внедрение решения','description'=>'Проектирование, запуск и сопровождение бизнес-процесса.','price'=>null,'image_url'=>''],
                    ['id'=>7303,'slug'=>'support','title'=>'Поддержка и сопровождение','description'=>'Регулярная поддержка, SLA и развитие сайта.','price'=>null,'image_url'=>''],
                ],
            ],
            'news' => [
                'title' => 'Новости / статьи / блог',
                'legacy_slug' => 'posts',
                'base_url' => '/news',
                'detail_prefix' => '/news/article',
                'routes' => ['/news','/blog','/news/article/{slug}','/news/category/{slug}'],
                'admin_page' => 'posts',
                'table' => 'posts',
                'lead_workflows' => ['article_question','subscribe'],
                'action_label' => 'Задать вопрос по материалу',
                'schema_org' => 'Article',
                'filters' => ['Категории','Теги','Автор','Дата'],
                'sample_items' => [
                    ['id'=>7401,'slug'=>'release-notes','title'=>'Что нового в продукте','description'=>'Короткое объяснение обновлений и практических сценариев.','price'=>null,'image_url'=>''],
                    ['id'=>7402,'slug'=>'how-to-start','title'=>'Как начать работу','description'=>'Пошаговая инструкция для владельца сайта.','price'=>null,'image_url'=>''],
                    ['id'=>7403,'slug'=>'case-study','title'=>'Разбор кейса','description'=>'Пример внедрения с задачей, решением и результатом.','price'=>null,'image_url'=>''],
                ],
            ],
            'projects' => [
                'title' => 'Портфолио / проекты',
                'legacy_slug' => 'photo_motion',
                'base_url' => '/projects',
                'detail_prefix' => '/projects/item',
                'routes' => ['/projects','/projects/category/{slug}','/projects/item/{slug}'],
                'admin_page' => 'portfolio',
                'table' => 'photo_albums',
                'lead_workflows' => ['project_request','similar_project'],
                'action_label' => 'Заказать похожий проект',
                'schema_org' => 'CreativeWork',
                'filters' => ['Категории','Клиент','Сроки','Результат'],
                'sample_items' => [
                    ['id'=>7501,'slug'=>'brand-portal','title'=>'Корпоративный портал','description'=>'Проект с разделами, заявками и управляемыми страницами.','price'=>null,'image_url'=>''],
                    ['id'=>7502,'slug'=>'catalog-launch','title'=>'Запуск каталога','description'=>'Каталог услуг с фильтрами, карточками и заявками.','price'=>null,'image_url'=>''],
                    ['id'=>7503,'slug'=>'media-project','title'=>'Медиа-проект','description'=>'Публикации, медиа, SEO и мобильная адаптация.','price'=>null,'image_url'=>''],
                ],
            ],
            'landing' => [
                'title' => 'Лендинг / промо-страницы',
                'legacy_slug' => 'ai_nova',
                'base_url' => '/landing',
                'detail_prefix' => '/landing/offer',
                'routes' => ['/landing','/landing/offer/{slug}','/ai'],
                'admin_page' => 'saas_landing',
                'table' => 'ai_products',
                'lead_workflows' => ['landing_lead','demo_request'],
                'action_label' => 'Получить предложение',
                'schema_org' => 'Service',
                'filters' => ['Офферы','Тарифы','FAQ','Отзывы'],
                'sample_items' => [
                    ['id'=>7601,'slug'=>'fast-start','title'=>'Быстрый запуск','description'=>'Промо-страница с оффером, выгодами и формой заявки.','price'=>null,'image_url'=>''],
                    ['id'=>7602,'slug'=>'demo-request','title'=>'Запрос демо','description'=>'Сценарий захвата лида и передачи менеджеру.','price'=>null,'image_url'=>''],
                    ['id'=>7603,'slug'=>'pricing','title'=>'Тарифный блок','description'=>'Сравнение тарифов и кнопка обращения.','price'=>null,'image_url'=>''],
                ],
            ],
        ];
    }
}
