<?php
namespace Enix\Diagnostics;

/**
 * Общий evaluator readiness-проверок.
 *
 * Domain-provider формирует только список checks/evidence. Этот класс отвечает
 * за единые поля status, score, ok/total, critical и warnings. N/A-пункты не
 * участвуют в знаменателе и не ухудшают итоговый score.
 */
final class ReadinessEngine
{
    /**
     * @param array<string,array<string,mixed>> $checks
     * @return array{items:array<string,array<string,mixed>>,score:int,ok:int,total:int,not_applicable:int,critical:int,warnings:int,status:string}
     */
    public static function evaluate(array $checks, int $readyThreshold = 96, int $warningThreshold = 75): array
    {
        $readyThreshold = self::clampThreshold($readyThreshold);
        $warningThreshold = self::clampThreshold($warningThreshold);
        if ($warningThreshold > $readyThreshold) {
            $warningThreshold = $readyThreshold;
        }

        $ok = 0;
        $total = 0;
        $notApplicable = 0;
        foreach ($checks as $key => $check) {
            $check = (array)$check;
            $isNotApplicable = !empty($check['not_applicable']);
            if ($isNotApplicable) {
                $check['not_applicable'] = true;
                $check['status'] = 'not_applicable';
                $notApplicable++;
                $checks[(string)$key] = $check;
                continue;
            }

            $passed = !empty($check['ok']);
            $check['not_applicable'] = false;
            $check['status'] = $passed ? 'ok' : 'missing';
            $total++;
            if ($passed) {
                $ok++;
            }
            $checks[(string)$key] = $check;
        }

        $score = $total > 0 ? (int)round(($ok / $total) * 100) : 100;
        return [
            'items' => $checks,
            'score' => $score,
            'ok' => $ok,
            'total' => $total,
            'not_applicable' => $notApplicable,
            'critical' => $score < $warningThreshold ? 1 : 0,
            'warnings' => $score >= $warningThreshold && $score < $readyThreshold ? 1 : 0,
            'status' => self::status($score, $readyThreshold, $warningThreshold),
        ];
    }

    public static function status(int $score, int $readyThreshold = 96, int $warningThreshold = 75): string
    {
        $score = max(0, min(100, $score));
        $readyThreshold = self::clampThreshold($readyThreshold);
        $warningThreshold = min($readyThreshold, self::clampThreshold($warningThreshold));
        if ($score >= $readyThreshold) {
            return 'ready';
        }
        if ($score >= $warningThreshold) {
            return 'needs_polish';
        }
        return 'requires_attention';
    }

    /**
     * @param array<string,array<string,mixed>> $items
     * @return array<string,int>
     */
    public static function summarizeScores(array $items, string $scoreKey = 'score', int $readyThreshold = 90, int $criticalThreshold = 70): array
    {
        $scores = [];
        foreach ($items as $item) {
            if (!is_array($item) || !array_key_exists($scoreKey, $item)) {
                continue;
            }
            $scores[] = max(0, min(100, (int)$item[$scoreKey]));
        }
        $total = count($scores);
        return [
            'total' => $total,
            'average_score' => $total > 0 ? (int)round(array_sum($scores) / $total) : 0,
            'ready' => count(array_filter($scores, static fn(int $score): bool => $score >= $readyThreshold)),
            'needs_work' => count(array_filter($scores, static fn(int $score): bool => $score < $readyThreshold)),
            'critical' => count(array_filter($scores, static fn(int $score): bool => $score < $criticalThreshold)),
        ];
    }

    private static function clampThreshold(int $threshold): int
    {
        return max(0, min(100, $threshold));
    }
}
