<?php

declare(strict_types=1);

namespace Phpromium\Layout\Display;

use Phpromium\Dom\Node;
use Phpromium\Paint\Style\GroupEffects;

final class PushEffectItem extends DisplayItem
{
    /**
     * @param ?array{float,float,float,float} $clipRadii
     * @param ?array{float,float,float,float,float,float} $transform
     * @param ?array{top?:float,bottom?:float,limit:float} $sticky
     */
    public function __construct(
        float $x,
        float $y,
        float $width,
        float $height,
        Node $node,
        public readonly ?array $clipRadii = null,
        public readonly float $opacity = 1.0,
        public readonly ?array $transform = null,
        public readonly bool $isFixed = false,
        public readonly ?array $sticky = null,
        public float $scrollX = 0.0,
        public float $scrollY = 0.0,
        public readonly float $contentWidth = 0.0,
        public readonly float $contentHeight = 0.0,
        public readonly ?GroupEffects $effects = null,
    ) {
        parent::__construct($x, $y, $width, $height, $node);
    }

    public function isVisible(): bool
    {
        return false;
    }

    public function contains(float $x, float $y): bool
    {
        return false;
    }
}
