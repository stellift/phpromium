<?php

declare(strict_types=1);

namespace Phpromium\Svg;

final class StrokeStyle
{
    /** @param list<float> $dashes */
    public function __construct(
        public readonly float $width,
        public readonly string $cap,
        public readonly string $join,
        public readonly float $miterLimit,
        public readonly array $dashes,
        public readonly float $dashOffset,
    ) {}
}
