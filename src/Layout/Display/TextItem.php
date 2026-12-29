<?php

declare(strict_types=1);

namespace Phpromium\Layout\Display;

use Phpromium\Dom\Node;
use Phpromium\Graphics\Font;

final class TextItem extends DisplayItem
{
    /** @param array{int,int,int,float} $color */
    public function __construct(
        float $x,
        float $y,
        float $width,
        float $height,
        Node $node,
        public readonly string $text,
        public readonly Font $font,
        public readonly float $size,
        public readonly array $color,
        public float $baseline,
        public readonly TextDecoration $decoration = TextDecoration::None,
        public readonly float $letterSpacing = 0.0,
    ) {
        parent::__construct($x, $y, $width, $height, $node);
    }

    public function moveBy(float $dx, float $dy): void
    {
        parent::moveBy($dx, $dy);
        $this->baseline += $dy;
    }
}
