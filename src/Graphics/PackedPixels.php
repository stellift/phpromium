<?php

declare(strict_types=1);

namespace Phpromium\Graphics;

final class PackedPixels
{
    private const LOW_LANES = 0x00ff00ff00ff00ff;
    private const COLOR_HIGH_LANES = 0x000000ff000000ff;
    private const HALVED_BYTES = 0x7f7f7f7f;
    private const PIXEL = 0xffffffff;
    private const PAIR_BYTES = 8;
    private const WEIGHT_BITS = 7;
    public const FULL_WEIGHT = 128;

    /** @return array<int,int> */
    private static function pairs(string $pixels): array
    {
        return unpack('P*', strlen($pixels) % self::PAIR_BYTES === 0 ? $pixels : $pixels . "\0\0\0\0");
    }

    public static function mix(string $from, string $to, int $weight): string
    {
        $first = strspn($from ^ $to, "\0");
        $length = strlen($from);
        if ($first === $length) {
            return $to;
        }
        $start = $first >> 2 << 2;
        $end = strlen(rtrim(substr($from, $start) ^ substr($to, $start), "\0")) + $start;
        $count = (($end + 3) >> 2 << 2) - $start;
        $mixed = self::mixEveryPixel(substr($from, $start, $count), substr($to, $start, $count), $weight);

        return $count === $length ? $mixed : substr_replace($to, $mixed, $start, $count);
    }

    private static function mixEveryPixel(string $from, string $to, int $weight): string
    {
        $targets = self::pairs($to);
        $remaining = self::FULL_WEIGHT - $weight;
        $mixed = [];
        foreach (self::pairs($from) as $index => $source) {
            $target = $targets[$index];
            $mixed[] = ((($source & self::LOW_LANES) * $remaining + ($target & self::LOW_LANES) * $weight) >> self::WEIGHT_BITS) & self::LOW_LANES
                | (((($source >> 8) & self::COLOR_HIGH_LANES) * $remaining + (($target >> 8) & self::COLOR_HIGH_LANES) * $weight) >> self::WEIGHT_BITS & self::COLOR_HIGH_LANES) << 8;
        }

        return substr(pack('P*', ...$mixed), 0, strlen($to));
    }

    public static function mixByWeights(string $from, string $to, string $grayWeights): string
    {
        $targets = unpack('V*', $to);
        $weights = unpack('V*', $grayWeights);
        $mixed = [];
        foreach (unpack('V*', $from) as $index => $source) {
            $weight = $weights[$index] & 0xff;
            $weight += $weight >> 7;
            $remaining = 256 - $weight;
            $target = $targets[$index];
            $mixed[] = (($source & 0xff00ff) * $remaining + ($target & 0xff00ff) * $weight >> 8) & 0xff00ff
                | (($source & 0xff00) * $remaining + ($target & 0xff00) * $weight >> 8) & 0xff00;
        }

        return pack('V*', ...$mixed);
    }

    public static function blendRows(string $above, string $below, int $weight): string
    {
        $lowers = self::pairs($below);
        $remaining = self::FULL_WEIGHT - $weight;
        $blended = [];
        foreach (self::pairs($above) as $index => $upper) {
            $lower = $lowers[$index];
            $blended[] = ((($upper & self::LOW_LANES) * $remaining + ($lower & self::LOW_LANES) * $weight) >> self::WEIGHT_BITS) & self::LOW_LANES
                | ((((($upper >> 8) & self::LOW_LANES) * $remaining + (($lower >> 8) & self::LOW_LANES) * $weight) >> self::WEIGHT_BITS) & self::LOW_LANES) << 8;
        }

        return substr(pack('P*', ...$blended), 0, strlen($above));
    }

    public static function averageRows(string $above, string $below): string
    {
        $lowers = self::pairs($below);
        $averaged = [];
        foreach (self::pairs($above) as $index => $upper) {
            $lower = $lowers[$index];
            $averaged[] = (($upper & self::LOW_LANES) + ($lower & self::LOW_LANES) >> 1) & self::LOW_LANES
                | (((($upper >> 8) & self::LOW_LANES) + (($lower >> 8) & self::LOW_LANES) >> 1) & self::LOW_LANES) << 8;
        }

        return substr(pack('P*', ...$averaged), 0, strlen($above));
    }

    public static function halveRow(string $row): string
    {
        $halved = [];
        foreach (self::pairs($row) as $pair) {
            $left = $pair & self::PIXEL;
            $right = ($pair >> 32) & self::PIXEL;
            $halved[] = ($left & $right) + ((($left ^ $right) >> 1) & self::HALVED_BYTES);
        }

        return pack('V*', ...$halved);
    }

    public static function swapRedAndBlue(string $pixels): string
    {
        $swapped = [];
        foreach (self::pairs($pixels) as $pair) {
            $swapped[] = ($pair & ~self::LOW_LANES)
                | ($pair & self::COLOR_HIGH_LANES) << 16
                | ($pair >> 16) & self::COLOR_HIGH_LANES;
        }

        return substr(pack('P*', ...$swapped), 0, strlen($pixels));
    }

    public static function premultiply(string $rgbaPixels): string
    {
        $premultiplied = [];
        foreach (unpack('V*', $rgbaPixels) as $pixel) {
            $alpha = $pixel >> 24;
            if ($alpha === 255) {
                $premultiplied[] = $pixel & 0xff00ff00 | ($pixel & 0xff) << 16 | ($pixel >> 16) & 0xff;
                continue;
            }
            $scale = $alpha + ($alpha >> 7);
            $premultiplied[] = $alpha << 24
                | (($pixel & 0xff) * $scale >> 8) << 16
                | (($pixel & 0xff00) * $scale >> 8) & 0xff00
                | (($pixel >> 16) & 0xff) * $scale >> 8;
        }

        return pack('V*', ...$premultiplied);
    }

    public static function compose(string $background, string $foreground): string
    {
        $alphas = str_repeat("\0\0\0\xff", strlen($foreground) >> 2);
        $coverage = $foreground & $alphas;
        if ($coverage === $alphas) {
            return $foreground;
        }
        if (strspn($foreground, "\0") === strlen($foreground)) {
            return $background;
        }
        $composed = unpack('V*', $background);
        foreach (unpack('V*', $foreground) as $index => $pixel) {
            $alpha = $pixel >> 24;
            if ($alpha === 0) {
                continue;
            }
            if ($alpha === 255) {
                $composed[$index] = $pixel;
                continue;
            }
            $remaining = 256 - $alpha - ($alpha >> 7);
            $under = $composed[$index];
            $composed[$index] = ($pixel & 0xffffff)
                + ((($under & 0xff00ff) * $remaining >> 8) & 0xff00ff)
                + ((($under & 0xff00) * $remaining >> 8) & 0xff00);
        }

        return pack('V*', ...$composed);
    }

    public static function composeTransparent(string $below, string $above): string
    {
        $composed = unpack('V*', $below);
        foreach (unpack('V*', $above) as $index => $pixel) {
            $alpha = $pixel >> 24;
            if ($alpha === 0) {
                continue;
            }
            $under = $composed[$index];
            $remaining = 256 - $alpha - ($alpha >> 7);
            $composed[$index] = $under === 0 || $alpha === 255 ? $pixel : $pixel
                + ((($under & 0xff00ff) * $remaining >> 8) & 0xff00ff)
                + (((($under >> 8) & 0xff00ff) * $remaining) & 0xff00ff00);
        }

        return pack('V*', ...$composed);
    }

    public static function doubleRow(string $row): string
    {
        $edge = "\0\0\0\0";
        $quarter = self::FULL_WEIGHT >> 2;
        $rights = unpack('V*', self::blendRows($row, substr($row, 4) . $edge, $quarter));
        $doubled = [];
        foreach (unpack('V*', self::blendRows($row, $edge . substr($row, 0, -4), $quarter)) as $index => $left) {
            $doubled[] = $left | $rights[$index] << 32;
        }

        return pack('P*', ...$doubled);
    }
}
