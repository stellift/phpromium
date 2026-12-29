<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Maglev\Ir;

use Phpromium\Js\Jit\Maglev\ValueRepresentation;

abstract class Float64BinaryNode extends ValueNode
{
    public function representation(): ValueRepresentation
    {
        return ValueRepresentation::Float64;
    }

    public function setValueLocationConstraints(): void
    {
        $this->useRegister(0);
        $this->useRegister(1);
        $this->defineSameAsFirst();
    }
}
