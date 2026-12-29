<?php

declare(strict_types=1);

namespace Phpromium\Graphics;

final class GlyphRasterizer
{
    private const FULL_COVERAGE = 256;
    private const NEGLIGIBLE_COVERAGE = 2;

    /** @var list<float> */
    private array $coverageDeltas = [];
    private int $left = 0;
    private int $top = 0;
    private int $width = 0;
    private int $height = 0;

    /** @param list<array{float,float,float,float}> $edges */
    private function __construct(private readonly array $edges, private readonly float $shift) {}

    /**
     * @param list<array{float,float,float,float}> $edges in pixels
     * @return array{int,int,array<int,array<int,int>>}
     */
    public static function rasterize(array $edges, float $shift): array
    {
        return $edges === [] ? [0, 0, []] : (new self($edges, $shift))->render();
    }

    private function render(): array
    {
        $this->measure();
        $this->coverageDeltas = array_fill(0, $this->width * $this->height + 2, 0.0);
        $left = $this->left - $this->shift;
        foreach ($this->edges as [$x0, $y0, $x1, $y1]) {
            if ($y0 < $y1) {
                $this->accumulateEdge($x0 - $left, $y0 - $this->top, $x1 - $left, $y1 - $this->top, 1);
            } elseif ($y0 > $y1) {
                $this->accumulateEdge($x1 - $left, $y1 - $this->top, $x0 - $left, $y0 - $this->top, -1);
            }
        }

        return [$this->left, $this->top, $this->integrateCoverage()];
    }

    private function measure(): void
    {
        $xs = [...array_column($this->edges, 0), ...array_column($this->edges, 2)];
        $ys = [...array_column($this->edges, 1), ...array_column($this->edges, 3)];
        $this->left = (int) floor(min($xs) + $this->shift);
        $this->top = (int) floor(min($ys));
        $this->width = (int) ceil(max($xs) + $this->shift) - $this->left + 2;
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
            [$startX, $endX] = $x < $nextX ? [$x, $nextX] : [$nextX, $x];
            if ($startX < 0) {
                $startX = 0.0;
                $endX = max(0.0, $endX);
            }
            $column = (int) $startX;
            $rowStart = $y * $width;
            if ($endX <= $column + 1) {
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
            $row = [];
            for ($x = 0; $x < $this->width; $x++) {
                $accumulated += $deltas[$index++];
                $coverage = (int) ($accumulated * self::FULL_COVERAGE);
                if ($coverage < 0) {
                    $coverage = -$coverage;
                }
                if ($coverage > self::NEGLIGIBLE_COVERAGE) {
                    $row[$x] = $coverage > self::FULL_COVERAGE ? self::FULL_COVERAGE : $coverage;
                }
            }
            if ($row !== []) {
                $rows[$y] = $row;
            }
        }

        return $rows;
    }
}
