<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Maglev\Ir;

use Phpromium\Js\Jit\Codegen\Condition;
use Phpromium\Js\Jit\Codegen\Register;
use Phpromium\Js\Jit\Codegen\TaggedValue;
use Phpromium\Js\Jit\Maglev\MaglevAssembler;

final class BranchIfUndefinedOrNull extends BranchControlNode
{
    public function setValueLocationConstraints(): void
    {
        $this->useRegister(0);
    }

    public function generateCode(MaglevAssembler $masm): void
    {
        foreach ([TaggedValue::UNDEFINED, TaggedValue::NULL] as $bits) {
            $masm->movq(Register::SCRATCH, $bits);
            $masm->cmpq($this->register(), Register::SCRATCH);
            $masm->j(Condition::Equal, $this->ifTrue->label);
        }
        $masm->jumpToBlock($this->ifFalse);
    }
}
