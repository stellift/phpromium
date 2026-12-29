<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Maglev\Ir;

use Phpromium\Js\Jit\Maglev\MaglevAssembler;
use Phpromium\Js\Jit\Maglev\ValueRepresentation;

final class Int32BitwiseNot extends ValueNode
{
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
        $masm->notl($this->register());
    }
}
