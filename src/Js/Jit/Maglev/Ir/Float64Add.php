<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Maglev\Ir;

use Phpromium\Js\Jit\Maglev\MaglevAssembler;

final class Float64Add extends Float64BinaryNode
{
    public function generateCode(MaglevAssembler $masm): void
    {
        $masm->addsd($this->doubleRegister(), $this->doubleRegister(1));
    }
}
