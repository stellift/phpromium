<?php

declare(strict_types=1);

namespace Phpromium\Js\Builtins;

use Phpromium\Js\Runtime\Conversions;
use Phpromium\Js\Runtime\JsObject;
use Phpromium\Js\Runtime\JsPrimitiveWrapper;

final class NumberBuiltins extends BuiltinSet
{
    private const DIGITS = '0123456789abcdefghijklmnopqrstuvwxyz';
    private const MAX_FRACTION_DIGITS = 52;

    public function install(JsObject $global): void
    {
        $prototype = $this->engine->realm->numberPrototype;
        $number = $this->constructor($global, 'Number', 1, $prototype, function (mixed $self, array $arguments, ?JsObject $newTarget) use ($prototype): mixed {
            $value = $arguments === [] ? 0 : $this->number($arguments[0]);
            return $newTarget === null ? $value : new JsPrimitiveWrapper($this->engine->prototypeFor($newTarget, $prototype), $value);
        });
        $this->constants($number, [
            'MAX_SAFE_INTEGER' => Conversions::MAX_SAFE_INTEGER, 'MIN_SAFE_INTEGER' => -Conversions::MAX_SAFE_INTEGER, 'MAX_VALUE' => PHP_FLOAT_MAX,
            'MIN_VALUE' => 5e-324, 'EPSILON' => PHP_FLOAT_EPSILON, 'POSITIVE_INFINITY' => INF, 'NEGATIVE_INFINITY' => -INF, 'NaN' => NAN,
        ]);
        $this->installPredicates($number, $global);
        $this->installParsers($number, $global);
        $this->installFormatting($prototype);
        $this->installBoolean($global);
    }

    private function installPredicates(JsObject $number, JsObject $global): void
    {
        $isInteger = static fn(mixed $value) => is_int($value) || (is_float($value) && is_finite($value) && $value === floor($value));
        $isFinite = static fn(mixed $value) => is_int($value) || (is_float($value) && is_finite($value));
        $isNan = static fn(mixed $value) => is_float($value) && is_nan($value);
        $this->method($number, 'isInteger', 1, static fn(mixed $self, array $arguments) => $isInteger($arguments[0] ?? null));
        $this->method($number, 'isSafeInteger', 1, static fn(mixed $self, array $arguments) => $isInteger($arguments[0] ?? null) && abs($arguments[0]) <= Conversions::MAX_SAFE_INTEGER);
        $this->method($number, 'isFinite', 1, static fn(mixed $self, array $arguments) => $isFinite($arguments[0] ?? null));
        $this->method($number, 'isNaN', 1, static fn(mixed $self, array $arguments) => $isNan($arguments[0] ?? null));
        $this->method($global, 'isFinite', 1, fn(mixed $self, array $arguments) => $isFinite($this->number($arguments[0] ?? null)));
        $this->method($global, 'isNaN', 1, fn(mixed $self, array $arguments) => $isNan($this->number($arguments[0] ?? null)));
    }

    private function installParsers(JsObject $number, JsObject $global): void
    {
        $parseFloat = $this->method($global, 'parseFloat', 1, function (mixed $self, array $arguments): int|float {
            $isNumeric = preg_match('/^\s*([+-]?(?:Infinity|(?:\d+\.?\d*|\.\d+)(?:[eE][+-]?\d+)?))/', $this->string($arguments[0] ?? null), $match);
            return $isNumeric ? $this->number($match[1]) : NAN;
        });
        $parseInt = $this->method($global, 'parseInt', 2, fn(mixed $self, array $arguments) => $this->parseInt($this->string($arguments[0] ?? null), $this->integer($arguments[1] ?? null)));
        $number->define('parseFloat', $parseFloat, JsObject::HIDDEN);
        $number->define('parseInt', $parseInt, JsObject::HIDDEN);
    }

    private function parseInt(string $text, int $radix): int|float
    {
        if (!preg_match('/^\s*([+-]?)(0[xX])?([\da-zA-Z]*)/', $text, $match)) {
            return NAN;
        }
        $hasPrefix = $match[2] !== '' && ($radix === 0 || $radix === 16);
        $digits = strtolower($hasPrefix ? $match[3] : $match[2] . $match[3]);
        $radix = $radix ?: ($hasPrefix ? 16 : 10);
        if ($radix < 2 || $radix > 36) {
            return NAN;
        }
        $length = strspn($digits, substr(self::DIGITS, 0, $radix));
        if ($length === 0) {
            return NAN;
        }
        $value = 0;
        for ($index = 0; $index < $length; $index++) {
            $value = $value * $radix + strpos(self::DIGITS, $digits[$index]);
        }

        return Conversions::normalize($match[1] === '-' ? -$value : $value);
    }

    private function value(mixed $self): int|float
    {
        $value = $self instanceof JsPrimitiveWrapper ? $self->value : $self;

        return is_int($value) || is_float($value) ? $value : $this->fail('TypeError', 'Not a number');
    }

    private function installFormatting(JsObject $prototype): void
    {
        $this->method($prototype, 'valueOf', 0, fn(mixed $self) => $this->value($self));
        $this->method($prototype, 'toString', 1, function (mixed $self, array $arguments): string {
            $radix = $this->integer($arguments[0] ?? null, 10);
            if ($radix < 2 || $radix > 36) {
                $this->fail('RangeError', 'toString() radix must be between 2 and 36');
            }
            return $radix === 10 ? $this->string($this->value($self)) : self::toRadix($this->value($self), $radix);
        });
        $this->method($prototype, 'toFixed', 1, function (mixed $self, array $arguments): string {
            $value = $this->value($self);
            return is_finite($value) && abs($value) < 1e21 ? sprintf('%.' . $this->digits($arguments[0] ?? null, 0, 100) . 'F', $value) : $this->string($value);
        });
        $this->method($prototype, 'toExponential', 1, function (mixed $self, array $arguments): string {
            $text = sprintf('%.' . $this->digits($arguments[0] ?? null, 0, 100, 6) . 'e', $this->value($self));
            return $text;
        });
        $this->method($prototype, 'toPrecision', 1, fn(mixed $self, array $arguments) => ($arguments[0] ?? null) === null
            ? $this->string($this->value($self))
            : $this->toPrecision($this->value($self), $this->digits($arguments[0], 1, 100)));
        $this->method($prototype, 'toLocaleString', 0, function (mixed $self, array $arguments): string {
            $options = $arguments[1] ?? null;
            $maximum = $options instanceof JsObject ? $options->get('maximumFractionDigits') : null;
            $minimum = $options instanceof JsObject ? $this->integer($options->get('minimumFractionDigits')) : 0;
            $text = number_format((float) $this->value($self), max($minimum, $this->integer($maximum, 3)), ',', '.');
            [$whole, $fraction] = explode(',', $text) + [1 => ''];
            $fraction = str_pad(rtrim($fraction, '0'), $minimum, '0');
            return $fraction === '' ? $whole : "$whole,$fraction";
        });
    }

    private function digits(mixed $value, int $minimum, int $maximum, int $default = 0): int
    {
        $digits = $this->integer($value, $default);

        return $digits >= $minimum && $digits <= $maximum ? $digits : $this->fail('RangeError', "Digits must be between $minimum and $maximum");
    }

    private function toPrecision(int|float $value, int $precision): string
    {
        if (!is_finite($value)) {
            return $this->string($value);
        }
        [$mantissa, $exponent] = explode('e', sprintf('%.' . ($precision - 1) . 'e', $value));
        if ((int) $exponent < -6 || (int) $exponent >= $precision) {
            return "{$mantissa}e$exponent";
        }

        return sprintf('%.' . max(0, $precision - 1 - (int) $exponent) . 'F', $value);
    }

    private static function toRadix(int|float $value, int $radix): string
    {
        if (!is_finite($value)) {
            return Conversions::floatToString((float) $value);
        }
        $whole = floor(abs($value));
        $fraction = abs($value) - $whole;
        $text = '';
        do {
            $digit = (int) fmod($whole, $radix);
            $text = self::DIGITS[$digit] . $text;
            $whole = floor($whole / $radix);
        } while ($whole > 0);
        if ($fraction > 0) {
            $text .= '.';
            for ($count = 0; $fraction > 0 && $count < self::MAX_FRACTION_DIGITS; $count++) {
                $fraction *= $radix;
                $text .= self::DIGITS[(int) $fraction];
                $fraction -= (int) $fraction;
            }
        }

        return ($value < 0 ? '-' : '') . $text;
    }

    private function installBoolean(JsObject $global): void
    {
        $prototype = $this->engine->realm->booleanPrototype;
        $this->constructor($global, 'Boolean', 1, $prototype, function (mixed $self, array $arguments, ?JsObject $newTarget) use ($prototype): mixed {
            $value = Conversions::truthy($arguments[0] ?? null);
            return $newTarget === null ? $value : new JsPrimitiveWrapper($this->engine->prototypeFor($newTarget, $prototype), $value);
        });
        $unwrap = static fn(mixed $self) => $self instanceof JsPrimitiveWrapper ? $self->value : $self;
        $this->method($prototype, 'valueOf', 0, $unwrap);
        $this->method($prototype, 'toString', 0, static fn(mixed $self) => $unwrap($self) ? 'true' : 'false');
    }
}
