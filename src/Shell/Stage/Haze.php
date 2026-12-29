<?php

declare(strict_types=1);

namespace Phpromium\Shell\Stage;

use Phpromium\Shell\Dither\Bayer;
use Phpromium\Shell\Theme;

final class Haze
{
    private const CELL = 2;
    private const REACH_X = 372;
    private const REACH_Y = 0.6;
    private const DENSITY = 0.8;
    private const SPARK_DENSITY = 0.2;
    private const STAR_SPACING = 170;
    private const STAR_REACH = 224;

    /** @return list<string> */
    public static function rows(int $width, int $height, Theme $theme, int $quietHeight): array
    {
        $flat = Theme::pixels($theme->ground, $width);
        $rows = array_fill(0, $height, $flat);
        $reach = min($width, self::REACH_X);
        $haze = Theme::pixels($theme->haze, $reach);
        $spark = Theme::pixels($theme->spark, $reach);
        $cells = intdiv($reach + self::CELL - 1, self::CELL);
        $start = max((int) ($height * (1 - self::REACH_Y)), $quietHeight) & ~1;
        $reachY = max(1, $height - $start);
        for ($y = $start; $y < $height; $y += self::CELL) {
            [$hazeLevels, $sparkLevels] = self::levels($cells, ($height - $y) / $reachY);
            $row = Bayer::mix(substr($flat, 0, $reach * 4), $haze, Bayer::shapedMask($hazeLevels, $y, $reach, self::CELL));
            $row = Bayer::mix($row, $spark, Bayer::shapedMask($sparkLevels, $y, $reach, self::CELL));
            $row = substr_replace($flat, $row, 0, $reach * 4);
            for ($line = $y; $line < min($height, $y + self::CELL); $line++) {
                $rows[$line] = $row;
            }
        }

        return $theme->isDark ? self::withStars($rows, min($width, self::STAR_REACH), $height, $start, $theme) : $rows;
    }

    /** @return array{list<int>,list<int>} */
    private static function levels(int $cells, float $rise): array
    {
        $haze = $spark = [];
        for ($cell = 0; $cell < $cells; $cell++) {
            $near = max(0.0, 1 - hypot($cell * self::CELL / self::REACH_X, $rise));
            $haze[] = (int) (Bayer::LEVELS * self::DENSITY * $near);
            $spark[] = (int) (Bayer::LEVELS * self::SPARK_DENSITY * max(0.0, 2 * $near - 1));
        }

        return [$haze, $spark];
    }

    /**
     * @param list<string> $rows
     * @return list<string>
     */
    private static function withStars(array $rows, int $width, int $height, int $top, Theme $theme): array
    {
        for ($index = 1; $index * self::STAR_SPACING < $height * 4; $index++) {
            [$x, $y] = self::starPosition($index, $width, $height);
            if ($y < $top) {
                continue;
            }
            foreach ([$y, $y + 1] as $line) {
                if (isset($rows[$line]) && $x + 2 <= $width) {
                    $rows[$line] = substr_replace($rows[$line], self::star($index, $theme), $x * 4, 8);
                }
            }
        }

        return $rows;
    }

    private static function star(int $index, Theme $theme): string
    {
        $brightness = (crc32("light $index") % 100 / 100) ** 3;
        $faint = $theme->haze;
        $bright = $theme->isDark ? $theme->ink : Theme::IRIS;
        $color = array_map(static fn(int $channel) => (int) ($faint[$channel] + ($bright[$channel] - $faint[$channel]) * (0.15 + 0.85 * $brightness)), [0, 1, 2]);

        return Theme::pixels([...$color, 1.0], self::CELL);
    }

    /** @return array{int,int} */
    private static function starPosition(int $index, int $width, int $height): array
    {
        [, $across, $down] = unpack('V2', md5("star $index", true));

        return [$across % max(1, intdiv($width, 2) - 1) * 2, $down % max(1, intdiv($height, 2) - 1) * 2];
    }
}
