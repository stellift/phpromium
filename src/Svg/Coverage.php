<?php

declare(strict_types=1);

namespace Phpromium\Svg;

interface Coverage
{
    /** @return list<string> */
    public function render(int $left, int $top, int $width, int $height): array;
}
