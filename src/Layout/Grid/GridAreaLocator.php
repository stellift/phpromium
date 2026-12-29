<?php

declare(strict_types=1);

namespace Phpromium\Layout\Grid;

use Phpromium\Layout\Box;
use Phpromium\Layout\BoxEdges;
use Phpromium\Layout\ContainingBlock;

final class GridAreaLocator
{
    public function __construct(
        private readonly GridLineResolver $lines,
        private readonly TrackPositions $rows,
        private readonly TrackPositions $columns,
        private readonly BoxEdges $edges,
        private readonly float $width,
        private readonly float $height,
    ) {}

    public function locate(Box $box): ContainingBlock
    {
        $edges = $this->edges;
        [$rowStart, $rowEnd, $columnStart, $columnEnd] = $this->lines->edges($box);
        [$left, $right] = $this->columns->range($columnStart, $columnEnd, -$edges->paddingLeft, $this->width + $edges->paddingRight);
        [$top, $bottom] = $this->rows->range($rowStart, $rowEnd, -$edges->paddingTop, $this->height + $edges->paddingBottom);

        return new ContainingBlock($edges->left + $left, $edges->top + $top, max(0.0, $right - $left), max(0.0, $bottom - $top));
    }
}
