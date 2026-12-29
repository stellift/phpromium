<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Maglev\Ir;

use Phpromium\Js\Jit\Maglev\MaglevAssembler;

final class Int32BitwiseAnd extends Int32BitwiseNode
{
    public function generateCode(MaglevAssembler $masm): void
    {
        $masm->andl($this->register(), $this->registerOrImmediate(1));
    }
}
