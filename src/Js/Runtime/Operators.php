<?php

declare(strict_types=1);

namespace Phpromium\Js\Runtime;

use Phpromium\Js\Engine;

final class Operators
{
    private const INT32_MASK = 0xFFFFFFFF;

    private readonly Conversions $conversions;
    private readonly BigIntOperators $bigInts;

    public function __construct(private readonly Engine $engine)
    {
        $this->bigInts = new BigIntOperators($engine);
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
            [$left, $right] = $this->toNumerics($left, $right);
            if (!self::areNumbers($left, $right)) {
                return $this->bigInts->apply('+', $left, $right);
            }
        }

        return self::clamp($left + $right);
    }

    public function subtract(mixed $left, mixed $right): int|float|JsBigInt
    {
        if (!self::areNumbers($left, $right)) {
            [$left, $right] = $this->toNumerics($left, $right);
            if (!self::areNumbers($left, $right)) {
                return $this->bigInts->apply('-', $left, $right);
            }
        }

        return self::clamp($left - $right);
    }

    public function multiply(mixed $left, mixed $right): int|float|JsBigInt
    {
        if (!self::areNumbers($left, $right)) {
            [$left, $right] = $this->toNumerics($left, $right);
            if (!self::areNumbers($left, $right)) {
                return $this->bigInts->apply('*', $left, $right);
            }
        }
        $product = $left * $right;
        if ($product === 0 && ($left < 0 || $right < 0)) {
            return -0.0;
        }

        return self::clamp($product);
    }

    public function divide(mixed $left, mixed $right): int|float|JsBigInt
    {
        [$left, $right] = $this->toNumerics($left, $right);
        if (!self::areNumbers($left, $right)) {
            return $this->bigInts->apply('/', $left, $right);
        }
        if ($left == 0 || $right == 0) {
            $quotient = fdiv($left, $right);
            return $quotient == 0 && $left === 0 && $right > 0 ? 0 : $quotient;
        }

        return $left / $right;
    }

    public function modulo(mixed $left, mixed $right): int|float|JsBigInt
    {
        [$left, $right] = $this->toNumerics($left, $right);
        if (is_int($left) && is_int($right) && $right !== 0) {
            $remainder = $left % $right;
            return $remainder === 0 && $left < 0 ? -0.0 : $remainder;
        }

        return self::areNumbers($left, $right) ? fmod($left, $right) : $this->bigInts->apply('%', $left, $right);
    }

    public function power(mixed $left, mixed $right): int|float|JsBigInt
    {
        [$left, $right] = $this->toNumerics($left, $right);
        if (!self::areNumbers($left, $right)) {
            return $this->bigInts->apply('**', $left, $right);
        }
        if (is_float($right) && is_nan($right)) {
            return NAN;
        }

        return $right < 0 && $left == 0 ? INF : self::clamp($left ** $right);
    }

    public function bitAnd(mixed $left, mixed $right): int|JsBigInt
    {
        [$left, $right] = $this->toNumerics($left, $right);

        return self::areNumbers($left, $right) ? Conversions::toInt32($left) & Conversions::toInt32($right) : $this->bigInts->apply('&', $left, $right);
    }

    public function bitOr(mixed $left, mixed $right): int|JsBigInt
    {
        [$left, $right] = $this->toNumerics($left, $right);

        return self::areNumbers($left, $right) ? Conversions::toInt32($left) | Conversions::toInt32($right) : $this->bigInts->apply('|', $left, $right);
    }

    public function bitXor(mixed $left, mixed $right): int|JsBigInt
    {
        [$left, $right] = $this->toNumerics($left, $right);

        return self::areNumbers($left, $right) ? Conversions::toInt32($left) ^ Conversions::toInt32($right) : $this->bigInts->apply('^', $left, $right);
    }

    public function bitNot(mixed $value): int|JsBigInt
    {
        $value = $this->conversions->toNumeric($value);

        return $value instanceof JsBigInt ? $value->negate()->subtract(JsBigInt::fromInteger(1)) : ~Conversions::toInt32($value);
    }

    public function shiftLeft(mixed $left, mixed $right): int|JsBigInt
    {
        [$left, $right] = $this->toNumerics($left, $right);

        return self::areNumbers($left, $right)
            ? Conversions::toInt32(Conversions::toInt32($left) << (Conversions::toInt32($right) & 31))
            : $this->bigInts->apply('<<', $left, $right);
    }

    public function shiftRight(mixed $left, mixed $right): int|JsBigInt
    {
        [$left, $right] = $this->toNumerics($left, $right);

        return self::areNumbers($left, $right) ? Conversions::toInt32($left) >> (Conversions::toInt32($right) & 31) : $this->bigInts->apply('>>', $left, $right);
    }

    public function shiftRightUnsigned(mixed $left, mixed $right): int|JsBigInt
    {
        [$left, $right] = $this->toNumerics($left, $right);

        return self::areNumbers($left, $right)
            ? (Conversions::toInt32($left) & self::INT32_MASK) >> (Conversions::toInt32($right) & 31)
            : $this->bigInts->apply('>>>', $left, $right);
    }

    public function negate(mixed $value): int|float|JsBigInt
    {
        $number = $this->conversions->toNumeric($value);
        if ($number instanceof JsBigInt) {
            return $number->negate();
        }

        return $number === 0 ? -0.0 : -$number;
    }

    public function increment(mixed $value): int|float|JsBigInt
    {
        $number = is_int($value) ? $value : $this->conversions->toNumeric($value);

        return $number instanceof JsBigInt ? $number->add(JsBigInt::fromInteger(1)) : self::clamp($number + 1);
    }

    public function decrement(mixed $value): int|float|JsBigInt
    {
        $number = is_int($value) ? $value : $this->conversions->toNumeric($value);

        return $number instanceof JsBigInt ? $number->subtract(JsBigInt::fromInteger(1)) : self::clamp($number - 1);
    }

    public function strictEquals(mixed $left, mixed $right): bool
    {
        return $left === $right
            || (self::areNumbers($left, $right) && $left == $right)
            || ($left instanceof JsBigInt && $right instanceof JsBigInt && $left->compare($right) === 0);
    }

    public function sameValue(mixed $left, mixed $right): bool
    {
        if (is_float($left) && is_nan($left)) {
            return is_float($right) && is_nan($right);
        }

        return $this->strictEquals($left, $right) && ($left !== 0.0 && $right !== 0.0 || fdiv(1, $left) === fdiv(1, $right));
    }

    public function looseEquals(mixed $left, mixed $right): bool
    {
        if ($this->strictEquals($left, $right)) {
            return true;
        }
        $leftIsNullish = $left === null || $left === JsNull::Null || $left instanceof UndetectableObject;
        $rightIsNullish = $right === null || $right === JsNull::Null || $right instanceof UndetectableObject;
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
        if ($left instanceof JsBigInt || $right instanceof JsBigInt) {
            return BigIntOperators::looselyEquals($left, $right);
        }

        return $this->conversions->toNumber($left) == $this->conversions->toNumber($right);
    }

    public function less(mixed $left, mixed $right): bool
    {
        [$left, $right, $areStrings] = $this->toComparable($left, $right);
        if ($left instanceof JsBigInt || $right instanceof JsBigInt) {
            return BigIntOperators::compare($left, $right) === -1;
        }

        return $areStrings ? strcmp($left, $right) < 0 : $left < $right;
    }

    public function lessOrEqual(mixed $left, mixed $right): bool
    {
        [$left, $right, $areStrings] = $this->toComparable($left, $right);
        if ($left instanceof JsBigInt || $right instanceof JsBigInt) {
            return in_array(BigIntOperators::compare($left, $right), [-1, 0], true);
        }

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
        if ($left instanceof JsBigInt || $right instanceof JsBigInt) {
            $toComparable = fn(mixed $value) => is_string($value) || $value instanceof JsBigInt ? $value : $this->conversions->toNumber($value);
            return [$toComparable($left), $toComparable($right), false];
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
            $value instanceof UndetectableObject => 'undefined',
            $value instanceof JsFunction => 'function',
            $value instanceof JsSymbol => 'symbol',
            $value instanceof JsBigInt => 'bigint',
            default => 'object',
        };
    }

    public function instanceOf(mixed $value, mixed $constructor): bool
    {
        if (!$constructor instanceof JsObject) {
            $this->engine->throwError('TypeError', "Right-hand side of 'instanceof' is not callable");
        }
        if ($constructor instanceof ScriptFunction && $this->hasPlainInstances($constructor)) {
            return $this->hasInstance($constructor, $value);
        }
        $custom = $constructor->get(JsSymbol::HAS_INSTANCE);
        if ($custom instanceof JsFunction && $custom !== $this->engine->realm->functionPrototype->properties[JsSymbol::HAS_INSTANCE]) {
            return Conversions::truthy($custom->call($constructor, [$value]));
        }

        return $this->hasInstance($constructor, $value);
    }

    private function hasPlainInstances(ScriptFunction $constructor): bool
    {
        for ($current = $constructor; $current instanceof ScriptFunction; $current = $current->prototype) {
            if (isset($current->properties[JsSymbol::HAS_INSTANCE]) || isset($current->accessors[JsSymbol::HAS_INSTANCE])) {
                return false;
            }
        }

        return $current === $this->engine->realm->functionPrototype;
    }

    public function hasInstance(mixed $constructor, mixed $value): bool
    {
        if (!$constructor instanceof JsFunction) {
            return false;
        }
        if ($constructor instanceof BoundFunction) {
            return $this->instanceOf($value, $constructor->target);
        }
        $prototype = $constructor->get('prototype');
        for ($object = $value instanceof JsObject ? $value->getPrototype() : null; $object !== null; $object = $object->getPrototype()) {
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

    /** @return array{int|float|JsBigInt,int|float|JsBigInt} */
    private function toNumerics(mixed $left, mixed $right): array
    {
        return self::areNumbers($left, $right) ? [$left, $right] : [$this->conversions->toNumeric($left), $this->conversions->toNumeric($right)];
    }

    private static function clamp(int|float $value): int|float
    {
        return is_int($value) && ($value > Conversions::MAX_SAFE_INTEGER || $value < -Conversions::MAX_SAFE_INTEGER) ? (float) $value : $value;
    }
}
