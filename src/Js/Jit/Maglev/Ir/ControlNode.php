<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Maglev\Ir;

use Phpromium\Js\Jit\Maglev\BasicBlock;

abstract class ControlNode extends NodeBase
{
    /** @return list<BasicBlock> */
    public function successors(): array
    {
        return [];
    }
}
