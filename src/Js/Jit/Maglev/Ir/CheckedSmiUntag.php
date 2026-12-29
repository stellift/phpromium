<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Maglev\Ir;

use Phpromium\Js\Jit\Codegen\Condition;
use Phpromium\Js\Jit\Deoptimizer\DeoptimizeReason;
use Phpromium\Js\Jit\Maglev\MaglevAssembler;
use Phpromium\Js\Jit\Maglev\ValueRepresentation;

final class CheckedSmiUntag extends ValueNode
{
    public const ?DeoptimizeReason DEOPTIMIZE_REASON = DeoptimizeReason::NotASmi;

    public function representation(): ValueRepresentation
    {
        return ValueRepresentation::Int32;
    }

    public function setValueLocationConstraints(): void
    {
        $this->useRegister(0);
        $this->defineAsRegister();
    }

    public function generateCode(MaglevAssembler $masm): void
    {
        $value = $this->register();
        $masm->compareTagWithSmi($value);
        $masm->emitEagerDeoptIf(Condition::NotEqual, $this);
        $masm->movl($this->resultRegister(), $value);
    }
}
