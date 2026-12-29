<?php

declare(strict_types=1);

namespace Phpromium\Graphics\WebP\Lossless;

final class PredictorTransform implements Transform
{
    private const OPAQUE_BLACK = 0xff000000;

    /** @param list<int> $modes */
    public function __construct(private readonly array $modes, private readonly int $bits, private readonly int $width) {}

    public function invert(array $pixels): array
    {
        $width = $this->width;
        $blocksPerLine = EntropyImage::blockCount($width, $this->bits);
        $total = count($pixels);
        $pixels[0] = PixelMath::add($pixels[0], self::OPAQUE_BLACK);
        for ($index = 1; $index < $width; $index++) {
            $pixels[$index] = PixelMath::add($pixels[$index], $pixels[$index - 1]);
        }
        for ($start = $width, $row = 1; $start < $total; $start += $width, $row++) {
            $pixels[$start] = PixelMath::add($pixels[$start], $pixels[$start - $width]);
            $block = ($row >> $this->bits) * $blocksPerLine;
            for ($column = 1; $column < $width; $column = $end) {
                $end = min($width, ($column >> $this->bits) + 1 << $this->bits);
                self::invertRun($pixels, $start + $column, $start + $end, $width, $this->modes[$block + ($column >> $this->bits)] >> 8 & 15);
            }
        }

        return $pixels;
    }

    /** @param list<int> $pixels */
    private static function invertRun(array &$pixels, int $index, int $end, int $width, int $mode): void
    {
        for ($left = $pixels[$index - 1]; $index < $end; $index++) {
            $above = $pixels[$index - $width];
            $prediction = match ($mode) {
                1 => $left,
                2 => $above,
                3 => $pixels[$index - $width + 1],
                4 => $pixels[$index - $width - 1],
                5 => PixelMath::average(PixelMath::average($left, $pixels[$index - $width + 1]), $above),
                6 => PixelMath::average($left, $pixels[$index - $width - 1]),
                7 => PixelMath::average($left, $above),
                8 => PixelMath::average($pixels[$index - $width - 1], $above),
                9 => PixelMath::average($above, $pixels[$index - $width + 1]),
                10 => PixelMath::average(PixelMath::average($left, $pixels[$index - $width - 1]), PixelMath::average($above, $pixels[$index - $width + 1])),
                11 => PixelMath::select($left, $above, $pixels[$index - $width - 1]),
                12 => PixelMath::extendGradient($left, $above, $pixels[$index - $width - 1]),
                13 => PixelMath::extendHalfGradient(PixelMath::average($left, $above), $pixels[$index - $width - 1]),
                default => self::OPAQUE_BLACK,
            };
            $residual = $pixels[$index];
            $left = ($residual & 0xff00ff00) + ($prediction & 0xff00ff00) & 0xff00ff00 | ($residual & 0xff00ff) + ($prediction & 0xff00ff) & 0xff00ff;
            $pixels[$index] = $left;
        }
    }
}
