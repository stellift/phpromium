<?php

declare(strict_types=1);

namespace Phpromium\Layout;

final class BoxEdges
{
    public readonly float $top;
    public readonly float $right;
    public readonly float $bottom;
    public readonly float $left;
    public readonly float $horizontal;
    public readonly float $vertical;

    public function __construct(
        public readonly float $borderTop,
        public readonly float $borderRight,
        public readonly float $borderBottom,
        public readonly float $borderLeft,
        public readonly float $paddingTop,
        public readonly float $paddingRight,
        public readonly float $paddingBottom,
        public readonly float $paddingLeft,
    ) {
        $this->top = $borderTop + $paddingTop;
        $this->right = $borderRight + $paddingRight;
        $this->bottom = $borderBottom + $paddingBottom;
        $this->left = $borderLeft + $paddingLeft;
        $this->horizontal = $this->left + $this->right;
        $this->vertical = $this->top + $this->bottom;
    }

    public function withBorderTop(float $borderTop): self
    {
        return new self($borderTop, $this->borderRight, $this->borderBottom, $this->borderLeft, $this->paddingTop, $this->paddingRight, $this->paddingBottom, $this->paddingLeft);
    }

    public static function none(): self
    {
        static $none = new self(0, 0, 0, 0, 0, 0, 0, 0);

        return $none;
    }
}
