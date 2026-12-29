<?php

declare(strict_types=1);

namespace Phpromium\Graphics;

final class TextContrast
{
    private const CONTRAST = 0.2;
    private const GAMMA = 1.2;
    private const LUMINANCE_STEPS = 7;
    private const FULL_COVERAGE = 256;

    /** @var array<int,list<int>> */
    private static array $tables = [];

    /**
     * @param array{int,int,int,int|float} $color
     * @return list<int> displayed coverage for each coverage of a glyph pixel
     */
    public static function table(array $color): array
    {
        [$red, $green, $blue] = $color;
        $luminance = (0.2126 * ($red / 255) ** self::GAMMA + 0.7152 * ($green / 255) ** self::GAMMA + 0.0722 * ($blue / 255) ** self::GAMMA) ** (1 / self::GAMMA);
        $step = (int) round($luminance * 255) >> 5;

        return self::$tables[$step] ??= self::build($step / self::LUMINANCE_STEPS);
    }

    /** @return list<int> */
    private static function build(float $foreground): array
    {
        $background = 1 - $foreground;
        $linearForeground = $foreground ** self::GAMMA;
        $linearBackground = $background ** self::GAMMA;
        $contrast = self::CONTRAST * $linearBackground;
        $table = [];
        for ($coverage = 0; $coverage <= self::FULL_COVERAGE; $coverage++) {
            $share = $coverage / self::FULL_COVERAGE;
            $share += (1 - $share) * $contrast * $share;
            $mixed = ($linearForeground * $share + $linearBackground * (1 - $share)) ** (1 / self::GAMMA);
            $table[] = (int) round(self::FULL_COVERAGE * ($mixed - $background) / ($foreground - $background));
        }

        return $table;
    }
}
