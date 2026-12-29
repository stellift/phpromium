<?php

declare(strict_types=1);

namespace Phpromium\Graphics\Hinting;

final class BlueZone
{
    public function __construct(
        public readonly int $flat,
        public readonly int $round,
        public readonly bool $isTop,
        public readonly bool $isLowercaseHeight,
    ) {}
}
