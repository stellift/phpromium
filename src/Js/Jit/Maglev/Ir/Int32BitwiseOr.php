<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Maglev\Ir;

use Phpromium\Js\Jit\Maglev\MaglevAssembler;

final class Int32BitwiseOr extends Int32BitwiseNode
{
    public function generateCode(MaglevAssembler $masm): void
    {
        $masm->orl($this->register(), $this->registerOrImmediate(1));
    }
}
