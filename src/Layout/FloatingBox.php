<?php

declare(strict_types=1);

namespace Phpromium\Layout;

final class FloatingBox
{
    public function __construct(
        public readonly string $side,
        public readonly float $left,
        public readonly float $right,
        public readonly float $top,
        public readonly float $bottom,
    ) {}
}
