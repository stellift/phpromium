<?php

declare(strict_types=1);

namespace Phpromium\Layout;

use Phpromium\Dom\Node;

abstract class Formatter
{
    public function __construct(
        protected readonly LayoutContext $context,
        protected readonly BoxLayout $boxes,
        protected readonly Node $container,
        protected readonly float $x,
        protected float $y,
        protected readonly float $width,
    ) {}

    abstract public function format(): float;

    protected function placeItem(Node $node, float $x, float $y, float $containerWidth, ?float $forcedWidth = null): PlacedItem
    {
        $display = $this->context->display;
        $start = $display->count();
        $height = $this->boxes->place($node, $x, $y, $containerWidth, $forcedWidth)->height;

        return new PlacedItem($node, $display->items[$start], $start, $display->count(), $y, $height);
    }
}
