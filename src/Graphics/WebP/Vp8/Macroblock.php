<?php

declare(strict_types=1);

namespace Phpromium\Graphics\WebP\Vp8;

final class Macroblock
{
    public bool $hasCoefficients = false;

    /** @param ?list<int> $subblockModes */
    public function __construct(
        public readonly int $segment,
        public readonly bool $isSkipped,
        public readonly int $lumaMode,
        public readonly ?array $subblockModes,
        public readonly int $chromaMode,
    ) {}
}
