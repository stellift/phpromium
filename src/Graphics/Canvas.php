<?php

declare(strict_types=1);

namespace Phpromium\Graphics;

final class Canvas
{
    private const BYTES_PER_PIXEL = 4;
    private const SPACE = 32;
    private const NO_BREAK_SPACE = 160;
    private const WHITE = "\xff\xff\xff";
    private const MAX_IMAGE_WIDTH = 4000;
    private const MAX_IMAGE_HEIGHT = 8000;
    private const MAX_SCALED_IMAGES = 200;

    /** @var list<string> */
    public array $rows;
    public int $clipTop = 0;
    /** @var array<string,list<string>> */
    private array $scaledImages = [];

    public function __construct(public readonly int $width, public readonly int $height)
    {
        $this->rows = array_fill(0, $height, str_repeat("\xff", $width * self::BYTES_PER_PIXEL));
    }

    /** @param array{int,int,int,int|float} $color */
    public function fillRect(float $x, float $y, float $width, float $height, array $color): void
    {
        $left = (int) max(0, round($x));
        $top = (int) max($this->clipTop, round($y));
        $right = (int) min($this->width, round($x + $width));
        $bottom = (int) min($this->height, round($y + $height));
        if ($right <= $left || $bottom <= $top || $color[3] <= 0) {
            return;
        }
        if ($color[3] >= 1) {
            $this->fillOpaque($left, $top, $right, $bottom, $color);
        } else {
            $this->fillBlended($left, $top, $right, $bottom, $color);
        }
    }

    private function fillOpaque(int $left, int $top, int $right, int $bottom, array $color): void
    {
        [$red, $green, $blue] = $color;
        $pixels = str_repeat(chr($blue) . chr($green) . chr($red) . "\0", $right - $left);
        $isFullRow = $right - $left === $this->width;
        for ($y = $top; $y < $bottom; $y++) {
            $this->rows[$y] = $isFullRow
                ? $pixels
                : substr_replace($this->rows[$y], $pixels, $left * self::BYTES_PER_PIXEL, strlen($pixels));
        }
    }

    private function fillBlended(int $left, int $top, int $right, int $bottom, array $color): void
    {
        [$red, $green, $blue, $alpha] = $color;
        $blues = self::blendTable($blue, $alpha);
        $greens = self::blendTable($green, $alpha);
        $reds = self::blendTable($red, $alpha);
        $start = $left * self::BYTES_PER_PIXEL;
        $end = $right * self::BYTES_PER_PIXEL;
        for ($y = $top; $y < $bottom; $y++) {
            $row = $this->rows[$y];
            for ($offset = $start; $offset < $end; $offset += self::BYTES_PER_PIXEL) {
                $row[$offset] = $blues[ord($row[$offset])];
                $row[$offset + 1] = $greens[ord($row[$offset + 1])];
                $row[$offset + 2] = $reds[ord($row[$offset + 2])];
            }
            $this->rows[$y] = $row;
        }
    }

    /** @return list<string> */
    private static function blendTable(int $component, float $alpha): array
    {
        $table = [];
        for ($background = 0; $background < 256; $background++) {
            $table[] = chr((int) ($background + ($component - $background) * $alpha));
        }

        return $table;
    }

    /** @param array{int,int,int,int|float} $color */
    public function drawText(float $x, float $baseline, string $text, Font $font, float $size, array $color): void
    {
        $baselineRow = (int) round($baseline);
        foreach (Font::chars($text) as $codepoint) {
            if ($codepoint > self::SPACE && $codepoint !== self::NO_BREAK_SPACE) {
                [$left, $top, $coverage] = $font->glyph($codepoint, $size);
                $this->drawGlyph($left + (int) round($x), $top + $baselineRow, $coverage, $color);
            }
            $x += $font->advance($codepoint, $size);
        }
    }

    /** @param array<int,array<int,int>> $coverageRows */
    private function drawGlyph(int $left, int $top, array $coverageRows, array $color): void
    {
        [$red, $green, $blue, $alpha] = $color;
        $canvasWidth = $this->width;
        foreach ($coverageRows as $glyphY => $coverageRow) {
            $y = $top + $glyphY;
            if ($y < $this->clipTop || $y >= $this->height) {
                continue;
            }
            $row = &$this->rows[$y];
            foreach ($coverageRow as $glyphX => $coverage) {
                $x = $left + $glyphX;
                if ($x < 0 || $x >= $canvasWidth) {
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

    /** @param array{w:int,h:int,rows:list<string>,alpha:bool} $image */
    public function drawImage(float $x, float $y, float $width, float $height, array $image, string $key): void
    {
        $left = (int) round($x);
        $top = (int) round($y);
        $width = (int) min(self::MAX_IMAGE_WIDTH, round($width));
        $height = (int) min(self::MAX_IMAGE_HEIGHT, round($height));
        if ($width < 1 || $height < 1 || !$this->isVisible($left, $top, $width, $height)) {
            return;
        }
        $backdrop = $image['alpha'] ? $this->colorAt(max(0, $left), max($this->clipTop, $top)) : self::WHITE;
        $scaledRows = $this->scaledImage($image, $width, $height, $backdrop, $key);
        $visibleLeft = max(0, $left);
        $sourceOffset = ($visibleLeft - $left) * self::BYTES_PER_PIXEL;
        $targetOffset = $visibleLeft * self::BYTES_PER_PIXEL;
        $length = (min($this->width, $left + $width) - $visibleLeft) * self::BYTES_PER_PIXEL;
        $bottom = min($this->height, $top + $height);
        for ($row = max($this->clipTop, $top); $row < $bottom; $row++) {
            $pixels = substr($scaledRows[$row - $top], $sourceOffset, $length);
            $this->rows[$row] = substr_replace($this->rows[$row], $pixels, $targetOffset, $length);
        }
    }

    private function isVisible(int $left, int $top, int $width, int $height): bool
    {
        return $top < $this->height && $top + $height > $this->clipTop && $left < $this->width && $left + $width > 0;
    }

    private function colorAt(int $x, int $y): string
    {
        return substr($this->rows[$y], $x * self::BYTES_PER_PIXEL, 3);
    }

    /** @return list<string> */
    private function scaledImage(array $image, int $width, int $height, string $backdrop, string $key): array
    {
        $cacheKey = "$key:$width:$height:" . bin2hex($backdrop);
        if (!isset($this->scaledImages[$cacheKey])) {
            if (count($this->scaledImages) > self::MAX_SCALED_IMAGES) {
                $this->scaledImages = [];
            }
            $this->scaledImages[$cacheKey] = ImageScaler::scale($image, $width, $height, $backdrop);
        }

        return $this->scaledImages[$cacheKey];
    }
}
