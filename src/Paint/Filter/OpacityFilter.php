<?php

declare(strict_types=1);

namespace Phpromium\Paint\Filter;

use Phpromium\Graphics\LayerPixels;

final class OpacityFilter implements LayerFilter
{
    public function __construct(private readonly float $opacity) {}

    public function reach(): float
    {
        return 0.0;
    }

    public function apply(LayerPixels $pixels, float $scale): LayerPixels
    {
        $faded = '';
        for ($value = 0; $value < 256; $value++) {
            $faded .= chr((int) round($value * $this->opacity));
        }
        $values = implode('', array_map(chr(...), range(0, 255)));

        return new LayerPixels($pixels->width, $pixels->height, array_map(static fn(string $row) => strtr($row, $values, $faded), $pixels->rows));
    }
}
