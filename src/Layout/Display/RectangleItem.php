<?php

declare(strict_types=1);

namespace Phpromium\Layout\Display;

use Phpromium\Dom\Node;

final class RectangleItem extends DisplayItem
{
    /** @param ?array{int,int,int,float} $color */
    public function __construct(float $x, float $y, float $width, float $height, public readonly ?array $color, Node $node)
    {
        parent::__construct($x, $y, $width, $height, $node);
    }

    public function isVisible(): bool
    {
        return $this->color !== null;
    }
}
