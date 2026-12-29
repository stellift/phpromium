<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Maglev\Ir;

use Phpromium\Js\Jit\Maglev\MaglevAssembler;
use Phpromium\Js\Jit\Maglev\ValueRepresentation;

final class Int32ShiftRightLogical extends Int32ShiftNode
{
    public function representation(): ValueRepresentation
    {
        return ValueRepresentation::Uint32;
    }

    public function generateCode(MaglevAssembler $masm): void
    {
        $masm->shrl($this->register(), $this->count());
    }
}
