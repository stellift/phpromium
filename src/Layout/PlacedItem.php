<?php

declare(strict_types=1);

namespace Phpromium\Layout;

use Phpromium\Dom\Node;
use Phpromium\Layout\Display\DisplayItem;

final class PlacedItem
{
    public function __construct(
        public readonly Node $node,
        public readonly DisplayItem $background,
        public readonly int $start,
        public readonly int $end,
        public readonly float $top,
        public float $height,
    ) {}
}
