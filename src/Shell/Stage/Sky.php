<?php

declare(strict_types=1);

namespace Phpromium\Shell\Stage;

use Phpromium\Shell\Dither\Bayer;
use Phpromium\Shell\Theme;

final class Sky
{
    private const CELL = 2;
    private const PIXELS_PER_STAR = 7000;

    /** @var list<string> */
    private static array $cache = [];
    private static string $cacheKey = '';

    /** @return list<string> */
    public static function rows(int $width, int $height, Theme $theme): array
    {
        $key = "$theme->name:$width:$height";
        if ($key === self::$cacheKey) {
            return self::$cache;
        }
        self::$cacheKey = $key;
        $ground = Theme::pixels($theme->isDark ? $theme->ground : $theme->field, $width);
        $haze = Theme::pixels($theme->haze, $width);
        $rows = [];
        $mixed = [];
        for ($y = 0; $y < $height; $y++) {
            $share = max(0.0, $y / $height - 0.35) / 0.65;
            $level = Bayer::level(0.7 * $share * $share);
            $rows[] = $mixed["$level:" . intdiv($y, self::CELL) % Bayer::SIZE] ??= Bayer::mix($ground, $haze, Bayer::mask($level, $y, $width, self::CELL));
        }
        $stars = intdiv($width * $height, self::PIXELS_PER_STAR);
        for ($index = 1; $index <= $stars; $index++) {
            [$x, $y] = self::starPosition($index, $width, $height);
            foreach ([$y, $y + 1] as $line) {
                $rows[$line] = substr_replace($rows[$line], self::star($index, $theme), $x * 4, 8);
            }
        }

        return self::$cache = $rows;
    }

    public static function star(int $index, Theme $theme): string
    {
        $brightness = (crc32("light $index") % 100 / 100) ** 3;
        $faint = $theme->haze;
        $bright = $theme->isDark ? $theme->ink : Theme::IRIS;
        $color = array_map(static fn(int $channel) => (int) ($faint[$channel] + ($bright[$channel] - $faint[$channel]) * (0.15 + 0.85 * $brightness)), [0, 1, 2]);

        return Theme::pixels([...$color, 1.0], self::CELL);
    }

    /** @return array{int,int} */
    public static function starPosition(int $index, int $width, int $height): array
    {
        [, $across, $down] = unpack('V2', md5("star $index", true));

        return [$across % max(1, intdiv($width, 2) - 1) * 2, $down % max(1, intdiv($height, 2) - 1) * 2];
    }
}
