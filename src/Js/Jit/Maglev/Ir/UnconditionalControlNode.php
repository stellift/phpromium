<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Maglev\Ir;

use Phpromium\Js\Jit\Maglev\BasicBlock;
use Phpromium\Js\Jit\Maglev\Input;
use Phpromium\Js\Jit\Maglev\MaglevAssembler;

abstract class UnconditionalControlNode extends ControlNode
{
    public BasicBlock $target;
    public int $predecessorIndex = 0;

    public function successors(): array
    {
        return [$this->target];
    }

    /** @return list<Input> */
    public function phiInputs(): array
    {
        return array_map(fn(Phi $phi) => $phi->inputs[$this->predecessorIndex], $this->target->phis);
    }

    public function setValueLocationConstraints(): void {}

    public function generateCode(MaglevAssembler $masm): void
    {
        $masm->emitBlockEndGapMoves($this->target, $this->predecessorIndex);
        $masm->jumpToBlock($this->target);
    }
}
