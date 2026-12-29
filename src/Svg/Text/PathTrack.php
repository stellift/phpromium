<?php

declare(strict_types=1);

namespace Phpromium\Svg\Text;

use Phpromium\Svg\Subpath;

final class PathTrack
{
    /** @var list<array{float,float,float,float,float,float}> start distance, length, start point and direction */
    private array $segments = [];
    public readonly float $length;

    /** @param list<Subpath> $subpaths */
    public function __construct(array $subpaths)
    {
        $distance = 0.0;
        foreach ($subpaths as $subpath) {
            $points = $subpath->isClosed ? [...$subpath->points, $subpath->points[0]] : $subpath->points;
            for ($index = 1, $count = count($points); $index < $count; $index++) {
                [$x, $y] = $points[$index - 1];
                $dx = $points[$index][0] - $x;
                $dy = $points[$index][1] - $y;
                $length = hypot($dx, $dy);
                if ($length > 0) {
                    $this->segments[] = [$distance, $length, $x, $y, $dx / $length, $dy / $length];
                    $distance += $length;
                }
            }
        }
        $this->length = $distance;
    }

    /** @return ?array{float,float,float,float} point and direction at a distance along the path */
    public function at(float $distance): ?array
    {
        if ($distance < 0 || $distance > $this->length || $this->segments === []) {
            return null;
        }
        $low = 0;
        $high = count($this->segments) - 1;
        while ($low < $high) {
            $middle = $low + $high + 1 >> 1;
            if ($this->segments[$middle][0] <= $distance) {
                $low = $middle;
            } else {
                $high = $middle - 1;
            }
        }
        [$start, , $x, $y, $dx, $dy] = $this->segments[$low];
        $along = $distance - $start;

        return [$x + $dx * $along, $y + $dy * $along, $dx, $dy];
    }
}
