<?php

declare(strict_types=1);

namespace Phpromium\Svg;

interface Paint
{
    /** @return ?array{int,int,int,float} */
    public function uniformColor(): ?array;

    /** @return array{int,int,int,float} */
    public function colorAt(float $x, float $y): array;
}
