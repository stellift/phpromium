<?php

declare(strict_types=1);

namespace Phpromium\Shell\Stage;

use Phpromium\Shell\Theme;

final class Sky
{
    /** @var list<string> */
    private static array $cache = [];
    private static string $cacheKey = '';

    /** @return list<string> */
    public static function rows(int $width, int $height, Theme $theme): array
    {
        $key = "$theme->name:$width:$height";
        if ($key !== self::$cacheKey) {
            self::$cacheKey = $key;
            self::$cache = Horizon::of($theme, $width, $height)->rows();
        }

        return self::$cache;
    }

    /** @var array{w:int,h:int,rows:list<string>,alpha:bool} */
    private static array $image;
    private static string $imageKey = '';

    /** @return array{w:int,h:int,rows:list<string>,alpha:bool} the same picture, with the channels in the order of a decoded image */
    public static function image(int $width, int $height, Theme $theme): array
    {
        $key = "$theme->name:$width:$height";
        if ($key === self::$imageKey) {
            return self::$image;
        }
        self::$imageKey = $key;
        $swapped = static fn(array $color) => [$color[2], $color[1], $color[0], 1.0];
        $horizon = new Horizon($width, $height, $swapped($theme->ground), $swapped($theme->haze), $swapped($theme->spark));

        return self::$image = ['w' => $width, 'h' => $height, 'rows' => $horizon->rows(), 'alpha' => false];
    }
}
