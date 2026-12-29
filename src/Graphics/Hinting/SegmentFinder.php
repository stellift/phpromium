<?php

declare(strict_types=1);

namespace Phpromium\Graphics\Hinting;

final class SegmentFinder
{
    private const FLATNESS = 14;
    private const MINIMUM_OVERLAP = 8 / 2048;
    private const LENGTH_SCORE = 6000 / 2048;
    private const DISTANCE_SCORE = 3000;
    private const HOPELESS_DISTANCE = 10000;
    private const HOPELESS_PENALTY = 32000;

    /** @return list<Segment> horizontal runs of points, linked in pairs that make a stem */
    public static function find(OutlinePoints $points, int $unitsPerEm, int $stemWidth): array
    {
        $segments = [];
        foreach ($points->firsts as $first) {
            array_push($segments, ...self::findInContour($points, $first, intdiv($unitsPerEm, self::FLATNESS)));
        }
        self::link($segments, max(1, (int) ($unitsPerEm * self::MINIMUM_OVERLAP)), (int) ($unitsPerEm * self::LENGTH_SCORE), $stemWidth);

        return $segments;
    }

    /** @return list<Segment> */
    private static function findInContour(OutlinePoints $points, int $first, int $flatLength): array
    {
        $point = self::startOfRun($points, $first);
        $segments = [];
        $last = $point;
        $hasPassed = false;
        $segment = null;
        $lowest = $highest = $direction = 0;
        $run = [];
        while (true) {
            if ($segment !== null) {
                $lowest = min($lowest, $points->ys[$point]);
                $highest = max($highest, $points->ys[$point]);
                $run[] = $point;
                if ($points->outgoing[$point] !== $direction || $point === $last) {
                    $segment->last = $point;
                    $segment->position = $lowest + $highest >> 1;
                    self::describe($segment, $points, $run, $flatLength);
                    $segments[] = $segment;
                    $segment = null;
                }
            }
            if ($point === $last) {
                if ($hasPassed) {
                    return $segments;
                }
                $hasPassed = true;
            }
            if ($segment === null && abs($points->outgoing[$point]) === Direction::RIGHT) {
                $direction = $points->outgoing[$point];
                $segment = new Segment($points->isReversed ? -$direction : $direction, $point, $points->xs[$point]);
                $lowest = $highest = $points->ys[$point];
                $run = [$point];
            }
            $point = $points->next[$point];
        }
    }

    private static function startOfRun(OutlinePoints $points, int $first): int
    {
        $isInRun = static fn(int $point): bool => abs($points->outgoing[$point]) === Direction::RIGHT;
        if (!$isInRun($first) || !$isInRun($points->previous[$first])) {
            return $first;
        }
        for ($point = $points->previous[$first]; $point !== $first; $point = $points->previous[$point]) {
            if (!$isInRun($point)) {
                return $points->next[$point];
            }
        }

        return $first;
    }

    /** @param list<int> $run */
    private static function describe(Segment $segment, OutlinePoints $points, array $run, int $flatLength): void
    {
        $leftmost = $rightmost = $run[0];
        $onCurve = [];
        foreach ($run as $point) {
            $leftmost = $points->xs[$point] < $points->xs[$leftmost] ? $point : $leftmost;
            $rightmost = $points->xs[$point] > $points->xs[$rightmost] ? $point : $rightmost;
            if ($points->isOnCurve[$point]) {
                $onCurve[] = $points->xs[$point];
            }
        }
        $segment->minimum = $points->xs[$leftmost];
        $segment->maximum = $points->xs[$rightmost];
        $segment->isRound = (!$points->isOnCurve[$leftmost] || !$points->isOnCurve[$rightmost])
            && ($onCurve === [] || max($onCurve) - min($onCurve) < $flatLength);
    }

    /** @param list<Segment> $segments */
    private static function link(array $segments, int $minimumOverlap, int $lengthScore, int $stemWidth): void
    {
        foreach ($segments as $lower) {
            if ($lower->direction !== Direction::LEFT) {
                continue;
            }
            foreach ($segments as $upper) {
                if ($upper->direction !== Direction::RIGHT || $upper->position <= $lower->position) {
                    continue;
                }
                $overlap = min($lower->maximum, $upper->maximum) - max($lower->minimum, $upper->minimum);
                if ($overlap < $minimumOverlap) {
                    continue;
                }
                $score = self::distancePenalty($upper->position - $lower->position, $stemWidth) + intdiv($lengthScore, $overlap);
                foreach ([[$lower, $upper], [$upper, $lower]] as [$from, $to]) {
                    if ($score < $from->score) {
                        $from->score = $score;
                        $from->link = $to;
                    }
                }
            }
        }
        foreach ($segments as $segment) {
            if ($segment->link !== null && $segment->link->link !== $segment) {
                $segment->serif = $segment->link->link;
                $segment->link = null;
            }
        }
    }

    private static function distancePenalty(int $distance, int $stemWidth): int
    {
        if ($stemWidth === 0) {
            return $distance;
        }
        $excess = intdiv($distance << 10, $stemWidth) - (1 << 10);

        return match (true) {
            $excess > self::HOPELESS_DISTANCE => self::HOPELESS_PENALTY,
            $excess > 0 => intdiv($excess * $excess, self::DISTANCE_SCORE),
            default => 0,
        };
    }
}
