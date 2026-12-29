<?php

declare(strict_types=1);

namespace Phpromium\Js\Builtins;

use Phpromium\Js\Runtime\Conversions;
use Phpromium\Js\Runtime\JsObject;

final class MathBuiltins extends BuiltinSet
{
    private const FLOAT_FUNCTIONS = [
        'sqrt', 'sin', 'cos', 'tan', 'asin', 'acos', 'atan', 'sinh', 'cosh', 'tanh', 'asinh', 'acosh', 'atanh', 'exp', 'expm1', 'log', 'log10', 'log1p',
    ];

    public function install(JsObject $global): void
    {
        $math = $this->engine->newObject();
        $global->define('Math', $math, JsObject::HIDDEN);
        $this->constants($math, ['PI' => M_PI, 'E' => M_E, 'LN2' => M_LN2, 'LN10' => M_LN10, 'LOG2E' => M_LOG2E, 'LOG10E' => M_LOG10E, 'SQRT2' => M_SQRT2, 'SQRT1_2' => M_SQRT1_2]);
        foreach (self::FLOAT_FUNCTIONS as $name) {
            $this->unary($math, $name, static fn(int|float $value) => $name((float) $value));
        }
        $this->unary($math, 'log2', static fn(int|float $value) => log((float) $value, 2));
        $this->unary($math, 'cbrt', static fn(int|float $value) => $value < 0 ? -((-$value) ** (1 / 3)) : round($value ** (1 / 3), 14));
        $this->unary($math, 'abs', abs(...));
        $this->unary($math, 'floor', static fn(int|float $value) => is_int($value) ? $value : floor($value));
        $this->unary($math, 'ceil', static fn(int|float $value) => is_int($value) ? $value : ceil($value));
        $this->unary($math, 'round', static fn(int|float $value) => is_int($value) ? $value : floor($value + 0.5));
        $this->unary($math, 'trunc', static fn(int|float $value) => is_int($value) || !is_finite($value) ? $value : ($value < 0 ? ceil($value) : floor($value)));
        $this->unary($math, 'sign', static fn(int|float $value) => $value > 0 ? 1 : ($value < 0 ? -1 : $value));
        $this->unary($math, 'fround', static fn(int|float $value) => unpack('g', pack('g', $value))[1]);
        $this->unary($math, 'clz32', static fn(int|float $value) => ($unsigned = Conversions::toInt32($value) & 0xFFFFFFFF) === 0 ? 32 : 32 - strlen(decbin($unsigned)));
        $this->installVariadic($math);
    }

    private function unary(JsObject $math, string $name, callable $compute): void
    {
        $this->method($math, $name, 1, fn(mixed $self, array $arguments) => Conversions::normalize($compute($this->number($arguments[0] ?? null))));
    }

    private function installVariadic(JsObject $math): void
    {
        $this->method($math, 'max', 2, fn(mixed $self, array $arguments) => $this->extreme($arguments, -INF, static fn(int|float $left, int|float $right) => $left > $right || ($left === 0 && $right === -0.0)));
        $this->method($math, 'min', 2, fn(mixed $self, array $arguments) => $this->extreme($arguments, INF, static fn(int|float $left, int|float $right) => $left < $right || ($left === -0.0 && $right === 0)));
        $this->method($math, 'pow', 2, fn(mixed $self, array $arguments) => $this->engine->operators->power($arguments[0] ?? null, $arguments[1] ?? null));
        $this->method($math, 'atan2', 2, fn(mixed $self, array $arguments) => atan2($this->number($arguments[0] ?? null), $this->number($arguments[1] ?? null)));
        $this->method($math, 'hypot', 2, fn(mixed $self, array $arguments) => Conversions::normalize(sqrt(array_sum(array_map(fn(mixed $value) => $this->number($value) ** 2, $arguments)))));
        $this->method($math, 'random', 0, static fn() => mt_rand(0, 0x7FFFFFFE) / 0x7FFFFFFF);
        $this->method($math, 'imul', 2, function (mixed $self, array $arguments): int {
            $left = Conversions::toInt32($this->number($arguments[0] ?? null));
            $right = Conversions::toInt32($this->number($arguments[1] ?? null));
            return Conversions::toInt32($left * ($right & 0xFFFF) + (($left * ($right >> 16 & 0xFFFF) & 0xFFFF) << 16));
        });
    }

    private function extreme(array $arguments, float $initial, callable $wins): int|float
    {
        $result = $initial;
        foreach ($arguments as $argument) {
            $value = $this->number($argument);
            if (is_float($value) && is_nan($value)) {
                return NAN;
            }
            $result = $wins($value, $result) ? $value : $result;
        }

        return $result;
    }
}
