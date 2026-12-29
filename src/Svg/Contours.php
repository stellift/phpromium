<?php

declare(strict_types=1);

namespace Phpromium\Svg;

final class Contours
{
    private const NEGLIGIBLE_DISTANCE = 0.01;

    /** @param list<array{float,float}> $points */
    public static function signedArea(array $points): float
    {
        $area = 0.0;
        [$previousX, $previousY] = array_last($points);
        foreach ($points as [$x, $y]) {
            $area += $previousX * $y - $x * $previousY;
            $previousX = $x;
            $previousY = $y;
        }

        return $area / 2;
    }

    /**
     * @param list<list<array{float,float}>> $contours
     * @return array{float,float,float,float}
     */
    public static function bounds(array $contours): array
    {
        $left = $top = INF;
        $right = $bottom = -INF;
        foreach ($contours as $points) {
            foreach ($points as [$x, $y]) {
                $left = min($left, $x);
                $right = max($right, $x);
                $top = min($top, $y);
                $bottom = max($bottom, $y);
            }
        }

        return [$left, $top, $right, $bottom];
    }

    /**
     * @param list<list<array{float,float}>> $contours
     * @return list<list<array{float,float}>>
     */
    public static function translate(array $contours, float $dx, float $dy): array
    {
        foreach ($contours as $index => $points) {
            foreach ($points as $position => [$x, $y]) {
                $points[$position] = [$x + $dx, $y + $dy];
            }
            $contours[$index] = $points;
        }

        return $contours;
    }

    /**
     * @param list<list<array{float,float}>> $contours
     * @param array{float,float,float,float} $box
     * @return list<list<array{float,float}>>
     */
    public static function clipToBox(array $contours, array $box): array
    {
        [$left, $top, $right, $bottom] = self::bounds($contours);
        $slack = self::NEGLIGIBLE_DISTANCE;
        $edges = array_filter([
            $left < $box[0] - $slack ? [0, 1, $box[0]] : null,
            $top < $box[1] - $slack ? [1, 1, $box[1]] : null,
            $right > $box[2] + $slack ? [0, -1, $box[2]] : null,
            $bottom > $box[3] + $slack ? [1, -1, $box[3]] : null,
        ]);
        foreach ($edges as [$axis, $sign, $limit]) {
            $contours = array_map(static fn(array $points) => self::clipToEdge($points, $axis, $sign, $limit), $contours);
        }

        return $edges === [] ? $contours : array_values(array_filter($contours, static fn(array $points) => count($points) > 2));
    }

    /**
     * @param list<array{float,float}> $points
     * @return list<array{float,float}>
     */
    private static function clipToEdge(array $points, int $axis, int $sign, float $limit): array
    {
        $clipped = [];
        $previous = array_last($points);
        foreach ($points as $point) {
            $distance = ($point[$axis] - $limit) * $sign;
            $previousDistance = ($previous[$axis] - $limit) * $sign;
            if (($distance < 0) !== ($previousDistance < 0)) {
                $t = $previousDistance / ($previousDistance - $distance);
                $clipped[] = [$previous[0] + ($point[0] - $previous[0]) * $t, $previous[1] + ($point[1] - $previous[1]) * $t];
            }
            if ($distance >= 0) {
                $clipped[] = $point;
            }
            $previous = $point;
        }

        return $clipped;
    }

    /**
     * @param list<list<array{float,float}>> $contours
     * @return ?array{float,float,float,float}
     */
    public static function asBox(array $contours): ?array
    {
        if (count($contours) !== 1 || count($contours[0]) < 4 || count($contours[0]) > 5) {
            return null;
        }
        $box = self::bounds($contours);
        foreach ($contours[0] as [$x, $y]) {
            if (($x !== $box[0] && $x !== $box[2]) || ($y !== $box[1] && $y !== $box[3])) {
                return null;
            }
        }

        return abs(abs(self::signedArea($contours[0])) - ($box[2] - $box[0]) * ($box[3] - $box[1])) < self::NEGLIGIBLE_DISTANCE ? $box : null;
    }
}
