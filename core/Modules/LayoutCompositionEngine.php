<?php
namespace Enix\Modules;

use RuntimeException;
use Throwable;

if (!class_exists(LayoutContentSlotRegistry::class, false)) {
    require_once __DIR__ . '/LayoutContentSlotRegistry.php';
}

/**
 * ENIX PLATFORM dynamic layout composition layer.
 *
 * The engine deliberately does not replace templates. It stores a reversible
 * geometry state next to the legacy column builder and resolves classic vs
 * composer at runtime. Storage stays file-based to preserve shared-hosting and
 * operational SQLite compatibility.
 */
final class LayoutCompositionEngine
{
    public const SCHEMA_VERSION = 4;
    public const MAX_VERSIONS = 12;
    public const MAX_SECTIONS = 24;
    public const MAX_ROWS = 24;
    public const MAX_COLUMNS = 12;
    public const MAX_BLOCKS_PER_COLUMN = 24;

    private string $rootDir;
    private string $file;

    public function __construct(string $rootDir)
    {
        $this->rootDir = rtrim($rootDir, '/\\');
        $this->file = $this->rootDir . '/data/template_builder.php';
    }

    public function load(): array
    {
        $data = [];
        if (is_file($this->file)) {
            try {
                $loaded = require $this->file;
                if (is_array($loaded)) {
                    $data = $loaded;
                }
            } catch (Throwable $e) {
                $data = [];
            }
        }

        $data['schema_version'] = max((int)($data['schema_version'] ?? 1), self::SCHEMA_VERSION);
        if (!isset($data['templates']) || !is_array($data['templates'])) {
            $data['templates'] = [];
        }
        return $data;
    }

    public function state(string $template, string $context, array $legacyColumns = []): array
    {
        $data = $this->load();
        $template = $this->slug($template, 'default');
        $context = $this->context($context);
        $theme = is_array($data['templates'][$template] ?? null) ? $data['templates'][$template] : [];
        $contextRow = is_array($theme['contexts'][$context] ?? null) ? $theme['contexts'][$context] : [];
        $columns = !empty($legacyColumns)
            ? $this->normalizeLegacyColumns($legacyColumns, $context)
            : $this->normalizeLegacyColumns((array)($contextRow['columns'] ?? $theme['columns'] ?? []), $context);

        $composer = is_array($contextRow['composer'] ?? null) ? $contextRow['composer'] : [];
        $draft = $this->normalizeComposition((array)($composer['draft'] ?? []), $columns, $context);
        $publishedRaw = is_array($composer['published'] ?? null) ? $composer['published'] : [];
        $published = !empty($publishedRaw) ? $this->normalizeComposition($publishedRaw, $columns, $context) : null;

        // R56: geometry follows the same draft -> preview -> publish lifecycle as the composition.
        // Existing installations transparently inherit the legacy template shell until a Studio
        // draft is saved or published for the current context.
        $themeShell = $this->normalizeShell((array)($theme['shell'] ?? []));
        $publishedShell = $this->normalizeShell((array)($composer['published_shell'] ?? $themeShell));
        $draftShell = $this->normalizeShell((array)($composer['draft_shell'] ?? $publishedShell));

        $versions = [];
        foreach (array_slice((array)($composer['versions'] ?? []), 0, self::MAX_VERSIONS) as $version) {
            if (!is_array($version) || empty($version['id']) || !is_array($version['composition'] ?? null)) {
                continue;
            }
            $versions[] = [
                'id' => $this->slug((string)$version['id'], 'version'),
                'created_at' => (string)($version['created_at'] ?? ''),
                'label' => trim((string)($version['label'] ?? 'Версия макета')),
                'composition' => $this->normalizeComposition((array)$version['composition'], $columns, $context),
                'shell' => $this->normalizeShell((array)($version['shell'] ?? $publishedShell)),
            ];
        }

        $mode = strtolower(trim((string)($contextRow['layout_mode'] ?? $theme['layout_mode'] ?? 'classic')));
        if (!in_array($mode, ['classic', 'composer'], true)) {
            $mode = 'classic';
        }

        return [
            'template' => $template,
            'context' => $context,
            'layout_mode' => $mode,
            // Backward-compatible global shell for legacy callers. Studio uses draft_shell explicitly.
            'shell' => $themeShell,
            'draft_shell' => $draftShell,
            'published_shell' => $publishedShell,
            'theme_shell' => $themeShell,
            'legacy_columns' => $columns,
            'draft' => $draft,
            'published' => $published,
            'published_version' => (string)($composer['published_version'] ?? ''),
            'versions' => $versions,
            'updated_at' => (string)($composer['updated_at'] ?? $contextRow['updated_at'] ?? $theme['updated_at'] ?? ''),
        ];
    }

    /**
     * Runtime resolver. Draft preview is accepted only for an authenticated admin.
     */
    public function runtime(string $template, string $context, bool $previewDraft = false, array $legacyColumns = []): array
    {
        $state = $this->state($template, $context, $legacyColumns);
        $composition = null;
        $source = 'classic';
        $shell = (array)($state['theme_shell'] ?? $this->defaultShell());

        if ($previewDraft) {
            $composition = $state['draft'];
            $shell = (array)($state['draft_shell'] ?? $shell);
            $source = 'draft';
        } elseif ($state['layout_mode'] === 'composer' && is_array($state['published'])) {
            $composition = $state['published'];
            $shell = (array)($state['published_shell'] ?? $shell);
            $source = 'published';
        }

        // array_replace is deliberate: the old array-union operator could not override `shell`.
        return array_replace($state, [
            'shell' => $this->normalizeShell($shell),
            'use_composer' => is_array($composition),
            'composition' => $composition,
            'source' => $source,
        ]);
    }

    public function saveDraft(string $template, string $context, array $composition, array $shell): array
    {
        return $this->mutate(function (array &$data) use ($template, $context, $composition, $shell): void {
            $template = $this->slug($template, 'default');
            $context = $this->context($context);
            $theme = $this->ensureTheme($data, $template);
            $contextRow = $this->ensureContext($theme, $context);
            $legacy = $this->normalizeLegacyColumns((array)($contextRow['columns'] ?? $theme['columns'] ?? []), $context);
            $contextRow['composer'] = is_array($contextRow['composer'] ?? null) ? $contextRow['composer'] : [];
            $contextRow['composer']['draft'] = $this->normalizeComposition($composition, $legacy, $context);
            $contextRow['composer']['draft_shell'] = $this->normalizeShell($shell);
            $contextRow['composer']['updated_at'] = date('Y-m-d H:i:s');
            $contextRow['updated_at'] = $contextRow['composer']['updated_at'];
            // Draft geometry is isolated from the public face until publish().
            $theme['contexts'][$context] = $contextRow;
            $theme['updated_at'] = $contextRow['composer']['updated_at'];
            $data['templates'][$template] = $theme;
        });
    }

    public function importClassic(string $template, string $context, array $legacyColumns): array
    {
        $legacyColumns = $this->normalizeLegacyColumns($legacyColumns, $context);
        $composition = $this->compositionFromLegacy($legacyColumns, $context);
        $state = $this->state($template, $context, $legacyColumns);
        return $this->saveDraft($template, $context, $composition, (array)($state['draft_shell'] ?? $state['shell']));
    }

    public function publish(string $template, string $context, string $label = '', ?array $composition = null, ?array $shell = null): array
    {
        return $this->mutate(function (array &$data) use ($template, $context, $label, $composition, $shell): void {
            $template = $this->slug($template, 'default');
            $context = $this->context($context);
            $theme = $this->ensureTheme($data, $template);
            $contextRow = $this->ensureContext($theme, $context);
            $legacy = $this->normalizeLegacyColumns((array)($contextRow['columns'] ?? $theme['columns'] ?? []), $context);
            $composer = is_array($contextRow['composer'] ?? null) ? $contextRow['composer'] : [];
            $draft = $this->normalizeComposition($composition ?? (array)($composer['draft'] ?? []), $legacy, $context);
            $fallbackShell = $this->normalizeShell((array)($composer['published_shell'] ?? $theme['shell'] ?? []));
            $draftShell = $this->normalizeShell($shell ?? (array)($composer['draft_shell'] ?? $fallbackShell));
            $versionPayload = ['composition' => $draft, 'shell' => $draftShell];
            $versionId = 'v_' . gmdate('Ymd_His') . '_' . substr(hash('sha256', json_encode($versionPayload)), 0, 8);
            $version = [
                'id' => $versionId,
                'created_at' => date('Y-m-d H:i:s'),
                'label' => trim($label) !== '' ? trim($label) : 'Публикация ' . date('d.m.Y H:i'),
                'composition' => $draft,
                'shell' => $draftShell,
            ];
            $versions = array_values(array_filter((array)($composer['versions'] ?? []), static fn($row): bool => is_array($row)));
            array_unshift($versions, $version);
            $composer['versions'] = array_slice($versions, 0, self::MAX_VERSIONS);
            $composer['draft'] = $draft;
            $composer['draft_shell'] = $draftShell;
            $composer['published'] = $draft;
            $composer['published_shell'] = $draftShell;
            $composer['published_version'] = $versionId;
            $composer['updated_at'] = date('Y-m-d H:i:s');
            $contextRow['composer'] = $composer;
            // Publishing activates this composition in the same persisted change.
            $contextRow['layout_mode'] = 'composer';
            $theme['contexts'][$context] = $contextRow;
            if ($context === 'home') {
                $theme['layout_mode'] = 'composer';
            }
            $theme['updated_at'] = $composer['updated_at'];
            $data['templates'][$template] = $theme;
        });
    }

    public function rollback(string $template, string $context, string $versionId): array
    {
        $versionId = $this->slug($versionId, '');
        if ($versionId === '') {
            return ['success' => false, 'error' => 'Не выбрана версия для отката.'];
        }

        return $this->mutate(function (array &$data) use ($template, $context, $versionId): void {
            $template = $this->slug($template, 'default');
            $context = $this->context($context);
            $theme = $this->ensureTheme($data, $template);
            $contextRow = $this->ensureContext($theme, $context);
            $legacy = $this->normalizeLegacyColumns((array)($contextRow['columns'] ?? $theme['columns'] ?? []), $context);
            $composer = is_array($contextRow['composer'] ?? null) ? $contextRow['composer'] : [];
            $found = null;
            foreach ((array)($composer['versions'] ?? []) as $version) {
                if (is_array($version) && (string)($version['id'] ?? '') === $versionId) {
                    $found = $version;
                    break;
                }
            }
            if (!$found) {
                throw new RuntimeException('Версия макета не найдена.');
            }
            $restored = $this->normalizeComposition((array)($found['composition'] ?? []), $legacy, $context);
            $restoredShell = $this->normalizeShell((array)($found['shell'] ?? $composer['published_shell'] ?? $theme['shell'] ?? []));
            $composer['draft'] = $restored;
            $composer['draft_shell'] = $restoredShell;
            $composer['published'] = $restored;
            $composer['published_shell'] = $restoredShell;
            $composer['published_version'] = $versionId;
            $composer['updated_at'] = date('Y-m-d H:i:s');
            $contextRow['composer'] = $composer;
            $theme['contexts'][$context] = $contextRow;
            $theme['updated_at'] = $composer['updated_at'];
            $data['templates'][$template] = $theme;
        });
    }

    public function switchMode(string $template, string $context, string $mode): array
    {
        $mode = strtolower(trim($mode));
        if (!in_array($mode, ['classic', 'composer'], true)) {
            return ['success' => false, 'error' => 'Неизвестный режим макета.'];
        }

        $state = $this->state($template, $context);
        if ($mode === 'composer' && !is_array($state['published'])) {
            return ['success' => false, 'error' => 'Сначала сохраните и опубликуйте свободный макет.'];
        }

        return $this->mutate(function (array &$data) use ($template, $context, $mode): void {
            $template = $this->slug($template, 'default');
            $context = $this->context($context);
            $theme = $this->ensureTheme($data, $template);
            $contextRow = $this->ensureContext($theme, $context);
            $contextRow['layout_mode'] = $mode;
            $contextRow['updated_at'] = date('Y-m-d H:i:s');
            $theme['contexts'][$context] = $contextRow;
            if ($context === 'home') {
                $theme['layout_mode'] = $mode;
            }
            $theme['updated_at'] = $contextRow['updated_at'];
            $data['templates'][$template] = $theme;
        });
    }

    public function saveShell(string $template, array $shell): array
    {
        return $this->mutate(function (array &$data) use ($template, $shell): void {
            $template = $this->slug($template, 'default');
            $theme = $this->ensureTheme($data, $template);
            $theme['shell'] = $this->normalizeShell($shell);
            $theme['updated_at'] = date('Y-m-d H:i:s');
            $data['templates'][$template] = $theme;
        });
    }

    public function defaultShell(): array
    {
        return [
            'header' => [
                'mode' => 'classic',
                'height' => 'normal',
                'min_height' => 72,
                'width' => 'boxed',
                'sticky' => false,
                'rows' => 1,
                'padding_y' => 12,
            ],
            'main' => [
                'width' => 'boxed',
                'max_width' => 1240,
                'gap' => 24,
                'padding_y' => 24,
            ],
            'footer' => [
                'mode' => 'classic',
                'height' => 'normal',
                'min_height' => 0,
                'width' => 'boxed',
                'columns' => 'auto',
                'gap' => 24,
                'padding_y' => 28,
            ],
        ];
    }

    public function normalizeShell(array $shell): array
    {
        $default = $this->defaultShell();
        $header = is_array($shell['header'] ?? null) ? $shell['header'] : [];
        $main = is_array($shell['main'] ?? null) ? $shell['main'] : [];
        $footer = is_array($shell['footer'] ?? null) ? $shell['footer'] : [];

        return [
            'header' => [
                'mode' => $this->enum((string)($header['mode'] ?? $default['header']['mode']), ['classic', 'composer'], 'classic'),
                'height' => $this->enum((string)($header['height'] ?? $default['header']['height']), ['compact', 'normal', 'high', 'custom'], 'normal'),
                'min_height' => $this->clampInt($header['min_height'] ?? 72, 44, 420),
                'width' => $this->enum((string)($header['width'] ?? 'boxed'), ['boxed', 'wide', 'full'], 'boxed'),
                'sticky' => !empty($header['sticky']),
                'rows' => $this->clampInt($header['rows'] ?? 1, 1, 3),
                'padding_y' => $this->clampInt($header['padding_y'] ?? 12, 0, 96),
            ],
            'main' => [
                'width' => $this->enum((string)($main['width'] ?? 'boxed'), ['boxed', 'wide', 'full'], 'boxed'),
                'max_width' => $this->clampInt($main['max_width'] ?? 1240, 760, 1920),
                'gap' => $this->clampInt($main['gap'] ?? 24, 0, 80),
                'padding_y' => $this->clampInt($main['padding_y'] ?? 24, 0, 120),
            ],
            'footer' => [
                'mode' => $this->enum((string)($footer['mode'] ?? $default['footer']['mode']), ['classic', 'composer'], 'classic'),
                'height' => $this->enum((string)($footer['height'] ?? $default['footer']['height']), ['compact', 'normal', 'high', 'custom'], 'normal'),
                'min_height' => $this->clampInt($footer['min_height'] ?? 0, 0, 640),
                'width' => $this->enum((string)($footer['width'] ?? 'boxed'), ['boxed', 'wide', 'full'], 'boxed'),
                'columns' => $this->enum((string)($footer['columns'] ?? 'auto'), ['auto', '1', '2', '3', '4', '5', '6', '8'], 'auto'),
                'gap' => $this->clampInt($footer['gap'] ?? 24, 0, 80),
                'padding_y' => $this->clampInt($footer['padding_y'] ?? 28, 0, 140),
            ],
        ];
    }

    public function normalizeComposition(array $composition, array $legacyColumns = [], string $context = 'home'): array
    {
        $context = $this->context($context);
        $sections = [];
        foreach (array_slice((array)($composition['sections'] ?? []), 0, self::MAX_SECTIONS) as $sectionIndex => $section) {
            if (!is_array($section)) {
                continue;
            }
            $rows = [];
            foreach (array_slice((array)($section['rows'] ?? []), 0, self::MAX_ROWS) as $rowIndex => $row) {
                if (!is_array($row)) {
                    continue;
                }
                $columns = [];
                foreach (array_slice((array)($row['columns'] ?? []), 0, self::MAX_COLUMNS) as $columnIndex => $column) {
                    if (!is_array($column)) {
                        continue;
                    }
                    $blocks = $this->normalizeComposerBlocks(
                        array_slice((array)($column['blocks'] ?? []), 0, self::MAX_BLOCKS_PER_COLUMN),
                        $context
                    );
                    $columns[] = [
                        'id' => $this->slug((string)($column['id'] ?? 'column_' . ($columnIndex + 1)), 'column_' . ($columnIndex + 1)),
                        'title' => $this->text((string)($column['title'] ?? 'Колонка ' . ($columnIndex + 1)), 80),
                        'span' => [
                            // Desktop span is kept as a compatibility/readability hint.
                            // Schema 4 renders desktop geometry from basis points.
                            'desktop' => $this->clampInt($column['span']['desktop'] ?? $column['desktop'] ?? 12, 1, 12),
                            'tablet' => $this->clampInt($column['span']['tablet'] ?? $column['tablet'] ?? 12, 1, 12),
                            'mobile' => $this->clampInt($column['span']['mobile'] ?? $column['mobile'] ?? 12, 1, 12),
                        ],
                        'basis' => [
                            'desktop' => $this->clampInt($column['basis']['desktop'] ?? 0, 0, 1000),
                        ],
                        'min_height' => $this->clampInt($column['min_height'] ?? 0, 0, 1200),
                        'align' => $this->enum((string)($column['align'] ?? 'stretch'), ['stretch', 'start', 'center', 'end'], 'stretch'),
                        'blocks' => $blocks,
                    ];
                }
                if (empty($columns)) {
                    $columns[] = $this->defaultComposerColumn(0, LayoutContentSlotRegistry::presetTokens($context));
                }
                [$columns, $desktopSpace] = $this->normalizeDesktopTrackGeometry(
                    $columns,
                    is_array($row['desktop_space'] ?? null) ? (array)$row['desktop_space'] : []
                );
                $rows[] = [
                    'id' => $this->slug((string)($row['id'] ?? 'row_' . ($rowIndex + 1)), 'row_' . ($rowIndex + 1)),
                    'title' => $this->text((string)($row['title'] ?? 'Ряд ' . ($rowIndex + 1)), 80),
                    'gap' => $this->clampInt($row['gap'] ?? 20, 0, 80),
                    'align' => $this->enum((string)($row['align'] ?? 'stretch'), ['stretch', 'start', 'center', 'end'], 'stretch'),
                    'desktop_space' => $desktopSpace,
                    'columns' => $columns,
                ];
            }
            if (empty($rows)) {
                $rows[] = ['id' => 'row_1', 'title' => 'Основной ряд', 'gap' => 20, 'align' => 'stretch', 'desktop_space' => ['before' => 0, 'after' => 0], 'columns' => [$this->defaultComposerColumn(0, LayoutContentSlotRegistry::presetTokens($context))]];
            }
            $sections[] = [
                'id' => $this->slug((string)($section['id'] ?? 'section_' . ($sectionIndex + 1)), 'section_' . ($sectionIndex + 1)),
                'title' => $this->text((string)($section['title'] ?? 'Секция ' . ($sectionIndex + 1)), 100),
                'width' => $this->enum((string)($section['width'] ?? 'boxed'), ['boxed', 'wide', 'full'], 'boxed'),
                'padding_y' => $this->clampInt($section['padding_y'] ?? 16, 0, 140),
                'min_height' => $this->clampInt($section['min_height'] ?? 0, 0, 1600),
                'css_class' => $this->cssClasses((string)($section['css_class'] ?? '')),
                'rows' => $rows,
            ];
        }

        if (empty($sections)) {
            return $this->compositionFromLegacy($this->normalizeLegacyColumns($legacyColumns, $context), $context);
        }

        // Dynamic content slots belong to one route context and are singletons.
        // The legacy Studio {content} token was expanded earlier, therefore a
        // homepage is now composed from explicit semantic regions rather than
        // one opaque block that drags the whole page into a narrow column.
        $seenContextSlots = [];
        foreach ($sections as &$normalizedSection) {
            foreach ($normalizedSection['rows'] as &$normalizedRow) {
                foreach ($normalizedRow['columns'] as &$normalizedColumn) {
                    $filteredBlocks = [];
                    foreach ((array)$normalizedColumn['blocks'] as $blockToken) {
                        if (LayoutContentSlotRegistry::isContextSlot($blockToken)) {
                            if (!LayoutContentSlotRegistry::isAllowed($blockToken, $context)) { continue; }
                            if (!empty($seenContextSlots[$blockToken])) { continue; }
                            $seenContextSlots[$blockToken] = true;
                        }
                        $filteredBlocks[] = $blockToken;
                    }
                    $normalizedColumn['blocks'] = $filteredBlocks;
                }
                unset($normalizedColumn);
            }
            unset($normalizedRow);
        }
        unset($normalizedSection);

        if (empty($seenContextSlots)) {
            $sections[0]['rows'][0]['columns'][0]['blocks'][] = LayoutContentSlotRegistry::primaryToken($context);
        }

        return [
            'schema' => self::SCHEMA_VERSION,
            'context' => $context,
            'sections' => $sections,
        ];
    }

    public function compositionFromLegacy(array $columns, string $context = 'home'): array
    {
        $columns = $this->normalizeLegacyColumns($columns, $context);
        $count = max(1, count($columns));
        $weights = [];
        $weightTotal = 0.0;
        foreach ($columns as $column) {
            $raw = (string)($column['width'] ?? '1fr');
            $weight = preg_match('/^(\d+(?:\.\d+)?)fr$/', $raw, $m) ? (float)$m[1] : 1.0;
            $weights[] = max(.1, $weight);
            $weightTotal += max(.1, $weight);
        }
        $spans = [];
        $assigned = 0;
        foreach ($weights as $index => $weight) {
            if ($index === $count - 1) {
                $span = max(1, 12 - $assigned);
            } else {
                $span = max(1, (int)round(($weight / $weightTotal) * 12));
                $span = min($span, max(1, 12 - $assigned - ($count - $index - 1)));
            }
            $assigned += $span;
            $spans[] = $span;
        }

        $composerColumns = [];
        foreach ($columns as $index => $column) {
            $composerColumns[] = [
                'id' => $this->slug((string)($column['id'] ?? 'column_' . ($index + 1)), 'column_' . ($index + 1)),
                'title' => $this->text((string)($column['title'] ?? 'Колонка ' . ($index + 1)), 80),
                'span' => [
                    'desktop' => $spans[$index] ?? max(1, intdiv(12, $count)),
                    'tablet' => $count >= 3 ? 12 : 6,
                    'mobile' => 12,
                ],
                'basis' => [
                    'desktop' => max(1, (int)round(($weights[$index] / max(.1, $weightTotal)) * 1000)),
                ],
                'min_height' => 0,
                'align' => 'stretch',
                'blocks' => $this->normalizeComposerBlocks((array)($column['blocks'] ?? []), $context),
            ];
        }

        return [
            'schema' => self::SCHEMA_VERSION,
            'context' => $this->context($context),
            'sections' => [[
                'id' => 'classic_structure',
                'title' => 'Классическая структура',
                'width' => 'boxed',
                'padding_y' => 0,
                'min_height' => 0,
                'css_class' => '',
                'rows' => [[
                    'id' => 'classic_row',
                    'title' => 'Основной ряд',
                    'gap' => 24,
                    'align' => 'stretch',
                    'desktop_space' => ['before' => 0, 'after' => 0],
                    'columns' => $this->normalizeDesktopTrackGeometry($composerColumns, [])[0],
                ]],
            ]],
        ];
    }

    private function normalizeLegacyColumns(array $columns, string $context): array
    {
        $normalized = [];
        foreach (array_slice($columns, 0, 12) as $index => $column) {
            if (!is_array($column)) {
                continue;
            }
            $blocks = [];
            foreach ((array)($column['blocks'] ?? []) as $block) {
                $token = (string)$block;
                if ($token === '{news}') {
                    $token = '{content}';
                }
                if ($this->validToken($token) && !in_array($token, $blocks, true)) {
                    $blocks[] = $token;
                }
            }
            $width = trim((string)($column['width'] ?? '1fr'));
            if (!preg_match('/^\d+(?:\.\d+)?fr$/', $width)) {
                $width = '1fr';
            }
            $normalized[] = [
                'id' => $this->slug((string)($column['id'] ?? 'column_' . ($index + 1)), 'column_' . ($index + 1)),
                'title' => $this->text((string)($column['title'] ?? 'Колонка ' . ($index + 1)), 80),
                'width' => $width,
                'blocks' => $blocks,
            ];
        }
        if (empty($normalized)) {
            $normalized = $this->defaultLegacyColumns($context);
        }
        return $normalized;
    }

    private function defaultLegacyColumns(string $context): array
    {
        if ($context === 'gallery') {
            return [['id' => 'main', 'title' => 'Галерея', 'width' => '3fr', 'blocks' => ['{content}']]];
        }
        if ($context === 'post') {
            return [
                ['id' => 'main', 'title' => 'Материал', 'width' => '2fr', 'blocks' => ['{content}']],
                ['id' => 'sidebar', 'title' => 'Дополнительно', 'width' => '1fr', 'blocks' => ['{popular}', '{tags}', '{banner}', '{profile}']],
            ];
        }
        return [
            ['id' => 'main', 'title' => 'Основной контент', 'width' => '2fr', 'blocks' => ['{content}']],
            ['id' => 'sidebar', 'title' => 'Боковая колонка', 'width' => '1fr', 'blocks' => ['{categories}', '{popular}', '{gallery}', '{tags}', '{rss_widgets}', '{banner}']],
        ];
    }

    /**
     * Normalizes free-form desktop tracks to 1000 basis points. Tablet and
     * mobile continue to use the 12-column responsive spans, preserving the
     * existing wrapping contract while desktop edges may be dragged freely.
     *
     * @return array{0:array<int,array<string,mixed>>,1:array{before:int,after:int}}
     */
    private function normalizeDesktopTrackGeometry(array $columns, array $space): array
    {
        $count = count($columns);
        if ($count === 0) {
            return [$columns, ['before' => 0, 'after' => 0]];
        }

        $before = $this->clampInt($space['before'] ?? 0, 0, 950);
        $after = $this->clampInt($space['after'] ?? 0, 0, 950);
        $explicit = ($before + $after) > 0;
        $weights = [];
        foreach ($columns as $index => $column) {
            $basis = $this->clampInt($column['basis']['desktop'] ?? 0, 0, 1000);
            if ($basis > 0) {
                $explicit = true;
                $weights[$index] = $basis;
            } else {
                $weights[$index] = max(1, $this->clampInt($column['span']['desktop'] ?? 12, 1, 12));
            }
        }

        if (!$explicit) {
            $before = 0;
            $after = 0;
        }

        $items = [];
        if ($before > 0) {
            $items[] = ['kind' => 'before', 'value' => $before, 'min' => 0];
        }
        foreach ($weights as $index => $value) {
            $items[] = ['kind' => 'column', 'index' => $index, 'value' => max(1, (int)$value), 'min' => 20];
        }
        if ($after > 0) {
            $items[] = ['kind' => 'after', 'value' => $after, 'min' => 0];
        }

        $total = array_sum(array_map(static fn(array $item): int => (int)$item['value'], $items));
        if ($total <= 0) {
            $items = [];
            foreach (array_keys($columns) as $index) {
                $items[] = ['kind' => 'column', 'index' => $index, 'value' => 1, 'min' => 20];
            }
            $total = count($items);
        }

        $assigned = 0;
        $lastIndex = count($items) - 1;
        foreach ($items as $itemIndex => &$item) {
            if ($itemIndex === $lastIndex) {
                $normalized = max((int)$item['min'], 1000 - $assigned);
            } else {
                $normalized = max((int)$item['min'], (int)round(((int)$item['value'] / $total) * 1000));
                $remainingMinimum = 0;
                for ($j = $itemIndex + 1; $j <= $lastIndex; $j++) {
                    $remainingMinimum += (int)$items[$j]['min'];
                }
                $normalized = min($normalized, max((int)$item['min'], 1000 - $assigned - $remainingMinimum));
            }
            $item['value'] = $normalized;
            $assigned += $normalized;
        }
        unset($item);

        // Rounding or minimum guards can leave a small delta. Apply it to the
        // last real column so every row always resolves to exactly 100%.
        $delta = 1000 - array_sum(array_map(static fn(array $item): int => (int)$item['value'], $items));
        if ($delta !== 0) {
            for ($i = count($items) - 1; $i >= 0; $i--) {
                if ($items[$i]['kind'] === 'column') {
                    $items[$i]['value'] = max(20, (int)$items[$i]['value'] + $delta);
                    break;
                }
            }
        }

        $normalizedSpace = ['before' => 0, 'after' => 0];
        foreach ($items as $item) {
            if ($item['kind'] === 'column') {
                $index = (int)$item['index'];
                $columns[$index]['basis']['desktop'] = (int)$item['value'];
                $columns[$index]['span']['desktop'] = max(1, min(12, (int)round(((int)$item['value'] / 1000) * 12)));
            } elseif ($item['kind'] === 'before') {
                $normalizedSpace['before'] = (int)$item['value'];
            } elseif ($item['kind'] === 'after') {
                $normalizedSpace['after'] = (int)$item['value'];
            }
        }

        return [$columns, $normalizedSpace];
    }

    /** @return string[] */
    private function normalizeComposerBlocks(array $rawBlocks, string $context): array
    {
        $blocks = [];
        foreach ($rawBlocks as $block) {
            $token = trim((string)$block);
            foreach (LayoutContentSlotRegistry::expandLegacyToken($token, $context) as $expandedToken) {
                if (!LayoutContentSlotRegistry::isAllowed($expandedToken, $context)) { continue; }
                if ($this->validToken($expandedToken) && !in_array($expandedToken, $blocks, true)) {
                    $blocks[] = $expandedToken;
                }
            }
        }
        return $blocks;
    }

    private function defaultComposerColumn(int $index, array $blocks): array
    {
        return [
            'id' => 'column_' . ($index + 1),
            'title' => 'Колонка ' . ($index + 1),
            'span' => ['desktop' => 12, 'tablet' => 12, 'mobile' => 12],
            'basis' => ['desktop' => 1000],
            'min_height' => 0,
            'align' => 'stretch',
            'blocks' => $blocks,
        ];
    }

    private function compositionHasToken(array $sections, string $token): bool
    {
        foreach ($sections as $section) {
            foreach ((array)($section['rows'] ?? []) as $row) {
                foreach ((array)($row['columns'] ?? []) as $column) {
                    if (in_array($token, (array)($column['blocks'] ?? []), true)) {
                        return true;
                    }
                }
            }
        }
        return false;
    }

    private function validToken(string $token): bool
    {
        return (bool)preg_match('/^\{[a-z0-9_:-]+\}$/i', $token);
    }

    private function ensureTheme(array &$data, string $template): array
    {
        if (!isset($data['templates']) || !is_array($data['templates'])) {
            $data['templates'] = [];
        }
        $theme = is_array($data['templates'][$template] ?? null) ? $data['templates'][$template] : [];
        if (!isset($theme['contexts']) || !is_array($theme['contexts'])) {
            $theme['contexts'] = [];
        }
        if (!isset($theme['shell']) || !is_array($theme['shell'])) {
            $theme['shell'] = $this->defaultShell();
        }
        return $theme;
    }

    private function ensureContext(array &$theme, string $context): array
    {
        if (!isset($theme['contexts']) || !is_array($theme['contexts'])) {
            $theme['contexts'] = [];
        }
        return is_array($theme['contexts'][$context] ?? null) ? $theme['contexts'][$context] : [];
    }

    private function mutate(callable $callback): array
    {
        $lock = null;
        try {
            $dir = dirname($this->file);
            if (!is_dir($dir) && !@mkdir($dir, 0750, true) && !is_dir($dir)) {
                throw new RuntimeException('Не удалось создать каталог данных конструктора.');
            }

            $lock = @fopen($dir . '/template_builder.lock', 'c+');
            if (!is_resource($lock)) {
                throw new RuntimeException('Не удалось открыть блокировку конструктора.');
            }

            $deadline = microtime(true) + 4.0;
            while (!@flock($lock, LOCK_EX | LOCK_NB)) {
                if (microtime(true) >= $deadline) {
                    throw new RuntimeException('Конструктор занят другим сохранением. Повторите действие через несколько секунд.');
                }
                usleep(50000);
            }

            $data = $this->load();
            $callback($data);
            $data['schema_version'] = self::SCHEMA_VERSION;
            $data['updated_at'] = date('Y-m-d H:i:s');
            $this->save($data);
            @flock($lock, LOCK_UN);
            @fclose($lock);
            return ['success' => true];
        } catch (Throwable $e) {
            if (is_resource($lock)) {
                @flock($lock, LOCK_UN);
                @fclose($lock);
            }
            return ['success' => false, 'error' => $e->getMessage() !== '' ? $e->getMessage() : 'Не удалось сохранить макет.'];
        }
    }

    private function save(array $data): void
    {
        $dir = dirname($this->file);
        if (!is_dir($dir) && !@mkdir($dir, 0750, true) && !is_dir($dir)) {
            throw new RuntimeException('Не удалось создать каталог данных конструктора.');
        }
        $payload = "<?php\n/** ENIX PLATFORM — Layout Composition Engine. */\nreturn " . var_export($data, true) . ";\n";
        $tmp = $this->file . '.tmp.' . bin2hex(random_bytes(4));
        if (@file_put_contents($tmp, $payload, LOCK_EX) === false) {
            throw new RuntimeException('Не удалось записать временный файл конструктора.');
        }
        @chmod($tmp, 0640);
        if (!@rename($tmp, $this->file)) {
            @unlink($tmp);
            throw new RuntimeException('Не удалось атомарно опубликовать конфигурацию конструктора.');
        }
        @chmod($this->file, 0640);
    }

    private function slug(string $value, string $fallback): string
    {
        $value = preg_replace('/[^a-z0-9_-]/i', '', trim($value)) ?? '';
        return $value !== '' ? $value : $fallback;
    }

    private function context(string $context): string
    {
        $context = $this->slug($context, 'home');
        return in_array($context, ['home', 'post', 'page', 'category', 'gallery', 'search'], true) ? $context : 'home';
    }

    private function enum(string $value, array $allowed, string $fallback): string
    {
        $value = strtolower(trim($value));
        return in_array($value, $allowed, true) ? $value : $fallback;
    }

    private function clampInt(mixed $value, int $min, int $max): int
    {
        return max($min, min($max, (int)$value));
    }

    private function text(string $value, int $limit): string
    {
        $value = trim(strip_tags($value));
        if ($value === '') {
            return 'Без названия';
        }
        if (function_exists('mb_substr')) {
            return mb_substr($value, 0, $limit, 'UTF-8');
        }
        return substr($value, 0, $limit);
    }

    private function cssClasses(string $value): string
    {
        $parts = preg_split('/\s+/', trim($value)) ?: [];
        $safe = [];
        foreach ($parts as $part) {
            if (preg_match('/^[a-z0-9_-]{1,48}$/i', $part)) {
                $safe[] = $part;
            }
        }
        return implode(' ', array_slice(array_unique($safe), 0, 8));
    }
}
