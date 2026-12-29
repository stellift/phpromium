<?php

declare(strict_types=1);

namespace Phpromium\Graphics\Hinting;

final class PointAligner
{
    /**
     * @param list<Edge> $edges
     * @return array<int,int|float> fitted height of each point in 1/64 pixels
     */
    public static function align(OutlinePoints $points, array $edges, float $scale): array
    {
        $heights = [];
        foreach ($edges as $edge) {
            foreach ($edge->segments as $segment) {
                for ($point = $segment->first; $point !== $segment->last; $point = $points->next[$point]) {
                    $heights[$point] = $edge->fitted;
                }
                $heights[$segment->last] = $edge->fitted;
            }
        }
        if ($edges !== []) {
            foreach ($points->isWeak as $point => $isWeak) {
                if (!$isWeak && !isset($heights[$point])) {
                    $heights[$point] = self::betweenEdges($edges, $points->ys[$point], $scale);
                }
            }
        }
        foreach ($points->firsts as $first) {
            self::fillContour($points, $first, $heights, $scale);
        }

        return $heights;
    }

    /** @param list<Edge> $edges */
    private static function betweenEdges(array $edges, int $position, float $scale): int|float
    {
        $lower = null;
        foreach ($edges as $upper) {
            if ($position <= $upper->position) {
                if ($position === $upper->position) {
                    return $upper->fitted;
                }

                return $lower === null
                    ? $upper->fitted - ($upper->original - $position * $scale)
                    : $lower->fitted + ($position - $lower->position) * ($upper->fitted - $lower->fitted) / ($upper->position - $lower->position);
            }
            $lower = $upper;
        }

        return $lower->fitted + $position * $scale - $lower->original;
    }

    /** @param array<int,int|float> $heights */
    private static function fillContour(OutlinePoints $points, int $first, array &$heights, float $scale): void
    {
        $touched = null;
        $point = $first;
        do {
            if (isset($heights[$point])) {
                $touched = $point;
                break;
            }
            $point = $points->next[$point];
        } while ($point !== $first);
        if ($touched === null) {
            do {
                $heights[$point] = $points->ys[$point] * $scale;
                $point = $points->next[$point];
            } while ($point !== $first);

            return;
        }
        $start = $touched;
        do {
            for ($end = $points->next[$start]; !isset($heights[$end]); $end = $points->next[$end]);
            for ($point = $points->next[$start]; $point !== $end; $point = $points->next[$point]) {
                $heights[$point] = self::betweenPoints($points->ys[$point], $points->ys[$start], $points->ys[$end], $heights[$start], $heights[$end], $scale);
            }
            $start = $end;
        } while ($start !== $touched);
    }

    private static function betweenPoints(int $position, int $start, int $end, int|float $startHeight, int|float $endHeight, float $scale): int|float
    {
        if ($start > $end) {
            [$start, $end, $startHeight, $endHeight] = [$end, $start, $endHeight, $startHeight];
        }

        return match (true) {
            $position <= $start => $startHeight + ($position - $start) * $scale,
            $position >= $end => $endHeight + ($position - $end) * $scale,
            default => $startHeight + ($position - $start) * ($endHeight - $startHeight) / ($end - $start),
        };
    }
}
