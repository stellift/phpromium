<?php

declare(strict_types=1);

namespace Phpromium\Graphics\Jpeg;

final class DcFirstDecoder implements BlockDecoder
{
    public function __construct(private readonly int $shift) {}

    public function restart(): void {}

    public function decode(EntropyReader $reader, Component $component, int|array $block): int
    {
        $component->predictor += $reader->readSigned($reader->decode($component->dcTable));

        return $component->predictor << $this->shift;
    }
}
