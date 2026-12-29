<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Codegen;

enum Condition: int
{
    case Overflow = 0;
    case NoOverflow = 1;
    case Below = 2;
    case AboveEqual = 3;
    case Equal = 4;
    case NotEqual = 5;
    case BelowEqual = 6;
    case Above = 7;
    case Negative = 8;
    case Positive = 9;
    case ParityEven = 10;
    case ParityOdd = 11;
    case Less = 12;
    case GreaterEqual = 13;
    case LessEqual = 14;
    case Greater = 15;

    public function negate(): self
    {
        return self::from($this->value ^ 1);
    }
}
