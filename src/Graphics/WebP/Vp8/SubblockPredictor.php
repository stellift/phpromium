<?php

declare(strict_types=1);

namespace Phpromium\Graphics\WebP\Vp8;

final class SubblockPredictor
{
    private const POSITIONS = [
        PredictionMode::DOWN_LEFT => [0, 1, 2, 3, 1, 2, 3, 4, 2, 3, 4, 5, 3, 4, 5, 6],
        PredictionMode::DOWN_RIGHT => [3, 4, 5, 6, 2, 3, 4, 5, 1, 2, 3, 4, 0, 1, 2, 3],
        PredictionMode::VERTICAL_RIGHT => [0, 1, 2, 3, 4, 5, 6, 7, 8, 0, 1, 2, 9, 4, 5, 6],
        PredictionMode::VERTICAL_LEFT => [0, 1, 2, 3, 4, 5, 6, 7, 1, 2, 3, 8, 5, 6, 7, 9],
        PredictionMode::HORIZONTAL_DOWN => [0, 1, 2, 3, 4, 5, 0, 1, 6, 7, 4, 5, 8, 9, 6, 7],
        PredictionMode::HORIZONTAL_UP => [0, 1, 2, 3, 2, 3, 4, 5, 4, 5, 6, 6, 6, 6, 6, 6],
    ];

    /**
     * @param array<int,int> $samples
     * @param array{int,int,int,int} $aboveRight
     */
    public static function predict(array &$samples, int $offset, int $stride, int $mode, array $aboveRight): void
    {
        if ($mode === PredictionMode::TRUE_MOTION) {
            BlockPredictor::extendGradient($samples, $offset, $stride, 4);

            return;
        }
        $above = $offset - $stride;
        $corner = $samples[$above - 1];
        $top = [$samples[$above], $samples[$above + 1], $samples[$above + 2], $samples[$above + 3], ...$aboveRight];
        $left = [$samples[$offset - 1], $samples[$offset + $stride - 1], $samples[$offset + 2 * $stride - 1], $samples[$offset + 3 * $stride - 1]];
        $values = match ($mode) {
            PredictionMode::DC => array_fill(0, 16, $top[0] + $top[1] + $top[2] + $top[3] + $left[0] + $left[1] + $left[2] + $left[3] + 4 >> 3),
            PredictionMode::VERTICAL => self::vertical($corner, $top),
            PredictionMode::HORIZONTAL => self::horizontal($corner, $left),
            default => self::diagonal($mode, $corner, $top, $left),
        };
        foreach ($values as $index => $value) {
            $samples[$offset + ($index >> 2) * $stride + ($index & 3)] = $value;
        }
    }

    /**
     * @param list<int> $top
     * @return list<int>
     */
    private static function vertical(int $corner, array $top): array
    {
        $row = [
            self::smooth($corner, $top[0], $top[1]),
            self::smooth($top[0], $top[1], $top[2]),
            self::smooth($top[1], $top[2], $top[3]),
            self::smooth($top[2], $top[3], $top[4]),
        ];

        return [...$row, ...$row, ...$row, ...$row];
    }

    /**
     * @param list<int> $left
     * @return list<int>
     */
    private static function horizontal(int $corner, array $left): array
    {
        $first = self::smooth($corner, $left[0], $left[1]);
        $second = self::smooth($left[0], $left[1], $left[2]);
        $third = self::smooth($left[1], $left[2], $left[3]);
        $fourth = self::smooth($left[2], $left[3], $left[3]);

        return [$first, $first, $first, $first, $second, $second, $second, $second, $third, $third, $third, $third, $fourth, $fourth, $fourth, $fourth];
    }

    /**
     * @param list<int> $top
     * @param list<int> $left
     * @return list<int>
     */
    private static function diagonal(int $mode, int $corner, array $top, array $left): array
    {
        [$a, $b, $c, $d, $e, $f, $g, $h] = $top;
        [$i, $j, $k, $l] = $left;
        $x = $corner;
        $values = match ($mode) {
            PredictionMode::DOWN_LEFT => [
                self::smooth($a, $b, $c), self::smooth($b, $c, $d), self::smooth($c, $d, $e), self::smooth($d, $e, $f),
                self::smooth($e, $f, $g), self::smooth($f, $g, $h), self::smooth($g, $h, $h),
            ],
            PredictionMode::DOWN_RIGHT => [
                self::smooth($j, $k, $l), self::smooth($i, $j, $k), self::smooth($x, $i, $j), self::smooth($a, $x, $i),
                self::smooth($b, $a, $x), self::smooth($c, $b, $a), self::smooth($d, $c, $b),
            ],
            PredictionMode::VERTICAL_RIGHT => [
                $x + $a + 1 >> 1, $a + $b + 1 >> 1, $b + $c + 1 >> 1, $c + $d + 1 >> 1,
                self::smooth($i, $x, $a), self::smooth($x, $a, $b), self::smooth($a, $b, $c), self::smooth($b, $c, $d),
                self::smooth($j, $i, $x), self::smooth($k, $j, $i),
            ],
            PredictionMode::VERTICAL_LEFT => [
                $a + $b + 1 >> 1, $b + $c + 1 >> 1, $c + $d + 1 >> 1, $d + $e + 1 >> 1,
                self::smooth($a, $b, $c), self::smooth($b, $c, $d), self::smooth($c, $d, $e), self::smooth($d, $e, $f),
                self::smooth($e, $f, $g), self::smooth($f, $g, $h),
            ],
            PredictionMode::HORIZONTAL_DOWN => [
                $i + $x + 1 >> 1, self::smooth($i, $x, $a), self::smooth($x, $a, $b), self::smooth($a, $b, $c),
                $j + $i + 1 >> 1, self::smooth($j, $i, $x), $k + $j + 1 >> 1, self::smooth($k, $j, $i),
                $l + $k + 1 >> 1, self::smooth($l, $k, $j),
            ],
            PredictionMode::HORIZONTAL_UP => [
                $i + $j + 1 >> 1, self::smooth($i, $j, $k), $j + $k + 1 >> 1, self::smooth($j, $k, $l),
                $k + $l + 1 >> 1, self::smooth($k, $l, $l), $l,
            ],
        };

        return array_map(static fn(int $position) => $values[$position], self::POSITIONS[$mode]);
    }

    private static function smooth(int $before, int $center, int $after): int
    {
        return $before + 2 * $center + $after + 2 >> 2;
    }
}
