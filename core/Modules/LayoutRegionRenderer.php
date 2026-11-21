<?php
namespace Enix\Modules;

if (!class_exists(LayoutRegionRegistry::class, false)) {
    require_once __DIR__ . '/LayoutRegionRegistry.php';
}

/**
 * Renders one region composition (header, main or footer) into HTML.
 *
 * The renderer owns the geometry markup (sections, rows, columns) and the
 * own-content blocks. Every other token is delegated to the caller-supplied
 * token renderer, so the public layout keeps full control over widgets,
 * context content and theme-specific markup.
 *
 * Token renderer signature:
 *   fn(string $token, array $meta): string
 * $meta = ['region', 'context', 'column' => array, 'column_width' => '1fr|2fr|3fr',
 *          'is_content_column' => bool]
 */
final class LayoutRegionRenderer
{
    private const HOME_FRAGMENTS = ['{home_hero}', '{home_pinned}', '{home_quick_topics}', '{home_news}', '{home_categories}'];

    /**
     * @param array<string,mixed> $composition normalized composition
     * @param callable(string,array):string $renderToken
     * @param array<string,mixed> $options
     *        context, drop_empty (default: true for header/footer), url (callable for site-relative URLs),
     *        container_class (extra class for section containers; header/footer pass "container"
     *        so the theme's container width keeps applying)
     */
    public function render(string $region, array $composition, callable $renderToken, array $options = []): string
    {
        $region = LayoutRegionRegistry::region($region);
        $context = (string)($options['context'] ?? ($composition['context'] ?? 'home'));
        $dropEmpty = array_key_exists('drop_empty', $options) ? (bool)$options['drop_empty'] : $region !== 'main';
        $urlFor = is_callable($options['url'] ?? null) ? $options['url'] : null;
        $containerClass = trim((string)($options['container_class'] ?? ''));
        $containerClass = preg_match('/^[a-z0-9_ -]{0,80}$/i', $containerClass) ? $containerClass : '';
        $blocksData = is_array($composition['blocks_data'] ?? null) ? $composition['blocks_data'] : [];
        $contentTokens = array_merge(['{content}'], self::HOME_FRAGMENTS, LayoutContentSlotRegistry::tokensForContext($context));
        foreach (['post', 'page', 'category', 'gallery', 'search'] as $ctx) {
            $contentTokens[] = LayoutContentSlotRegistry::primaryToken($ctx);
        }
        $contentTokens = array_values(array_unique($contentTokens));

        $sectionsHtml = '';
        foreach ((array)($composition['sections'] ?? []) as $section) {
            if (!is_array($section)) {
                continue;
            }
            $rowsHtml = '';
            foreach ((array)($section['rows'] ?? []) as $row) {
                if (!is_array($row)) {
                    continue;
                }
                $rowsHtml .= $this->renderRow($region, $context, $row, $renderToken, $blocksData, $contentTokens, $dropEmpty, $urlFor);
            }
            if ($dropEmpty && trim($rowsHtml) === '') {
                continue;
            }
            $sectionWidth = $this->pick($section, 'width', ['boxed', 'wide', 'full'], 'boxed');
            $sectionClass = trim((string)($section['css_class'] ?? ''));
            $sectionStyle = sprintf(
                '--enix-section-padding-y:%dpx;--enix-section-min-height:%dpx;',
                max(0, min(140, (int)($section['padding_y'] ?? 16))),
                max(0, min(1600, (int)($section['min_height'] ?? 0)))
            );
            $sectionsHtml .= '<section class="enix-composer-section enix-composer-section--' . $this->e($sectionWidth)
                . ($sectionClass !== '' ? ' ' . $this->e($sectionClass) : '')
                . '" style="' . $this->e($sectionStyle) . '" data-section="' . $this->e((string)($section['id'] ?? '')) . '">'
                . '<div class="enix-composer-container' . ($containerClass !== '' ? ' ' . $this->e($containerClass) : '') . '">' . $rowsHtml . '</div></section>';
        }

        if ($region === 'main') {
            return '<div class="enix-composer-main enix-region-body" data-region="main" data-layout-context="' . $this->e($context) . '">' . $sectionsHtml . '</div>';
        }
        return '<div class="enix-region-inner" data-region="' . $this->e($region) . '">' . $sectionsHtml . '</div>';
    }

    /**
     * @param array<string,mixed> $row
     * @param array<string,mixed> $blocksData
     * @param string[] $contentTokens
     */
    private function renderRow(string $region, string $context, array $row, callable $renderToken, array $blocksData, array $contentTokens, bool $dropEmpty, ?callable $urlFor): string
    {
        $rowAlign = $this->pick($row, 'align', ['stretch', 'start', 'center', 'end'], 'stretch');
        $columns = array_values(array_filter((array)($row['columns'] ?? []), static fn($item): bool => is_array($item)));
        $space = is_array($row['desktop_space'] ?? null) ? (array)$row['desktop_space'] : [];
        $before = max(0, min(1000, (int)($space['before'] ?? 0)));
        $after = max(0, min(1000, (int)($space['after'] ?? 0)));

        $rendered = [];
        foreach ($columns as $column) {
            $blocks = (array)($column['blocks'] ?? []);
            $isContentColumn = $region === 'main' && !empty(array_intersect($contentTokens, $blocks));
            $basis = max(20, min(1000, (int)($column['basis']['desktop'] ?? 0)));
            $span = max(1, min(12, (int)($column['span']['desktop'] ?? 12)));
            if ($basis <= 20 && empty($column['basis']['desktop'])) {
                $basis = max(20, (int)round(($span / 12) * 1000));
            }
            $tokenWidth = $basis >= 650 ? '3fr' : ($basis >= 400 ? '2fr' : '1fr');
            $inner = '';
            foreach ($blocks as $token) {
                $token = (string)$token;
                $custom = LayoutRegionRegistry::parseCustomToken($token);
                if ($custom !== null) {
                    $inner .= $this->renderCustomBlock($custom['type'], (array)($blocksData[$custom['id']] ?? []), $custom['id'], $urlFor);
                    continue;
                }
                if ($token === '{spacer}') {
                    $inner .= '<div class="enix-block-spacer" aria-hidden="true"></div>';
                    continue;
                }
                if ($token === '{divider}') {
                    $inner .= '<hr class="enix-block-divider">';
                    continue;
                }
                $inner .= (string)$renderToken($token, [
                    'region' => $region,
                    'context' => $context,
                    'column' => $column,
                    'column_width' => $tokenWidth,
                    'is_content_column' => $isContentColumn,
                ]);
            }
            $hasOutput = trim($inner) !== '';
            if ($dropEmpty && !$hasOutput) {
                continue;
            }
            $rendered[] = ['column' => $column, 'html' => $inner, 'basis' => $basis, 'span' => $span, 'content' => $isContentColumn];
        }

        if ($dropEmpty && empty($rendered)) {
            return '';
        }

        $tracks = [];
        if ($before > 0) {
            $tracks[] = 'minmax(0,' . $before . 'fr)';
        }
        foreach ($rendered as $item) {
            $tracks[] = $this->track((array)$item['column'], (int)$item['basis']);
        }
        if ($after > 0) {
            $tracks[] = 'minmax(0,' . $after . 'fr)';
        }
        if (empty($tracks)) {
            $tracks[] = 'minmax(0,1fr)';
        }
        $pack = ['start' => 'start', 'center' => 'center', 'end' => 'end', 'between' => 'space-between'][$this->pick($row, 'pack', ['start', 'center', 'end', 'between'], 'start')];
        $rowStyle = sprintf(
            '--enix-row-gap:%dpx;--enix-row-align:%s;--enix-row-pack:%s;--enix-row-template-desktop:%s;',
            max(0, min(80, (int)($row['gap'] ?? 20))),
            $rowAlign,
            $pack,
            implode(' ', $tracks)
        );

        $html = '<div class="enix-composer-row" style="' . $this->e($rowStyle) . '" data-row="' . $this->e((string)($row['id'] ?? '')) . '">';
        if ($before > 0) {
            $html .= '<div class="enix-composer-free-space enix-composer-free-space--before" aria-hidden="true"></div>';
        }
        foreach ($rendered as $item) {
            $column = $item['column'];
            $align = $this->pick($column, 'align', ['stretch', 'start', 'center', 'end'], 'stretch');
            $style = sprintf(
                '--enix-basis-desktop:%d;--enix-span-desktop:%d;--enix-span-tablet:%d;--enix-span-mobile:%d;--enix-column-min-height:%dpx;--enix-column-align:%s;',
                $item['basis'],
                $item['span'],
                max(1, min(12, (int)($column['span']['tablet'] ?? 12))),
                max(1, min(12, (int)($column['span']['mobile'] ?? 12))),
                max(0, min(1200, (int)($column['min_height'] ?? 0))),
                $align
            );
            if ($region === 'main') {
                $tag = $item['content'] ? 'div' : 'aside';
                $classes = 'enix-composer-column ' . ($item['content'] ? 'content layout-column layout-column-main' : 'sidebar layout-column');
            } else {
                $tag = 'div';
                $justify = $this->pick($column, 'justify', ['stretch', 'start', 'center', 'end'], 'stretch');
                $direction = $this->pick($column, 'direction', ['column', 'row'], 'column');
                $classes = 'enix-composer-column enix-region-column enix-justify-' . $justify . ' enix-direction-' . $direction;
            }
            $html .= '<' . $tag . ' class="' . $classes . '" style="' . $this->e($style) . '" data-column="' . $this->e((string)($column['id'] ?? ''))
                . '" data-enix-span-desktop="' . $item['span'] . '" data-enix-basis-desktop="' . $item['basis'] . '">'
                . $item['html'] . '</' . $tag . '>';
        }
        if ($after > 0) {
            $html .= '<div class="enix-composer-free-space enix-composer-free-space--after" aria-hidden="true"></div>';
        }
        return $html . '</div>';
    }

    /** @param array<string,mixed> $data */
    public function renderCustomBlock(string $type, array $data, string $id = '', ?callable $urlFor = null): string
    {
        $title = trim((string)($data['title'] ?? ''));
        $titleHtml = $title !== '' ? '<div class="enix-block-title">' . $this->e($title) . '</div>' : '';
        $open = '<div class="enix-block enix-block--' . $this->e($type) . '" data-block="' . $this->e($id) . '">';
        $href = function (string $url) use ($urlFor): string {
            $url = LayoutRegionRegistry::safeUrl($url);
            if ($url === '') {
                return '';
            }
            if ($urlFor && !preg_match('#^([a-z][a-z0-9+.-]*:|//|\#)#i', $url)) {
                return (string)$urlFor($url);
            }
            return $url;
        };

        switch ($type) {
            case 'text':
                $text = trim((string)($data['text'] ?? ''));
                if ($text === '' && $title === '') {
                    return '';
                }
                $align = $this->pick($data, 'align', ['left', 'center', 'right'], 'left');
                return $open . $titleHtml . ($text !== '' ? '<div class="enix-block-text" style="text-align:' . $align . '">' . nl2br($this->e($text)) . '</div>' : '') . '</div>';
            case 'html':
                $markup = (string)($data['html'] ?? '');
                if (trim($markup) === '') {
                    return '';
                }
                return $open . $titleHtml . $markup . '</div>';
            case 'links':
                $items = '';
                foreach ((array)($data['items'] ?? []) as $item) {
                    if (!is_array($item)) {
                        continue;
                    }
                    $url = $href((string)($item['url'] ?? ''));
                    $label = trim((string)($item['label'] ?? ''));
                    if ($url === '' || $label === '') {
                        continue;
                    }
                    $target = !empty($item['new_tab']) ? ' target="_blank" rel="noopener"' : '';
                    $items .= '<li><a href="' . $this->e($url) . '"' . $target . '>' . $this->e($label) . '</a></li>';
                }
                if ($items === '') {
                    return '';
                }
                $layout = ($data['layout'] ?? 'vertical') === 'horizontal' ? 'horizontal' : 'vertical';
                return $open . $titleHtml . '<ul class="enix-block-links enix-block-links--' . $layout . '">' . $items . '</ul></div>';
            case 'image':
                $src = $href((string)($data['src'] ?? ''));
                if ($src === '') {
                    return '';
                }
                $maxWidth = max(0, min(1920, (int)($data['max_width'] ?? 0)));
                $img = '<img src="' . $this->e($src) . '" alt="' . $this->e((string)($data['alt'] ?? '')) . '" loading="lazy"'
                    . ($maxWidth > 0 ? ' style="max-width:' . $maxWidth . 'px"' : '') . '>';
                $link = $href((string)($data['url'] ?? ''));
                if ($link !== '') {
                    $img = '<a href="' . $this->e($link) . '">' . $img . '</a>';
                }
                return $open . $titleHtml . $img . '</div>';
            case 'button':
                $url = $href((string)($data['url'] ?? ''));
                $label = trim((string)($data['label'] ?? ''));
                if ($url === '' || $label === '') {
                    return '';
                }
                $style = $this->pick($data, 'style', ['primary', 'secondary', 'link'], 'primary');
                $target = !empty($data['new_tab']) ? ' target="_blank" rel="noopener"' : '';
                return $open . $titleHtml . '<a class="enix-block-button enix-block-button--' . $style . '" href="' . $this->e($url) . '"' . $target . '>' . $this->e($label) . '</a></div>';
        }
        return '';
    }

    /** Desktop grid track of a column: share (fr), fixed pixels (shrinks on narrow screens) or content width. */
    private function track(array $column, int $basis): string
    {
        $mode = $this->pick((array)($column['size'] ?? []), 'mode', ['fr', 'px', 'auto'], 'fr');
        if ($mode === 'px') {
            return 'minmax(0,' . max(40, min(1600, (int)($column['size']['px'] ?? 240))) . 'px)';
        }
        if ($mode === 'auto') {
            return 'fit-content(100%)';
        }
        return 'minmax(0,' . $basis . 'fr)';
    }

    /** @param string[] $allowed */
    private function pick(array $row, string $key, array $allowed, string $default): string
    {
        $value = (string)($row[$key] ?? $default);
        return in_array($value, $allowed, true) ? $value : $default;
    }

    private function e(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
    }
}
