<?php

declare(strict_types=1);

namespace Phpromium\Graphics\Variation;

final class UntouchedPoints
{
    /**
     * @param list<int|float> $positions of one contour
     * @param array<int,int|float> $moves by point of the glyph
     * @return array<int,int|float> moves of the points of the contour that had none
     */
    public static function interpolate(array $positions, array $moves, int $first): array
    {
        $count = count($positions);
        $touched = [];
        for ($index = 0; $index < $count; $index++) {
            if (isset($moves[$first + $index])) {
                $touched[] = $index;
            }
        }
        $inferred = [];
        foreach ($touched === [] || count($touched) === $count ? [] : $touched as $order => $start) {
            $end = $touched[$order + 1] ?? $touched[0];
            for ($index = ($start + 1) % $count; $index !== $end; $index = ($index + 1) % $count) {
                $inferred[$first + $index] = self::between($positions[$index], $positions[$start], $positions[$end], $moves[$first + $start], $moves[$first + $end]);
            }
        }

        return $inferred;
    }

    private static function between(int|float $position, int|float $start, int|float $end, int|float $startMove, int|float $endMove): int|float
    {
        if ($start > $end) {
            [$start, $end, $startMove, $endMove] = [$end, $start, $endMove, $startMove];
        }

        return match (true) {
            $start === $end => $startMove === $endMove ? $startMove : 0,
            $position <= $start => $startMove,
            $position >= $end => $endMove,
            default => $startMove + ($position - $start) * ($endMove - $startMove) / ($end - $start),
        };
    }
}
