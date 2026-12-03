<?php
namespace Enix\Modules;

if (!class_exists(LayoutContentSlotRegistry::class, false)) {
    require_once __DIR__ . '/LayoutContentSlotRegistry.php';
}

/**
 * ENIX PLATFORM unified layout constructor: page regions and block rules.
 *
 * A standard template page is one document of three regions:
 *   header — site-wide top of the page (all contexts of the template);
 *   main   — the page body, one composition per context;
 *   footer — site-wide bottom of the page.
 *
 * Every region uses the same composition schema (sections → rows → columns →
 * blocks). The registry decides which block tokens may live in which region
 * and owns the "own content" blocks (text, html, links, image, button) whose
 * data is stored inside the composition in `blocks_data`.
 */
final class LayoutRegionRegistry
{
    public const REGIONS = ['header', 'main', 'footer'];
    public const SHELL_REGIONS = ['header', 'footer'];

    /** Own-content block types; tokens look like {text:ab12cd}. */
    public const CUSTOM_TYPES = ['text', 'html', 'links', 'image', 'button'];

    public const MAX_CUSTOM_TEXT = 4000;
    public const MAX_CUSTOM_HTML = 20000;
    public const MAX_LINK_ITEMS = 24;

    /** @return array<string,array<string,mixed>> */
    public static function definitions(): array
    {
        return [
            // Header family. Allowed in header and footer for full freedom.
            '{site_logo}' => [
                'label' => 'Логотип и название сайта',
                'description' => 'Логотип из настроек и название сайта со ссылкой на главную.',
                'regions' => ['header', 'footer'],
                'family' => 'header',
            ],
            '{site_tagline}' => [
                'label' => 'Описание сайта',
                'description' => 'Короткое описание сайта из общих настроек.',
                'regions' => ['header', 'footer'],
                'family' => 'header',
            ],
            '{site_search}' => [
                'label' => 'Поиск по сайту',
                'description' => 'Строка поиска с переходом на страницу результатов.',
                'regions' => ['header', 'main', 'footer'],
                'family' => 'header',
            ],
            '{user_menu}' => [
                'label' => 'Вход и меню пользователя',
                'description' => 'Кнопки «Вход / Регистрация» или меню авторизованного пользователя.',
                'regions' => ['header', 'footer'],
                'family' => 'header',
            ],
            '{site_nav}' => [
                'label' => 'Главное меню разделов',
                'description' => 'Компактное меню: главная, разделы сайта и подразделы во всплывающих списках; лишние пункты уходят в «Ещё».',
                'regions' => ['header', 'footer'],
                'family' => 'header',
            ],
            '{nav_tiles}' => [
                'label' => 'Строка категорий / плиток',
                'description' => 'Навигационные плитки. Состав настраивается в панели «Строка плиток».',
                'regions' => ['header', 'main', 'footer'],
                'family' => 'header',
            ],
            // Footer family. Content of sections lives in the footer content library.
            '{footer_brand}' => [
                'label' => 'Бренд-блок подвала',
                'description' => 'Логотип, название, описание и социальные ссылки шаблона.',
                'regions' => ['footer', 'header'],
                'family' => 'footer',
            ],
            '{footer_sections}' => [
                'label' => 'Все секции подвала',
                'description' => 'Все активные секции из библиотеки содержимого подвала, сеткой.',
                'regions' => ['footer', 'main'],
                'family' => 'footer',
            ],
            '{footer_copyright}' => [
                'label' => 'Копирайт',
                'description' => 'Строка © год и название сайта.',
                'regions' => ['footer', 'header'],
                'family' => 'footer',
            ],
            '{footer_metrics}' => [
                'label' => 'Счётчики и метрики',
                'description' => 'Коды счётчиков и кнопки метрик из настроек сайта.',
                'regions' => ['footer'],
                'family' => 'footer',
            ],
            // Universal layout helpers.
            '{spacer}' => [
                'label' => 'Отступ',
                'description' => 'Пустое место фиксированной высоты.',
                'regions' => self::REGIONS,
                'family' => 'layout',
                'repeatable' => true,
            ],
            '{divider}' => [
                'label' => 'Разделитель',
                'description' => 'Тонкая горизонтальная линия.',
                'regions' => self::REGIONS,
                'family' => 'layout',
                'repeatable' => true,
            ],
        ];
    }

    /** @return array<string,array<string,string>> */
    public static function customTypes(): array
    {
        return [
            'text' => ['label' => 'Свой текст', 'description' => 'Заголовок и текст. HTML экранируется.'],
            'links' => ['label' => 'Список ссылок', 'description' => 'Меню из своих ссылок: подпись и адрес.'],
            'button' => ['label' => 'Кнопка', 'description' => 'Одна кнопка-ссылка.'],
            'image' => ['label' => 'Изображение', 'description' => 'Картинка по адресу, при желании со ссылкой.'],
            'html' => ['label' => 'HTML-код', 'description' => 'Произвольная разметка администратора: счётчики, виджеты.'],
        ];
    }

    /**
     * Catalog rows consumed by the Studio palette. Rows from the controller's
     * historical catalog get their region list here.
     *
     * @param array<int,array<string,mixed>> $baseCatalog
     * @param array<int,array<string,mixed>> $footerSections rows with key/title
     * @return array<int,array<string,mixed>>
     */
    public static function catalog(array $baseCatalog = [], array $footerSections = []): array
    {
        $rows = [];
        $seen = [];
        foreach ($baseCatalog as $row) {
            if (!is_array($row) || empty($row['token'])) {
                continue;
            }
            $token = (string)$row['token'];
            if (isset($seen[$token])) {
                continue;
            }
            $seen[$token] = true;
            if (!isset($row['regions'])) {
                $row['regions'] = self::regionsForToken($token);
            }
            $rows[] = $row;
        }
        foreach (self::definitions() as $token => $definition) {
            if (isset($seen[$token])) {
                continue;
            }
            $seen[$token] = true;
            $rows[] = ['token' => $token] + $definition;
        }
        foreach ($footerSections as $section) {
            if (!is_array($section)) {
                continue;
            }
            $key = self::slug((string)($section['key'] ?? ''));
            if ($key === '') {
                continue;
            }
            $token = '{footer_section:' . $key . '}';
            if (isset($seen[$token])) {
                continue;
            }
            $seen[$token] = true;
            $title = trim(strip_tags((string)($section['title'] ?? '')));
            $rows[] = [
                'token' => $token,
                'label' => 'Секция подвала: ' . ($title !== '' ? $title : $key),
                'description' => 'Одна секция из библиотеки содержимого подвала.',
                'regions' => ['footer', 'header', 'main'],
                'family' => 'footer',
            ];
        }
        return $rows;
    }

    /** @return string[] */
    public static function regionsForToken(string $token): array
    {
        $token = trim($token);
        if (LayoutContentSlotRegistry::isContextSlot($token) || $token === LayoutContentSlotRegistry::LEGACY_CONTENT || $token === '{news}') {
            return ['main'];
        }
        $definitions = self::definitions();
        if (isset($definitions[$token])) {
            return (array)$definitions[$token]['regions'];
        }
        if (self::parseCustomToken($token) !== null) {
            return self::REGIONS;
        }
        if (preg_match('/^\{footer_section:[a-z0-9_-]{1,64}\}$/i', $token)) {
            return ['footer', 'header', 'main'];
        }
        // Historical widgets ({categories}, {popular}, banners …) may be
        // placed in any region: full freedom, the theme styles them.
        return self::REGIONS;
    }

    public static function isAllowed(string $token, string $region, string $context = 'home'): bool
    {
        $region = self::region($region);
        if (!in_array($region, self::regionsForToken($token), true)) {
            return false;
        }
        if ($region === 'main') {
            return LayoutContentSlotRegistry::isAllowed($token, $context);
        }
        return true;
    }

    public static function isRepeatable(string $token): bool
    {
        return !empty(self::definitions()[$token]['repeatable']);
    }

    /** @return array{type:string,id:string}|null */
    public static function parseCustomToken(string $token): ?array
    {
        if (!preg_match('/^\{(text|html|links|image|button):([a-z0-9_-]{2,40})\}$/i', trim($token), $m)) {
            return null;
        }
        return ['type' => strtolower($m[1]), 'id' => strtolower($m[2])];
    }

    public static function region(string $region): string
    {
        $region = strtolower(trim($region));
        return in_array($region, self::REGIONS, true) ? $region : 'main';
    }

    /**
     * Normalizes own-content block data. Only entries referenced by tokens of
     * the composition survive.
     *
     * @param array<string,mixed> $raw
     * @param string[] $tokens
     * @return array<string,array<string,mixed>>
     */
    public static function normalizeBlocksData(array $raw, array $tokens): array
    {
        $result = [];
        foreach ($tokens as $token) {
            $parsed = self::parseCustomToken((string)$token);
            if ($parsed === null) {
                continue;
            }
            $id = $parsed['id'];
            $type = $parsed['type'];
            $row = is_array($raw[$id] ?? null) ? $raw[$id] : [];
            $entry = [
                'type' => $type,
                'title' => self::plain((string)($row['title'] ?? ''), 160),
            ];
            if ($type === 'text') {
                $entry['text'] = self::plain((string)($row['text'] ?? ''), self::MAX_CUSTOM_TEXT, true);
                $entry['align'] = self::pick($row, 'align', ['left', 'center', 'right'], 'left');
            } elseif ($type === 'html') {
                $html = (string)($row['html'] ?? '');
                $entry['html'] = strlen($html) > self::MAX_CUSTOM_HTML ? substr($html, 0, self::MAX_CUSTOM_HTML) : $html;
            } elseif ($type === 'links') {
                $items = [];
                foreach (array_slice((array)($row['items'] ?? []), 0, self::MAX_LINK_ITEMS) as $item) {
                    if (!is_array($item)) {
                        continue;
                    }
                    $label = self::plain((string)($item['label'] ?? ''), 120);
                    $url = self::safeUrl((string)($item['url'] ?? ''));
                    if ($label === '' || $url === '') {
                        continue;
                    }
                    $items[] = ['label' => $label, 'url' => $url, 'new_tab' => !empty($item['new_tab'])];
                }
                $entry['items'] = $items;
                $entry['layout'] = self::pick($row, 'layout', ['vertical', 'horizontal'], 'vertical');
            } elseif ($type === 'image') {
                $entry['src'] = self::safeUrl((string)($row['src'] ?? ''));
                $entry['alt'] = self::plain((string)($row['alt'] ?? ''), 200);
                $entry['url'] = self::safeUrl((string)($row['url'] ?? ''));
                $entry['max_width'] = max(0, min(1920, (int)($row['max_width'] ?? 0)));
            } elseif ($type === 'button') {
                $entry['label'] = self::plain((string)($row['label'] ?? ''), 80);
                $entry['url'] = self::safeUrl((string)($row['url'] ?? ''));
                $entry['style'] = self::pick($row, 'style', ['primary', 'secondary', 'link'], 'primary');
                $entry['new_tab'] = !empty($row['new_tab']);
            }
            $result[$id] = $entry;
        }
        return $result;
    }

    /**
     * Accepts http(s), protocol-relative, site-relative, anchors, mailto and
     * tel. Everything else (javascript:, data:, …) is dropped.
     */
    public static function safeUrl(string $url): string
    {
        $url = trim(str_replace(["\r", "\n", "\t", "\0"], '', $url));
        if ($url === '') {
            return '';
        }
        if (strlen($url) > 1000) {
            return '';
        }
        if (preg_match('#^(https?:)?//[^\s]+$#i', $url) || preg_match('#^(mailto|tel):[^\s]+$#i', $url)) {
            return $url;
        }
        if (preg_match('#^[a-z][a-z0-9+.-]*:#i', $url)) {
            return '';
        }
        if (preg_match('#^[/\#?a-z0-9_.~%-]#i', $url) && !preg_match('/\s/', $url)) {
            return $url;
        }
        return '';
    }

    /** @param string[] $allowed */
    private static function pick(array $row, string $key, array $allowed, string $default): string
    {
        $value = strtolower(trim((string)($row[$key] ?? $default)));
        return in_array($value, $allowed, true) ? $value : $default;
    }

    private static function plain(string $value, int $limit, bool $multiline = false): string
    {
        $value = strip_tags($value);
        $value = $multiline ? str_replace("\r\n", "\n", $value) : preg_replace('/\s+/u', ' ', $value);
        $value = trim((string)$value);
        if (function_exists('mb_substr')) {
            return mb_substr($value, 0, $limit, 'UTF-8');
        }
        return substr($value, 0, $limit);
    }

    private static function slug(string $value): string
    {
        $value = strtolower(trim($value));
        return preg_match('/^[a-z0-9_-]{1,64}$/', $value) ? $value : '';
    }
}
