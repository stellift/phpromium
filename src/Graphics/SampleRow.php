<?php

declare(strict_types=1);

namespace Phpromium\Graphics;

final class SampleRow
{
    /** @param array<int,int> $samples */
    public function __construct(public readonly array $samples, public readonly int $offset, public readonly int $shift) {}

    /** @param array<int,int> $samples */
    public static function create(array $samples, int $offset, int $sampling, int $maxSampling, int $width): self
    {
        $ratio = intdiv($maxSampling, $sampling);
        if ($maxSampling % $sampling === 0 && $ratio !== 3) {
            return new self($samples, $offset, $ratio >> 1);
        }
        $stretched = [];
        for ($x = 0; $x < $width; $x++) {
            $stretched[] = $samples[$offset + intdiv($x * $sampling, $maxSampling)];
        }

        return new self($stretched, 0, 0);
    }

    public function at(int $x): int
    {
        return $this->samples[$this->offset + ($x >> $this->shift)];
    }
}
