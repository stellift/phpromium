<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Maglev\Ir;

use Phpromium\Js\Jit\Maglev\MaglevAssembler;

final class Int32ShiftLeft extends Int32ShiftNode
{
    public function generateCode(MaglevAssembler $masm): void
    {
        $masm->shll($this->register(), $this->count());
    }
}
