<?php

declare(strict_types=1);

namespace Phpromium\Graphics\WebP\Vp8;

final class Plane
{
    private const LEFT_BORDER = 129;
    private const TOP_BORDER = 127;

    /** @var array<int,int> */
    public array $samples;
    public readonly int $stride;

    public function __construct(int $width, int $height)
    {
        $this->stride = $width + 1;
        $this->samples = array_fill(0, $this->stride * ($height + 1), self::LEFT_BORDER);
        for ($x = 0; $x < $this->stride; $x++) {
            $this->samples[$x] = self::TOP_BORDER;
        }
    }

    public function offset(int $x, int $y): int
    {
        return ($y + 1) * $this->stride + $x + 1;
    }
}
