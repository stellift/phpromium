<?php

declare(strict_types=1);

namespace Phpromium\Layout;

use Phpromium\Dom\Node;
use Phpromium\Layout\Display\DisplayItem;

final class LayoutEngine
{
    /** @var list<DisplayItem> */
    public array $items = [];
    public float $height = 0;
    /** @var array<string,float> */
    public array $anchors = [];

    /** @param array<string,array> $images */
    public function __construct(private readonly array $images, private readonly float $width) {}

    public function run(Node $root): void
    {
        $context = new LayoutContext($this->images, $this->width);
        $this->height = (new BoxLayout($context))->place($root, 0, 0, $this->width)->height;
        $this->items = $context->display->items;
        $this->anchors = $context->anchors;
        foreach ($this->items as $item) {
            $this->height = max($this->height, $item->y + $item->height);
        }
    }
}
