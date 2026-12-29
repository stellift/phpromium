<?php

declare(strict_types=1);

namespace Phpromium\Layout\Display;

use Phpromium\Dom\Node;

final class ImageItem extends DisplayItem
{
    public function __construct(float $x, float $y, float $width, float $height, Node $node, public readonly string $source)
    {
        parent::__construct($x, $y, $width, $height, $node);
    }
}
