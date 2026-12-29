<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Maglev\Ir;

use Phpromium\Js\Jit\Codegen\TaggedValue;
use Phpromium\Js\Jit\Maglev\MaglevAssembler;

final class LogicalNot extends BooleanNode
{
    public function setValueLocationConstraints(): void
    {
        $this->useRegister(0);
        $this->defineSameAsFirst();
    }

    public function generateCode(MaglevAssembler $masm): void
    {
        $masm->xorq($this->register(), TaggedValue::TRUE ^ TaggedValue::FALSE);
    }
}
