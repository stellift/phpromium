<?php

declare(strict_types=1);

namespace Phpromium\Graphics\Hinting;

final class EdgeBuilder
{
    private const MAXIMUM_DISTANCE = 16;

    /**
     * @param list<Segment> $segments
     * @return list<Edge> from the lowest to the highest
     */
    public static function build(array $segments, FittedZones $zones, float $mergeDistance): array
    {
        $scale = $zones->scale;
        $threshold = min(self::MAXIMUM_DISTANCE, $mergeDistance * $scale) / $scale;
        $edges = [];
        foreach ($segments as $segment) {
            $edge = null;
            foreach ($edges as $candidate) {
                if ($candidate->direction === $segment->direction && abs($segment->position - $candidate->position) < $threshold) {
                    $edge = $candidate;
                    break;
                }
            }
            if ($edge === null) {
                $edges[] = $edge = new Edge($segment->position, (int) round($segment->position * $scale), $segment->direction);
            }
            $edge->segments[] = $segment;
            $segment->edge = $edge;
        }
        usort($edges, static fn(Edge $first, Edge $second) => $first->position <=> $second->position);
        foreach ($edges as $edge) {
            self::connect($edge);
        }
        foreach ($edges as $edge) {
            $edge->zone = $zones->heightFor($edge);
        }

        return $edges;
    }

    private static function connect(Edge $edge): void
    {
        $roundness = 0;
        foreach ($edge->segments as $segment) {
            $roundness += $segment->isRound ? 1 : -1;
            $isSerif = $segment->serif !== null && $segment->serif->edge !== $edge;
            if ($isSerif) {
                $edge->serif = self::closer($edge, $segment, $segment->serif, $edge->serif);
            } elseif ($segment->link !== null) {
                $edge->link = self::closer($edge, $segment, $segment->link, $edge->link);
            }
        }
        $edge->isRound = $roundness >= 0;
        if ($edge->link !== null) {
            $edge->serif = null;
        }
    }

    private static function closer(Edge $edge, Segment $segment, Segment $other, ?Edge $current): ?Edge
    {
        return $current === null || abs($segment->position - $other->position) < abs($edge->position - $current->position) ? $other->edge : $current;
    }
}
