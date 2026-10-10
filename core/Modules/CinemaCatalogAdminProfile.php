<?php
namespace Enix\Modules;

/**
 * ENIX PLATFORM 2.3.46n — профиль админки для вертикали cinema_catalog.
 *
 * Это декларативный профиль по модели TemplateContentRegistry:
 * левое меню, KPI, быстрые действия, справка и ссылки на нативный admin route.
 */
final class CinemaCatalogAdminProfile
{
    public static function slug(): string { return 'cinema_catalog'; }

    public static function title(): string { return 'КиноКаталог'; }

    public static function page(): string { return 'cinema_catalog'; }

    public static function menu(): array
    {
        return [
            'title' => 'КиноКаталог',
            'items' => [
                self::item('Обзор витрины', '?page=cinema_catalog&section=overview', 'cinema-catalog'),
                self::item('Карточки фильмов', '?page=cinema_catalog&section=movies', 'cinema-catalog'),
                self::item('Плеер и источники', '?page=cinema_catalog&section=player', 'cinema-player'),
                self::item('Обновления сериалов', '?page=cinema_catalog&section=serials', 'cinema-episodes'),
                self::item('Подборки', '?page=cinema_catalog&section=collections', 'collections'),
                self::item('Футер витрины', '?page=cinema_catalog&section=footer', 'features'),
                self::item('Справка вертикали', '?page=cinema_catalog&section=help', 'help'),
                self::item('Открыть сайт', '../', 'external'),
            ],
        ];
    }

    public static function kpi(): array
    {
        return [
            ['key' => 'movies', 'label' => 'Карточки', 'hint' => 'Фильмы и сериалы в витрине'],
            ['key' => 'player_sources', 'label' => 'Источники', 'hint' => 'Ссылки плеера по качеству'],
            ['key' => 'voices', 'label' => 'Озвучки', 'hint' => 'Варианты перевода'],
            ['key' => 'serial_updates', 'label' => 'Серии', 'hint' => 'Обновления сериалов'],
            ['key' => 'collections', 'label' => 'Подборки', 'hint' => 'Витринные подборки'],
        ];
    }

    public static function quickActions(): array
    {
        return [
            self::quick('Добавить фильм', '?page=cinema_catalog&section=movies#add-movie', 'cinema-catalog', 'Создать карточку фильма/сериала'),
            self::quick('Плеер', '?page=cinema_catalog&section=player#player-source', 'cinema-player', 'Добавить источник, качество и озвучку'),
            self::quick('Серии', '?page=cinema_catalog&section=serials#serial-update', 'cinema-episodes', 'Добавить обновление сериала'),
            self::quick('Подборки', '?page=cinema_catalog&section=collections#collection-add', 'collections', 'Собрать блок подборок'),
            self::quick('Футер', '?page=cinema_catalog&section=footer#footer-edit', 'features', 'Настроить нижний блок витрины'),
            self::quick('Справка', '?page=cinema_catalog&section=help', 'cinema-help', 'Пошаговая инструкция наполнения'),
        ];
    }

    public static function asArray(): array
    {
        return [
            'slug' => self::slug(),
            'title' => self::title(),
            'page' => self::page(),
            'menu' => self::menu(),
            'kpi' => self::kpi(),
            'quick_actions' => self::quickActions(),
            'help_page' => '?page=cinema_catalog&section=help',
            'data_file' => 'data/cinema_catalog/content.json',
        ];
    }

    private static function item(string $label, string $url, string $icon): array
    {
        return ['label' => $label, 'title' => $label, 'url' => $url, 'href' => $url, 'icon' => $icon];
    }

    private static function quick(string $title, string $url, string $icon, string $description): array
    {
        return ['title' => $title, 'label' => $title, 'url' => $url, 'href' => $url, 'icon' => $icon, 'description' => $description];
    }
}
