<?php

declare(strict_types=1);

namespace Phpromium\Graphics;

final class GlyphRasterizer
{
    private const LARGE_SIZE = 40;
    private const LARGE_CURVE_STEPS = 10;
    private const SMALL_CURVE_STEPS = 4;
    private const FULL_COVERAGE = 256;
    private const NEGLIGIBLE_COVERAGE = 6;

    /** @var list<array{float,float,float,float}> */
    private array $edges = [];
    /** @var list<float> */
    private array $coverageDeltas = [];
    private int $left = 0;
    private int $top = 0;
    private int $width = 0;
    private int $height = 0;

    private function __construct(private readonly float $scale, private readonly int $curveSteps) {}

    /**
     * @param list<list<array{int|float,int|float,bool}>> $contours
     * @return array{int,int,array<int,array<int,int>>}
     */
    public static function rasterize(array $contours, float $size, int $unitsPerEm): array
    {
        $curveSteps = $size > self::LARGE_SIZE ? self::LARGE_CURVE_STEPS : self::SMALL_CURVE_STEPS;
        $rasterizer = new self($size / $unitsPerEm, $curveSteps);
        foreach ($contours as $contour) {
            if (count($contour) > 1) {
                $rasterizer->flattenContour(self::withImpliedPoints($contour));
            }
        }

        return $rasterizer->edges === [] ? [0, 0, []] : $rasterizer->render();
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
        [$previousX, $previousY] = $start;
        for ($step = 1; $step <= $this->curveSteps; $step++) {
            $t = $step / $this->curveSteps;
            $u = 1 - $t;
            $x = $u * $u * $start[0] + 2 * $u * $t * $control[0] + $t * $t * $end[0];
            $y = $u * $u * $start[1] + 2 * $u * $t * $control[1] + $t * $t * $end[1];
            $this->addEdge($previousX, $previousY, $x, $y);
            $previousX = $x;
            $previousY = $y;
        }
    }

    private function addEdge(int|float $x0, int|float $y0, int|float $x1, int|float $y1): void
    {
        $this->edges[] = [$x0 * $this->scale, -$y0 * $this->scale, $x1 * $this->scale, -$y1 * $this->scale];
    }

    private function render(): array
    {
        $this->measure();
        $this->coverageDeltas = array_fill(0, $this->width * $this->height + 2, 0.0);
        foreach ($this->edges as [$x0, $y0, $x1, $y1]) {
            if ($y0 < $y1) {
                $this->accumulateEdge($x0 - $this->left, $y0 - $this->top, $x1 - $this->left, $y1 - $this->top, 1);
            } elseif ($y0 > $y1) {
                $this->accumulateEdge($x1 - $this->left, $y1 - $this->top, $x0 - $this->left, $y0 - $this->top, -1);
            }
        }

        return [$this->left, $this->top, $this->integrateCoverage()];
    }

    private function measure(): void
    {
        $xs = [...array_column($this->edges, 0), ...array_column($this->edges, 2)];
        $ys = [...array_column($this->edges, 1), ...array_column($this->edges, 3)];
        $this->left = (int) floor(min($xs));
        $this->top = (int) floor(min($ys));
        $this->width = (int) ceil(max($xs)) - $this->left + 3;
        $this->height = (int) ceil(max($ys)) - $this->top + 1;
    }

    private function accumulateEdge(float $x0, float $y0, float $x1, float $y1, int $direction): void
    {
        if ($y1 <= $y0) {
            return;
        }
        $slope = ($x1 - $x0) / ($y1 - $y0);
        $x = $x0;
        $width = $this->width;
        $deltas = &$this->coverageDeltas;
        for ($y = (int) $y0, $endY = (int) ceil($y1); $y < $endY; $y++) {
            $rowHeight = min($y + 1, $y1) - max($y, $y0);
            $nextX = $x + $slope * $rowHeight;
            $area = $rowHeight * $direction;
            $startX = max(0, min($x, $nextX));
            $endX = max($startX, $x, $nextX);
            $column = (int) $startX;
            $rowStart = $y * $width;
            if ((int) ceil($endX) <= $column + 1) {
                $rightShare = ($startX + $endX) / 2 - $column;
                $deltas[$rowStart + $column] += $area * (1 - $rightShare);
                $deltas[$rowStart + $column + 1] += $area * $rightShare;
            } else {
                $this->accumulateAcrossColumns($rowStart, $startX, $endX, $area);
            }
            $x = $nextX;
        }
    }

    private function accumulateAcrossColumns(int $rowStart, float $startX, float $endX, float $area): void
    {
        $density = 1 / ($endX - $startX);
        $previousCoverage = 0.0;
        $endColumn = (int) ceil($endX);
        for ($column = (int) $startX; $column < $endColumn; $column++) {
            $left = max($column, $startX);
            $right = min($column + 1, $endX);
            $coverage = ($left - $startX) * $density + ($right - $left) * $density * ($column + 1 - ($left + $right) / 2);
            $this->coverageDeltas[$rowStart + $column] += $area * ($coverage - $previousCoverage);
            $previousCoverage = $coverage;
        }
        $this->coverageDeltas[$rowStart + $endColumn] += $area * (1 - $previousCoverage);
    }

    /** @return array<int,array<int,int>> */
    private function integrateCoverage(): array
    {
        $rows = [];
        $deltas = $this->coverageDeltas;
        for ($y = 0, $index = 0; $y < $this->height; $y++) {
            $accumulated = 0.0;
            for ($x = 0; $x < $this->width; $x++) {
                $accumulated += $deltas[$index++];
                $coverage = (int) (min(1, abs($accumulated)) * self::FULL_COVERAGE);
                if ($coverage > self::NEGLIGIBLE_COVERAGE) {
                    $rows[$y][$x] = $coverage;
                }
            }
        }

        return $rows;
    }
}
