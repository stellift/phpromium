<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Maglev\Ir;

use Phpromium\Js\Jit\Maglev\MaglevAssembler;

final class Int32Subtract extends Int32BinaryNode
{
    public function generateCode(MaglevAssembler $masm): void
    {
        $masm->subl($this->register(), $this->registerOrImmediate(1));
    }
}
