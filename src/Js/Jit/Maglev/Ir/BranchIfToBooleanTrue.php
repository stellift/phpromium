<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Maglev\Ir;

use Phpromium\Js\Jit\Maglev\MaglevAssembler;

final class BranchIfToBooleanTrue extends BranchControlNode
{
    public function setValueLocationConstraints(): void
    {
        $this->useRegister(0);
    }

    public function generateCode(MaglevAssembler $masm): void
    {
        $masm->jumpIfToBoolean($this->inputs[0], $this->ifTrue->label, $this->ifFalse->label);
        $masm->jumpToBlock($this->ifTrue);
    }
}
