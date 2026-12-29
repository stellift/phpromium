<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Maglev\Ir;

use Phpromium\Js\Jit\Codegen\Condition;
use Phpromium\Js\Jit\Deoptimizer\DeoptimizeReason;
use Phpromium\Js\Jit\Maglev\MaglevAssembler;

final class Int32SubtractWithOverflow extends Int32TruncatableNode
{
    public const ?DeoptimizeReason DEOPTIMIZE_REASON = DeoptimizeReason::Overflow;

    public function generateCode(MaglevAssembler $masm): void
    {
        $masm->subl($this->register(), $this->registerOrImmediate(1));
        $masm->emitEagerDeoptIf(Condition::Overflow, $this);
    }
}
