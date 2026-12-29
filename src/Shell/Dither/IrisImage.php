<?php

declare(strict_types=1);

namespace Phpromium\Shell\Dither;

use Phpromium\Graphics\Png;
use Phpromium\Shell\Theme;

final class IrisImage
{
    private const CELL = 3;
    private const CELLS_WIDE = 180;
    private const CELLS_HIGH = 100;
    private const INNER = 0.26;
    private const FIBRES = 34;
    private const SPLIT_SHIFT = 13;

    /** @var array<string,string> */
    private static array $cache = [];

    public static function whole(Theme $theme): string
    {
        return self::$cache["whole:$theme->name"] ??= self::render($theme, false);
    }

    public static function broken(Theme $theme): string
    {
        return self::$cache["broken:$theme->name"] ??= self::render($theme, true);
    }

    private static function render(Theme $theme, bool $isBroken): string
    {
        $thresholds = Bayer::thresholds();
        $ground = Theme::pixels($theme->isDark ? $theme->ground : $theme->field, self::CELL);
        $haze = Theme::pixels($theme->haze, self::CELL);
        $iris = Theme::pixels($theme->isDark ? $theme->spark : Theme::IRIS, self::CELL);
        $bright = Theme::pixels($isBroken ? Theme::CRIMSON : ($theme->isDark ? Theme::IRIS : Theme::BLUE), self::CELL);
        $rows = [];
        for ($y = 0; $y < self::CELLS_HIGH; $y++) {
            $row = '';
            $shift = $isBroken ? self::shift($y) : 0;
            for ($x = 0; $x < self::CELLS_WIDE; $x++) {
                [$glow, $fibre] = self::light($x + $shift, $y);
                $threshold = ($thresholds[$y & 7][$x & 7] + 0.5) / Bayer::LEVELS;
                $row .= match (true) {
                    $fibre > 0.62 + 0.38 * $threshold => $bright,
                    $fibre > $threshold => $iris,
                    $glow > $threshold => $haze,
                    default => $ground,
                };
            }
            array_push($rows, ...array_fill(0, self::CELL, $row));
        }

        return 'data:image/png;base64,' . base64_encode(Png::encode(self::CELLS_WIDE * self::CELL, $rows));
    }

    private static function shift(int $y): int
    {
        return [0, self::SPLIT_SHIFT, -5, 0, 7, 0, -self::SPLIT_SHIFT][intdiv($y * 7, self::CELLS_HIGH)];
    }

    /** @return array{float,float} glow around the iris and light of its fibres */
    private static function light(int $x, int $y): array
    {
        $dx = ($x + 0.5 - self::CELLS_WIDE / 2) / (self::CELLS_HIGH / 2);
        $dy = ($y + 0.5 - self::CELLS_HIGH / 2) / (self::CELLS_HIGH / 2);
        $radius = hypot($dx, $dy);
        $glow = 0.9 * max(0.0, 1 - $radius / 1.15);
        $depth = ($radius - self::INNER) / 0.46;
        if ($depth < 0 || $depth > 1) {
            return [$radius < self::INNER ? 0.0 : $glow, 0.0];
        }
        $angle = atan2($dy, $dx);
        $fibre = 0.5 + 0.5 * sin($angle * self::FIBRES + 5 * sin($angle * 7) + $depth * 3);

        return [$glow, (1 - $depth) * (0.45 + 0.6 * $fibre)];
    }
}
