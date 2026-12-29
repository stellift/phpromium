<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Maglev\Ir;

use Phpromium\Js\Jit\Deoptimizer\DeoptimizeReason;
use Phpromium\Js\Jit\Maglev\MaglevAssembler;
use Phpromium\Js\Jit\Maglev\ValueRepresentation;

final class CheckedNumberToFloat64 extends ValueNode
{
    public const ?DeoptimizeReason DEOPTIMIZE_REASON = DeoptimizeReason::NotANumber;

    public function representation(): ValueRepresentation
    {
        return ValueRepresentation::Float64;
    }

    public function setValueLocationConstraints(): void
    {
        $this->useRegister(0);
        $this->defineAsRegister();
    }

    public function generateCode(MaglevAssembler $masm): void
    {
        $masm->numberToFloat64($this->resultDoubleRegister(), $this->register(), $this);
    }
}
