<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Maglev;

use Phpromium\Js\Jit\Codegen\TaggedValue;
use Phpromium\Js\Runtime\Hole;
use Phpromium\Js\Runtime\JsNull;
use Phpromium\Js\Runtime\ScriptFunction;

final class NodeType
{
    public const SMI = 1;
    public const HEAP_NUMBER = 2;
    public const NUMBER = self::SMI | self::HEAP_NUMBER;
    public const BOOLEAN = 4;
    public const NULLISH = 8;
    public const FUNCTION = 16;
    public const HOLE = 32;
    public const OBJECT = 64;
    public const STRING = 128;
    public const UNKNOWN = 255;
    public const POINTER = self::FUNCTION | self::OBJECT | self::STRING;

    public static function is(int $type, int $expected): bool
    {
        return ($type & ~$expected) === 0;
    }

    public static function mayBe(int $type, int $expected): bool
    {
        return ($type & $expected) !== 0;
    }

    public static function ofValue(mixed $value): int
    {
        return match (true) {
            is_int($value) => TaggedValue::fitsInt32($value) ? self::SMI : self::HEAP_NUMBER,
            is_float($value) => self::HEAP_NUMBER,
            is_bool($value) => self::BOOLEAN,
            $value === null, $value === JsNull::Null => self::NULLISH,
            $value === Hole::Uninitialized => self::HOLE,
            $value instanceof ScriptFunction => self::FUNCTION,
            is_string($value) => self::STRING,
            default => self::OBJECT,
        };
    }
}
