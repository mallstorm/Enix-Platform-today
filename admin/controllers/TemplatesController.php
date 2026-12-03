<?php
/**
 * Enix Platform - Templates Controller
 * Управление шаблонами сайта, email-шаблонами и конструктором колонок
 */

class TemplatesController {
    private array $config;
    private string $configFile;
    private string $dataDir;
    private string $templatesDir;
    private string $emailTemplatesFile;
    private string $builderFile;

    public function __construct($config) {
        $this->config = is_array($config) ? $config : [];
        $rootDir = dirname(__DIR__, 2);
        $this->dataDir = $rootDir . '/data';
        $this->configFile = $this->dataDir . '/config.php';
        $this->templatesDir = $rootDir . '/templates';
        $this->emailTemplatesFile = $rootDir . '/data/email_templates.php';
        $this->builderFile = $rootDir . '/data/template_builder.php';
    }

    public function index($id = null): array {
        $message = '';
        $error = '';

        if (($_GET['notice'] ?? '') === 'specialized-layout-tools-disabled') {
            $message = 'У активного специализированного шаблона собственный макет и собственный футер. Стандартные генераторы скрыты, чтобы не создавать неработающие настройки.';
        } elseif (($_GET['notice'] ?? '') === 'activate-m3u-portal-template-first') {
            $message = 'Модуль M3U-портал доступен после активации шаблона m3u_portal. Выберите этот шаблон в каталоге и примените его.';
        }

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && ($_POST['templates_action'] ?? '') === 'apply_template') {
            $slug = trim((string)($_POST['template_slug'] ?? ''));
            $result = $this->applySiteTemplate($slug);
            if ($result['success']) {
                $message = 'Шаблон сайта успешно применён.';
            } else {
                $error = $result['error'];
            }
        }

        $catalog = $this->getTemplateCatalog();

        $activeTemplate = $this->getActiveTemplate();

        return [
            'catalog' => $catalog,
            'activeTemplate' => $activeTemplate,
            'builderCompatible' => \Enix\Modules\TemplateContentRegistry::isBuilderCompatible($activeTemplate),
            'footerCompatible' => \Enix\Modules\TemplateContentRegistry::isFooterCompatible($activeTemplate),
            'templateContractSummary' => $this->getTemplateContractSummary($catalog),
            'verticalContractSummary' => class_exists('\\Enix\\Services\\VerticalContractService') ? (new \Enix\Services\VerticalContractService(dirname(__DIR__, 2)))->summary() : [],
            'message' => $message,
            'error' => $error
        ];
    }

    public function emails($id = null): array {
        $message = '';
        $error = '';
        $templates = $this->loadEmailTemplates();

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            $action = (string)($_POST['templates_action'] ?? '');
            if ($action === 'save_email_templates') {
                $subjects = $_POST['email_subject'] ?? [];
                $bodies = $_POST['email_body'] ?? [];

                $updated = [];
                foreach ($templates as $key => $row) {
                    $subject = trim((string)($subjects[$key] ?? ''));
                    $body = trim((string)($bodies[$key] ?? ''));
                    if ($subject === '' || $body === '') {
                        $error = 'Заполните тему и текст для каждого email-шаблона.';
                        break;
                    }

                    $updated[$key] = [
                        'title' => (string)($row['title'] ?? $key),
                        'subject' => $subject,
                        'body' => $body,
                        'variables' => $row['variables'] ?? []
                    ];
                }

                if ($error === '') {
                    if ($this->savePhpArrayFile($this->emailTemplatesFile, $updated, 'Enix Platform - E-Mail шаблоны')) {
                        $message = 'E-Mail шаблоны сохранены.';
                        $templates = $updated;
                    } else {
                        $error = 'Не удалось сохранить файл email-шаблонов.';
                    }
                }
            } elseif ($action === 'reset_email_templates') {
                $defaults = $this->getDefaultEmailTemplates();
                if ($this->savePhpArrayFile($this->emailTemplatesFile, $defaults, 'Enix Platform - E-Mail шаблоны')) {
                    $message = 'Шаблоны сброшены к значениям по умолчанию.';
                    $templates = $defaults;
                } else {
                    $error = 'Не удалось сбросить email-шаблоны.';
                }
            }
        }

        return [
            'emailTemplates' => $templates,
            'emailBlocks' => $this->getEmailTemplateBlocks(),
            'message' => $message,
            'error' => $error
        ];
    }

    public function builder($id = null): array {
        $message = '';
        $error = '';
        $builderContexts = $this->getBuilderContexts();
        $catalog = $this->getBuilderTemplateCatalog();
        $catalogBySlug = [];
        foreach ($catalog as $item) {
            $catalogBySlug[$item['slug']] = $item;
        }

        $builderData = $this->loadBuilderConfig();
        $selectedTemplate = $this->getActiveTemplate();
        $selectedContext = $this->normalizeBuilderContext((string)($_GET['context'] ?? $_POST['builder_context'] ?? 'home'));
        $composerEngine = class_exists('\\Enix\\Modules\\LayoutCompositionEngine')
            ? new \Enix\Modules\LayoutCompositionEngine(dirname(__DIR__, 2))
            : null;

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            $templatesAction = (string)($_POST['templates_action'] ?? '');
            $selectedTemplate = $this->getActiveTemplate();
            $selectedContext = $this->normalizeBuilderContext((string)($_POST['builder_context'] ?? $selectedContext));

            if (!isset($catalogBySlug[$selectedTemplate])) {
                $error = 'Активный шаблон не поддерживает общий конструктор геометрии. Выберите стандартный шаблон в разделе «Шаблоны». Профильные вертикали сохраняют собственный изолированный макет.';
            } elseif ($templatesAction === 'save_builder_layout' || $templatesAction === 'switch_layout_mode') {
                // Schema 5: the classic column editor and the classic/composer switch were
                // merged into the unified constructor. Old forms get a clear answer.
                $error = 'Классический редактор объединён с единым конструктором. Обновите страницу конструктора.';
            } elseif ($templatesAction === 'save_composer_menu_row') {
                $themeData = (array)($builderData['templates'][$selectedTemplate] ?? []);
                $columns = $this->getBuilderColumnsForContext($themeData, $selectedContext, $selectedTemplate);
                $menuItems = json_decode((string)($_POST['menu_row_items_json'] ?? '[]'), true);
                $menuRow = $this->normalizeBuilderMenuRow([
                    'enabled' => !empty($_POST['menu_row_enabled']),
                    'slots' => (int)($_POST['menu_row_slots'] ?? 10),
                    'mode' => (string)($_POST['menu_row_mode'] ?? 'auto'),
                    'items' => is_array($menuItems) ? $menuItems : [],
                ]);
                $applyMenuRowToAll = !empty($_POST['menu_row_apply_all']);
                $saveResult = $this->saveBuilderLayout($selectedTemplate, $selectedContext, $columns, $menuRow, $applyMenuRowToAll);
                if ($saveResult['success']) {
                    $message = 'Строка категорий и плиток сохранена для Layout Builder.';
                } else {
                    $error = $saveResult['error'];
                }
            } elseif ($composerEngine && $templatesAction === 'save_composer_draft') {
                $composition = json_decode((string)($_POST['composer_json'] ?? ''), true);
                $shell = json_decode((string)($_POST['shell_json'] ?? ''), true);
                $regions = $this->decodeRegionsPayload((string)($_POST['regions_json'] ?? ''));
                if (!is_array($composition) || !is_array($shell)) {
                    $error = 'Не удалось прочитать структуру свободного макета.';
                } else {
                    $result = $composerEngine->saveDraft($selectedTemplate, $selectedContext, $composition, $shell, $regions);
                    $message = !empty($result['success']) ? 'Черновик шапки, страницы и подвала сохранён. Публичный сайт не изменён.' : '';
                    $error = empty($result['success']) ? (string)($result['error'] ?? 'Ошибка сохранения черновика.') : '';
                }
            } elseif ($composerEngine && $templatesAction === 'import_classic_layout') {
                $themeData = (array)($builderData['templates'][$selectedTemplate] ?? []);
                $columns = $this->getBuilderColumnsForContext($themeData, $selectedContext, $selectedTemplate);
                $result = $composerEngine->importClassic($selectedTemplate, $selectedContext, $columns);
                $message = !empty($result['success']) ? 'Классическая структура импортирована в отдельный черновик. Текущий публичный вид сохранён.' : '';
                $error = empty($result['success']) ? (string)($result['error'] ?? 'Не удалось импортировать классический макет.') : '';
            } elseif ($composerEngine && $templatesAction === 'publish_composer_layout') {
                $composition = json_decode((string)($_POST['composer_json'] ?? ''), true);
                $shell = json_decode((string)($_POST['shell_json'] ?? ''), true);
                $regions = $this->decodeRegionsPayload((string)($_POST['regions_json'] ?? ''));
                if (!is_array($composition) || !is_array($shell)) {
                    $error = 'Не удалось прочитать текущую структуру. Сохраните черновик и повторите публикацию.';
                } else {
                    $result = $composerEngine->publish($selectedTemplate, $selectedContext, trim((string)($_POST['version_label'] ?? '')), $composition, $shell, $regions);
                    $message = !empty($result['success']) ? 'Макет опубликован: страница «' . ($builderContexts[$selectedContext] ?? $selectedContext) . '», шапка и подвал сайта.' : '';
                    $error = empty($result['success']) ? (string)($result['error'] ?? 'Не удалось опубликовать макет.') : '';
                }
            } elseif ($composerEngine && $templatesAction === 'rollback_composer_version') {
                $rollbackRegion = (string)($_POST['layout_region'] ?? 'main');
                $result = in_array($rollbackRegion, ['header', 'footer'], true)
                    ? $composerEngine->rollbackRegion($selectedTemplate, $rollbackRegion, (string)($_POST['version_id'] ?? ''))
                    : $composerEngine->rollback($selectedTemplate, $selectedContext, (string)($_POST['version_id'] ?? ''));
                $message = !empty($result['success']) ? 'Выбранная версия восстановила структуру и геометрию полотна в черновике и публикации.' : '';
                $error = empty($result['success']) ? (string)($result['error'] ?? 'Не удалось восстановить версию.') : '';
            } elseif ($composerEngine && $templatesAction === 'reset_layout_region') {
                $resetRegion = (string)($_POST['layout_region'] ?? '');
                if (!in_array($resetRegion, ['header', 'footer'], true)) {
                    $error = 'Неизвестная область макета.';
                } else {
                    $result = $composerEngine->resetRegion($selectedTemplate, $resetRegion);
                    $message = !empty($result['success']) ? ($resetRegion === 'header' ? 'Шапка' : 'Подвал') . ' возвращён к виду шаблона. Прежние версии доступны для отката.' : '';
                    $error = empty($result['success']) ? (string)($result['error'] ?? 'Не удалось сбросить область.') : '';
                }
            } elseif ($composerEngine && $templatesAction === 'save_shell_geometry') {
                $shell = json_decode((string)($_POST['shell_json'] ?? ''), true);
                if (!is_array($shell)) {
                    $error = 'Некорректные параметры геометрии оболочки.';
                } else {
                    $result = $composerEngine->saveShell($selectedTemplate, $shell);
                    $message = !empty($result['success']) ? 'Геометрия Header, полотна и Footer сохранена.' : '';
                    $error = empty($result['success']) ? (string)($result['error'] ?? 'Не удалось сохранить геометрию.') : '';
                }
            }

            if ($message !== '') {
                $this->clearTemplateCache();
                $this->notifyCloudflareTemplateChanged('layout_composition_change', [
                    'template' => $selectedTemplate,
                    'context' => $selectedContext,
                    'action' => $templatesAction,
                ]);
            }
            $builderData = $this->loadBuilderConfig();
        }

        $activeTemplateData = $builderData['templates'][$selectedTemplate] ?? [];
        $activeColumns = $this->getBuilderColumnsForContext((array)$activeTemplateData, $selectedContext, $selectedTemplate);
        $activeMenuRow = $this->getBuilderMenuRowForContext((array)$activeTemplateData, $selectedContext, $selectedTemplate);
        $contextLayouts = [];
        foreach (array_keys($builderContexts) as $contextKey) {
            $contextLayouts[$contextKey] = $this->getBuilderColumnsForContext((array)$activeTemplateData, $contextKey, $selectedTemplate);
        }

        $composerState = $composerEngine
            ? $composerEngine->state($selectedTemplate, $selectedContext, $activeColumns)
            : [
                'layout_mode' => 'classic',
                'shell' => [],
                'draft' => ['sections' => []],
                'published' => null,
                'versions' => [],
                'published_version' => '',
            ];

        return [
            'catalog' => $catalog,
            'selectedTemplate' => $selectedTemplate,
            'builderContext' => $selectedContext,
            'builderContexts' => $builderContexts,
            'builderContextLayouts' => $contextLayouts,
            'builderColumns' => $activeColumns,
            'builderMenuRow' => $activeMenuRow,
            'builderTileSources' => $this->getBuilderTileSources(),
            'builderTokens' => class_exists('\\Enix\\Modules\\LayoutRegionRegistry')
                ? \Enix\Modules\LayoutRegionRegistry::catalog($this->getBuilderTokenCatalog(), $this->getFooterSectionsForBuilder())
                : $this->getBuilderTokenCatalog(),
            'builderCustomBlockTypes' => class_exists('\\Enix\\Modules\\LayoutRegionRegistry') ? \Enix\Modules\LayoutRegionRegistry::customTypes() : [],
            'layoutRegions' => [
                'header' => (array)($composerState['regions']['header']['draft'] ?? []),
                'footer' => (array)($composerState['regions']['footer']['draft'] ?? []),
            ],
            'layoutRegionDefaults' => $composerEngine ? [
                'header' => $composerEngine->defaultRegionComposition('header'),
                'footer' => $composerEngine->defaultRegionComposition('footer'),
            ] : [],
            'layoutRegionStates' => [
                'header' => $this->regionSummary((array)($composerState['regions']['header'] ?? [])),
                'footer' => $this->regionSummary((array)($composerState['regions']['footer'] ?? [])),
            ],
            'builderExcludedSpecializedTemplates' => \Enix\Modules\TemplateContentRegistry::specializedTemplates(),
            'activeTemplateIsSpecialized' => \Enix\Modules\TemplateContentRegistry::isSpecialized($selectedTemplate),
            'layoutComposerState' => $composerState,
            'layoutComposerDraft' => (array)($composerState['draft'] ?? []),
            'layoutComposerPublished' => $composerState['published'] ?? null,
            'layoutComposerVersions' => (array)($composerState['versions'] ?? []),
            'layoutShell' => (array)($composerState['draft_shell'] ?? $composerState['shell'] ?? []),
            'activeLayoutMode' => (string)($composerState['layout_mode'] ?? 'classic'),
            'layoutBodyIsLegacy' => !is_array($composerState['published'] ?? null),
            'composerPreviewUrl' => '/?layout_preview=draft&layout_context=' . rawurlencode($selectedContext),
            'message' => $message,
            'error' => $error
        ];
    }

    private function getBuilderTemplateCatalog(): array {
        return array_values(array_filter(
            $this->getTemplateCatalog(),
            static fn(array $item): bool => \Enix\Modules\TemplateContentRegistry::isBuilderCompatible((string)($item['slug'] ?? ''))
        ));
    }

    private function getTemplateCatalog(): array {
        $contractService = class_exists('\\Enix\\Services\\TemplateContractService')
            ? new \Enix\Services\TemplateContractService(dirname(__DIR__, 2))
            : null;
        $verticalContractService = class_exists('\\Enix\\Services\\VerticalContractService')
            ? new \Enix\Services\VerticalContractService(dirname(__DIR__, 2))
            : null;

        $definitions = [
            'default' => [
                'name' => 'Синий стандарт',
                'description' => 'Строгий универсальный шаблон в синих тонах: деловая главная, карточки публикаций и аккуратный сайдбар.',
                'type' => 'Стандартный полный',
                'accent' => '#174a8b'
            ],
            'bytrade' => [
                'name' => 'Биржевой портал',
                'description' => 'Предыдущий дефолтный шаблон текущей сборки, сохранённый под отдельным именем.',
                'type' => 'Стандартный полный',
                'accent' => '#f59e0b'
            ],
            'rukopis' => [
                'name' => 'Рукопись',
                'description' => 'Книжный шаблон в духе старинной рукописи: пергамент, открытая книга, избранные публикации и боковые заметки.',
                'type' => 'Стандартный полный',
                'accent' => '#8a4f1d'
            ],
            'blog_story' => [
                'name' => 'История блога',
                'description' => 'Легкий блоговый шаблон с акцентом на длинные тексты и читабельность.',
                'type' => 'Стандартный полный',
                'accent' => '#1f7a5d'
            ],
            'news_pulse' => [
                'name' => 'Новостной пульс',
                'description' => 'Новостная сетка с плотной подачей ленты и быстрыми карточками материалов.',
                'type' => 'Стандартный полный',
                'accent' => '#c0392b'
            ],
            'magazine_grid' => [
                'name' => 'Журнальная сетка',
                'description' => 'Журнальный формат с яркими акцентами и блочной подачей разделов.',
                'type' => 'Стандартный полный',
                'accent' => '#8e44ad'
            ],
            'market_hub' => [
                'name' => 'Торговый хаб',
                'description' => 'Шаблон торговой площадки в стиле современных digital-маркетов (без копирования plati.market).',
                'type' => 'Стандартный полный',
                'accent' => '#ff7a18'
            ],
            'minimal_line' => [
                'name' => 'Минимальная линия',
                'description' => 'Минималистичная версия с компактными отступами и спокойной типографикой.',
                'type' => 'Стандартный полный',
                'accent' => '#34495e'
            ],
            'atelier_frame' => [
                'name' => 'Редакционная рамка',
                'description' => 'Структура в стиле редакционного портала: левое меню, центральная лента, правые виджеты.',
                'type' => 'Стандартный полный',
                'accent' => '#156d6f'
            ],
            'silver_core' => [
                'name' => 'Серебряное ядро',
                'description' => 'Строгий серо-серебряный шаблон для нейтрального технического портала без ярких акцентов.',
                'type' => 'Стандартный полный',
                'accent' => '#8b929a'
            ],
            'ocean_depth' => [
                'name' => 'Глубина океана',
                'description' => 'Чистый бирюзовый шаблон с тёплым акцентом для сообществ, баз знаний и смешанного контента.',
                'type' => 'Стандартный полный',
                'accent' => '#127c8a'
            ],
            'ember_news' => [
                'name' => 'Огненные новости',
                'description' => 'Тёплый редакционный шаблон с компактным новостным ритмом и выразительными заголовками.',
                'type' => 'Стандартный полный',
                'accent' => '#b9442f'
            ],
            'modern_portal' => [
                'name' => 'Современный портал',
                'description' => 'Первый шаблон новой линейки, доведённый до полного стандарта: компактный hero, современная синяя портальная подача, карточки публикаций, формы, 404 и аккуратный правый сайдбар.',
                'type' => 'Новая линейка',
                'accent' => '#2563eb',
                'family' => 'new_line'
            ],
            'warm_stories' => [
                'name' => 'Тёплые истории',
                'description' => 'Уютный редакционный блог ветки Modern Portal: крупная история, карточки публикаций, рубрики, подписка и популярные материалы в тёплой бумажной палитре.',
                'type' => 'Редакционный блог',
                'accent' => '#b85c37',
                'family' => 'new_line'
            ],
            'photo_motion' => [
                'name' => 'Фото-портфолио',
                'description' => 'Строгое портфолио фотографа: только управляемая галерея по три плитки в строку.',
                'type' => 'Портфолио фотографа',
                'accent' => '#111111',
                'family' => 'showcase'
            ],
            'video_stream' => [
                'name' => 'Видеопортал',
                'description' => 'Каталог видео с каналами, подборками, поиском, фильтрами и управляемой подгрузкой карточек.',
                'type' => 'Видеопортал',
                'accent' => '#6d5dfc',
                'family' => 'showcase'
            ],
            'aurea_architecture' => [
                'name' => 'Каталог недвижимости',
                'description' => 'Премиальный каталог недвижимости с объектами, коллекциями, локациями и характеристиками.',
                'type' => 'Недвижимость',
                'accent' => '#b99462',
                'family' => 'showcase'
            ],
            'eco_artisan' => [
                'name' => 'Эко-магазин',
                'description' => 'Спокойная природная витрина товаров, связанная с торговой площадкой CMS.',
                'type' => 'Интернет-магазин',
                'accent' => '#b7683d',
                'family' => 'showcase'
            ],
            'ai_nova' => [
                'name' => 'Лендинг ИИ-сервиса',
                'description' => 'Лендинг цифрового сервиса с преимуществами, показателями, кейсами, отзывами и тарифами.',
                'type' => 'Лендинг сервиса',
                'accent' => '#16c9ff',
                'family' => 'showcase'
            ],
            'creative_festival' => [
                'name' => 'Творческий фестиваль',
                'description' => 'Афишный шаблон мероприятия со спикерами, расписанием, билетами, площадками, новостями и партнёрами.',
                'type' => 'Мероприятие',
                'accent' => '#d8ff00',
                'family' => 'showcase'
            ]
        ];

        foreach (\Enix\Modules\VerticalTemplateCatalog::templateDefinitions() as $slug => $meta) {
            $definitions[$slug] = $meta;
        }

        $available = $this->getThemeDirectories();
        $catalog = [];

        foreach ($definitions as $slug => $meta) {
            if (in_array($slug, $available, true)) {
                $item = array_merge(['slug' => $slug], $meta);
                $declaredFamily = trim((string)($meta['family'] ?? ''));
                if ($contractService !== null) {
                    if ($contractService->isStandard((string)$slug)) {
                        $item['contract'] = $contractService->inspect((string)$slug);
                        $item['family'] = $declaredFamily !== '' ? $declaredFamily : 'standard';
                    } elseif ($declaredFamily === 'new_line') {
                        // Новая линейка использует обычный фронтовый renderer и стандартный контент,
                        // поэтому проверяем её через общий контракт шаблонов, а не через вертикальный продуктовый контракт.
                        $item['contract'] = $contractService->inspect((string)$slug);
                        $item['family'] = 'new_line';
                    } else {
                        $item['contract'] = $verticalContractService !== null
                            ? $verticalContractService->inspect((string)$slug)
                            : [];
                        $item['family'] = $declaredFamily !== '' ? $declaredFamily : 'vertical';
                    }
                } elseif ($declaredFamily !== '') {
                    $item['family'] = $declaredFamily;
                }
                $catalog[] = $item;
            }
        }

        foreach ($available as $slug) {
            if (!isset($definitions[$slug])) {
                $item = [
                    'slug' => $slug,
                    'name' => $this->humanizeThemeSlug($slug),
                    'description' => 'Пользовательский шаблон.',
                    'type' => 'Пользовательский',
                    'accent' => '#5b6cff'
                ];
                if ($contractService !== null) {
                    if ($contractService->isStandard((string)$slug)) {
                        $item['contract'] = $contractService->inspect((string)$slug);
                        $item['family'] = 'standard';
                    } else {
                        $item['contract'] = $verticalContractService !== null
                            ? $verticalContractService->inspect((string)$slug)
                            : [];
                        $item['family'] = 'custom';
                    }
                }
                $catalog[] = $item;
            }
        }

        usort($catalog, static function (array $a, array $b): int {
            $rank = static function (array $item): int {
                $family = (string)($item['family'] ?? 'custom');
                return match ($family) {
                    'standard' => 10,
                    'new_line' => 20,
                    'showcase' => 30,
                    'vertical' => 40,
                    default => 50,
                };
            };
            $ra = $rank($a);
            $rb = $rank($b);
            if ($ra !== $rb) {
                return $ra <=> $rb;
            }
            return strcmp((string)($a['slug'] ?? ''), (string)($b['slug'] ?? ''));
        });

        return $catalog;
    }


    private function getTemplateContractSummary(array $catalog): array {
        $summary = [
            'standard_total' => 0,
            'standard_full' => 0,
            'vertical_total' => 0,
            'average_score' => 0,
        ];
        $scores = [];
        foreach ($catalog as $item) {
            $contract = (array)($item['contract'] ?? []);
            $score = (int)($contract['score'] ?? 0);
            if ($score > 0) {
                $scores[] = $score;
            }
            if (($item['family'] ?? '') === 'standard') {
                $summary['standard_total']++;
                if ($score >= 96) {
                    $summary['standard_full']++;
                }
            } else {
                $summary['vertical_total']++;
            }
        }
        if (!empty($scores)) {
            $summary['average_score'] = (int)round(array_sum($scores) / count($scores));
        }
        return $summary;
    }


    private function humanizeThemeSlug(string $slug): string {
        return \Enix\Modules\TemplateDisplayCatalog::title($slug, $this->templatesDir);
    }

    private function getBuilderThemeDirectories(): array {
        return array_values(array_filter(
            $this->getThemeDirectories(),
            static fn(string $slug): bool => \Enix\Modules\TemplateContentRegistry::isBuilderCompatible($slug)
        ));
    }

    private function getThemeDirectories(): array {
        if (!is_dir($this->templatesDir)) {
            return ['default'];
        }

        $themes = [];
        foreach (scandir($this->templatesDir) ?: [] as $dir) {
            if ($dir === '.' || $dir === '..' || $dir === 'errors' || str_starts_with($dir, '_')) {
                continue;
            }

            $path = $this->templatesDir . '/' . $dir;
            if (!is_dir($path)) {
                continue;
            }

            if (file_exists($path . '/layout.php')) {
                $themes[] = $dir;
            }
        }

        if (!in_array('default', $themes, true)) {
            $themes[] = 'default';
        }

        return array_values(array_unique($themes));
    }

    private function getActiveTemplate(): string {
        $active = (string)($this->config['template'] ?? $this->config['theme'] ?? 'default');
        return $active !== '' ? $active : 'default';
    }

    private function applySiteTemplate(string $slug): array {
        if ($slug === '') {
            return ['success' => false, 'error' => 'Не выбран шаблон для применения.'];
        }

        if (!in_array($slug, $this->getThemeDirectories(), true)) {
            return ['success' => false, 'error' => 'Выбранный шаблон отсутствует в каталоге templates/.'];
        }

        $newConfig = \Enix\Modules\SiteModeIsolation::selectTemplate($this->config, $slug);

        if ($this->saveConfig($newConfig)) {
            $this->config = $newConfig;
            $GLOBALS['config'] = $newConfig;
            // После переключения темы обязательно сбрасываем HTML-кэш,
            // иначе сайт может показать старый layout без общего футера.
            $this->clearTemplateCache();
            return ['success' => true];
        }

        return ['success' => false, 'error' => 'Ошибка сохранения конфигурации шаблона.'];
    }

    private function saveConfig(array $newConfig): bool {
        try {
            \Enix\Core\ConfigVault::save($newConfig, $this->dataDir);
            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }

    private function loadEmailTemplates(): array {
        $defaults = $this->getDefaultEmailTemplates();
        $loaded = [];
        if (file_exists($this->emailTemplatesFile)) {
            $data = require $this->emailTemplatesFile;
            if (is_array($data)) {
                $loaded = $data;
            }
        }

        foreach ($defaults as $key => $default) {
            if (!isset($loaded[$key]) || !is_array($loaded[$key])) {
                $loaded[$key] = $default;
                continue;
            }

            $loaded[$key]['title'] = (string)($loaded[$key]['title'] ?? $default['title']);
            $loaded[$key]['subject'] = (string)($loaded[$key]['subject'] ?? $default['subject']);
            $loaded[$key]['body'] = (string)($loaded[$key]['body'] ?? $default['body']);
            $loaded[$key]['variables'] = is_array($loaded[$key]['variables'] ?? null)
                ? $loaded[$key]['variables']
                : $default['variables'];
        }

        return $loaded;
    }

    private function getDefaultEmailTemplates(): array {
        return [
            'welcome_user' => [
                'title' => 'Регистрация пользователя',
                'subject' => 'Добро пожаловать на {site_title}',
                'body' => "Здравствуйте, {name}!\n\nВы успешно зарегистрированы на сайте {site_title}.\n\nЛогин: {username}\nСсылка для входа: {login_url}\n\nС уважением,\nКоманда {site_title}",
                'variables' => ['{name}', '{username}', '{site_title}', '{login_url}']
            ],
            'password_reset' => [
                'title' => 'Сброс пароля',
                'subject' => 'Восстановление доступа к {site_title}',
                'body' => "Здравствуйте, {name}!\n\nПоступил запрос на сброс пароля.\nПерейдите по ссылке: {reset_url}\n\nЕсли это были не вы, проигнорируйте письмо.",
                'variables' => ['{name}', '{site_title}', '{reset_url}']
            ],
            'comment_reply' => [
                'title' => 'Ответ на комментарий',
                'subject' => 'Новый ответ на ваш комментарий',
                'body' => "Здравствуйте, {name}!\n\nНа ваш комментарий к публикации \"{post_title}\" поступил ответ.\n\nПосмотреть: {post_url}",
                'variables' => ['{name}', '{post_title}', '{post_url}']
            ],
            'order_created' => [
                'title' => 'Создание заказа',
                'subject' => 'Заказ #{order_id} успешно создан',
                'body' => "Здравствуйте, {name}!\n\nЗаказ #{order_id} создан.\nТовар: {product_title}\nСумма: {amount} {currency}\n\nОплатить: {payment_url}",
                'variables' => ['{name}', '{order_id}', '{product_title}', '{amount}', '{currency}', '{payment_url}']
            ],
            'order_paid' => [
                'title' => 'Оплата подтверждена',
                'subject' => 'Оплата заказа #{order_id} подтверждена',
                'body' => "Здравствуйте, {name}!\n\nПлатёж по заказу #{order_id} получен.\nСкачать товар: {download_url}\n\nСпасибо за покупку!",
                'variables' => ['{name}', '{order_id}', '{download_url}']
            ]
        ];
    }

    private function getEmailTemplateBlocks(): array {
        return [
            '{site_title}' => 'Название сайта',
            '{name}' => 'Имя пользователя',
            '{username}' => 'Логин пользователя',
            '{login_url}' => 'URL формы входа',
            '{reset_url}' => 'URL сброса пароля',
            '{post_title}' => 'Название публикации',
            '{post_url}' => 'Ссылка на публикацию',
            '{order_id}' => 'Номер заказа',
            '{product_title}' => 'Название товара',
            '{amount}' => 'Сумма',
            '{currency}' => 'Валюта',
            '{payment_url}' => 'Ссылка оплаты',
            '{download_url}' => 'Ссылка скачивания'
        ];
    }

    private function loadBuilderConfig(): array {
        if (!file_exists($this->builderFile)) {
            return ['templates' => []];
        }

        $data = require $this->builderFile;
        if (!is_array($data)) {
            return ['templates' => []];
        }

        if (!isset($data['templates']) || !is_array($data['templates'])) {
            $data['templates'] = [];
        }

        foreach ($data['templates'] as $themeSlug => $themeData) {
            if (!is_array($themeData)) {
                $data['templates'][$themeSlug] = [
                    'contexts' => [
                        'home' => [
                            'columns' => $this->templateDefaultBuilderColumns((string)$themeSlug, 'home'),
                            'menu_row' => $this->defaultBuilderMenuRow(),
                        ],
                    ],
                ];
                continue;
            }

            $data['templates'][$themeSlug] = $this->normalizeBuilderThemeData($themeData, (string)$themeSlug);
        }

        return $data;
    }

    private function saveBuilderLayout(string $templateSlug, string $context, array $columns, array $menuRow, bool $applyMenuRowToAll = false, bool $activateClassic = false): array {
        $context = $this->normalizeBuilderContext($context);
        $columns = $this->normalizeBuilderColumns($columns);
        if (empty($columns)) {
            return ['success' => false, 'error' => 'Не удалось сохранить пустую конфигурацию колонок.'];
        }
        $menuRow = $this->normalizeBuilderMenuRow($menuRow);

        $data = $this->loadBuilderConfig();
        $now = date('Y-m-d H:i:s');

        $themeData = $this->normalizeBuilderThemeData((array)($data['templates'][$templateSlug] ?? []), $templateSlug);

        if ($applyMenuRowToAll) {
            foreach (array_keys($this->getBuilderContexts()) as $contextKey) {
                if (empty($themeData['contexts'][$contextKey]) || !is_array($themeData['contexts'][$contextKey])) {
                    $themeData['contexts'][$contextKey] = [
                        'columns' => $this->templateDefaultBuilderColumns($templateSlug, $contextKey),
                        'menu_row' => $this->defaultBuilderMenuRow(),
                    ];
                }
                $themeData['contexts'][$contextKey]['menu_row'] = $menuRow;
            }
            $themeData['menu_row'] = $menuRow;
        }

        $existingContext = is_array($themeData['contexts'][$context] ?? null) ? $themeData['contexts'][$context] : [];
        $themeData['contexts'][$context] = array_merge($existingContext, [
            'columns' => $columns,
            'menu_row' => $menuRow,
            'updated_at' => $now,
        ]);
        // Saving the main editor activates it together with its columns. Menu-row-only
        // changes use the same writer but must keep the current published mode.
        if ($activateClassic) {
            $themeData['contexts'][$context]['layout_mode'] = 'classic';
            if ($context === 'home') {
                $themeData['layout_mode'] = 'classic';
            }
        }
        // Старые ключи оставлены для совместимости с уже подключенными темами и внешними доработками.
        if ($context === 'home') {
            $themeData['columns'] = $columns;
            $themeData['menu_row'] = $menuRow;
        } elseif (empty($themeData['columns'])) {
            $themeData['columns'] = $this->getBuilderColumnsForContext($themeData, 'home', $templateSlug);
            $themeData['menu_row'] = $this->getBuilderMenuRowForContext($themeData, 'home', $templateSlug);
        }
        $themeData['updated_at'] = $now;

        $data['templates'][$templateSlug] = $themeData;
        // Устаревший маркер оставлен только для совместимости старых файлов.
        // Публичный сайт и форма конструктора ориентируются на config['template']/config['theme'].
        $data['active_template'] = $this->getActiveTemplate();
        $data['updated_at'] = $now;

        if ($this->savePhpArrayFile($this->builderFile, $data, 'Enix Platform - Конструктор шаблонов')) {
            return ['success' => true];
        }

        return ['success' => false, 'error' => 'Ошибка записи конфигурации конструктора.'];
    }

    /**
     * Очищает кэш скомпилированных/отрендеренных шаблонов после изменения схемы конструктора.
     */
    private function notifyCloudflareTemplateChanged(string $source, array $extra = []): void
    {
        try {
            $serviceFile = dirname(__DIR__) . '/services/CloudflareAutoPurgeService.php';
            if (is_file($serviceFile)) {
                require_once $serviceFile;
            }
            if (class_exists('CloudflareAutoPurgeService')) {
                CloudflareAutoPurgeService::structureChanged($this->config, $source, $extra);
            }
        } catch (Throwable $e) {
            // CDN-автоочистка не должна прерывать сохранение конструктора.
        }
    }

    private function clearTemplateCache(): void
    {
        $cacheDir = dirname(__DIR__, 2) . '/cache/templates';
        if (!is_dir($cacheDir)) {
            return;
        }

        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($cacheDir, FilesystemIterator::SKIP_DOTS)
        );

        foreach ($iterator as $item) {
            if (!$item->isFile()) {
                continue;
            }
            $ext = strtolower(pathinfo($item->getFilename(), PATHINFO_EXTENSION));
            if (in_array($ext, ['html', 'php', 'cache'], true)) {
                @unlink($item->getPathname());
            }
        }
    }

    private function normalizeBuilderThemeData(array $themeData, string $templateSlug = ''): array {
        $contexts = $themeData['contexts'] ?? [];
        if (!is_array($contexts)) {
            $contexts = [];
        }
        $hasContextData = !empty($contexts);
        $hasLegacyColumns = isset($themeData['columns']) && is_array($themeData['columns']) && !empty($themeData['columns']);

        $legacyColumnsSource = $themeData['columns'] ?? ($contexts['home']['columns'] ?? ($contexts['default']['columns'] ?? $this->templateDefaultBuilderColumns($templateSlug, 'home')));
        $legacyMenuRowSource = $themeData['menu_row'] ?? ($contexts['home']['menu_row'] ?? ($contexts['default']['menu_row'] ?? []));
        $legacyColumns = $this->normalizeBuilderColumns((array)$legacyColumnsSource);
        $legacyMenuRow = $this->normalizeBuilderMenuRow((array)$legacyMenuRowSource);

        foreach (array_keys($this->getBuilderContexts()) as $contextKey) {
            $contextRow = is_array($contexts[$contextKey] ?? null) ? $contexts[$contextKey] : [];
            $defaultColumns = (!$hasContextData && $hasLegacyColumns) ? $legacyColumns : $this->templateDefaultBuilderColumns($templateSlug, $contextKey);
            // Preserve Layout Composition Engine fields (composer, layout_mode and
            // future metadata) while normalizing the legacy bridge.
            $contexts[$contextKey] = array_merge($contextRow, [
                'columns' => $this->normalizeBuilderColumns((array)($contextRow['columns'] ?? $defaultColumns)),
                'menu_row' => $this->normalizeBuilderMenuRow((array)($contextRow['menu_row'] ?? $legacyMenuRow)),
                'updated_at' => (string)($contextRow['updated_at'] ?? ($themeData['updated_at'] ?? '')),
            ]);
        }

        $themeData['contexts'] = $contexts;
        $themeData['columns'] = $legacyColumns;
        $themeData['menu_row'] = $legacyMenuRow;

        return $themeData;
    }

    private function getBuilderColumnsForContext(array $themeData, string $context, string $templateSlug = ''): array {
        $themeData = $this->normalizeBuilderThemeData($themeData, $templateSlug);
        $context = $this->normalizeBuilderContext($context);

        if (!empty($themeData['contexts'][$context]['columns'])) {
            return $this->normalizeBuilderColumns((array)$themeData['contexts'][$context]['columns']);
        }

        if ($context !== 'home' && !empty($themeData['contexts']['home']['columns'])) {
            return $this->normalizeBuilderColumns((array)$themeData['contexts']['home']['columns']);
        }

        if (!empty($themeData['contexts']['default']['columns'])) {
            return $this->normalizeBuilderColumns((array)$themeData['contexts']['default']['columns']);
        }

        return $this->normalizeBuilderColumns((array)($themeData['columns'] ?? $this->templateDefaultBuilderColumns($templateSlug, $context)));
    }

    private function getBuilderMenuRowForContext(array $themeData, string $context, string $templateSlug = ''): array {
        $themeData = $this->normalizeBuilderThemeData($themeData, $templateSlug);
        $context = $this->normalizeBuilderContext($context);

        if (!empty($themeData['contexts'][$context]['menu_row'])) {
            return $this->normalizeBuilderMenuRow((array)$themeData['contexts'][$context]['menu_row']);
        }

        if ($context !== 'home' && !empty($themeData['contexts']['home']['menu_row'])) {
            return $this->normalizeBuilderMenuRow((array)$themeData['contexts']['home']['menu_row']);
        }

        if (!empty($themeData['contexts']['default']['menu_row'])) {
            return $this->normalizeBuilderMenuRow((array)$themeData['contexts']['default']['menu_row']);
        }

        return $this->normalizeBuilderMenuRow((array)($themeData['menu_row'] ?? []));
    }

    private function normalizeBuilderColumns(array $columns): array {
        $allowed = array_map(fn($item) => $item['token'], $this->getBuilderTokenCatalog());
        // Старый идентификатор {news} больше не показывается в интерфейсе,
        // но принимается при чтении старых конфигов и мягко переводится в {content}.
        $legacyTokenMap = ['{news}' => '{content}', '{galery}' => '{gallery}'];
        $allowed = array_values(array_unique(array_merge($allowed, array_keys($legacyTokenMap))));
        $normalized = [];

        foreach (array_slice($columns, 0, 4) as $index => $column) {
            if (!is_array($column)) {
                continue;
            }

            $id = preg_replace('/[^a-z0-9_-]/i', '', (string)($column['id'] ?? 'column_' . ($index + 1)));
            if ($id === '') {
                $id = 'column_' . ($index + 1);
            }

            $title = trim((string)($column['title'] ?? 'Колонка ' . ($index + 1)));
            if ($title === '') {
                $title = 'Колонка ' . ($index + 1);
            }

            $width = trim((string)($column['width'] ?? '1fr'));
            if (!preg_match('/^\d+(\.\d+)?fr$/', $width)) {
                $width = '1fr';
            }

            $blocks = [];
            foreach ((array)($column['blocks'] ?? []) as $token) {
                $token = trim((string)$token);
                if (isset($legacyTokenMap[$token])) {
                    $token = $legacyTokenMap[$token];
                }
                if (in_array($token, $allowed, true) && !in_array($token, $blocks, true)) {
                    $blocks[] = $token;
                }
            }

            $normalized[] = [
                'id' => $id,
                'title' => $title,
                'width' => $width,
                'blocks' => $blocks
            ];
        }

        if (empty($normalized)) {
            $normalized = $this->defaultBuilderColumns();
        }

        return $normalized;
    }

    /**
     * Returns the classic geometry declared by a template without changing its
     * renderer, CSS or public face. This is a metadata bridge for templates
     * whose current classic layout intentionally differs from the generic
     * two-column default (for example a full-width editorial home page).
     */
    private function templateDefaultBuilderColumns(string $templateSlug, string $context = 'home'): array {
        $context = $this->normalizeBuilderContext($context);
        $templateSlug = preg_replace('/[^a-z0-9_-]/i', '', trim($templateSlug)) ?: '';

        if ($templateSlug !== '') {
            $manifestPath = $this->templatesDir . '/' . $templateSlug . '/template.json';
            if (is_file($manifestPath)) {
                try {
                    $manifest = json_decode((string)file_get_contents($manifestPath), true, 64, JSON_THROW_ON_ERROR);
                    $layoutDefaults = is_array($manifest['layout_defaults'] ?? null) ? $manifest['layout_defaults'] : [];
                    $declared = $layoutDefaults[$context] ?? ($context !== 'home' ? ($layoutDefaults['default'] ?? null) : null);
                    if (is_array($declared) && $declared !== []) {
                        $normalized = $this->normalizeBuilderColumns($declared);
                        if ($normalized !== []) {
                            return $normalized;
                        }
                    }
                } catch (Throwable $e) {
                    // Invalid optional metadata must never make the template
                    // catalog or classic public face unavailable.
                }
            }
        }

        return $this->defaultBuilderColumns($context);
    }

    private function defaultBuilderColumns(string $context = 'home'): array {
        $context = $this->normalizeBuilderContext($context);

        if ($context === 'post') {
            return [
                [
                    'id' => 'main',
                    'title' => 'Материал',
                    'width' => '2fr',
                    'blocks' => ['{content}']
                ],
                [
                    'id' => 'sidebar',
                    'title' => 'Дополнительно',
                    'width' => '1fr',
                    'blocks' => ['{popular}', '{tags}', '{banner}', '{profile}']
                ]
            ];
        }

        if ($context === 'page') {
            return [
                [
                    'id' => 'main',
                    'title' => 'Страница',
                    'width' => '2fr',
                    'blocks' => ['{content}']
                ],
                [
                    'id' => 'sidebar',
                    'title' => 'Дополнительно',
                    'width' => '1fr',
                    'blocks' => ['{categories}', '{banner}']
                ]
            ];
        }

        if ($context === 'category') {
            return [
                [
                    'id' => 'main',
                    'title' => 'Лента',
                    'width' => '2fr',
                    'blocks' => ['{content}']
                ],
                [
                    'id' => 'sidebar',
                    'title' => 'Разделы и теги',
                    'width' => '1fr',
                    'blocks' => ['{categories}', '{popular}', '{gallery}', '{tags}']
                ]
            ];
        }

        if ($context === 'gallery') {
            return [
                [
                    'id' => 'main',
                    'title' => 'Галерея',
                    'width' => '3fr',
                    'blocks' => ['{content}']
                ]
            ];
        }

        if ($context === 'search') {
            return [
                [
                    'id' => 'main',
                    'title' => 'Выдача',
                    'width' => '2.5fr',
                    'blocks' => ['{content}']
                ],
                [
                    'id' => 'sidebar',
                    'title' => 'Навигация поиска',
                    'width' => '1fr',
                    'blocks' => ['{tags}', '{categories}', '{popular}']
                ]
            ];
        }

        return [
            [
                'id' => 'main',
                'title' => 'Главная область',
                'width' => '2fr',
                'blocks' => ['{content}']
            ],
            [
                'id' => 'sidebar',
                'title' => 'Навигация главной',
                'width' => '1fr',
                'blocks' => ['{categories}', '{popular}', '{gallery}', '{tags}', '{rss_widgets}', '{banner}']
            ]
        ];
    }

    /**
     * @return array<string,array>|null header/footer drafts posted by the unified constructor
     */
    private function decodeRegionsPayload(string $json): ?array {
        if (trim($json) === '') {
            return null;
        }
        $decoded = json_decode($json, true);
        if (!is_array($decoded)) {
            return null;
        }
        $regions = [];
        foreach (['header', 'footer'] as $region) {
            if (is_array($decoded[$region] ?? null) && is_array($decoded[$region]['sections'] ?? null)) {
                $regions[$region] = $decoded[$region];
            }
        }
        return $regions ?: null;
    }

    /** @return array<string,mixed> */
    private function regionSummary(array $state): array {
        $versions = [];
        foreach ((array)($state['versions'] ?? []) as $version) {
            if (!is_array($version)) {
                continue;
            }
            $versions[] = [
                'id' => (string)($version['id'] ?? ''),
                'label' => (string)($version['label'] ?? ''),
                'created_at' => (string)($version['created_at'] ?? ''),
            ];
        }
        return [
            'is_default' => !empty($state['is_default']),
            'published_version' => (string)($state['published_version'] ?? ''),
            'versions' => $versions,
        ];
    }

    /** Footer content library rows (Footer generator) exposed as constructor blocks. */
    private function getFooterSectionsForBuilder(): array {
        try {
            global $db;
            if (is_object($db) && method_exists($db, 'findAll')) {
                $rows = $db->findAll('footer_sections', ['is_active' => 1], ['order' => 'position ASC, id ASC']);
                return is_array($rows) ? $rows : [];
            }
        } catch (\Throwable $e) {
            return [];
        }
        return [];
    }

    private function getBuilderContexts(): array {
        return [
            'home' => 'Главная страница',
            'post' => 'Полная новость',
            'page' => 'Страница',
            'category' => 'Категория / лента',
            'gallery' => 'Галерея',
            'search' => 'Выдача поиска',
        ];
    }

    private function normalizeBuilderContext(string $context): string {
        $context = preg_replace('/[^a-z0-9_-]/i', '', $context);
        if ($context === null || $context === '' || !array_key_exists($context, $this->getBuilderContexts())) {
            return 'home';
        }

        return $context;
    }

    private function defaultBuilderMenuRow(): array {
        return [
            'enabled' => false,
            'slots' => 10,
            'mode' => 'auto',
            'items' => [],
        ];
    }

    private function normalizeBuilderMenuRow(array $menuRow): array {
        $normalized = $this->defaultBuilderMenuRow();
        $normalized['enabled'] = !empty($menuRow['enabled']);
        $mode = strtolower(trim((string)($menuRow['mode'] ?? 'auto')));
        $normalized['mode'] = in_array($mode, ['auto', 'manual'], true) ? $mode : 'auto';

        $slots = (int)($menuRow['slots'] ?? $normalized['slots']);
        if ($slots < 1) {
            $slots = 1;
        } elseif ($slots > 24) {
            $slots = 24;
        }
        $normalized['slots'] = $slots;
        $normalized['items'] = $this->normalizeBuilderMenuItems((array)($menuRow['items'] ?? []));

        return $normalized;
    }

    private function normalizeBuilderMenuItems(array $items): array {
        $normalized = [];
        $allowedTypes = ['home', 'forum', 'marketplace', 'gallery', 'category', 'page', 'custom'];

        foreach (array_slice($items, 0, 24) as $item) {
            if (!is_array($item)) {
                continue;
            }

            $type = strtolower(trim((string)($item['type'] ?? '')));
            if (!in_array($type, $allowedTypes, true)) {
                continue;
            }

            $row = ['type' => $type];
            if (in_array($type, ['category', 'page'], true)) {
                $id = (int)($item['id'] ?? 0);
                if ($id <= 0) {
                    continue;
                }
                $row['id'] = $id;
            }

            $label = trim((string)($item['label'] ?? ''));
            $caption = trim((string)($item['caption'] ?? ''));
            $url = trim((string)($item['url'] ?? ''));

            if ($type === 'custom') {
                if ($label === '' || $url === '') {
                    continue;
                }
                $row['url'] = mb_substr($url, 0, 300);
            }

            if ($label !== '') {
                $row['label'] = mb_substr($label, 0, 80);
            }
            if ($caption !== '') {
                $row['caption'] = mb_substr($caption, 0, 80);
            }

            $normalized[] = $row;
        }

        return $normalized;
    }

    private function getBuilderTileSources(): array {
        $sources = [
            'system' => [
                ['type' => 'home', 'id' => 0, 'label' => 'Главная', 'caption' => 'Все материалы'],
                ['type' => 'gallery', 'id' => 0, 'label' => 'Галерея', 'caption' => 'Скрины сайта'],
                ['type' => 'marketplace', 'id' => 0, 'label' => 'Маркетплейс', 'caption' => 'Каталог товаров'],
            ],
            'categories' => [],
            'pages' => [],
        ];

        $db = $GLOBALS['db'] ?? null;
        if (!$db) {
            return $sources;
        }

        try {
            $categories = method_exists($db, 'findAll')
                ? $db->findAll('categories', [], ['order' => 'sort_order ASC, id ASC', 'limit' => 100])
                : (method_exists($db, 'select') ? $db->select('categories') : []);
            foreach ((array)$categories as $category) {
                if ((string)($category['status'] ?? 'active') === 'hidden') {
                    continue;
                }
                $sources['categories'][] = [
                    'type' => 'category',
                    'id' => (int)($category['id'] ?? 0),
                    'label' => (string)($category['name'] ?? 'Раздел'),
                    'caption' => ((int)($category['posts_count'] ?? $category['post_count'] ?? 0)) . ' материалов',
                ];
            }
        } catch (Throwable $e) {
            $sources['categories'] = [];
        }

        try {
            $pages = method_exists($db, 'findAll')
                ? $db->findAll('pages', ['status' => 'published'], ['order' => 'sort_order ASC, title ASC', 'limit' => 100])
                : (method_exists($db, 'select') ? $db->select('pages', ['status' => 'published']) : []);
            foreach ((array)$pages as $page) {
                $slug = trim((string)($page['slug'] ?? ''));
                if ($slug === '') {
                    continue;
                }
                $sources['pages'][] = [
                    'type' => 'page',
                    'id' => (int)($page['id'] ?? 0),
                    'label' => (string)($page['title'] ?? $slug),
                    'caption' => 'Страница',
                ];
            }
        } catch (Throwable $e) {
            $sources['pages'] = [];
        }

        return $sources;
    }

    private function getBuilderTokenCatalog(): array {
        $catalog = [
            ['token' => '{content}', 'label' => 'Контент текущего раздела', 'description' => 'Совместимый блок основного редактора. В расширенном режиме заменяется точным блоком выбранного контекста.', 'classic_only' => true],
            ['token' => '{categories}', 'label' => 'Категории', 'description' => 'Список категорий с количеством материалов.'],
            ['token' => '{popular}', 'label' => 'Популярное', 'description' => 'Топ публикаций по просмотрам.'],
            ['token' => '{tags}', 'label' => 'Теги', 'description' => 'Интерактивный глобус тегов с поиском, сеткой и списком.'],
            ['token' => '{rss_widgets}', 'label' => 'RSS-виджеты', 'description' => 'Подключенные RSS-ленты из настроек сайта.'],
            ['token' => '{calendar}', 'label' => 'Календарь', 'description' => 'Календарь публикаций: дни с новостями, сегодняшняя дата и блок «Главное в этот день».'],
            ['token' => '{gallery}', 'label' => 'Галерея', 'description' => 'Отдельная галерея сайта со скринами, описаниями и fullscreen-просмотром.'],
            ['token' => '{marketplace}', 'label' => 'Маркетплейс', 'description' => 'Быстрый блок перехода к витрине товаров.'],
            ['token' => '{banner}', 'label' => 'Баннер', 'description' => 'HTML баннер из настроек CMS.'],
            ['token' => '{profile}', 'label' => 'Профиль', 'description' => 'Блок пользователя или ссылки входа/регистрации.']
        ];

        if (class_exists('\Enix\Modules\LayoutContentSlotRegistry')) {
            $catalog = array_merge(
                array_slice($catalog, 0, 1),
                \Enix\Modules\LayoutContentSlotRegistry::catalog(),
                array_slice($catalog, 1)
            );
        }

        $bannersPath = dirname(__DIR__, 2) . '/data/banners.json';
        if (is_file($bannersPath)) {
            $rows = json_decode((string)file_get_contents($bannersPath), true);
            if (is_array($rows)) {
                foreach ($rows as $row) {
                    if (!is_array($row)) {
                        continue;
                    }
                    $codeKey = trim((string)($row['code_key'] ?? ''));
                    if ($codeKey === '' || !preg_match('/^[a-zA-Z0-9_-]+$/', $codeKey)) {
                        continue;
                    }

                    $token = '{' . $codeKey . '}';
                    $exists = false;
                    foreach ($catalog as $item) {
                        if (($item['token'] ?? '') === $token) {
                            $exists = true;
                            break;
                        }
                    }
                    if ($exists) {
                        continue;
                    }

                    $title = trim((string)($row['title'] ?? $codeKey));
                    $catalog[] = [
                        'token' => $token,
                        'label' => 'Баннер: ' . ($title !== '' ? $title : $codeKey),
                        'description' => 'Динамический рекламный блок из раздела "Баннеры".'
                    ];
                }
            }
        }

        usort($catalog, static function (array $a, array $b): int {
            $rank = static function (array $item): int {
                $family = (string)($item['family'] ?? 'custom');
                return match ($family) {
                    'standard' => 10,
                    'new_line' => 20,
                    'showcase' => 30,
                    'vertical' => 40,
                    default => 50,
                };
            };
            $ra = $rank($a);
            $rb = $rank($b);
            if ($ra !== $rb) {
                return $ra <=> $rb;
            }
            return strcmp((string)($a['slug'] ?? ''), (string)($b['slug'] ?? ''));
        });

        return $catalog;
    }

    private function savePhpArrayFile(string $path, array $data, string $title): bool {
        $dir = dirname($path);
        if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
            return false;
        }

        $content = "<?php\n/**\n * {$title}\n * Изменено: " . date('Y-m-d H:i:s') . "\n */\n\nreturn " . var_export($data, true) . ";\n";
        return file_put_contents($path, $content) !== false;
    }
}


