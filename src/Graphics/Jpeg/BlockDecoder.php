<?php

declare(strict_types=1);

namespace Phpromium\Graphics\Jpeg;

interface BlockDecoder
{
    /**
     * @param int|list<int> $block
     * @return int|list<int>
     */
    public function decode(EntropyReader $reader, Component $component, int|array $block): int|array;

    public function restart(): void;
}
