<?php

declare(strict_types=1);

namespace Phpromium\Graphics;

final class TextRenderer
{
    private const BYTES_PER_PIXEL = 4;
    private const SPACE = 32;
    private const NO_BREAK_SPACE = 160;
    private const FRACTION_STEPS = 8;
    private const MAX_CACHED_RUNS = 6000;

    /** @var array<string,array{int,int,list<string>}> */
    private static array $runs = [];

    /** @param array{int,int,int,int|float} $color */
    public static function draw(Canvas $canvas, float $x, int $baseline, string $text, Font $font, float $size, array $color, float $spacing): void
    {
        $clip = $canvas->clip;
        $ascent = (int) ceil($size * 1.3);
        if ($baseline + $size < $clip->top || $baseline - $ascent >= $clip->bottom || $x >= $clip->right || $color[3] <= 0) {
            return;
        }
        $column = (int) floor($x);
        $fraction = (int) (($x - $column) * self::FRACTION_STEPS);
        $background = $column >= $clip->left && $column < $clip->right && $baseline >= $clip->top && $baseline < $clip->bottom
            ? substr($canvas->rows[$baseline], $column * self::BYTES_PER_PIXEL, self::BYTES_PER_PIXEL)
            : '';
        $key = $fraction . $background . implode(',', $color) . "$font->id:$size:$spacing:$text";
        $run = self::$runs[$key] ?? null;
        if ($run !== null && self::blit($canvas, $column, $baseline, $background, $run)) {
            return;
        }
        $glyphs = self::placeGlyphs($text, $font, $size, $fraction / self::FRACTION_STEPS, $spacing);
        if ($glyphs === []) {
            return;
        }
        if ($background !== '' && $run === null) {
            if (count(self::$runs) >= self::MAX_CACHED_RUNS) {
                self::$runs = [];
            }
            $run = self::$runs[$key] = self::renderRun($glyphs, $background, $color);
            if (self::blit($canvas, $column, $baseline, $background, $run)) {
                return;
            }
        }
        foreach ($glyphs as [$left, $top, $coverage]) {
            self::drawGlyph($canvas->rows, $clip, $column + $left, $baseline + $top, $coverage, $color);
        }
    }

    /** @return list<array{int,int,array<int,array<int,int>>}> */
    private static function placeGlyphs(string $text, Font $font, float $size, float $x, float $spacing): array
    {
        $glyphs = [];
        foreach (Font::chars($text) as $codepoint) {
            if ($codepoint > self::SPACE && $codepoint !== self::NO_BREAK_SPACE) {
                [$left, $top, $coverage] = $font->glyph($codepoint, $size);
                if ($coverage !== []) {
                    $glyphs[] = [$left + (int) round($x), $top, $coverage];
                }
            }
            $x += $font->advance($codepoint, $size) + $spacing;
        }

        return $glyphs;
    }

    /**
     * @param list<array{int,int,array<int,array<int,int>>}> $glyphs
     * @param array{int,int,int,int|float} $color
     * @return array{int,int,list<string>}
     */
    private static function renderRun(array $glyphs, string $background, array $color): array
    {
        $left = $top = PHP_INT_MAX;
        $right = $bottom = PHP_INT_MIN;
        foreach ($glyphs as [$glyphLeft, $glyphTop, $coverage]) {
            $left = min($left, $glyphLeft);
            $top = min($top, $glyphTop + array_key_first($coverage));
            $bottom = max($bottom, $glyphTop + array_key_last($coverage) + 1);
            foreach ($coverage as $row) {
                $right = max($right, $glyphLeft + array_key_last($row) + 1);
            }
        }
        $rows = array_fill(0, $bottom - $top, str_repeat($background, $right - $left));
        $bounds = new PixelBounds(0, 0, $right - $left, $bottom - $top);
        foreach ($glyphs as [$glyphLeft, $glyphTop, $coverage]) {
            self::drawGlyph($rows, $bounds, $glyphLeft - $left, $glyphTop - $top, $coverage, $color);
        }

        return [$left, $top, $rows];
    }

    /** @param array{int,int,list<string>} $run */
    private static function blit(Canvas $canvas, int $column, int $baseline, string $background, array $run): bool
    {
        [$left, $top, $rows] = $run;
        $clip = $canvas->clip;
        $left += $column;
        $top += $baseline;
        $length = strlen($rows[0]);
        $right = $left + ($length >> 2);
        if ($left < $clip->left || $right > $clip->right) {
            return false;
        }
        $offset = $left * self::BYTES_PER_PIXEL;
        $first = max($top, $clip->top);
        $last = min($top + count($rows), $clip->bottom);
        $empty = str_repeat($background, $length >> 2);
        for ($y = $first; $y < $last; $y++) {
            if (substr_compare($canvas->rows[$y], $empty, $offset, $length) !== 0) {
                return false;
            }
        }
        for ($y = $first; $y < $last; $y++) {
            $canvas->rows[$y] = substr_replace($canvas->rows[$y], $rows[$y - $top], $offset, $length);
        }

        return true;
    }

    /**
     * @param array<int,string> $rows
     * @param array<int,array<int,int>> $coverageRows
     * @param array{int,int,int,int|float} $color
     */
    private static function drawGlyph(array &$rows, PixelBounds $bounds, int $left, int $top, array $coverageRows, array $color): void
    {
        [$red, $green, $blue, $alpha] = $color;
        $minX = $bounds->left;
        $maxX = $bounds->right;
        $minY = $bounds->top;
        $maxY = $bounds->bottom;
        foreach ($coverageRows as $glyphY => $coverageRow) {
            $y = $top + $glyphY;
            if ($y < $minY || $y >= $maxY) {
                continue;
            }
            $row = &$rows[$y];
            foreach ($coverageRow as $glyphX => $coverage) {
                $x = $left + $glyphX;
                if ($x < $minX || $x >= $maxX) {
                    continue;
                }
                if ($alpha < 1) {
                    $coverage = (int) ($coverage * $alpha);
                }
                $offset = $x * self::BYTES_PER_PIXEL;
                $background = ord($row[$offset]);
                $row[$offset] = chr($background + (($blue - $background) * $coverage >> 8));
                $background = ord($row[$offset + 1]);
                $row[$offset + 1] = chr($background + (($green - $background) * $coverage >> 8));
                $background = ord($row[$offset + 2]);
                $row[$offset + 2] = chr($background + (($red - $background) * $coverage >> 8));
            }
            unset($row);
        }
    }
}
