<?php
namespace Enix\Modules;

/**
 * Context-scoped dynamic content slots for Layout Builder Studio.
 *
 * Classic Builder keeps the historical {content} token. Studio resolves it
 * into explicit server-rendered slots so a homepage feed cannot silently drag
 * the whole homepage shell into a narrow column.
 */
final class LayoutContentSlotRegistry
{
    public const LEGACY_CONTENT = '{content}';

    /** @return array<string,array<string,mixed>> */
    public static function definitions(): array
    {
        return [
            '{home_hero}' => [
                'label' => 'Главная: Hero-блок',
                'description' => 'Только верхний промо-блок. Вывод зависит от настройки Hero.',
                'contexts' => ['home'],
                'family' => 'home',
                'slug' => 'home_hero',
            ],
            '{home_pinned}' => [
                'label' => 'Главная: закреплённые материалы',
                'description' => 'Только подборка закреплённых публикаций, без основной ленты.',
                'contexts' => ['home'],
                'family' => 'home',
                'slug' => 'home_pinned',
            ],
            '{home_quick_topics}' => [
                'label' => 'Главная: быстрые темы',
                'description' => 'Только строка быстрых тем. Вывод зависит от настройки блока тегов.',
                'contexts' => ['home'],
                'family' => 'home',
                'slug' => 'home_quick_topics',
            ],
            '{home_news}' => [
                'label' => 'Главная: лента новостей',
                'description' => 'Только новости и пагинация. В узкой колонке автоматически становится компактной лентой.',
                'contexts' => ['home'],
                'family' => 'home',
                'slug' => 'home_news',
                'primary' => true,
            ],
            '{home_categories}' => [
                'label' => 'Главная: разделы сайта',
                'description' => 'Только горизонтальная витрина разделов главной.',
                'contexts' => ['home'],
                'family' => 'home',
                'slug' => 'home_categories',
            ],
            '{post_content}' => [
                'label' => 'Полная новость',
                'description' => 'Только содержимое открытой публикации для контекста «Полная новость».',
                'contexts' => ['post'],
                'family' => 'context_content',
                'slug' => 'post_content',
                'primary' => true,
            ],
            '{page_content}' => [
                'label' => 'Содержимое страницы',
                'description' => 'Только открытая статическая страница для контекста «Страница».',
                'contexts' => ['page'],
                'family' => 'context_content',
                'slug' => 'page_content',
                'primary' => true,
            ],
            '{category_content}' => [
                'label' => 'Лента категории',
                'description' => 'Только заголовок, материалы и пагинация выбранной категории.',
                'contexts' => ['category'],
                'family' => 'context_content',
                'slug' => 'category_content',
                'primary' => true,
            ],
            '{gallery_content}' => [
                'label' => 'Основная галерея',
                'description' => 'Только полноценная страница галереи. Не путать с компактным боковым виджетом «Галерея».',
                'contexts' => ['gallery'],
                'family' => 'context_content',
                'slug' => 'gallery_content',
                'primary' => true,
            ],
            '{search_content}' => [
                'label' => 'Результаты поиска',
                'description' => 'Только форма, результаты и пагинация текущего поиска.',
                'contexts' => ['search'],
                'family' => 'context_content',
                'slug' => 'search_content',
                'primary' => true,
            ],
        ];
    }

    /** @return array<int,array<string,mixed>> */
    public static function catalog(): array
    {
        $rows = [];
        foreach (self::definitions() as $token => $definition) {
            $rows[] = ['token' => $token, 'advanced_only' => true] + $definition;
        }
        return $rows;
    }

    public static function primaryToken(string $context): string
    {
        $context = self::context($context);
        foreach (self::definitions() as $token => $definition) {
            if (!empty($definition['primary']) && in_array($context, (array)($definition['contexts'] ?? []), true)) {
                return $token;
            }
        }
        return '{home_news}';
    }

    /** @return string[] */
    public static function tokensForContext(string $context): array
    {
        $context = self::context($context);
        $tokens = [];
        foreach (self::definitions() as $token => $definition) {
            if (in_array($context, (array)($definition['contexts'] ?? []), true)) {
                $tokens[] = $token;
            }
        }
        return $tokens;
    }

    /**
     * Legacy Studio {content} is deliberately expanded into independent home
     * regions. For every other context it maps to one unambiguous content slot.
     *
     * @return string[]
     */
    public static function expandLegacyToken(string $token, string $context): array
    {
        if ($token === '{news}') {
            $token = self::LEGACY_CONTENT;
        }
        if ($token !== self::LEGACY_CONTENT) {
            return [$token];
        }
        $context = self::context($context);
        if ($context === 'home') {
            return ['{home_hero}', '{home_pinned}', '{home_quick_topics}', '{home_news}', '{home_categories}'];
        }
        return [self::primaryToken($context)];
    }

    /** @return string[] */
    public static function presetTokens(string $context): array
    {
        return [self::primaryToken($context)];
    }

    public static function isContextSlot(string $token): bool
    {
        return isset(self::definitions()[$token]);
    }

    public static function isAllowed(string $token, string $context): bool
    {
        if (!self::isContextSlot($token)) {
            return true;
        }
        return in_array(self::context($context), (array)(self::definitions()[$token]['contexts'] ?? []), true);
    }

    private static function context(string $context): string
    {
        $context = preg_replace('/[^a-z0-9_-]/i', '', strtolower(trim($context))) ?: 'home';
        return in_array($context, ['home', 'post', 'page', 'category', 'gallery', 'search'], true) ? $context : 'home';
    }
}
