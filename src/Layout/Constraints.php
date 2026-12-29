<?php

declare(strict_types=1);

namespace Phpromium\Layout;

use Phpromium\Layout\Grid\Subgrid;

final class Constraints
{
    public function __construct(
        public readonly float $containerWidth,
        public readonly ?float $containerHeight = null,
        public readonly ?float $width = null,
        public readonly ?float $height = null,
        public readonly bool $shrinks = false,
        public readonly bool $ignoresHeight = false,
        public readonly ?Subgrid $subgrid = null,
        public readonly bool $hasIndefiniteHeight = false,
    ) {}

    public function hasSameWidths(self $other): bool
    {
        return $this->containerWidth === $other->containerWidth && $this->width === $other->width && $this->shrinks === $other->shrinks
            && $this->ignoresHeight === $other->ignoresHeight && $this->subgrid == $other->subgrid;
    }
}
