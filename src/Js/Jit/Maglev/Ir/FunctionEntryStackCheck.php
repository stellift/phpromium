<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Maglev\Ir;

use Phpromium\Js\Jit\Codegen\Condition;
use Phpromium\Js\Jit\Codegen\IsolateData;
use Phpromium\Js\Jit\Codegen\Register;
use Phpromium\Js\Jit\Deoptimizer\DeoptimizeReason;
use Phpromium\Js\Jit\Maglev\MaglevAssembler;

final class FunctionEntryStackCheck extends NodeBase
{
    public const ?DeoptimizeReason DEOPTIMIZE_REASON = DeoptimizeReason::StackOverflow;

    public function setValueLocationConstraints(): void {}

    public function generateCode(MaglevAssembler $masm): void
    {
        $masm->cmpq(Register::RSP, IsolateData::field(IsolateData::STACK_LIMIT));
        $masm->emitEagerDeoptIf(Condition::Below, $this);
    }
}
