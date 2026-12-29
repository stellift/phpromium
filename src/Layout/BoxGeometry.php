<?php

declare(strict_types=1);

namespace Phpromium\Layout;

final class BoxGeometry
{
    public function __construct(
        public readonly float $x,
        public readonly float $y,
        public readonly float $width,
        public readonly float $outerWidth,
        public readonly float $contentX,
        public readonly float $contentY,
        public readonly float $contentWidth,
        public readonly float $verticalEdges,
        public readonly float $borderTop,
        public readonly float $borderRight,
        public readonly float $borderBottom,
        public readonly float $borderLeft,
    ) {}

    public function paddingBox(): ContainingBlock
    {
        return new ContainingBlock($this->x + $this->borderLeft, $this->y + $this->borderTop, $this->width - $this->borderLeft - $this->borderRight);
    }
}
