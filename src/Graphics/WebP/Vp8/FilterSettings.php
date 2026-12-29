<?php

declare(strict_types=1);

namespace Phpromium\Graphics\WebP\Vp8;

final class FilterSettings
{
    private const MAX_LEVEL = 63;

    /** @param list<int> $segmentLevels */
    public function __construct(
        public readonly bool $isSimple,
        public readonly int $level,
        private readonly int $sharpness,
        private readonly array $segmentLevels,
        private readonly int $referenceDelta,
        private readonly int $subblockDelta,
    ) {}

    public function levelFor(Macroblock $macroblock): int
    {
        $level = $this->segmentLevels[$macroblock->segment] + $this->referenceDelta;
        if ($macroblock->subblockModes !== null) {
            $level += $this->subblockDelta;
        }

        return max(0, min(self::MAX_LEVEL, $level));
    }

    public function interiorLimit(int $level): int
    {
        if ($this->sharpness > 0) {
            $level = min($level >> ($this->sharpness > 4 ? 2 : 1), 9 - $this->sharpness);
        }

        return max(1, $level);
    }
}
