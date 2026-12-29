<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Maglev\Ir;

use Phpromium\Js\Jit\Codegen\Condition;
use Phpromium\Js\Jit\Codegen\IsolateData;
use Phpromium\Js\Jit\Deoptimizer\DeoptimizeReason;
use Phpromium\Js\Jit\Maglev\MaglevAssembler;

final class ReduceInterruptBudget extends NodeBase
{
    public const ?DeoptimizeReason DEOPTIMIZE_REASON = DeoptimizeReason::InterruptBudget;

    public function setValueLocationConstraints(): void {}

    public function generateCode(MaglevAssembler $masm): void
    {
        $masm->subq(IsolateData::field(IsolateData::INTERRUPT_BUDGET), 1);
        $masm->emitEagerDeoptIf(Condition::Negative, $this);
    }
}
