<?php

declare(strict_types=1);

namespace Phpromium\Graphics\WebP\Lossless;

final class CrossColorTransform implements Transform
{
    /** @param list<int> $elements */
    public function __construct(private readonly array $elements, private readonly int $bits, private readonly int $width) {}

    public function invert(array $pixels): array
    {
        $blocksPerLine = EntropyImage::blockCount($this->width, $this->bits);
        $result = [];
        $greenToRed = $greenToBlue = $redToBlue = 0;
        foreach ($pixels as $index => $pixel) {
            $column = $index % $this->width;
            if (($column & (1 << $this->bits) - 1) === 0) {
                $element = $this->elements[(intdiv($index, $this->width) >> $this->bits) * $blocksPerLine + ($column >> $this->bits)];
                $greenToRed = self::signed($element & 0xff);
                $greenToBlue = self::signed($element >> 8 & 0xff);
                $redToBlue = self::signed($element >> 16 & 0xff);
            }
            $green = self::signed($pixel >> 8 & 0xff);
            $red = ($pixel >> 16) + ($greenToRed * $green >> 5) & 0xff;
            $blue = $pixel + ($greenToBlue * $green >> 5) + ($redToBlue * self::signed($red) >> 5) & 0xff;
            $result[] = $pixel & 0xff00ff00 | $red << 16 | $blue;
        }

        return $result;
    }

    private static function signed(int $byte): int
    {
        return $byte > 127 ? $byte - 256 : $byte;
    }
}
