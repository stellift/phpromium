<?php

declare(strict_types=1);

namespace Phpromium\Graphics\Gradient;

final class ColorStop
{
    /** @param array{int,int,int,float} $color */
    public function __construct(public readonly float $position, public readonly array $color) {}
}
