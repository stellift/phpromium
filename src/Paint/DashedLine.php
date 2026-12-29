<?php

declare(strict_types=1);

namespace Phpromium\Paint;

final class DashedLine
{
    private const THIN_WIDTH = 2;
    private const DOT_POINTS = 12;

    /**
     * @param list<array{float,float}> $line
     * @return list<list<array{float,float}>>
     */
    public static function dashes(array $line, float $width, bool $isDotted, bool $extendsStart, bool $extendsEnd): array
    {
        $line = self::extend($line, $extendsStart ? $width / 2 : 0.0, $extendsEnd ? $width / 2 : 0.0);
        $length = self::length($line);
        $dash = $width * match (true) {
            $isDotted => 1,
            $width <= self::THIN_WIDTH => 3,
            default => 2,
        };
        $dash = min($dash, $length);
        $gaps = max(1, (int) round(($length - $dash) / ($dash + ($isDotted ? $width : max(2.0, $width)))));
        $period = max(1e-3, ($length - $dash) / $gaps);
        $contours = [];
        for ($index = 0; $index <= $gaps; $index++) {
            [$startX, $startY] = self::pointAt($line, $index * $period);
            [$endX, $endY] = self::pointAt($line, $index * $period + $dash);
            $distance = hypot($endX - $startX, $endY - $startY);
            if ($distance > 0) {
                $normalX = -($endY - $startY) / $distance * $width / 2;
                $normalY = ($endX - $startX) / $distance * $width / 2;
                $contours[] = [
                    [$startX + $normalX, $startY + $normalY],
                    [$endX + $normalX, $endY + $normalY],
                    [$endX - $normalX, $endY - $normalY],
                    [$startX - $normalX, $startY - $normalY],
                ];
            }
        }

        return $contours;
    }

    /**
     * @param list<array{float,float}> $line
     * @return list<list<array{float,float}>>
     */
    public static function dots(array $line, float $width): array
    {
        $length = self::length($line);
        $gaps = max(1, (int) round($length / ($width * 2)));
        $contours = [];
        for ($index = 0; $index <= $gaps; $index++) {
            [$x, $y] = self::pointAt($line, $length * $index / $gaps);
            $circle = [];
            for ($point = 0; $point < self::DOT_POINTS; $point++) {
                $angle = 2 * M_PI * $point / self::DOT_POINTS;
                $circle[] = [$x + cos($angle) * $width / 2, $y + sin($angle) * $width / 2];
            }
            $contours[] = $circle;
        }

        return $contours;
    }

    /**
     * @param list<array{float,float}> $line
     * @return list<array{float,float}>
     */
    private static function extend(array $line, float $start, float $end): array
    {
        $last = count($line) - 1;
        $line[0] = self::pushAway($line[0], $line[1], $start);
        $line[$last] = self::pushAway($line[$last], $line[$last - 1], $end);

        return $line;
    }

    /**
     * @param array{float,float} $point
     * @param array{float,float} $neighbor
     * @return array{float,float}
     */
    private static function pushAway(array $point, array $neighbor, float $distance): array
    {
        $length = hypot($point[0] - $neighbor[0], $point[1] - $neighbor[1]);

        return $length <= 0 ? $point : [
            $point[0] + ($point[0] - $neighbor[0]) / $length * $distance,
            $point[1] + ($point[1] - $neighbor[1]) / $length * $distance,
        ];
    }

    /** @param list<array{float,float}> $line */
    private static function length(array $line): float
    {
        $length = 0.0;
        for ($index = 1; $index < count($line); $index++) {
            $length += hypot($line[$index][0] - $line[$index - 1][0], $line[$index][1] - $line[$index - 1][1]);
        }

        return $length;
    }

    /**
     * @param list<array{float,float}> $line
     * @return array{float,float}
     */
    private static function pointAt(array $line, float $distance): array
    {
        $last = count($line) - 1;
        for ($index = 1; $index <= $last; $index++) {
            [$startX, $startY] = $line[$index - 1];
            [$endX, $endY] = $line[$index];
            $length = hypot($endX - $startX, $endY - $startY);
            if ($length > 0 && ($distance <= $length || $index === $last)) {
                $share = min(1.0, $distance / $length);
                return [$startX + ($endX - $startX) * $share, $startY + ($endY - $startY) * $share];
            }
            $distance -= $length;
        }

        return $line[$last];
    }
}
