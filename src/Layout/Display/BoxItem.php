<?php

declare(strict_types=1);

namespace Phpromium\Layout\Display;

use Phpromium\Dom\Node;
use Phpromium\Paint\Style\BoxDecoration;

final class BoxItem extends RectangleItem
{
    public ?BoxSlice $slice = null;

    /** @param ?array{int,int,int,float} $color */
    public function __construct(float $x, float $y, float $width, float $height, ?array $color, Node $node, public readonly BoxDecoration $decoration)
    {
        parent::__construct($x, $y, $width, $height, $color, $node);
    }

    public function isVisible(): bool
    {
        return $this->color !== null || $this->decoration->layers !== [] || $this->decoration->shadows !== [];
    }

    public function reach(): float
    {
        $reach = 0.0;
        foreach ($this->decoration->shadows as $shadow) {
            $reach = max($reach, $shadow->reach);
        }

        return $reach;
    }
}
