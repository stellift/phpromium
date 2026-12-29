<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Maglev;

use Phpromium\Js\Jit\Codegen\Condition;

enum Operation
{
    case Equal;
    case LessThan;
    case LessThanOrEqual;
    case GreaterThan;
    case GreaterThanOrEqual;

    public function int32Condition(): Condition
    {
        return match ($this) {
            self::Equal => Condition::Equal,
            self::LessThan => Condition::Less,
            self::LessThanOrEqual => Condition::LessEqual,
            self::GreaterThan => Condition::Greater,
            self::GreaterThanOrEqual => Condition::GreaterEqual,
        };
    }

    public function float64Condition(): Condition
    {
        return match ($this) {
            self::Equal => Condition::Equal,
            self::LessThan, self::GreaterThan => Condition::Above,
            self::LessThanOrEqual, self::GreaterThanOrEqual => Condition::AboveEqual,
        };
    }

    public function evaluate(float $left, float $right): bool
    {
        return match ($this) {
            self::Equal => $left === $right,
            self::LessThan => $left < $right,
            self::LessThanOrEqual => $left <= $right,
            self::GreaterThan => $left > $right,
            self::GreaterThanOrEqual => $left >= $right,
        };
    }

    public function swapsFloat64Operands(): bool
    {
        return $this === self::LessThan || $this === self::LessThanOrEqual;
    }
}
