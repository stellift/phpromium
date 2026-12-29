<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Maglev\Ir;

use Phpromium\Js\Jit\Codegen\Condition;
use Phpromium\Js\Jit\Codegen\Label;
use Phpromium\Js\Jit\Codegen\Register;
use Phpromium\Js\Jit\Maglev\MaglevAssembler;
use Phpromium\Js\Jit\Maglev\ValueRepresentation;

final class Int32Divide extends ValueNode
{
    public function representation(): ValueRepresentation
    {
        return ValueRepresentation::Int32;
    }

    public function setValueLocationConstraints(): void
    {
        $this->useAndClobberFixed(0, Register::RAX);
        $this->useRegister(1);
        $this->temporaries = [Register::RDX];
        $this->defineAsFixed(Register::RAX);
    }

    public function generateCode(MaglevAssembler $masm): void
    {
        $dividend = $this->register();
        $divisor = $this->register(1);
        $divisorIsMinusOne = new Label();
        $divisorIsZero = new Label();
        $done = new Label();
        $masm->testl($divisor, $divisor);
        $masm->j(Condition::Equal, $divisorIsZero);
        $masm->cmpl($divisor, -1);
        $masm->j(Condition::Equal, $divisorIsMinusOne);
        $masm->cdq();
        $masm->idivl($divisor);
        $masm->jmp($done);
        $masm->bind($divisorIsZero);
        $masm->xorl($dividend, $dividend);
        $masm->bind($divisorIsMinusOne);
        $masm->negl($dividend);
        $masm->bind($done);
    }
}
