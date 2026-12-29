<?php

declare(strict_types=1);

namespace Phpromium\Graphics\Emoji;

interface PaintSource
{
    /** @return array{float,float,float,float} red, green, blue and alpha of a point in font units */
    public function colorAt(float $x, float $y): array;
}
