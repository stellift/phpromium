<?php

declare(strict_types=1);

namespace Phpromium\Graphics\Hinting;

final class Direction
{
    public const NONE = 4;
    public const RIGHT = 1;
    public const LEFT = -1;
    public const UP = 2;
    public const DOWN = -2;
    private const DOMINANCE = 14;

    public static function of(int|float $dx, int|float $dy): int
    {
        if (abs($dx) > self::DOMINANCE * abs($dy)) {
            return $dx > 0 ? self::RIGHT : self::LEFT;
        }
        if (abs($dy) > self::DOMINANCE * abs($dx)) {
            return $dy > 0 ? self::UP : self::DOWN;
        }

        return self::NONE;
    }
}
