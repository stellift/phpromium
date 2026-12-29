<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Maglev\Ir;

use Phpromium\Js\Jit\Codegen\Condition;
use Phpromium\Js\Jit\Deoptimizer\DeoptimizeReason;
use Phpromium\Js\Jit\Maglev\MaglevAssembler;
use Phpromium\Js\Jit\Maglev\ValueRepresentation;

final class CheckedUint32ToInt32 extends ValueNode
{
    public const ?DeoptimizeReason DEOPTIMIZE_REASON = DeoptimizeReason::NotInt32;

    public function representation(): ValueRepresentation
    {
        return ValueRepresentation::Int32;
    }

    public function setValueLocationConstraints(): void
    {
        $this->useRegister(0);
        $this->defineSameAsFirst();
    }

    public function generateCode(MaglevAssembler $masm): void
    {
        $masm->testl($this->register(), $this->register());
        $masm->emitEagerDeoptIf(Condition::Negative, $this);
    }
}
