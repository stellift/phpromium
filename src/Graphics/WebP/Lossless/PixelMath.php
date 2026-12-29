<?php

declare(strict_types=1);

namespace Phpromium\Graphics\WebP\Lossless;

final class PixelMath
{
    public static function add(int $first, int $second): int
    {
        return ($first & 0xff00ff00) + ($second & 0xff00ff00) & 0xff00ff00 | ($first & 0xff00ff) + ($second & 0xff00ff) & 0xff00ff;
    }

    public static function average(int $first, int $second): int
    {
        return (($first ^ $second) & 0xfefefefe) + 2 * ($first & $second) >> 1;
    }

    public static function select(int $left, int $above, int $corner): int
    {
        $leftDistance = $aboveDistance = 0;
        for ($shift = 0; $shift < 32; $shift += 8) {
            $level = $corner >> $shift & 0xff;
            $leftDistance += abs(($above >> $shift & 0xff) - $level);
            $aboveDistance += abs(($left >> $shift & 0xff) - $level);
        }

        return $leftDistance < $aboveDistance ? $left : $above;
    }

    public static function extendGradient(int $left, int $above, int $corner): int
    {
        $result = 0;
        for ($shift = 0; $shift < 32; $shift += 8) {
            $level = ($left >> $shift & 0xff) + ($above >> $shift & 0xff) - ($corner >> $shift & 0xff);
            $result |= ($level < 0 ? 0 : ($level > 255 ? 255 : $level)) << $shift;
        }

        return $result;
    }

    public static function extendHalfGradient(int $base, int $corner): int
    {
        $result = 0;
        for ($shift = 0; $shift < 32; $shift += 8) {
            $level = $base >> $shift & 0xff;
            $level += (int) (($level - ($corner >> $shift & 0xff)) / 2);
            $result |= ($level < 0 ? 0 : ($level > 255 ? 255 : $level)) << $shift;
        }

        return $result;
    }
}
