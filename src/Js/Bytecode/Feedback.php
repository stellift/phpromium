<?php

declare(strict_types=1);

namespace Phpromium\Js\Bytecode;

final class Feedback
{
    public const NONE = 0;
    public const INTEGER = 1;
    public const NUMBER = 2;
    public const STRING = 4;
    public const ANY = 8;

    public static function ofPair(mixed $left, mixed $right): int
    {
        if (is_int($left) && is_int($right)) {
            return self::INTEGER;
        }
        if (is_string($left) && is_string($right)) {
            return self::STRING;
        }

        return self::isNumber($left) && self::isNumber($right) ? self::NUMBER : self::ANY;
    }

    public static function of(mixed $value): int
    {
        return is_int($value) ? self::INTEGER : (is_float($value) ? self::NUMBER : self::ANY);
    }

    private static function isNumber(mixed $value): bool
    {
        return is_int($value) || is_float($value);
    }
}
