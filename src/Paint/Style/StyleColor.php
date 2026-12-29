<?php

declare(strict_types=1);

namespace Phpromium\Paint\Style;

use Phpromium\Css\Color;

final class StyleColor
{
    private const TRANSPARENT = [0, 0, 0, 0.0];
    private const BLACK = [0, 0, 0, 1.0];

    /** @return ?array{int,int,int,float} */
    public static function parse(string $value, string $currentColor): ?array
    {
        return match (strtolower($value)) {
            'transparent' => self::TRANSPARENT,
            'currentcolor' => strtolower($currentColor) === 'transparent' ? self::TRANSPARENT : Color::parse($currentColor) ?? self::BLACK,
            default => Color::parse($value),
        };
    }
}
