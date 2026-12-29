<?php

declare(strict_types=1);

namespace Phpromium\Js\Runtime;

use Phpromium\Js\Engine;

final class BigIntOperators
{
    private const MAX_BITS = 1 << 24;

    public function __construct(private readonly Engine $engine) {}

    public function apply(string $operator, int|float|JsBigInt $left, int|float|JsBigInt $right): JsBigInt
    {
        if (!$left instanceof JsBigInt || !$right instanceof JsBigInt) {
            $this->engine->throwError('TypeError', 'Cannot mix BigInt and other types, use explicit conversions');
        }

        return match ($operator) {
            '+' => $left->add($right),
            '-' => $left->subtract($right),
            '*' => $left->multiply($right),
            '/' => $left->divide($this->requireNonZero($right)),
            '%' => $left->modulo($this->requireNonZero($right)),
            '**' => $left->power($this->limit($right)),
            '&' => $left->combine($right, static fn(int $first, int $second) => $first & $second),
            '|' => $left->combine($right, static fn(int $first, int $second) => $first | $second),
            '^' => $left->combine($right, static fn(int $first, int $second) => $first ^ $second),
            '<<' => $left->shiftLeft($this->limit($right, true)),
            '>>' => $left->shiftLeft(-$this->limit($right, true)),
            default => $this->engine->throwError('TypeError', 'BigInts have no unsigned right shift, use >> instead'),
        };
    }

    private function requireNonZero(JsBigInt $divisor): JsBigInt
    {
        return $divisor->isZero() ? $this->engine->throwError('RangeError', 'Division by zero') : $divisor;
    }

    private function limit(JsBigInt $value, bool $acceptsNegative = false): int
    {
        $number = $value->toNumber();
        if (abs($number) > self::MAX_BITS || ($number < 0 && !$acceptsNegative)) {
            $this->engine->throwError('RangeError', $number < 0 ? 'Exponent must be non-negative' : 'Maximum BigInt size exceeded');
        }

        return (int) $number;
    }

    public static function looselyEquals(mixed $left, mixed $right): bool
    {
        if ($left instanceof JsBigInt && $right instanceof JsBigInt) {
            return $left->compare($right) === 0;
        }
        [$integer, $other] = $left instanceof JsBigInt ? [$left, $right] : [$right, $left];
        if (is_string($other)) {
            return JsBigInt::parse($other)?->compare($integer) === 0;
        }

        return self::compareWithNumber($integer, (float) $other) === 0;
    }

    public static function compare(mixed $left, mixed $right): ?int
    {
        if (is_string($left) || is_string($right)) {
            $left = is_string($left) ? JsBigInt::parse($left) : $left;
            $right = is_string($right) ? JsBigInt::parse($right) : $right;
        }
        if ($left === null || $right === null) {
            return null;
        }
        if ($left instanceof JsBigInt && $right instanceof JsBigInt) {
            return $left->compare($right);
        }
        if ($left instanceof JsBigInt) {
            return self::compareWithNumber($left, (float) $right);
        }
        $order = self::compareWithNumber($right, (float) $left);

        return $order === null ? null : -$order;
    }

    private static function compareWithNumber(JsBigInt $integer, float $number): ?int
    {
        if (is_nan($number)) {
            return null;
        }
        if (is_infinite($number)) {
            return $number > 0 ? -1 : 1;
        }

        return $integer->compare(JsBigInt::fromFloat(floor($number))) ?: ($number > floor($number) ? -1 : 0);
    }
}
