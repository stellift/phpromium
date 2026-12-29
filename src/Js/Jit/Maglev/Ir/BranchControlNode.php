<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Maglev\Ir;

use Phpromium\Js\Jit\Maglev\BasicBlock;

abstract class BranchControlNode extends ControlNode
{
    public BasicBlock $ifTrue;
    public BasicBlock $ifFalse;

    public function successors(): array
    {
        return [$this->ifTrue, $this->ifFalse];
    }
}
