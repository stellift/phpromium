<?php

declare(strict_types=1);

namespace Phpromium\Graphics\Jpeg;

interface InverseDct
{
    public function size(): int;

    /**
     * @param list<int> $quantization
     * @return list<float>
     */
    public function scaleQuantization(array $quantization): array;

    /**
     * @param list<int> $block
     * @param list<float> $quantization
     * @param array<int,int> $plane
     */
    public function transform(array $block, array $quantization, array &$plane, int $offset, int $stride): void;
}
