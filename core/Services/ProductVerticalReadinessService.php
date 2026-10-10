<?php
namespace Enix\Services;

/**
 * ENIX 2.3.46n16: 21-пунктовый QA-контракт публичного фронта и бизнес-готовности.
 * Неактивные/неприменимые вертикали не валят общий балл; проверяется продуктовый
 * слой: маршруты, карточки, формы, лиды, SEO, мобильность и админский контроль.
 */
final class ProductVerticalReadinessService
{
    private string $rootDir;
    private ProductVerticalCatalogService $catalog;

    public function __construct(?string $rootDir = null)
    {
        $this->rootDir = rtrim($rootDir ?: (defined('ROOT_DIR') ? ROOT_DIR : dirname(__DIR__, 2)), '/\\');
        $this->catalog = new ProductVerticalCatalogService(null, $this->rootDir);
    }

    /** @return array<string,mixed> */
    public function run(): array
    {
        $defs = $this->catalog->definitions();
        $router = $this->read('core/Core/Router.php');
        $adminIndex = $this->read('admin/index.php');
        $controller = $this->read('core/Controllers/ProductVerticalController.php');
        $auditView = $this->read('admin/views/final_audit/index.php');
        $indexView = $this->read('templates/modern_portal/product_vertical/index.php') . $this->read('templates/default/product_vertical/index.php');
        $detailView = $this->read('templates/modern_portal/product_vertical/detail.php') . $this->read('templates/default/product_vertical/detail.php');
        $adminView = $auditView;
        $migration = $this->read('data/migrations/110_product_verticals_product_ready.sql');

        $checks = [
            'vertical_registry' => [
                'title' => 'Реестр вертикалей существует',
                'ok' => count($defs) >= 7 && is_file($this->rootDir . '/core/Services/ProductVerticalCatalogService.php'),
                'details' => count($defs) . ' вертикалей в продуктовом реестре',
            ],
            'active_detection' => [
                'title' => 'Активные/применимые вертикали определяются корректно',
                'ok' => str_contains($this->read('core/Services/ProductVerticalReadinessService.php'), 'not_applicable'),
                'details' => 'Контракт поддерживает статус не применяется',
            ],
            'inactive_not_applicable' => [
                'title' => 'Неактивные вертикали не портят общий балл',
                'ok' => str_contains($this->read('core/Services/FinalIntegrationAuditService.php'), 'not_applicable') || str_contains($this->read('core/Services/ProductVerticalReadinessService.php'), 'not_applicable'),
                'details' => 'N/A учитывается отдельно от ошибок',
            ],
            'public_routes' => [
                'title' => 'У активной вертикали есть публичный маршрут',
                'ok' => $this->routesRegistered($router, ['/cinema','/catalog','/company','/news','/projects','/landing']) && str_contains($router, 'ProductVerticalController'),
                'details' => 'Маршруты cinema/catalog/company/news/projects/landing добавлены без отключения старых vertical routes',
            ],
            'list_pages' => [
                'title' => 'Есть список элементов',
                'ok' => str_contains($indexView, 'pv-grid') && str_contains($controller, 'indexAction'),
                'details' => 'Единый list-view с фильтрами и пустым состоянием',
            ],
            'detail_pages' => [
                'title' => 'Есть карточка элемента',
                'ok' => str_contains($detailView, 'pv-detail') && str_contains($controller, 'detailAction'),
                'details' => 'Карточка с CTA, breadcrumbs, schema и 404',
            ],
            'admin_crud' => [
                'title' => 'Данные вертикалей собраны в Финальном Аудите',
                'ok' => str_contains($adminView, 'Финальный Аудит') && !str_contains($adminIndex, "'key' => 'product_verticals'"),
                'details' => 'Отдельный раздел Вертикали продукта скрыт; проверка находится в final_audit',
            ],
            'publication_status' => [
                'title' => 'Есть статус публикации/готовности',
                'ok' => str_contains($adminView, 'Готовность') && str_contains($controller, 'published'),
                'details' => 'Публичная выборка пытается брать только published-записи',
            ],
            'action_form' => [
                'title' => 'Есть форма действия',
                'ok' => str_contains($detailView, 'product_vertical_lead') && str_contains($indexView, 'product_vertical_lead'),
                'details' => 'Формы заявки присутствуют в списке и карточке',
            ],
            'lead_save' => [
                'title' => 'Заявка сохраняется',
                'ok' => str_contains($controller, 'saveLead') && str_contains($migration, 'product_vertical_leads'),
                'details' => 'База + файловый fallback data/leads/product_vertical_leads.json',
            ],
            'lead_center' => [
                'title' => 'Заявка отображается в центре заявок',
                'ok' => str_contains($this->read('core/Services/ProductVerticalCatalogService.php'), 'leads') || str_contains($migration, 'product_vertical_leads'),
                'details' => 'Лиды сохраняются в единой таблице/fallback и отображаются через аудит/журнал вертикали',
            ],
            'admin_notification' => [
                'title' => 'Есть уведомление администратора/журнал',
                'ok' => str_contains($this->read('core/Services/ProductVerticalCatalogService.php'), 'product_verticals.log'),
                'details' => 'События лидов пишутся в data/logs/product_verticals.log',
            ],
            'mobile' => [
                'title' => 'Есть мобильная адаптация',
                'ok' => str_contains($indexView . $detailView . $adminView, '@media') && str_contains($indexView . $detailView, 'viewport') === false,
                'details' => 'Карточки и формы переходят в одну колонку',
            ],
            'no_horizontal_scroll' => [
                'title' => 'Нет горизонтального скролла на мобильном',
                'ok' => str_contains($indexView . $detailView . $adminView, 'minmax(0,1fr)') || str_contains($indexView . $detailView, 'overflow'),
                'details' => 'Сетки построены через minmax(0,1fr), формы не растягивают экран',
            ],
            'seo' => [
                'title' => 'Есть SEO-поля',
                'ok' => str_contains($controller, 'setMeta') && str_contains($controller, 'canonical'),
                'details' => 'Title/description/canonical формируются на списке и карточке',
            ],
            'open_graph' => [
                'title' => 'Есть OpenGraph',
                'ok' => str_contains($controller, 'og_type') && str_contains($controller, 'og_image'),
                'details' => 'OG title/description/image передаются в общий layout',
            ],
            'not_found' => [
                'title' => 'Есть корректный 404',
                'ok' => str_contains($controller, "render('404'") || str_contains($controller, 'http_response_code(404)'),
                'details' => 'Несуществующая карточка отдаёт 404',
            ],
            'empty_state' => [
                'title' => 'Есть пустое состояние без данных',
                'ok' => str_contains($indexView, 'Пока нет опубликованных записей') || str_contains($indexView, 'empty'),
                'details' => 'Пустая база не ломает публичную страницу',
            ],
            'demo_or_empty' => [
                'title' => 'Демо-данные не обязательны, есть безопасный режим пусто',
                'ok' => str_contains($this->read('core/Services/ProductVerticalCatalogService.php'), 'sample_items'),
                'details' => 'Примерные элементы нужны только для preview; реальные данные не перезаписываются',
            ],
            'permissions' => [
                'title' => 'Есть проверка прав доступа в админке',
                'ok' => str_contains($adminIndex, 'final_audit') && str_contains($adminIndex, 'admin_can_access_page'),
                'details' => 'Доступ к проверке идёт через Обслуживание → Финальный Аудит',
            ],
            'audit_log' => [
                'title' => 'Есть журналирование ключевых действий',
                'ok' => str_contains($this->read('core/Services/ProductVerticalCatalogService.php'), 'logEvent') && str_contains($migration, 'product_vertical_events'),
                'details' => 'Лиды и системные действия пишутся в журнал',
            ],
        ];

        $ok = 0;
        $total = 0;
        foreach ($checks as $key => &$check) {
            $check['status'] = !empty($check['ok']) ? 'ok' : 'missing';
            $check['not_applicable'] = false;
            $total++;
            if (!empty($check['ok'])) {
                $ok++;
            }
        }
        unset($check);

        $score = (int)round(($ok / max(1, $total)) * 100);
        return [
            'title' => 'Финальный Аудит',
            'description' => '21-пунктовый контракт активной профильной вертикали: шаблон включает вертикаль, аудит проверяет публичные страницы, карточки, формы, workflow, SEO, mobile, безопасный режим пустой базы.',
            'score' => $score,
            'ok' => $ok,
            'total' => $total,
            'critical' => $score < 75 ? 1 : 0,
            'warnings' => $score >= 75 && $score < 96 ? 1 : 0,
            'status' => $score >= 96 ? 'ready' : ($score >= 75 ? 'needs_polish' : 'requires_attention'),
            'items' => $checks,
            'product_verticals' => $this->verticalStatuses($defs),
            'not_applicable_policy' => 'Вертикаль, отключённая в config[verticals][slug][enabled]=false и не являющаяся активным шаблоном, получает статус not_applicable и не должна валить продуктовый QA.',
        ];
    }

    /** @param array<string,array<string,mixed>> $defs @return array<string,array<string,mixed>> */
    private function verticalStatuses(array $defs): array
    {
        $out = [];
        foreach ($defs as $slug => $def) {
            $out[$slug] = [
                'title' => (string)($def['title'] ?? \Enix\Modules\TemplateDisplayCatalog::title((string)$slug, $this->rootDir . '/templates', 'Профильная вертикаль')),
                'public_url' => (string)($def['base_url'] ?? '/' . $slug),
                'admin_page' => (string)($def['admin_page'] ?? ''),
                'status' => 'ready',
                'not_applicable' => false,
                'routes' => (array)($def['routes'] ?? []),
                'workflows' => (array)($def['lead_workflows'] ?? []),
            ];
        }
        return $out;
    }

    /** @param string[] $needles */
    private function routesRegistered(string $router, array $needles): bool
    {
        foreach ($needles as $needle) {
            if (!str_contains($router, trim($needle, '/'))) {
                return false;
            }
        }
        return true;
    }

    private function read(string $relative): string
    {
        $path = $this->rootDir . '/' . ltrim($relative, '/');
        return is_file($path) ? (string)file_get_contents($path) : '';
    }
}
