<?php
namespace Enix\Services;

/**
 * Единая формула health-score для профильных вертикалей.
 * Pack-scanner должен вернуть metrics/warnings/actions; score, status и
 * агрегаты вычисляются здесь, чтобы UI/API не зависели от локальной формулы Pack.
 */
final class VerticalHealthEngine
{
    /** @return array<string,mixed> */
    public static function normalize(array $row): array
    {
        $warnings = array_values(array_filter((array)($row['warnings'] ?? []), 'is_array'));
        $criticalCount = count(array_filter(
            $warnings,
            static fn(array $warning): bool => (string)($warning['level'] ?? '') === 'critical'
        ));
        $warningCount = count($warnings);
        $score = max(0, 100 - ($criticalCount * 25) - (($warningCount - $criticalCount) * 10));

        $row['warnings'] = $warnings;
        $row['warnings_count'] = $warningCount;
        $row['critical_count'] = $criticalCount;
        $row['score'] = $score;
        $row['status'] = self::status($score);
        $row['metrics'] = (array)($row['metrics'] ?? []);
        $row['actions'] = array_values((array)($row['actions'] ?? []));
        return $row;
    }

    /** @param array<string,array<string,mixed>> $verticals @return array<string,int> */
    public static function summary(array $verticals): array
    {
        $warnings = 0;
        $critical = 0;
        $actions = 0;
        $scoreSum = 0;
        $stable = 0;
        $attention = 0;
        $criticalStatus = 0;

        foreach ($verticals as $row) {
            $row = self::normalize((array)$row);
            $warnings += (int)$row['warnings_count'];
            $critical += (int)$row['critical_count'];
            $actions += count((array)$row['actions']);
            $scoreSum += (int)$row['score'];
            if ($row['status'] === 'critical') {
                $criticalStatus++;
            } elseif ($row['status'] === 'attention') {
                $attention++;
            } else {
                $stable++;
            }
        }

        $count = count($verticals);
        return [
            'verticals' => $count,
            'warnings' => $warnings,
            'critical' => $critical,
            'actions' => $actions,
            'avg_score' => $count > 0 ? (int)round($scoreSum / $count) : 0,
            'stable' => $stable,
            'attention' => $attention,
            'critical_status' => $criticalStatus,
        ];
    }

    public static function status(int $score): string
    {
        if ($score >= 90) {
            return 'stable';
        }
        if ($score >= 70) {
            return 'attention';
        }
        return 'critical';
    }
}
