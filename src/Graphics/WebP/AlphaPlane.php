<?php

declare(strict_types=1);

namespace Phpromium\Graphics\WebP;

use Phpromium\Graphics\WebP\Lossless\LosslessDecoder;

final class AlphaPlane
{
    private const HORIZONTAL = 1;
    private const VERTICAL = 2;

    /** @return list<string> */
    public static function decode(string $chunk, int $width, int $height): array
    {
        $flags = ord($chunk[0] ?? "\0");
        $content = substr($chunk, 1);
        if (($flags & 3) === 1) {
            $pixels = LosslessDecoder::decodeHeaderless($content, $width, $height);
            $levels = array_map(static fn(int $pixel) => $pixel >> 8 & 0xff, $pixels);
        } else {
            $levels = array_values(unpack('C*', str_pad(substr($content, 0, $width * $height), $width * $height, "\xff")));
        }
        $filter = $flags >> 2 & 3;

        return str_split(pack('C*', ...($filter === 0 ? $levels : self::unfilter($levels, $filter, $width))), $width);
    }

    /**
     * @param list<int> $levels
     * @return list<int>
     */
    private static function unfilter(array $levels, int $filter, int $width): array
    {
        foreach ($levels as $index => $level) {
            $column = $index % $width;
            $prediction = match (true) {
                $index === 0 => 0,
                $index < $width => $levels[$index - 1],
                $column === 0, $filter === self::VERTICAL => $levels[$index - $width],
                $filter === self::HORIZONTAL => $levels[$index - 1],
                default => max(0, min(255, $levels[$index - 1] + $levels[$index - $width] - $levels[$index - $width - 1])),
            };
            $levels[$index] = $level + $prediction & 0xff;
        }

        return $levels;
    }

    /**
     * @param list<string> $rows
     * @param list<string> $levels
     * @return list<string>
     */
    public static function apply(array $rows, array $levels): array
    {
        foreach ($rows as $y => $row) {
            $line = $levels[$y] ?? '';
            for ($x = 0, $width = strlen($line); $x < $width; $x++) {
                $row[4 * $x + 3] = $line[$x];
            }
            $rows[$y] = $row;
        }

        return $rows;
    }
}
