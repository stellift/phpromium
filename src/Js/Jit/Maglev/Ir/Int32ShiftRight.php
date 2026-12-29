<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Maglev\Ir;

use Phpromium\Js\Jit\Maglev\MaglevAssembler;

final class Int32ShiftRight extends Int32ShiftNode
{
    public function generateCode(MaglevAssembler $masm): void
    {
        $masm->sarl($this->register(), $this->count());
    }
}
