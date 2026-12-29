<?php

declare(strict_types=1);

namespace Phpromium\Graphics;

final class GlyphFlattener
{
    private const STEPS_FOR_ONE_PIXEL = 2.5;
    private const MAX_CURVE_STEPS = 24;

    /** @var list<array{float,float,float,float}> */
    private array $edges = [];

    private function __construct(private readonly float $scale) {}

    /**
     * @param list<list<array{int|float,int|float,bool}>> $contours
     * @return list<array{float,float,float,float}> edges in pixels
     */
    public static function flatten(array $contours, float $size, int $unitsPerEm): array
    {
        $flattener = new self($size / $unitsPerEm);
        foreach ($contours as $contour) {
            if (count($contour) > 1) {
                $flattener->flattenContour(self::withImpliedPoints($contour));
            }
        }

        return $flattener->edges;
    }

    private static function withImpliedPoints(array $contour): array
    {
        $points = [];
        $count = count($contour);
        foreach ($contour as $index => $point) {
            $next = $contour[($index + 1) % $count];
            $points[] = $point;
            if (!$point[2] && !$next[2]) {
                $points[] = [($point[0] + $next[0]) / 2, ($point[1] + $next[1]) / 2, true];
            }
        }
        while (!$points[0][2]) {
            $points[] = array_shift($points);
        }
        $points[] = $points[0];

        return $points;
    }

    private function flattenContour(array $points): void
    {
        $start = $points[0];
        for ($index = 1, $count = count($points); $index < $count; $index++) {
            $point = $points[$index];
            if ($point[2]) {
                $this->addEdge($start[0], $start[1], $point[0], $point[1]);
                $start = $point;
            } else {
                $end = $points[++$index];
                $this->flattenCurve($start, $point, $end);
                $start = $end;
            }
        }
    }

    private function flattenCurve(array $start, array $control, array $end): void
    {
        $scale = $this->scale;
        $previousX = $start[0] * $scale;
        $previousY = -$start[1] * $scale;
        $slopeX = 2 * ($control[0] - $start[0]) * $scale;
        $slopeY = -2 * ($control[1] - $start[1]) * $scale;
        $bendX = $end[0] * $scale - $previousX - $slopeX;
        $bendY = -$end[1] * $scale - $previousY - $slopeY;
        $startX = $previousX;
        $startY = $previousY;
        $steps = min(self::MAX_CURVE_STEPS, 1 + (int) (self::STEPS_FOR_ONE_PIXEL * sqrt(abs($bendX) + abs($bendY))));
        for ($step = 1; $step <= $steps; $step++) {
            $t = $step / $steps;
            $x = $startX + $t * ($slopeX + $t * $bendX);
            $y = $startY + $t * ($slopeY + $t * $bendY);
            $this->edges[] = [$previousX, $previousY, $x, $y];
            $previousX = $x;
            $previousY = $y;
        }
    }

    private function addEdge(int|float $x0, int|float $y0, int|float $x1, int|float $y1): void
    {
        $this->edges[] = [$x0 * $this->scale, -$y0 * $this->scale, $x1 * $this->scale, -$y1 * $this->scale];
    }
}
