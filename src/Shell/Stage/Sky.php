<?php

declare(strict_types=1);

namespace Phpromium\Shell\Stage;

use Phpromium\Shell\Dither\Bayer;
use Phpromium\Shell\Theme;

final class Sky
{
    private const CELL = 2;
    private const RINGS = 72;
    private const HORIZON = 0.82;
    private const CURVE = 1.15;
    private const MIN_SPAN = 1000;
    private const AIR = 0.25;
    private const GROUND = 0.3;

    /** @var list<string> */
    private static array $cache = [];
    private static string $cacheKey = '';

    /** @return array{w:int,h:int,rows:list<string>,alpha:bool} the same picture, with the channels in the order of a decoded image */
    public static function image(int $width, int $height, Theme $theme): array
    {
        $swapped = static fn(array $color) => [$color[2], $color[1], $color[0], 1.0];

        return ['w' => $width, 'h' => $height, 'rows' => self::paint($width, $height, $swapped($theme->ground), $swapped($theme->haze), $swapped($theme->spark)), 'alpha' => false];
    }

    /** @return list<string> */
    public static function rows(int $width, int $height, Theme $theme): array
    {
        $key = "$theme->name:$width:$height";
        if ($key === self::$cacheKey) {
            return self::$cache;
        }
        self::$cacheKey = $key;

        return self::$cache = self::paint($width, $height, $theme->ground, $theme->haze, $theme->spark);
    }

    /**
     * @param array{int,int,int,float} $ground
     * @param array{int,int,int,float} $haze
     * @param array{int,int,int,float} $spark
     * @return list<string>
     */
    private static function paint(int $width, int $height, array $ground, array $haze, array $spark): array
    {
        [$flat, $haze, $spark] = [Theme::pixels($ground, $width), Theme::pixels($haze, $width), Theme::pixels($spark, $width)];
        $radius = max($width, self::MIN_SPAN) * self::CURVE;
        $x = $width / 2;
        $y = $height * self::HORIZON + $radius;
        $rings = self::rings($radius, $height);
        $tones = [];
        $rows = [];
        for ($top = 0; $top < $height; $top += self::CELL) {
            $line = intdiv($top, self::CELL) % Bayer::SIZE;
            $row = $flat;
            foreach ($rings as $index => [$distance, $hazeLevel, $sparkLevel]) {
                $reach = $distance ** 2 - ($top - $y) ** 2;
                if ($reach <= 0) {
                    break;
                }
                $left = max(0, (int) (($x - sqrt($reach)) / self::CELL) * self::CELL);
                $right = min($width, (int) (($x + sqrt($reach)) / self::CELL) * self::CELL);
                if ($right > $left) {
                    $tone = $tones[$index][$line] ??= Bayer::mix(Bayer::mix($flat, $haze, Bayer::mask($hazeLevel, $top, $width, self::CELL)), $spark, Bayer::mask($sparkLevel, $top, $width, self::CELL));
                    $row = substr_replace($row, substr($tone, $left * 4, ($right - $left) * 4), $left * 4, ($right - $left) * 4);
                }
            }
            $rows[] = $row;
            $top + 1 < $height && $rows[] = $row;
        }

        return $rows;
    }

    /** @return list<array{float,int,int}> distance to the centre and strength of haze and spark, from the outside to the inside */
    private static function rings(float $radius, int $height): array
    {
        $rings = [];
        for ($index = 0; $index < self::RINGS; $index++) {
            $rise = self::AIR - (self::AIR + self::GROUND) * $index / self::RINGS;
            $rings[] = $rise > 0
                ? [$radius + $rise * $height, Bayer::level(0.34 * (1 - $rise / self::AIR) ** 2.2), 0]
                : [$radius + $rise * $height, Bayer::level(0.95 + 2.2 * $rise), Bayer::level(0.42 * max(0.0, 1 + $rise / 0.13) ** 2)];
        }

        return $rings;
    }
}
