<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Maglev\Ir;

use Phpromium\Js\Jit\Codegen\Condition;
use Phpromium\Js\Jit\Codegen\Label;
use Phpromium\Js\Jit\Codegen\Register;
use Phpromium\Js\Jit\Deoptimizer\DeoptimizeReason;
use Phpromium\Js\Jit\Maglev\MaglevAssembler;
use Phpromium\Js\Jit\Maglev\ValueRepresentation;

final class Int32ModulusWithOverflow extends ValueNode
{
    public const ?DeoptimizeReason DEOPTIMIZE_REASON = DeoptimizeReason::LostPrecision;

    public function representation(): ValueRepresentation
    {
        return ValueRepresentation::Int32;
    }

    public function setValueLocationConstraints(): void
    {
        $this->useAndClobberFixed(0, Register::RAX);
        $this->useRegister(1);
        $this->temporaries = [Register::RDX];
        $this->defineAsFixed(Register::RDX);
    }

    public function generateCode(MaglevAssembler $masm): void
    {
        $left = $this->register();
        $right = $this->register(1);
        $remainder = $this->resultRegister();
        $divisorIsMinusOne = new Label();
        $done = new Label();
        $masm->testl($right, $right);
        $masm->emitEagerDeoptIf(Condition::Equal, $this);
        $masm->movl(Register::SCRATCH, $left);
        $masm->cmpl($right, -1);
        $masm->j(Condition::Equal, $divisorIsMinusOne);
        $masm->cdq();
        $masm->idivl($right);
        $masm->testl($remainder, $remainder);
        $masm->j(Condition::NotEqual, $done);
        $masm->bind($divisorIsMinusOne);
        $masm->xorl($remainder, $remainder);
        $masm->testl(Register::SCRATCH, Register::SCRATCH);
        $masm->emitEagerDeoptIf(Condition::Negative, $this);
        $masm->bind($done);
    }
}
