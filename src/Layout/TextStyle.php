<?php

declare(strict_types=1);

namespace Phpromium\Layout;

use Phpromium\Css\Length;
use Phpromium\Graphics\Font;
use Phpromium\Paint\Style\StyleColor;

final class TextStyle
{
    private const FALLBACK_COLOR = [0, 0, 0, 1.0];
    private const UNITS_PER_PIXEL = 64;
    private const FLOAT_ERROR = 1e-3;
    private const FALLBACK_LINE_HEIGHT = 1.2;

    /** @param array<string,mixed> $style */
    public static function lineHeight(array $style, Font $font): float
    {
        $value = $style['line-height'];
        $size = $style['font-size'];

        return match (true) {
            $value === 'normal' => round($font->ascent * $size) + round($font->descent * $size) + round($font->lineGap * $size),
            is_numeric($value) => floor($value * round($size * self::UNITS_PER_PIXEL) + self::FLOAT_ERROR) / self::UNITS_PER_PIXEL,
            default => round((Length::resolve($value, $size, $size) ?? $size * self::FALLBACK_LINE_HEIGHT) * self::UNITS_PER_PIXEL) / self::UNITS_PER_PIXEL,
        };
    }

    /** @param array<string,mixed> $style */
    public static function ascent(array $style, Font $font, float $lineHeight): float
    {
        $ascent = round($font->ascent * $style['font-size']);
        $descent = round($font->descent * $style['font-size']);

        return $ascent + floor(($lineHeight - $ascent - $descent) / 2);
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

    /**
     * @param array<string,mixed> $style
     * @return array{int,int,int,float}
     */
    public static function caretColor(array $style): array
    {
        return StyleColor::parse($style['caret-color'] ?? 'currentcolor', $style['color']) ?? StyleColor::parse('currentcolor', $style['color']);
    }
}
