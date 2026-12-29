<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Maglev\Ir;

use Phpromium\Js\Jit\Codegen\Label;
use Phpromium\Js\Jit\Codegen\TaggedValue;
use Phpromium\Js\Jit\Maglev\MaglevAssembler;

final class ToBoolean extends BooleanNode
{
    public function setValueLocationConstraints(): void
    {
        $this->useRegister(0);
        $this->defineAsRegister();
    }

    public function generateCode(MaglevAssembler $masm): void
    {
        $isTrue = new Label();
        $isFalse = new Label();
        $done = new Label();
        $masm->jumpIfToBoolean($this->inputs[0], $isTrue, $isFalse);
        $masm->bind($isTrue);
        $masm->movq($this->resultRegister(), TaggedValue::TRUE);
        $masm->jmp($done);
        $masm->bind($isFalse);
        $masm->movq($this->resultRegister(), TaggedValue::FALSE);
        $masm->bind($done);
    }
}
