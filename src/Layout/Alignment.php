<?php

declare(strict_types=1);

namespace Phpromium\Layout;

final class Alignment
{
    /** @return array{float,float} */
    public static function distribute(string $value, float $free, int $count, bool $isReversed = false): array
    {
        if ($free <= 0 && (str_starts_with($value, 'space-') || str_starts_with($value, 'safe'))) {
            return [$isReversed && $value !== 'space-between' ? $free : 0.0, 0.0];
        }

        return match (self::position($value)) {
            'center' => [$free / 2, 0.0],
            'end' => [$free, 0.0],
            'space-between' => [0.0, $count > 1 ? $free / ($count - 1) : 0.0],
            'space-around' => [$free / $count / 2, $free / $count],
            'space-evenly' => [$free / ($count + 1), $free / ($count + 1)],
            default => [0.0, 0.0],
        };
    }

    public static function fraction(string $value): float
    {
        return match (self::position($value)) {
            'center', 'space-around', 'space-evenly' => 0.5,
            'end' => 1.0,
            default => 0.0,
        };
    }

    public static function flipPhysical(string $value): string
    {
        return match ($value) {
            'start', 'self-start', 'left' => 'flex-end',
            'end', 'self-end', 'right' => 'flex-start',
            default => $value,
        };
    }

    public static function position(string $value): string
    {
        $value = str_replace(['safe ', 'unsafe ', 'first ', 'last '], '', $value);

        return match ($value) {
            'flex-end', 'self-end', 'end', 'right' => 'end',
            'flex-start', 'self-start', 'start', 'left' => 'start',
            '', 'normal', 'auto' => 'normal',
            default => $value,
        };
    }

    public static function stretches(string $value): bool
    {
        $position = self::position($value);

        return $position === 'normal' || $position === 'stretch';
    }
}
