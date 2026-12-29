<?php

declare(strict_types=1);

namespace Phpromium\Layout;

use Phpromium\Css\Length;
use Phpromium\Graphics\Font;
use Phpromium\Paint\Style\StyleColor;

final class TextStyle
{
    private const FALLBACK_COLOR = [0, 0, 0, 1.0];
    private const NORMAL_LINE_SPACING = 1.03;
    private const FALLBACK_LINE_HEIGHT = 1.2;

    /** @param array<string,mixed> $style */
    public static function lineHeight(array $style, Font $font): float
    {
        $value = $style['line-height'];
        $size = $style['font-size'];

        return match (true) {
            $value === 'normal' => ($font->ascent + $font->descent) * $size * self::NORMAL_LINE_SPACING,
            is_numeric($value) => $value * $size,
            default => Length::resolve($value, $size, $size) ?? $size * self::FALLBACK_LINE_HEIGHT,
        };
    }

    /** @param array<string,mixed> $style */
    public static function ascent(array $style, Font $font, float $lineHeight): float
    {
        return ($lineHeight + ($font->ascent - $font->descent) * $style['font-size']) / 2;
    }

    /** @param array<string,mixed> $style */
    public static function transform(string $text, array $style): string
    {
        return match ($style['text-transform']) {
            'uppercase' => strtoupper($text),
            'lowercase' => strtolower($text),
            'capitalize' => ucwords($text),
            default => $text,
        };
    }

    /**
     * @param array<string,mixed> $style
     * @return array{int,int,int,float}
     */
    public static function color(array $style): array
    {
        return StyleColor::parse($style['-webkit-text-fill-color'] ?? 'currentcolor', $style['color']) ?? self::FALLBACK_COLOR;
    }
}
