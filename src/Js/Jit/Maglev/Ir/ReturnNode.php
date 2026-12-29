<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Maglev\Ir;

use Phpromium\Js\Jit\Codegen\Register;
use Phpromium\Js\Jit\Maglev\MaglevAssembler;

final class ReturnNode extends ControlNode
{
    public function setValueLocationConstraints(): void
    {
        $this->useFixed(0, Register::RETURN);
    }

    public function generateCode(MaglevAssembler $masm): void
    {
        $masm->movq(Register::RSP, Register::RBP);
        $masm->popq(Register::RBP);
        $masm->ret();
    }
}
