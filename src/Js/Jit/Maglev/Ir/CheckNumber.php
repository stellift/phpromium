<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Maglev\Ir;

use Phpromium\Js\Jit\Codegen\Condition;
use Phpromium\Js\Jit\Codegen\Label;
use Phpromium\Js\Jit\Deoptimizer\DeoptimizeReason;
use Phpromium\Js\Jit\Maglev\MaglevAssembler;

final class CheckNumber extends NodeBase
{
    public const ?DeoptimizeReason DEOPTIMIZE_REASON = DeoptimizeReason::NotANumber;

    public function setValueLocationConstraints(): void
    {
        $this->useRegister(0);
    }

    public function generateCode(MaglevAssembler $masm): void
    {
        $done = new Label();
        $masm->compareTagWithSmi($this->register());
        $masm->j(Condition::Equal, $done);
        $masm->compareTagWithNonDouble();
        $masm->emitEagerDeoptIf(Condition::AboveEqual, $this);
        $masm->bind($done);
    }
}
