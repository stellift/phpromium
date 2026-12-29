<?php

declare(strict_types=1);

namespace Phpromium\Graphics\WebP\Lossless;

final class ColorIndexingTransform implements Transform
{
    /** @param list<int> $colors */
    public function __construct(private readonly array $colors, private readonly int $packingBits, private readonly int $width) {}

    /**
     * @param list<int> $differences
     * @return list<int>
     */
    public static function accumulate(array $differences): array
    {
        $colors = [];
        $previous = 0;
        foreach ($differences as $difference) {
            $colors[] = $previous = PixelMath::add($previous, $difference);
        }

        return $colors;
    }

    public static function packingBits(int $colorCount): int
    {
        return match (true) {
            $colorCount <= 2 => 3,
            $colorCount <= 4 => 2,
            $colorCount <= 16 => 1,
            default => 0,
        };
    }

    public function invert(array $pixels): array
    {
        $bitsPerIndex = 8 >> $this->packingBits;
        $mask = (1 << $bitsPerIndex) - 1;
        $packedWidth = EntropyImage::blockCount($this->width, $this->packingBits);
        $result = [];
        foreach ($pixels as $index => $pixel) {
            $packed = $pixel >> 8 & 0xff;
            $column = $index % $packedWidth << $this->packingBits;
            for ($end = min($this->width, $column + (1 << $this->packingBits)); $column < $end; $column++) {
                $result[] = $this->colors[$packed & $mask] ?? 0;
                $packed >>= $bitsPerIndex;
            }
        }

        return $result;
    }
}
