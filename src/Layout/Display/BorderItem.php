<?php

declare(strict_types=1);

namespace Phpromium\Layout\Display;

use Phpromium\Dom\Node;
use Phpromium\Paint\Style\BoxBorders;

final class BorderItem extends DisplayItem
{
    public function __construct(
        float $x,
        float $y,
        float $width,
        float $height,
        Node $node,
        public readonly BoxBorders $borders,
        public readonly float $outset = 0.0,
    ) {
        parent::__construct($x, $y, $width, $height, $node);
    }

    public function reach(): float
    {
        return max(0.0, $this->outset);
    }

    public function contains(float $x, float $y): bool
    {
        [$top, $right, $bottom, $left] = $this->borders->widths();

        return $this->outset === 0.0 && parent::contains($x, $y) && (
            $x < $this->x + $left
            || $x >= $this->x + $this->width - $right
            || $y < $this->y + $top
            || $y >= $this->y + $this->height - $bottom
        );
    }
}
