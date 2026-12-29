<?php

declare(strict_types=1);

namespace Phpromium\Js\Runtime;

use Phpromium\Js\Engine;

final class Conversions
{
    public const MAX_SAFE_INTEGER = 9007199254740991;
    private const NUMERIC_LITERAL = '/^[+-]?(?:\d+\.?\d*|\.\d+)(?:[eE][+-]?\d+)?$/';
    private const WHITESPACE = " \t\n\r\0\x0B\f\u{A0}\u{FEFF}";

    public function __construct(private readonly Engine $engine) {}

    public static function truthy(mixed $value): bool
    {
        return match (true) {
            is_bool($value) => $value,
            is_string($value) => $value !== '',
            is_int($value) => $value !== 0,
            is_float($value) => $value != 0 && !is_nan($value),
            default => $value !== null && $value !== JsNull::Null && !($value instanceof JsBigInt && $value->isZero()) && !$value instanceof UndetectableObject,
        };
    }

    public static function toUint32(int|float $value): int
    {
        return self::toInt32($value) & 0xFFFFFFFF;
    }

    public static function toInt32(int|float $value): int
    {
        if (is_float($value)) {
            $value = is_finite($value) ? (int) fmod($value, 4294967296.0) : 0;
        }

        return (($value & 0xFFFFFFFF) ^ 0x80000000) - 0x80000000;
    }

    public static function normalize(int|float $value): int|float
    {
        if (is_int($value)) {
            return $value > self::MAX_SAFE_INTEGER || $value < -self::MAX_SAFE_INTEGER ? (float) $value : $value;
        }
        $isInteger = $value === floor($value) && abs($value) <= self::MAX_SAFE_INTEGER;

        return $isInteger && ($value != 0 || fdiv(1, $value) > 0) ? (int) $value : $value;
    }

    public function toNumber(mixed $value): int|float
    {
        return match (true) {
            is_int($value), is_float($value) => $value,
            is_bool($value) => (int) $value,
            is_string($value) => self::parseNumber($value),
            $value === null => NAN,
            $value === JsNull::Null => 0,
            $value instanceof JsSymbol => $this->engine->throwError('TypeError', 'Cannot convert a Symbol value to a number'),
            $value instanceof JsBigInt => $this->engine->throwError('TypeError', 'Cannot convert a BigInt value to a number'),
            default => $this->toNumber($this->toPrimitive($value, 'number')),
        };
    }

    public function toNumeric(mixed $value): int|float|JsBigInt
    {
        if (is_int($value) || is_float($value)) {
            return $value;
        }
        $primitive = $this->toPrimitive($value, 'number');

        return $primitive instanceof JsBigInt ? $primitive : $this->toNumber($primitive);
    }

    public function toBigInt(mixed $value): JsBigInt
    {
        $primitive = $this->toPrimitive($value, 'number');
        if (is_string($primitive)) {
            return JsBigInt::parse($primitive) ?? $this->engine->throwError('SyntaxError', "Cannot convert $primitive to a BigInt");
        }

        return match (true) {
            $primitive instanceof JsBigInt => $primitive,
            is_bool($primitive) => JsBigInt::fromInteger((int) $primitive),
            default => $this->engine->throwError('TypeError', 'Cannot convert ' . Inspector::summary($primitive) . ' to a BigInt'),
        };
    }

    private static function parseNumber(string $text): int|float
    {
        $text = trim($text, self::WHITESPACE);
        if ($text === '') {
            return 0;
        }
        if (preg_match(self::NUMERIC_LITERAL, $text)) {
            return self::normalize((float) $text);
        }
        if (preg_match('/^0(?:x[\da-f]+|b[01]+|o[0-7]+)$/i', $text)) {
            return self::normalize(intval($text, 0) ?: hexdec($text));
        }

        return match ($text) {
            'Infinity', '+Infinity' => INF,
            '-Infinity' => -INF,
            default => NAN,
        };
    }

    public function toInteger(mixed $value, int $default = 0): int
    {
        if ($value === null) {
            return $default;
        }
        $number = $this->toNumber($value);
        if (is_int($number)) {
            return $number;
        }

        return is_nan($number) ? 0 : (int) max(-self::MAX_SAFE_INTEGER, min(self::MAX_SAFE_INTEGER, $number));
    }

    public function toString(mixed $value): string
    {
        return match (true) {
            is_string($value) => $value,
            is_int($value) => (string) $value,
            is_float($value) => self::floatToString($value),
            is_bool($value) => $value ? 'true' : 'false',
            $value === null => 'undefined',
            $value === JsNull::Null => 'null',
            $value instanceof JsSymbol => $this->engine->throwError('TypeError', 'Cannot convert a Symbol value to a string'),
            $value instanceof JsBigInt => $value->toString(),
            default => $this->toString($this->toPrimitive($value, 'string')),
        };
    }

    public static function floatToString(float $value): string
    {
        if (is_nan($value)) {
            return 'NaN';
        }
        if (is_infinite($value)) {
            return $value > 0 ? 'Infinity' : '-Infinity';
        }
        if ($value == 0) {
            return '0';
        }
        preg_match('/^(-?)(\d+)(?:\.(\d+))?(?:E([+-]\d+))?$/', var_export($value, true), $match);
        $fraction = rtrim($match[3] ?? '', '0');
        $digits = ltrim($match[2] . $fraction, '0');
        $point = strlen($match[2]) + (int) ($match[4] ?? 0) - (strlen($match[2] . $fraction) - strlen($digits));
        $digits = rtrim($digits, '0');

        return $match[1] . self::placePoint($digits, $point);
    }

    private static function placePoint(string $digits, int $point): string
    {
        $count = strlen($digits);
        if ($point > 21 || $point < -5) {
            $exponent = $point - 1;
            return $digits[0] . ($count > 1 ? '.' . substr($digits, 1) : '') . 'e' . ($exponent > 0 ? '+' : '') . $exponent;
        }
        if ($point <= 0) {
            return '0.' . str_repeat('0', -$point) . $digits;
        }

        return $count <= $point ? str_pad($digits, $point, '0') : substr($digits, 0, $point) . '.' . substr($digits, $point);
    }

    public function toPrimitive(mixed $value, string $hint = 'default'): mixed
    {
        if ($value === Hole::Uninitialized) {
            $this->engine->throwError('ReferenceError', 'Cannot access variable before initialization');
        }
        if (!$value instanceof JsObject) {
            return $value;
        }
        $exotic = $value->get(JsSymbol::TO_PRIMITIVE);
        if ($exotic instanceof JsFunction) {
            return $exotic->call($value, [$hint]);
        }
        $prefersString = $hint === 'string' || ($hint === 'default' && $value instanceof JsDate);
        foreach ($prefersString ? ['toString', 'valueOf'] : ['valueOf', 'toString'] as $name) {
            $method = $value->get($name);
            $result = $method instanceof JsFunction ? $method->call($value, []) : $value;
            if (!$result instanceof JsObject) {
                return $result;
            }
        }
        $this->engine->throwError('TypeError', 'Cannot convert object to primitive value');
    }

    public function toPropertyKey(mixed $value): string|int
    {
        return match (true) {
            is_string($value), is_int($value) => $value,
            $value instanceof JsSymbol => $value->key,
            $value instanceof JsObject => $this->toPropertyKey($this->toPrimitive($value, 'string')),
            default => $this->toString($value),
        };
    }

    public function toObject(mixed $value): JsObject
    {
        if ($value instanceof JsObject) {
            return $value;
        }
        if ($value === null || $value === JsNull::Null) {
            $this->engine->throwError('TypeError', 'Cannot convert undefined or null to object');
        }

        return new JsPrimitiveWrapper($this->engine->properties->prototypeOf($value), $value);
    }
}
