<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Maglev\Ir;

use Phpromium\Js\Jit\Maglev\MaglevAssembler;

final class Float64Multiply extends Float64BinaryNode
{
    public function generateCode(MaglevAssembler $masm): void
    {
        $masm->mulsd($this->doubleRegister(), $this->doubleRegister(1));
    }
}
