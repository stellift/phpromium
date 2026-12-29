<?php

declare(strict_types=1);

namespace Phpromium\Svg;

final class SolidPaint implements Paint
{
    /** @param array{int,int,int,float} $color */
    public function __construct(private readonly array $color) {}

    public function uniformColor(): array
    {
        return $this->color;
    }

    public function colorAt(float $x, float $y): array
    {
        return $this->color;
    }
}
