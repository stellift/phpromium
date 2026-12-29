<?php

declare(strict_types=1);

namespace Phpromium\Layout\Display;

use Phpromium\Dom\Node;

abstract class DisplayItem
{
    public function __construct(
        public float $x,
        public float $y,
        public float $width,
        public float $height,
        public readonly Node $node,
    ) {}

    public function moveBy(float $dx, float $dy): void
    {
        $this->x += $dx;
        $this->y += $dy;
    }

    public function isVisible(): bool
    {
        return true;
    }

    public function reach(): float
    {
        return 0.0;
    }

    public function contains(float $x, float $y): bool
    {
        return $x >= $this->x && $x < $this->x + $this->width && $y >= $this->y && $y < $this->y + $this->height;
    }
}
