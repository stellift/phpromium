<?php

declare(strict_types=1);

namespace Phpromium\Layout;

use Phpromium\Layout\Fragment\BoxFragment;

final class ContainingBlock
{
    public function __construct(
        public readonly float $x,
        public readonly float $y,
        public readonly float $width,
        public readonly float $height,
        private readonly ?BoxFragment $generator = null,
    ) {}

    public function areaFor(Box $box): self
    {
        $grid = $this->generator?->gridAreas;
        if ($grid === null) {
            return $this;
        }
        $area = $grid->locate($box);
        $edges = $this->generator->edges;

        return new self($this->x - $edges->borderLeft + $area->x, $this->y - $edges->borderTop + $area->y, $area->width, $area->height);
    }

    public static function paddingBox(BoxFragment $fragment, float $x, float $y): self
    {
        return new self($x + $fragment->edges->borderLeft, $y + $fragment->edges->borderTop, $fragment->visibleWidth(), $fragment->visibleHeight(), $fragment);
    }
}
