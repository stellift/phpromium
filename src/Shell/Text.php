<?php

declare(strict_types=1);

namespace Phpromium\Shell;

use Phpromium\Graphics\Canvas;
use Phpromium\Graphics\Font;
use Phpromium\Graphics\PixelBounds;

final class Text
{
    public const SIZE = 13;
    public const SMALL = 11;
    private const CENTRE = 0.35;
    private const LEAST_DROP = 5;
    private const ELLIPSIS = '…';
    private const MAX_CACHED = 500;

    /** @var array<string,string> */
    private static array $shortened = [];

    /**
     * @param array{int,int,int,float} $color
     * @return float the x after the text
     */
    public static function draw(Canvas $canvas, int $x, PixelBounds $line, string $text, array $color, float $maxWidth, float $size = self::SIZE, ?Font $font = null): float
    {
        $font ??= Typeface::text();
        $text = self::shorten($text, $font, $size, $maxWidth);
        $baseline = self::baseline($line, $size);
        $color[3] > 0 && $canvas->drawText($x, $baseline, $text, $font, $size, $color);

        return $x + $font->width($text, $size);
    }

    public static function baseline(PixelBounds $line, float $size): int
    {
        return intdiv($line->top + $line->bottom, 2) + max(self::LEAST_DROP, (int) round($size * self::CENTRE));
    }

    public static function shorten(string $text, Font $font, float $size, float $maxWidth): string
    {
        $text = preg_match('//u', $text) === 1 ? (string) preg_replace('/\s+/u', ' ', $text) : '';
        if ($font->width($text, $size) <= $maxWidth) {
            return $text;
        }
        $key = "$font->id:$size:" . (int) $maxWidth . ":$text";
        if (isset(self::$shortened[$key])) {
            return self::$shortened[$key];
        }
        $available = $maxWidth - $font->width(self::ELLIPSIS, $size);
        $fitting = '';
        foreach (preg_split('/(?=\X)/u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $character) {
            $available -= $font->width($character, $size);
            if ($available < 0) {
                break;
            }
            $fitting .= $character;
        }
        if (count(self::$shortened) >= self::MAX_CACHED) {
            self::$shortened = [];
        }

        return self::$shortened[$key] = $fitting === '' ? '' : rtrim($fitting) . self::ELLIPSIS;
    }
}
