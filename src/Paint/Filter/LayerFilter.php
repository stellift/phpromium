<?php

declare(strict_types=1);

namespace Phpromium\Paint\Filter;

use Phpromium\Graphics\LayerPixels;

interface LayerFilter
{
    public function reach(): float;

    public function apply(LayerPixels $pixels, float $scale): LayerPixels;
}
