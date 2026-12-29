<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Codegen;

use Phpromium\Js\Runtime\Conversions;
use Phpromium\Js\Runtime\Hole;
use Phpromium\Js\Runtime\JsNull;

final class TaggedValue
{
    public const SMI_TAG = -0x0002_0000_0000_0000;
    public const SMI_TAG_HIGH_WORD = -0x20000;
    public const FIRST_NON_DOUBLE_HIGH_WORD = -0x40000;
    public const UNDEFINED = -0x0003_0000_0000_0000;
    public const NULL = self::UNDEFINED + 1;
    public const FALSE = self::UNDEFINED + 2;
    public const TRUE = self::UNDEFINED + 3;
    public const HOLE = self::UNDEFINED + 4;
    private const CANONICAL_NAN = 0x7FF8_0000_0000_0000;
    public const MIN_INT32 = -0x8000_0000;
    public const MAX_INT32 = 0x7FFF_FFFF;

    public static function fitsInt32(mixed $value): bool
    {
        return is_int($value) && $value >= self::MIN_INT32 && $value <= self::MAX_INT32;
    }

    public static function encode(mixed $value): ?int
    {
        return match (true) {
            is_int($value) => self::fitsInt32($value) ? self::SMI_TAG | $value & 0xFFFF_FFFF : self::doubleToBits((float) $value),
            is_float($value) => self::doubleToBits($value),
            $value === null => self::UNDEFINED,
            is_bool($value) => $value ? self::TRUE : self::FALSE,
            $value === JsNull::Null => self::NULL,
            $value === Hole::Uninitialized => self::HOLE,
            default => null,
        };
    }

    public static function decode(int $bits): mixed
    {
        if ($bits >> 32 === self::SMI_TAG_HIGH_WORD) {
            return self::signExtend($bits & 0xFFFF_FFFF);
        }

        return match ($bits) {
            self::UNDEFINED => null,
            self::NULL => JsNull::Null,
            self::FALSE => false,
            self::TRUE => true,
            self::HOLE => Hole::Uninitialized,
            default => Conversions::normalize(self::bitsToDouble($bits)),
        };
    }

    public static function signExtend(int $word): int
    {
        return ($word ^ 0x8000_0000) - 0x8000_0000;
    }

    public static function doubleToBits(float $value): int
    {
        return is_nan($value) ? self::CANONICAL_NAN : unpack('q', pack('d', $value))[1];
    }

    public static function bitsToDouble(int $bits): float
    {
        return unpack('d', pack('q', $bits))[1];
    }
}
