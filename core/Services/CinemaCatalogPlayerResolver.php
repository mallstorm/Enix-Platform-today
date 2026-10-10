<?php
namespace Enix\Services;

/**
 * ENIX PLATFORM 2.3.46n16 — public player resolver for Cinema Catalog.
 * Приводит разные источники КиноКаталога к единой структуре для шаблона.
 */
final class CinemaCatalogPlayerResolver
{
    /** @param array<string,mixed> $movie @param array<string,mixed>|null $episode @return array<string,mixed> */
    public static function resolve(array $movie, ?array $episode = null): array
    {
        $player = is_array($movie['player'] ?? null) ? (array)$movie['player'] : [];
        $voices = is_array($player['voices'] ?? null) ? (array)$player['voices'] : [];
        $sources = [];
        foreach ($voices as $voice) {
            if (!is_array($voice)) { continue; }
            $voiceLabel = (string)($voice['label'] ?? 'Основная');
            foreach ((array)($voice['sources'] ?? []) as $source) {
                if (!is_array($source)) { continue; }
                $role = (string)($source['role'] ?? 'movie');
                if ($episode && $role === 'episode' && (int)($source['episode_id'] ?? 0) !== (int)($episode['id'] ?? 0)) { continue; }
                $sources[] = [
                    'id' => (int)($source['id'] ?? 0),
                    'voice' => $voiceLabel,
                    'quality' => (string)($source['quality'] ?? 'HD'),
                    'type' => self::playerType((string)($source['source_type'] ?? $source['type'] ?? 'iframe')),
                    'source_type' => (string)($source['source_type'] ?? $source['type'] ?? 'iframe'),
                    'storage_type' => (string)($source['storage_type'] ?? ''),
                    'provider' => (string)($source['provider'] ?? ''),
                    'src' => (string)($source['src'] ?? $source['embed_url'] ?? ''),
                    'subtitles' => self::decodeJson((string)($source['subtitles_json'] ?? '[]')),
                ];
            }
        }
        return ['sources' => $sources, 'primary' => $sources[0] ?? null, 'voices' => $voices];
    }

    private static function playerType(string $sourceType): string
    {
        return match ($sourceType) {
            'hls' => 'm3u8', 'dash' => 'dash', 'mp4', 'trailer', 'local_file' => 'mp4', 'webm' => 'webm',
            default => in_array($sourceType, ['m3u8','video'], true) ? $sourceType : 'iframe',
        };
    }

    /** @return mixed */
    private static function decodeJson(string $json)
    {
        $data = json_decode($json, true);
        return json_last_error() === JSON_ERROR_NONE ? $data : [];
    }
}
