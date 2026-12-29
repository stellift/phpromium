<?php

declare(strict_types=1);

namespace Phpromium\Layout;

final class PlacedBox
{
    public function __construct(
        public readonly float $height,
        public readonly float $outerWidth,
    ) {}
}
