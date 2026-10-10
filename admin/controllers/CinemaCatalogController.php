<?php
/** ENIX PLATFORM 2.3.46n15 — full admin workspace controller for DB-native Cinema Catalog vertical. */

use Enix\Modules\CinemaCatalogAdminProfile;
use Enix\Services\CinemaCatalogContentService;

final class CinemaCatalogController
{
    private CinemaCatalogContentService $service;
    private CinemaCatalogAdminWorkspaceService $workspace;
    private CinemaCatalogImportService $importer;
    private CinemaCatalogSourceCheckService $sourceChecker;
    private CinemaCatalogDemoSeeder $demoSeeder;

    public function __construct($db = null)
    {
        $root = defined('ROOT_DIR') ? (string)ROOT_DIR : dirname(__DIR__, 2);
        foreach ([
            $root . '/core/Services/CinemaCatalogContentService.php',
            $root . '/core/Modules/CinemaCatalogAdminProfile.php',
            $root . '/admin/services/CinemaCatalogAdminWorkspaceService.php',
            $root . '/admin/services/CinemaCatalogImportService.php',
            $root . '/admin/services/CinemaCatalogSourceCheckService.php',
            $root . '/admin/services/CinemaCatalogDemoSeeder.php',
        ] as $file) {
            if (is_file($file)) { require_once $file; }
        }

        $coreDb = null;
        if ($db instanceof AdminDb) {
            $coreDb = $db->getCoreDb();
            $this->service = new CinemaCatalogContentService($coreDb);
        } else {
            $this->service = new CinemaCatalogContentService($root);
        }
        $runtimeConfig = is_array($GLOBALS['config'] ?? null) ? (array)$GLOBALS['config'] : [];
        if (!$coreDb) {
            $coreDb = \Enix\Database\ActiveDatabaseRegistry::has()
                ? \Enix\Database\ActiveDatabaseRegistry::get()
                : \Enix\Database\DatabaseFactory::create((array)($runtimeConfig['database'] ?? []));
        }
        $this->workspace = new CinemaCatalogAdminWorkspaceService($coreDb);
        $this->importer = new CinemaCatalogImportService($coreDb, $this->service);
        $this->sourceChecker = new CinemaCatalogSourceCheckService($coreDb);
        $this->demoSeeder = new CinemaCatalogDemoSeeder($coreDb, $root, $runtimeConfig);
    }

    public function allowedActions(): array { return ['index']; }

    /** @return array<string,mixed> */
    public function index($id = null): array
    {
        $message = '';
        $error = '';
        $report = [];
        $section = $this->normalizeSection((string)($_GET['section'] ?? 'overview'));

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            try {
                if (function_exists('admin_require_post_with_csrf')) { admin_require_post_with_csrf(); }
                $action = (string)($_POST['cinema_action'] ?? $_POST['action'] ?? '');

                if ($action === 'save_settings') { $this->service->saveSettings($_POST); $message = 'Настройки витрины сохранены.'; $section = 'showcase'; }
                elseif ($action === 'save_menu_item') { $this->service->saveMenuItem($_POST); $message = 'Пункт меню сохранён.'; $section = 'showcase'; }
                elseif ($action === 'delete_menu_item') { $this->service->deleteMenuItem((int)($_POST['id'] ?? 0)); $message = 'Пункт меню удалён.'; $section = 'showcase'; }
                elseif ($action === 'save_category') { $this->service->saveCategory($_POST); $message = 'Раздел/жанр сохранён.'; $section = 'showcase'; }
                elseif ($action === 'delete_category') { $this->service->deleteCategory((int)($_POST['id'] ?? 0)); $message = 'Раздел удалён.'; $section = 'showcase'; }
                elseif ($action === 'save_movie' || $action === 'add_movie') { $this->service->saveMovie($_POST); $message = 'Карточка фильма/сериала сохранена.'; $section = 'catalog'; }
                elseif ($action === 'delete_movie') { $this->service->deleteMovie((int)($_POST['id'] ?? 0)); $message = 'Карточка удалена.'; $section = 'catalog'; }
                elseif ($action === 'duplicate_movie') { $this->service->duplicateMovie((int)($_POST['id'] ?? 0)); $message = 'Карточка продублирована как черновик.'; $section = 'catalog'; }
                elseif ($action === 'add_movie_from_url') { $report = $this->importer->createMovieFromUrl($_POST); $message = 'Карточка создана по ссылке: ' . (string)($report['title'] ?? ''); $section = 'catalog'; }
                elseif ($action === 'update_movie_media') { $this->workspace->updateMovieMedia($_POST); $message = 'Медиа карточки обновлено.'; $section = 'media'; }
                elseif ($action === 'save_source' || $action === 'add_player_source') { $this->service->saveSource($_POST); $message = 'Источник плеера сохранён.'; $section = 'sources'; }
                elseif ($action === 'delete_source') { $this->service->deleteSource((int)($_POST['id'] ?? 0)); $message = 'Источник удалён.'; $section = 'sources'; }
                elseif ($action === 'check_source') { $report = $this->sourceChecker->checkById((int)($_POST['source_id'] ?? 0)); $message = (string)($report['message'] ?? 'Источник проверен.'); $section = 'sources'; }
                elseif ($action === 'check_sources') { $report = $this->sourceChecker->checkBatch((int)($_POST['limit'] ?? 30)); $message = 'Проверено источников: ' . (int)($report['checked'] ?? 0) . ', ошибок: ' . (int)($report['bad'] ?? 0); $section = 'health'; }
                elseif ($action === 'import_m3u') { $report = $this->importer->importM3u($_POST, $_FILES ?? []); $message = 'M3U импорт выполнен: создано ' . (int)($report['created'] ?? 0) . ', пропущено ' . (int)($report['skipped'] ?? 0) . ', ошибок ' . (int)($report['failed'] ?? 0) . '.'; $section = 'sources'; }
                elseif ($action === 'save_player_profile') { $this->workspace->savePlayerProfile($_POST); $message = 'Профиль плеера сохранён.'; $section = 'sources'; }
                elseif ($action === 'seed_demo_data') { $report = $this->demoSeeder->seed(); $message = (string)($report['message'] ?? 'Демо-данные установлены.'); $section = 'overview'; }
                elseif ($action === 'delete_demo_data') { $report = $this->demoSeeder->purge(); $message = (string)($report['message'] ?? 'Демо-данные удалены.'); $section = 'overview'; }
                elseif ($action === 'delete_player_profile') { $this->workspace->deletePlayerProfile((int)($_POST['id'] ?? 0)); $message = 'Профиль плеера удалён.'; $section = 'sources'; }
                elseif ($action === 'save_episode' || $action === 'add_serial_update') { $this->service->saveEpisode($_POST); $message = 'Сезон/серия сохранены.'; $section = 'catalog'; }
                elseif ($action === 'delete_episode') { $this->service->deleteEpisode((int)($_POST['id'] ?? 0)); $message = 'Серия удалена.'; $section = 'catalog'; }
                elseif ($action === 'save_collection' || $action === 'add_collection') { $this->service->saveCollection($_POST); $message = 'Подборка сохранена.'; $section = 'showcase'; }
                elseif ($action === 'delete_collection') { $this->service->deleteCollection((int)($_POST['id'] ?? 0)); $message = 'Подборка удалена.'; $section = 'showcase'; }
                elseif ($action === 'link_collection_item') { $this->service->linkCollectionItem((int)($_POST['collection_id'] ?? 0), (int)($_POST['movie_id'] ?? 0)); $message = 'Фильм добавлен в подборку.'; $section = 'showcase'; }
                elseif ($action === 'unlink_collection_item') { $this->service->unlinkCollectionItem((int)($_POST['id'] ?? 0)); $message = 'Фильм удалён из подборки.'; $section = 'showcase'; }
                elseif ($action === 'save_footer_column') { $this->service->saveFooterColumn($_POST); $message = 'Колонка футера сохранена.'; $section = 'showcase'; }
                elseif ($action === 'delete_footer_column') { $this->service->deleteFooterColumn((int)($_POST['id'] ?? 0)); $message = 'Колонка футера удалена.'; $section = 'showcase'; }
                elseif ($action === 'save_footer_link') { $this->service->saveFooterLink($_POST); $message = 'Ссылка футера сохранена.'; $section = 'showcase'; }
                elseif ($action === 'delete_footer_link') { $this->service->deleteFooterLink((int)($_POST['id'] ?? 0)); $message = 'Ссылка футера удалена.'; $section = 'showcase'; }
                elseif ($action === 'save_json') { throw new RuntimeException('JSON-редактор отключён: КиноКаталог работает через DB-таблицы cinema_*.'); }
                else { throw new RuntimeException('Неизвестное действие кино-вертикали.'); }
            } catch (Throwable $e) { $error = $e->getMessage(); }
        }

        $filters = [
            'status' => (string)($_GET['status'] ?? ''),
            'type' => (string)($_GET['type'] ?? ''),
            'q' => (string)($_GET['q'] ?? ''),
        ];
        $snapshot = $this->service->adminSnapshot($filters);
        $workspace = $this->workspace->snapshot($snapshot);

        return array_merge($snapshot, [
            'section' => $section,
            'message' => $message,
            'error' => $error,
            'cinema_report' => $report,
            'cinema_workspace' => $workspace,
            'cinema_data' => $snapshot,
            'cinema_stats' => $snapshot['stats'] ?? [],
            'cinema_profile' => class_exists(CinemaCatalogAdminProfile::class) ? CinemaCatalogAdminProfile::asArray() : [],
            'cinema_data_file' => $this->service->dataFile(),
            'cinema_demo_status' => $this->demoSeeder->status(),
            'actions' => [],
        ]);
    }

    private function normalizeSection(string $section): string
    {
        $aliases = [
            'movies' => 'catalog', 'movie' => 'catalog', 'serials' => 'catalog',
            'player' => 'sources', 'sources' => 'sources', 'm3u' => 'sources',
            'settings' => 'showcase', 'menu' => 'showcase', 'categories' => 'showcase', 'collections' => 'showcase', 'footer' => 'showcase',
            'audit' => 'health', 'check' => 'health', 'diagnostics' => 'health',
            'overview' => 'overview', 'catalog' => 'catalog', 'media' => 'media', 'showcase' => 'showcase', 'health' => 'health', 'help' => 'help',
        ];
        return $aliases[$section] ?? 'overview';
    }
}
