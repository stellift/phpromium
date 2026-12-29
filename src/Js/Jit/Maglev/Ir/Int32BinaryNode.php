<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Maglev\Ir;

use Phpromium\Js\Jit\Maglev\ValueRepresentation;

abstract class Int32BinaryNode extends ValueNode
{
    public function representation(): ValueRepresentation
    {
        return ValueRepresentation::Int32;
    }

    public function setValueLocationConstraints(): void
    {
        $this->useRegister(0);
        $this->useRegisterOrInt32Constant(1);
        $this->defineSameAsFirst();
    }
}
