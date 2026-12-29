<?php

declare(strict_types=1);

namespace Phpromium\Svg\Text;

use Phpromium\Graphics\Font;

final class Baseline
{
    private const HANGING_SHARE = 0.8;

    public static function offset(string $baseline, Font $font, float $size): float
    {
        $ascent = round($font->ascent * $size);
        $descent = round($font->descent * $size);

        return match ($baseline) {
            'middle' => $font->xHeight * $size / 2,
            'central' => ($ascent - $descent) / 2,
            'hanging' => $ascent * self::HANGING_SHARE,
            'mathematical' => $ascent / 2,
            'text-before-edge', 'before-edge' => $ascent,
            'text-after-edge', 'after-edge', 'ideographic' => -$descent,
            default => 0.0,
        };
    }

    public static function shift(string $shift, Font $font, float $size): float
    {
        $height = round($font->ascent * $size) + round($font->descent * $size);

        return match ($shift) {
            '', 'baseline' => 0.0,
            'sub' => -$height / 2,
            'super' => $height / 2,
            default => TextStyleResolver::length($shift, $size, $size),
        };
    }
}
