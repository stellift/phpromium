<?php

declare(strict_types=1);

namespace Phpromium\Graphics\Jpeg;

final class DcRefinementDecoder implements BlockDecoder
{
    public function __construct(private readonly int $shift) {}

    public function restart(): void {}

    public function decode(EntropyReader $reader, Component $component, int|array $block): int|array
    {
        $bit = $reader->read(1) << $this->shift;
        if (is_int($block)) {
            return $block | $bit;
        }
        $block[0] |= $bit;

        return $block;
    }
}
