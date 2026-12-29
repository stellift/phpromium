<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Deoptimizer;

enum DeoptimizeReason: string
{
    case NotASmi = 'not a Smi';
    case NotANumber = 'not a Number';
    case NotInt32 = 'not int32';
    case Hole = 'hole';
    case Overflow = 'overflow';
    case LostPrecision = 'lost precision or minus zero';
    case InsufficientTypeFeedback = 'insufficient type feedback';
    case OSREarlyExit = 'exit from OSR\'d inner loop';
    case StackOverflow = 'stack overflow';
    case InterruptBudget = 'interrupt budget';
    case HandleScopeFull = 'handle scope full';

    public function invalidatesCode(): bool
    {
        return match ($this) {
            self::OSREarlyExit, self::StackOverflow, self::InterruptBudget, self::HandleScopeFull => false,
            default => true,
        };
    }

    public function disprovesInt32(): bool
    {
        return match ($this) {
            self::NotASmi, self::NotInt32, self::Overflow, self::LostPrecision => true,
            default => false,
        };
    }
}
