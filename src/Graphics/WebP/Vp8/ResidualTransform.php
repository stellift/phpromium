<?php

declare(strict_types=1);

namespace Phpromium\Graphics\WebP\Vp8;

final class ResidualTransform
{
    /**
     * @param list<int> $block
     * @return list<int>
     */
    public static function invertSecondOrder(array $block): array
    {
        $columns = [];
        for ($index = 0; $index < 4; $index++) {
            $outerSum = $block[$index] + $block[12 + $index];
            $innerSum = $block[4 + $index] + $block[8 + $index];
            $innerDifference = $block[4 + $index] - $block[8 + $index];
            $outerDifference = $block[$index] - $block[12 + $index];
            $columns[$index] = $outerSum + $innerSum;
            $columns[4 + $index] = $outerDifference + $innerDifference;
            $columns[8 + $index] = $outerSum - $innerSum;
            $columns[12 + $index] = $outerDifference - $innerDifference;
        }
        $constants = [];
        for ($index = 0; $index < 16; $index += 4) {
            $outerSum = $columns[$index] + 3 + $columns[$index + 3];
            $innerSum = $columns[$index + 1] + $columns[$index + 2];
            $innerDifference = $columns[$index + 1] - $columns[$index + 2];
            $outerDifference = $columns[$index] + 3 - $columns[$index + 3];
            $constants[] = $outerSum + $innerSum >> 3;
            $constants[] = $outerDifference + $innerDifference >> 3;
            $constants[] = $outerSum - $innerSum >> 3;
            $constants[] = $outerDifference - $innerDifference >> 3;
        }

        return $constants;
    }

    /**
     * @param list<int> $block
     * @param array<int,int> $samples
     */
    public static function add(array $block, array &$samples, int $offset, int $stride): void
    {
        $columns = [];
        for ($index = 0; $index < 4; $index++) {
            $first = $block[$index];
            $second = $block[4 + $index];
            $third = $block[8 + $index];
            $fourth = $block[12 + $index];
            $sum = $first + $third;
            $difference = $first - $third;
            $inner = ($second * 35468 >> 16) - ($fourth * 20091 >> 16) - $fourth;
            $outer = ($second * 20091 >> 16) + $second + ($fourth * 35468 >> 16);
            $columns[] = $sum + $outer;
            $columns[] = $difference + $inner;
            $columns[] = $difference - $inner;
            $columns[] = $sum - $outer;
        }
        for ($index = 0; $index < 4; $index++, $offset += $stride) {
            $first = $columns[$index] + 4;
            $second = $columns[4 + $index];
            $third = $columns[8 + $index];
            $fourth = $columns[12 + $index];
            $sum = $first + $third;
            $difference = $first - $third;
            $inner = ($second * 35468 >> 16) - ($fourth * 20091 >> 16) - $fourth;
            $outer = ($second * 20091 >> 16) + $second + ($fourth * 35468 >> 16);
            $sample = $samples[$offset] + ($sum + $outer >> 3);
            $samples[$offset] = $sample < 0 ? 0 : ($sample > 255 ? 255 : $sample);
            $sample = $samples[$offset + 1] + ($difference + $inner >> 3);
            $samples[$offset + 1] = $sample < 0 ? 0 : ($sample > 255 ? 255 : $sample);
            $sample = $samples[$offset + 2] + ($difference - $inner >> 3);
            $samples[$offset + 2] = $sample < 0 ? 0 : ($sample > 255 ? 255 : $sample);
            $sample = $samples[$offset + 3] + ($sum - $outer >> 3);
            $samples[$offset + 3] = $sample < 0 ? 0 : ($sample > 255 ? 255 : $sample);
        }
    }
}
