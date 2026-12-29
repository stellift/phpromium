<?php

declare(strict_types=1);

namespace Phpromium\Graphics\WebP\Vp8;

final class BlockPredictor
{
    /** @param array<int,int> $samples */
    public static function predict(array &$samples, int $offset, int $stride, int $size, int $mode, bool $hasAbove, bool $hasLeft): void
    {
        match ($mode) {
            PredictionMode::DC => self::fill($samples, $offset, $stride, $size, self::average($samples, $offset, $stride, $size, $hasAbove, $hasLeft)),
            PredictionMode::VERTICAL => self::copyAbove($samples, $offset, $stride, $size),
            PredictionMode::HORIZONTAL => self::copyLeft($samples, $offset, $stride, $size),
            default => self::extendGradient($samples, $offset, $stride, $size),
        };
    }

    /** @param array<int,int> $samples */
    private static function average(array &$samples, int $offset, int $stride, int $size, bool $hasAbove, bool $hasLeft): int
    {
        if (!$hasAbove && !$hasLeft) {
            return 128;
        }
        $sum = 0;
        for ($index = 0; $index < $size; $index++) {
            $sum += ($hasAbove ? $samples[$offset - $stride + $index] : 0) + ($hasLeft ? $samples[$offset - 1 + $index * $stride] : 0);
        }
        $count = $hasAbove && $hasLeft ? 2 * $size : $size;

        return intdiv($sum + ($count >> 1), $count);
    }

    /** @param array<int,int> $samples */
    private static function fill(array &$samples, int $offset, int $stride, int $size, int $value): void
    {
        for ($end = $offset + $size * $stride; $offset < $end; $offset += $stride) {
            for ($index = $offset, $last = $offset + $size; $index < $last; $index++) {
                $samples[$index] = $value;
            }
        }
    }

    /** @param array<int,int> $samples */
    private static function copyAbove(array &$samples, int $offset, int $stride, int $size): void
    {
        for ($end = $offset + $size * $stride; $offset < $end; $offset += $stride) {
            for ($index = $offset, $last = $offset + $size; $index < $last; $index++) {
                $samples[$index] = $samples[$index - $stride];
            }
        }
    }

    /** @param array<int,int> $samples */
    private static function copyLeft(array &$samples, int $offset, int $stride, int $size): void
    {
        for ($end = $offset + $size * $stride; $offset < $end; $offset += $stride) {
            $value = $samples[$offset - 1];
            for ($index = $offset, $last = $offset + $size; $index < $last; $index++) {
                $samples[$index] = $value;
            }
        }
    }

    /** @param array<int,int> $samples */
    public static function extendGradient(array &$samples, int $offset, int $stride, int $size): void
    {
        $corner = $samples[$offset - $stride - 1];
        $above = $offset - $stride;
        for ($row = 0; $row < $size; $row++, $offset += $stride) {
            $base = $samples[$offset - 1] - $corner;
            for ($column = 0; $column < $size; $column++) {
                $value = $base + $samples[$above + $column];
                $samples[$offset + $column] = $value < 0 ? 0 : ($value > 255 ? 255 : $value);
            }
        }
    }
}
