<?php

declare(strict_types=1);

namespace Phpromium\Layout\Columns;

final class FlowPiece
{
    public function __construct(
        public float $start,
        public float $end,
        public bool $isDivisible = false,
        public bool $isForced = false,
        public bool $isAttached = false,
        public float $margin = 0.0,
        public bool $allowsBreakAfter = false,
    ) {}
}
