<?php
/**
 * Enix Platform - stable tag cloud service with legacy visual modes and manual globe.
 */

namespace Enix\Services;

use Enix\Database\DatabaseInterface;

class TagService
{
    public const DISPLAY_MODE_CLASSIC = 'classic';
    public const DISPLAY_MODE_BUBBLE = 'bubble';
    public const DISPLAY_MODE_BADGES = 'badges';
    public const DISPLAY_MODE_GLOBE = 'globe';

    public const GLOBE_SUBMODE_GLOBE = 'globe';
    public const GLOBE_SUBMODE_GRID = 'grid';

    /** @deprecated 2.1.0 compatibility aliases for old saved settings and local extensions. */
    public const DISPLAY_MODE_ROTATING = 'rotating';
    /** @deprecated 2.1.0 compatibility aliases for old saved settings and local extensions. */
    public const DISPLAY_MODE_TICKER = 'ticker';
    /** @deprecated 2.1.0 compatibility alias for the removed navigator list submode. */
    public const DISPLAY_MODE_LIST = 'list';
    /** @deprecated 2.1.0 compatibility alias for the globe grid submode. */
    public const DISPLAY_MODE_GRID = 'grid';

    private DatabaseInterface $db;

    public function __construct($db)
    {
        if (is_object($db) && method_exists($db, 'getCoreDb')) {
            $db = $db->getCoreDb();
        }
        if (!$db instanceof DatabaseInterface) {
            throw new \InvalidArgumentException('TagService requires a DatabaseInterface implementation.');
        }
        $this->db = $db;
    }

    public function getCloudTags(array $options = []): array
    {
        $limit = max(1, min(500, (int)($options['limit'] ?? 30)));
        $sortMode = in_array((string)($options['sort_mode'] ?? 'popular'), ['popular', 'alphabetical'], true)
            ? (string)($options['sort_mode'] ?? 'popular') : 'popular';
        $minSize = max(10, (int)($options['min_size'] ?? 12));
        $maxSize = max($minSize, (int)($options['max_size'] ?? 24));
        $includeEmpty = !empty($options['include_empty']);

        // Sort in PHP: this works with the canonical MySQL field posts_count and
        // with old FileDB snapshots that may still contain post_count.
        $tags = array_map([$this, 'normalizeTag'], $this->db->findAll('tags'));
        if (!$includeEmpty) {
            $tags = array_values(array_filter($tags, static fn(array $tag): bool => (int)$tag['posts_count'] > 0));
        }
        usort($tags, static function (array $a, array $b) use ($sortMode): int {
            if ($sortMode === 'alphabetical') {
                return strnatcasecmp((string)($a['name'] ?? ''), (string)($b['name'] ?? ''));
            }
            $byCount = (int)$b['posts_count'] <=> (int)$a['posts_count'];
            return $byCount !== 0 ? $byCount : strnatcasecmp((string)($a['name'] ?? ''), (string)($b['name'] ?? ''));
        });

        return $this->applyWeights(array_slice($tags, 0, $limit), $minSize, $maxSize);
    }

    public function applyWeights(array $tags, int $minSize, int $maxSize): array
    {
        if ($tags === []) {
            return [];
        }
        $tags = array_map([$this, 'normalizeTag'], $tags);
        $counts = array_map(static fn(array $tag): int => (int)$tag['posts_count'], $tags);
        $minCount = min($counts);
        $maxCount = max($counts);
        $spread = max(1, $maxCount - $minCount);
        foreach ($tags as &$tag) {
            $count = (int)$tag['posts_count'];
            $tag['font_size'] = $minCount === $maxCount
                ? (int)round(($minSize + $maxSize) / 2)
                : (int)round($minSize + (($count - $minCount) / $spread) * ($maxSize - $minSize));
        }
        unset($tag);
        return $tags;
    }

    public function getDisplayModes(): array
    {
        return [
            self::DISPLAY_MODE_CLASSIC => 'Оригинал',
            self::DISPLAY_MODE_BUBBLE => 'Пузырьки',
            self::DISPLAY_MODE_BADGES => 'Стики',
            self::DISPLAY_MODE_GLOBE => 'Глобус',
        ];
    }

    public function getGlobeSubmodes(): array
    {
        return [
            self::GLOBE_SUBMODE_GLOBE => 'Сфера',
            self::GLOBE_SUBMODE_GRID => 'Сетка',
        ];
    }

    /**
     * Converts old display settings to the four 2.1.0 public modes.
     */
    public static function normalizeDisplayMode(?string $mode): string
    {
        $mode = strtolower(trim((string)$mode));
        if (in_array($mode, [self::DISPLAY_MODE_CLASSIC, self::DISPLAY_MODE_BUBBLE, self::DISPLAY_MODE_BADGES, self::DISPLAY_MODE_GLOBE], true)) {
            return $mode;
        }
        if (in_array($mode, [self::DISPLAY_MODE_ROTATING, self::DISPLAY_MODE_GRID], true)) {
            return self::DISPLAY_MODE_GLOBE;
        }
        // The removed ticker/list layouts become the readable original cloud.
        return self::DISPLAY_MODE_CLASSIC;
    }

    /**
     * Converts 2.1.0 navigator settings to one of the two globe submodes.
     */
    public static function normalizeGlobeSubmode(?string $submode, ?string $legacyDisplayMode = null): string
    {
        $submode = strtolower(trim((string)$submode));
        $legacyDisplayMode = strtolower(trim((string)$legacyDisplayMode));
        if ($submode === self::GLOBE_SUBMODE_GRID || in_array($legacyDisplayMode, [self::DISPLAY_MODE_GRID, self::DISPLAY_MODE_LIST], true)) {
            return self::GLOBE_SUBMODE_GRID;
        }
        return self::GLOBE_SUBMODE_GLOBE;
    }

    private function normalizeTag(array $tag): array
    {
        $count = (int)($tag['posts_count'] ?? $tag['post_count'] ?? 0);
        $tag['posts_count'] = $count;
        // Legacy alias protects old templates and encrypted FileDB snapshots.
        $tag['post_count'] = $count;
        return $tag;
    }
}
