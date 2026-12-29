<?php

declare(strict_types=1);

namespace Phpromium\Paint\Filter;

use Phpromium\Graphics\LayerPixels;

final class ColorFilter implements LayerFilter
{
    /** @param array{list<float>,list<float>,list<float>} $matrix weights of red, green, blue and alpha for each color */
    private function __construct(private readonly array $matrix) {}

    public static function linear(float $slope, float $intercept): self
    {
        return new self([[$slope, 0.0, 0.0, $intercept], [0.0, $slope, 0.0, $intercept], [0.0, 0.0, $slope, $intercept]]);
    }

    public static function saturation(float $amount): self
    {
        return self::rotation($amount, 0.0);
    }

    public static function sepia(float $amount): self
    {
        $rest = 1 - $amount;

        return new self([
            [0.393 + 0.607 * $rest, 0.769 * $amount, 0.189 * $amount, 0.0],
            [0.349 * $amount, 0.686 + 0.314 * $rest, 0.168 * $amount, 0.0],
            [0.272 * $amount, 0.534 * $amount, 0.131 + 0.869 * $rest, 0.0],
        ]);
    }

    public static function hueRotation(float $radians): self
    {
        return self::rotation(cos($radians), sin($radians));
    }

    private static function rotation(float $cosine, float $sine): self
    {
        return new self([
            [0.213 + 0.787 * $cosine - 0.213 * $sine, 0.715 - 0.715 * $cosine - 0.715 * $sine, 0.072 - 0.072 * $cosine + 0.928 * $sine, 0.0],
            [0.213 - 0.213 * $cosine + 0.143 * $sine, 0.715 + 0.285 * $cosine + 0.140 * $sine, 0.072 - 0.072 * $cosine - 0.283 * $sine, 0.0],
            [0.213 - 0.213 * $cosine - 0.787 * $sine, 0.715 - 0.715 * $cosine + 0.715 * $sine, 0.072 + 0.928 * $cosine + 0.072 * $sine, 0.0],
        ]);
    }

    public function reach(): float
    {
        return 0.0;
    }

    public function apply(LayerPixels $pixels, float $scale): LayerPixels
    {
        $converted = [];
        $previous = $result = '';
        $rows = [];
        foreach ($pixels->rows as $row) {
            if ($row !== $previous) {
                $previous = $row;
                $result = $this->convertRow($row, $converted);
            }
            $rows[] = $result;
        }

        return new LayerPixels($pixels->width, $pixels->height, $rows);
    }

    /** @param array<int,int> $converted */
    private function convertRow(string $row, array &$converted): string
    {
        $pixels = [];
        foreach (unpack('V*', $row) as $pixel) {
            $pixels[] = $converted[$pixel] ??= $this->convert($pixel);
        }

        return pack('V*', ...$pixels);
    }

    private function convert(int $pixel): int
    {
        $alpha = $pixel >> 24;
        $red = $pixel >> 16 & 0xff;
        $green = $pixel >> 8 & 0xff;
        $blue = $pixel & 0xff;
        $converted = $alpha;
        foreach ($this->matrix as [$fromRed, $fromGreen, $fromBlue, $fromAlpha]) {
            $value = (int) round($red * $fromRed + $green * $fromGreen + $blue * $fromBlue + $alpha * $fromAlpha);
            $converted = $converted << 8 | max(0, min($alpha, $value));
        }

        return $converted;
    }
}
