<?php

declare(strict_types=1);

namespace Phpromium\Graphics;

final class PathRasterizer
{
    public const FULL_COVERAGE = 256;

    /** @var array<int,array<int,float>> */
    private array $deltas = [];

    private function __construct(private readonly PixelBounds $bounds) {}

    /**
     * @param list<list<array{float,float}>> $contours
     * @return array<int,list<array{int,int,int}>>
     */
    public static function rasterize(array $contours, PixelBounds $bounds, bool $isEvenOdd = false): array
    {
        if ($bounds->isEmpty()) {
            return [];
        }
        $rasterizer = new self($bounds);
        foreach ($contours as $points) {
            $rasterizer->addContour($points);
        }

        return $rasterizer->spans($isEvenOdd);
    }

    /** @param list<array{float,float}> $points */
    private function addContour(array $points): void
    {
        if (count($points) < 3) {
            return;
        }
        [$previousX, $previousY] = $points[count($points) - 1];
        foreach ($points as [$x, $y]) {
            if ($y > $previousY) {
                $this->addEdge($previousX, $previousY, $x, $y, 1);
            } elseif ($y < $previousY) {
                $this->addEdge($x, $y, $previousX, $previousY, -1);
            }
            $previousX = $x;
            $previousY = $y;
        }
    }

    private function addEdge(float $x0, float $y0, float $x1, float $y1, int $direction): void
    {
        $top = max($y0, $this->bounds->top);
        $bottom = min($y1, $this->bounds->bottom);
        if ($bottom <= $top) {
            return;
        }
        $minX = $this->bounds->left;
        $maxX = $this->bounds->right;
        $slope = ($x1 - $x0) / ($y1 - $y0);
        $x = $x0 + $slope * ($top - $y0);
        for ($y = (int) floor($top), $endY = (int) ceil($bottom); $y < $endY; $y++) {
            $rowHeight = min($y + 1, $bottom) - max($y, $top);
            $nextX = $x + $slope * $rowHeight;
            $startX = max($minX, min($maxX, min($x, $nextX)));
            $endX = max($minX, min($maxX, max($x, $nextX)));
            $this->accumulate($y, $startX, $endX, $rowHeight * $direction);
            $x = $nextX;
        }
    }

    private function accumulate(int $y, float $startX, float $endX, float $area): void
    {
        $column = (int) floor($startX);
        $row = &$this->deltas[$y];
        if ($endX <= $column + 1) {
            $rightShare = ($startX + $endX) / 2 - $column;
            $row[$column] = ($row[$column] ?? 0.0) + $area * (1 - $rightShare);
            $row[$column + 1] = ($row[$column + 1] ?? 0.0) + $area * $rightShare;
            return;
        }
        $density = 1 / ($endX - $startX);
        $previousCoverage = 0.0;
        for ($endColumn = (int) ceil($endX); $column < $endColumn; $column++) {
            $left = max($column, $startX);
            $right = min($column + 1, $endX);
            $coverage = ($left - $startX) * $density + ($right - $left) * $density * ($column + 1 - ($left + $right) / 2);
            $row[$column] = ($row[$column] ?? 0.0) + $area * ($coverage - $previousCoverage);
            $previousCoverage = $coverage;
        }
        $row[$endColumn] = ($row[$endColumn] ?? 0.0) + $area * (1 - $previousCoverage);
    }

    /** @return array<int,list<array{int,int,int}>> */
    private function spans(bool $isEvenOdd): array
    {
        ksort($this->deltas);
        $rows = [];
        foreach ($this->deltas as $y => $deltas) {
            ksort($deltas);
            $spans = $this->integrateRow($deltas, $isEvenOdd);
            if ($spans !== []) {
                $rows[$y] = $spans;
            }
        }

        return $rows;
    }

    /**
     * @param array<int,float> $deltas
     * @return list<array{int,int,int}>
     */
    private function integrateRow(array $deltas, bool $isEvenOdd): array
    {
        $spans = [];
        $winding = 0.0;
        $start = 0;
        $coverage = 0;
        foreach ($deltas as $column => $delta) {
            $winding += $delta;
            $next = self::coverage($winding, $isEvenOdd);
            if ($next === $coverage) {
                continue;
            }
            if ($coverage > 0) {
                $spans[] = [$start, $column, $coverage];
            }
            $start = $column;
            $coverage = $next;
        }
        if ($coverage > 0 && $start < $this->bounds->right) {
            $spans[] = [$start, $this->bounds->right, $coverage];
        }

        return $spans;
    }

    private static function coverage(float $winding, bool $isEvenOdd): int
    {
        $amount = abs($winding);
        if ($isEvenOdd) {
            $amount = fmod($amount, 2.0);
            $amount = $amount > 1 ? 2 - $amount : $amount;
        }

        return (int) (min(1.0, $amount) * self::FULL_COVERAGE + 0.5);
    }
}
