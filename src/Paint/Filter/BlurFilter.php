<?php

declare(strict_types=1);

namespace Phpromium\Paint\Filter;

use Phpromium\Graphics\GaussianBlur;
use Phpromium\Graphics\LayerPixels;

final class BlurFilter implements LayerFilter
{
    public const REACH = 3.0;

    public function __construct(private readonly float $deviation) {}

    public function reach(): float
    {
        return $this->deviation * self::REACH;
    }

    public function apply(LayerPixels $pixels, float $scale): LayerPixels
    {
        return GaussianBlur::apply($pixels, $this->deviation * $scale);
    }
}
