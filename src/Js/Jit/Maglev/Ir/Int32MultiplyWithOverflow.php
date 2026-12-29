<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Maglev\Ir;

use Phpromium\Js\Jit\Codegen\Condition;
use Phpromium\Js\Jit\Codegen\Label;
use Phpromium\Js\Jit\Codegen\Register;
use Phpromium\Js\Jit\Deoptimizer\DeoptimizeReason;
use Phpromium\Js\Jit\Maglev\MaglevAssembler;

final class Int32MultiplyWithOverflow extends Int32TruncatableNode
{
    public const ?DeoptimizeReason DEOPTIMIZE_REASON = DeoptimizeReason::Overflow;

    public function generateCode(MaglevAssembler $masm): void
    {
        $result = $this->register();
        $right = $this->registerOrImmediate(1);
        if ($result === $right) {
            $masm->imull($result, $right);
            $masm->emitEagerDeoptIf(Condition::Overflow, $this);
            return;
        }
        $end = new Label();
        $masm->movl(Register::SCRATCH, $result);
        $masm->imull($result, $right);
        $masm->emitEagerDeoptIf(Condition::Overflow, $this);
        $masm->testl($result, $result);
        $masm->j(Condition::NotEqual, $end);
        $masm->orl(Register::SCRATCH, $right);
        $masm->emitEagerDeoptIf(Condition::Negative, $this);
        $masm->bind($end);
    }
}
