<?php

declare(strict_types=1);

namespace Phpromium\Shell\Dither;

final class Bayer
{
    public const LEVELS = 64;
    public const SIZE = 8;
    private const MAX_CACHED_ROWS = 3000;

    /** @var list<list<int>> */
    private static array $thresholds = [];
    /** @var array<string,string> */
    private static array $masks = [];

    /** @return list<list<int>> */
    public static function thresholds(): array
    {
        return self::$thresholds !== [] ? self::$thresholds : self::$thresholds = self::build();
    }

    /** @return list<list<int>> */
    private static function build(): array
    {
        $matrix = [[0]];
        while (count($matrix) < self::SIZE) {
            $size = count($matrix);
            $next = [];
            for ($y = 0; $y < 2 * $size; $y++) {
                for ($x = 0; $x < 2 * $size; $x++) {
                    $quadrant = [[0, 2], [3, 1]][intdiv($y, $size)][intdiv($x, $size)];
                    $next[$y][$x] = 4 * $matrix[$y % $size][$x % $size] + $quadrant;
                }
            }
            $matrix = $next;
        }

        return $matrix;
    }

    public static function level(float $share): int
    {
        return (int) round(max(0.0, min(1.0, $share)) * self::LEVELS);
    }

    public static function mask(int $level, int $y, int $width, int $cell = 1): string
    {
        if ($level <= 0 || $level >= self::LEVELS) {
            return str_repeat($level <= 0 ? "\0" : "\xff", $width * 4);
        }
        $row = intdiv($y, $cell) % self::SIZE;
        $key = "$level:$row:$cell:$width";
        if (isset(self::$masks[$key])) {
            return self::$masks[$key];
        }
        $tile = '';
        foreach (self::thresholds()[$row] as $threshold) {
            $tile .= str_repeat($threshold < $level ? "\xff" : "\0", 4 * $cell);
        }
        if (count(self::$masks) >= self::MAX_CACHED_ROWS) {
            self::$masks = [];
        }

        return self::$masks[$key] = substr(str_repeat($tile, intdiv($width, self::SIZE * $cell) + 1), 0, $width * 4);
    }

    /** @param list<int> $levels one level for each cell */
    public static function shapedMask(array $levels, int $y, int $width, int $cell): string
    {
        $thresholds = self::thresholds()[intdiv($y, $cell) % self::SIZE];
        $on = str_repeat("\xff", 4 * $cell);
        $off = str_repeat("\0", 4 * $cell);
        $mask = '';
        foreach ($levels as $column => $level) {
            $mask .= $thresholds[$column & self::SIZE - 1] < $level ? $on : $off;
        }

        return substr($mask, 0, $width * 4);
    }

    public static function mix(string $from, string $to, string $mask): string
    {
        return $from ^ ($from ^ $to) & $mask;
    }
}
