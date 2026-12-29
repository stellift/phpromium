<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Maglev\Ir;

use Phpromium\Js\Jit\Codegen\Condition;
use Phpromium\Js\Jit\Codegen\Register;
use Phpromium\Js\Jit\Codegen\TaggedValue;
use Phpromium\Js\Jit\Deoptimizer\DeoptimizeReason;
use Phpromium\Js\Jit\Maglev\MaglevAssembler;

final class CheckNotHole extends NodeBase
{
    public const ?DeoptimizeReason DEOPTIMIZE_REASON = DeoptimizeReason::Hole;

    public function setValueLocationConstraints(): void
    {
        $this->useRegister(0);
    }

    public function generateCode(MaglevAssembler $masm): void
    {
        $masm->movq(Register::SCRATCH, TaggedValue::HOLE);
        $masm->cmpq($this->register(), Register::SCRATCH);
        $masm->emitEagerDeoptIf(Condition::Equal, $this);
    }
}
