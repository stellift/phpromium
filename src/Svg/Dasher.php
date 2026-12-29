<?php

declare(strict_types=1);

namespace Phpromium\Svg;

final class Dasher
{
    private const MAX_DASHES = 4000;

    /**
     * @param list<Subpath> $subpaths
     * @param list<float> $lengths
     * @return list<Subpath>
     */
    public static function split(array $subpaths, array $lengths, float $offset): array
    {
        if (count($lengths) % 2 === 1) {
            $lengths = [...$lengths, ...$lengths];
        }
        $period = array_sum($lengths);
        if ($period <= 0 || min($lengths) < 0) {
            return $subpaths;
        }
        $dashes = [];
        foreach ($subpaths as $subpath) {
            array_push($dashes, ...self::splitSubpath($subpath, $lengths, fmod(fmod($offset, $period) + $period, $period)));
        }

        return $dashes;
    }

    /**
     * @param list<float> $lengths
     * @return list<Subpath>
     */
    private static function splitSubpath(Subpath $subpath, array $lengths, float $offset): array
    {
        $points = $subpath->isClosed ? [...$subpath->points, $subpath->points[0]] : $subpath->points;
        $index = 0;
        while ($offset >= $lengths[$index]) {
            $offset -= $lengths[$index];
            $index = ($index + 1) % count($lengths);
        }
        $remaining = $lengths[$index] - $offset;
        $dashes = [];
        $current = $index % 2 === 0 ? [$points[0]] : null;
        for ($next = 1, $count = count($points); $next < $count; $next++) {
            [$x, $y] = $points[$next - 1];
            [$endX, $endY] = $points[$next];
            $length = hypot($endX - $x, $endY - $y);
            $position = 0.0;
            while ($length - $position > $remaining && count($dashes) < self::MAX_DASHES) {
                $position += $remaining;
                $point = [$x + ($endX - $x) * $position / $length, $y + ($endY - $y) * $position / $length];
                if ($current !== null) {
                    $dashes[] = new Subpath([...$current, $point]);
                }
                $current = $current === null ? [$point] : null;
                $index = ($index + 1) % count($lengths);
                $remaining = $lengths[$index];
            }
            $remaining -= $length - $position;
            if ($current !== null) {
                $current[] = [$endX, $endY];
            }
        }
        if ($current !== null && count($current) > 1) {
            $dashes[] = new Subpath($current);
        }

        return $dashes;
    }
}
