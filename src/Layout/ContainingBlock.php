<?php

declare(strict_types=1);

namespace Phpromium\Layout;

final class ContainingBlock
{
    public function __construct(
        public readonly float $x,
        public readonly float $y,
        public readonly float $width,
    ) {}
}
