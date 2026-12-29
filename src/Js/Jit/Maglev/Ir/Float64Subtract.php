<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Maglev\Ir;

use Phpromium\Js\Jit\Maglev\MaglevAssembler;

final class Float64Subtract extends Float64BinaryNode
{
    public function generateCode(MaglevAssembler $masm): void
    {
        $masm->subsd($this->doubleRegister(), $this->doubleRegister(1));
    }
}
