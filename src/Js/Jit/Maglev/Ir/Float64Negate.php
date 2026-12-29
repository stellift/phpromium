<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Maglev\Ir;

use Phpromium\Js\Jit\Codegen\DoubleRegister;
use Phpromium\Js\Jit\Codegen\Register;
use Phpromium\Js\Jit\Maglev\MaglevAssembler;
use Phpromium\Js\Jit\Maglev\ValueRepresentation;

final class Float64Negate extends ValueNode
{
    public function representation(): ValueRepresentation
    {
        return ValueRepresentation::Float64;
    }

    public function setValueLocationConstraints(): void
    {
        $this->useRegister(0);
        $this->defineSameAsFirst();
    }

    public function generateCode(MaglevAssembler $masm): void
    {
        $masm->movq(Register::SCRATCH, PHP_INT_MIN);
        $masm->movqToDouble(DoubleRegister::SCRATCH, Register::SCRATCH);
        $masm->xorpd($this->doubleRegister(), DoubleRegister::SCRATCH);
    }
}
