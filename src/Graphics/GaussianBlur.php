<?php

declare(strict_types=1);

namespace Phpromium\Graphics;

final class GaussianBlur
{
    private const MAX_DIRECT_DEVIATION = 4.0;
    private const RESAMPLING_VARIANCE = 0.9;
    private const PASSES = 3;
    private const PIXEL_BYTES = 4;
    private const CHANNELS = 0x00ff00ff;
    private const EVEN_LANES = 0x0000ffff0000ffff;
    private const LANE_BYTES = 0x000000ff000000ff;
    private const ONE = 65536;
    private const HALF_LANES = 0x0000800000008000;

    public static function apply(LayerPixels $source, float $deviation): LayerPixels
    {
        if ($deviation <= self::MAX_DIRECT_DEVIATION || min($source->width, $source->height) < 2) {
            return self::blur($source, self::boxSizes(min($deviation, 4 * self::MAX_DIRECT_DEVIATION)));
        }
        $reduced = self::apply(self::halve($source), sqrt($deviation * $deviation - self::RESAMPLING_VARIANCE) / 2);

        return self::enlarge($reduced, $source->width, $source->height);
    }

    /** @return list<int> */
    private static function boxSizes(float $deviation): array
    {
        $variance = 12 * $deviation * $deviation;
        $smaller = (int) sqrt($variance / self::PASSES + 1);
        $smaller -= $smaller % 2 === 0 ? 1 : 0;
        $smallerCount = (int) round(($variance - self::PASSES * ($smaller * $smaller + 4 * $smaller + 3)) / (-4 * $smaller - 4));
        $sizes = [];
        for ($pass = 0; $pass < self::PASSES; $pass++) {
            $sizes[] = $pass < $smallerCount ? $smaller : $smaller + 2;
        }

        return array_values(array_filter($sizes, static fn(int $size) => $size > 1));
    }

    /** @param list<int> $sizes */
    private static function blur(LayerPixels $source, array $sizes): LayerPixels
    {
        if ($sizes === []) {
            return $source;
        }
        $columns = self::transpose(self::blurLines(array_map(self::unpackLanes(...), $source->rows), $sizes));
        $lines = self::transpose(self::blurLines($columns, $sizes));

        return new LayerPixels($source->width, $source->height, array_map(self::packLanes(...), $lines));
    }

    /** @return list<int> */
    private static function unpackLanes(string $row): array
    {
        $lanes = [];
        foreach (unpack('V*', $row) as $pixel) {
            $lanes[] = $pixel & self::CHANNELS | ($pixel >> 8 & self::CHANNELS) << 32;
        }

        return $lanes;
    }

    /** @param list<int> $line */
    private static function packLanes(array $line): string
    {
        $pixels = [];
        foreach ($line as $lanes) {
            $pixels[] = $lanes & self::CHANNELS | ($lanes >> 32 & self::CHANNELS) << 8;
        }

        return pack('V*', ...$pixels);
    }

    /**
     * @param list<list<int>> $lines
     * @param list<int> $sizes
     * @return list<list<int>>
     */
    private static function blurLines(array $lines, array $sizes): array
    {
        $previous = $result = [];
        $blurred = [];
        foreach ($lines as $line) {
            if ($line !== $previous) {
                $previous = $result = $line;
                foreach ($sizes as $size) {
                    $result = self::averageLine($result, $size);
                }
            }
            $blurred[] = $result;
        }

        return $blurred;
    }

    /**
     * @param list<int> $line
     * @return list<int>
     */
    private static function averageLine(array $line, int $size): array
    {
        $radius = $size >> 1;
        $scale = intdiv(self::ONE + $size - 1, $size);
        $sum = 0;
        for ($index = 0; $index < $radius; $index++) {
            $sum += $line[$index] ?? 0;
        }
        $averaged = [];
        foreach ($line as $index => $lanes) {
            $sum += ($line[$index + $radius] ?? 0) - ($line[$index - $radius - 1] ?? 0);
            $averaged[] = (($sum & self::EVEN_LANES) * $scale + self::HALF_LANES >> 16) & self::LANE_BYTES
                | ((($sum >> 16 & self::EVEN_LANES) * $scale + self::HALF_LANES >> 16) & self::LANE_BYTES) << 16;
        }

        return $averaged;
    }

    /**
     * @param list<list<int>> $lines
     * @return list<list<int>>
     */
    private static function transpose(array $lines): array
    {
        return count($lines) === 1 ? array_map(static fn(int $value) => [$value], $lines[0]) : array_map(null, ...$lines);
    }

    private static function halve(LayerPixels $source): LayerPixels
    {
        $empty = str_repeat("\0", $source->width * self::PIXEL_BYTES);
        $rows = [];
        for ($y = 0; $y < $source->height; $y += 2) {
            $rows[] = PackedPixels::halveRow(PackedPixels::averageRows($source->rows[$y], $source->rows[$y + 1] ?? $empty));
        }

        return new LayerPixels($source->width + 1 >> 1, count($rows), $rows);
    }

    private static function enlarge(LayerPixels $source, int $width, int $height): LayerPixels
    {
        $length = $width * self::PIXEL_BYTES;
        $wide = array_map(static fn(string $row) => substr(PackedPixels::doubleRow($row), 0, $length), $source->rows);
        $empty = str_repeat("\0", $length);
        $rows = [];
        for ($y = 0; $y < $height; $y++) {
            $row = $y >> 1;
            $rows[] = PackedPixels::blendRows($wide[$row], $wide[$y % 2 === 0 ? $row - 1 : $row + 1] ?? $empty, PackedPixels::FULL_WEIGHT >> 2);
        }

        return new LayerPixels($width, $height, $rows);
    }
}
