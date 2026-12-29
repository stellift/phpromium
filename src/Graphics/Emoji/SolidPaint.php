<?php

declare(strict_types=1);

namespace Phpromium\Graphics\Emoji;

final class SolidPaint implements PaintSource
{
    /** @param array{float,float,float,float} $color */
    public function __construct(private readonly array $color) {}

    public function colorAt(float $x, float $y): array
    {
        return $this->color;
    }
}
