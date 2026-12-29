<?php

declare(strict_types=1);

namespace Phpromium\Shell;

use Phpromium\Graphics\Canvas;
use Phpromium\Shell\Dither\Bayer;

final class LoadingDots
{
    private const CELL = 2;
    private const CELLS = 8;
    private const RADIUS = 2.9;
    private const ORBIT = 2.2;
    private const TURNS_PER_SECOND = 0.9;

    /** @param array{int,int,int,float} $blueColor */
    public static function paint(Canvas $canvas, int $left, int $top, float $elapsed, array $blueColor): void
    {
        $angle = $elapsed * self::TURNS_PER_SECOND * 2 * M_PI;
        $middle = self::CELLS / 2 - 0.5;
        $dx = cos($angle) * self::ORBIT;
        $dy = sin($angle) * self::ORBIT * 0.45;
        foreach (Bayer::thresholds() as $y => $thresholds) {
            foreach ($thresholds as $x => $threshold) {
                $blue = self::covers($x - $middle - $dx, $y - $middle - $dy, $threshold);
                $red = self::covers($x - $middle + $dx, $y - $middle + $dy, $threshold);
                if ($blue || $red) {
                    $color = $blue && $red ? Theme::VIOLET : ($blue ? $blueColor : Theme::CRIMSON);
                    $canvas->fillRect($left + $x * self::CELL, $top + $y * self::CELL, self::CELL, self::CELL, $color);
                }
            }
        }
    }

    private static function covers(float $dx, float $dy, int $threshold): bool
    {
        return $threshold < Bayer::LEVELS * 2.2 * (1 - hypot($dx, $dy) / self::RADIUS);
    }
}
