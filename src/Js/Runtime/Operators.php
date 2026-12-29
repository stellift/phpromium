<?php

declare(strict_types=1);

namespace Phpromium\Js\Runtime;

use Phpromium\Js\Engine;

final class Operators
{
    private const INT32_MASK = 0xFFFFFFFF;

    private readonly Conversions $conversions;

    public function __construct(private readonly Engine $engine)
    {
        $this->conversions = $engine->conversions;
    }

    public function add(mixed $left, mixed $right): mixed
    {
        if (is_string($left) && is_string($right)) {
            return $left . $right;
        }
        if (!self::areNumbers($left, $right)) {
            $left = $this->conversions->toPrimitive($left);
            $right = $this->conversions->toPrimitive($right);
            if (is_string($left) || is_string($right)) {
                return $this->conversions->toString($left) . $this->conversions->toString($right);
            }
            [$left, $right] = $this->toNumbers($left, $right);
        }

        return self::clamp($left + $right);
    }

    public function subtract(mixed $left, mixed $right): int|float
    {
        [$left, $right] = $this->toNumbers($left, $right);

        return self::clamp($left - $right);
    }

    public function multiply(mixed $left, mixed $right): int|float
    {
        [$left, $right] = $this->toNumbers($left, $right);
        $product = $left * $right;
        if ($product === 0 && ($left < 0 || $right < 0)) {
            return -0.0;
        }

        return self::clamp($product);
    }

    public function divide(mixed $left, mixed $right): int|float
    {
        [$left, $right] = $this->toNumbers($left, $right);
        if ($left == 0 || $right == 0) {
            $quotient = fdiv($left, $right);
            return $quotient == 0 && $left === 0 && $right > 0 ? 0 : $quotient;
        }

        return $left / $right;
    }

    public function modulo(mixed $left, mixed $right): int|float
    {
        [$left, $right] = $this->toNumbers($left, $right);
        if (is_int($left) && is_int($right) && $right !== 0) {
            $remainder = $left % $right;
            return $remainder === 0 && $left < 0 ? -0.0 : $remainder;
        }

        return fmod($left, $right);
    }

    public function power(mixed $left, mixed $right): int|float
    {
        [$left, $right] = $this->toNumbers($left, $right);
        if (is_float($right) && is_nan($right)) {
            return NAN;
        }

        return $right < 0 && $left == 0 ? INF : self::clamp($left ** $right);
    }

    public function bitAnd(mixed $left, mixed $right): int
    {
        return $this->toInt32($left) & $this->toInt32($right);
    }

    public function bitOr(mixed $left, mixed $right): int
    {
        return $this->toInt32($left) | $this->toInt32($right);
    }

    public function bitXor(mixed $left, mixed $right): int
    {
        return $this->toInt32($left) ^ $this->toInt32($right);
    }

    public function bitNot(mixed $value): int
    {
        return ~$this->toInt32($value);
    }

    public function shiftLeft(mixed $left, mixed $right): int
    {
        return Conversions::toInt32($this->toInt32($left) << ($this->toInt32($right) & 31));
    }

    public function shiftRight(mixed $left, mixed $right): int
    {
        return $this->toInt32($left) >> ($this->toInt32($right) & 31);
    }

    public function shiftRightUnsigned(mixed $left, mixed $right): int
    {
        return ($this->toInt32($left) & self::INT32_MASK) >> ($this->toInt32($right) & 31);
    }

    private function toInt32(mixed $value): int
    {
        return Conversions::toInt32($this->conversions->toNumber($value));
    }

    public function negate(mixed $value): int|float
    {
        $number = $this->conversions->toNumber($value);

        return $number === 0 ? -0.0 : -$number;
    }

    public function increment(mixed $value): int|float
    {
        return self::clamp($this->conversions->toNumber($value) + 1);
    }

    public function decrement(mixed $value): int|float
    {
        return self::clamp($this->conversions->toNumber($value) - 1);
    }

    public function strictEquals(mixed $left, mixed $right): bool
    {
        return $left === $right || (self::areNumbers($left, $right) && $left == $right);
    }

    public function looseEquals(mixed $left, mixed $right): bool
    {
        if ($this->strictEquals($left, $right)) {
            return true;
        }
        $leftIsNullish = $left === null || $left === JsNull::Null;
        $rightIsNullish = $right === null || $right === JsNull::Null;
        if ($leftIsNullish || $rightIsNullish) {
            return $leftIsNullish && $rightIsNullish;
        }
        if ($left instanceof JsObject && $right instanceof JsObject) {
            return false;
        }
        $left = $this->conversions->toPrimitive($left);
        $right = $this->conversions->toPrimitive($right);
        if ((is_string($left) && is_string($right)) || $left instanceof JsSymbol || $right instanceof JsSymbol) {
            return $left === $right;
        }

        return $this->conversions->toNumber($left) == $this->conversions->toNumber($right);
    }

    public function less(mixed $left, mixed $right): bool
    {
        [$left, $right, $areStrings] = $this->toComparable($left, $right);

        return $areStrings ? strcmp($left, $right) < 0 : $left < $right;
    }

    public function lessOrEqual(mixed $left, mixed $right): bool
    {
        [$left, $right, $areStrings] = $this->toComparable($left, $right);

        return $areStrings ? strcmp($left, $right) <= 0 : $left <= $right;
    }

    /** @return array{mixed,mixed,bool} */
    private function toComparable(mixed $left, mixed $right): array
    {
        if (self::areNumbers($left, $right)) {
            return [$left, $right, false];
        }
        $left = $this->conversions->toPrimitive($left, 'number');
        $right = $this->conversions->toPrimitive($right, 'number');
        if (is_string($left) && is_string($right)) {
            return [$left, $right, true];
        }

        return [$this->conversions->toNumber($left), $this->conversions->toNumber($right), false];
    }

    public function typeOf(mixed $value): string
    {
        return match (true) {
            $value === null => 'undefined',
            is_string($value) => 'string',
            is_int($value), is_float($value) => 'number',
            is_bool($value) => 'boolean',
            $value instanceof JsFunction => 'function',
            $value instanceof JsSymbol => 'symbol',
            default => 'object',
        };
    }

    public function instanceOf(mixed $value, mixed $constructor): bool
    {
        if (!$constructor instanceof JsObject) {
            $this->engine->throwError('TypeError', "Right-hand side of 'instanceof' is not callable");
        }
        $custom = $constructor->get(JsSymbol::HAS_INSTANCE);
        if ($custom instanceof JsFunction) {
            return Conversions::truthy($custom->call($constructor, [$value]));
        }
        $prototype = $constructor->get('prototype');
        for ($object = $value instanceof JsObject ? $value->prototype : null; $object !== null; $object = $object->prototype) {
            if ($object === $prototype) {
                return true;
            }
        }

        return false;
    }

    public function in(mixed $key, mixed $object): bool
    {
        if (!$object instanceof JsObject) {
            $this->engine->throwError('TypeError', "Cannot use 'in' operator to search for a key in " . Inspector::summary($object));
        }

        return $object->has($this->conversions->toPropertyKey($key));
    }

    private static function areNumbers(mixed $left, mixed $right): bool
    {
        return (is_int($left) || is_float($left)) && (is_int($right) || is_float($right));
    }

    /** @return array{int|float,int|float} */
    private function toNumbers(mixed $left, mixed $right): array
    {
        return self::areNumbers($left, $right) ? [$left, $right] : [$this->conversions->toNumber($left), $this->conversions->toNumber($right)];
    }

    private static function clamp(int|float $value): int|float
    {
        return is_int($value) && ($value > Conversions::MAX_SAFE_INTEGER || $value < -Conversions::MAX_SAFE_INTEGER) ? (float) $value : $value;
    }
}
