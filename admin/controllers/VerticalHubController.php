<?php
require_once __DIR__ . '/SpecializedTemplateController.php';

class VerticalHubController extends SpecializedTemplateController
{
    protected function module(): array
    {
        $config = (array)($GLOBALS['config'] ?? []);
        $active = \Enix\Modules\SiteModeIsolation::activeVertical($config);
        if ($active === null) {
            throw new RuntimeException('Активен стандартный шаблон. Профильный модуль вертикали недоступен.');
        }
        $requested = trim((string)($_GET['template'] ?? $_POST['template_slug'] ?? $active));
        \Enix\Modules\SiteModeIsolation::assertActiveVertical($config, $requested);
        if (in_array($requested, array_merge(['hotel_residence', 'restaurant_delivery'], \Enix\Modules\StructuredVerticalCatalog::slugs()), true)) {
            throw new RuntimeException('Для выбранного шаблона используется отдельный профильный модуль админки.');
        }
        $catalog = \Enix\Modules\VerticalTemplateCatalog::generic();
        if (!isset($catalog[$requested])) {
            throw new RuntimeException('Активная вертикаль не использует универсальный профильный модуль.');
        }
        if (in_array($requested, array_merge(['hotel_residence', 'restaurant_delivery'], \Enix\Modules\StructuredVerticalCatalog::slugs()), true)) {
            throw new RuntimeException('Для выбранного шаблона используется отдельный профильный модуль админки.');
        }
        $spec = (array)($catalog[$requested] ?? []);
        $tabs = [];
        foreach ((array)($spec['tabs'] ?? []) as $type => $tab) {
            $tabs[(string)$type] = [
                'title' => (string)($tab['title'] ?? $type),
                'add_label' => (string)($tab['add_label'] ?? 'Добавить'),
                'title_label' => 'Название',
                'description_label' => 'Описание',
                'show_description' => true,
                'show_image' => true,
                'show_url' => true,
                'url_label' => 'Ссылка',
                'fields' => [
                    ['name' => 'status', 'label' => 'Статус', 'type' => 'text'],
                    ['name' => 'note', 'label' => 'Дополнительная информация', 'type' => 'textarea'],
                ],
            ];
        }
        return [
            'page' => 'vertical_hub',
            'template' => $requested,
            'title' => (string)($spec['title'] ?? 'Профильный шаблон'),
            'description' => (string)($spec['description'] ?? ''),
            'tabs' => $tabs,
            'seed' => [],
        ];
    }
}
