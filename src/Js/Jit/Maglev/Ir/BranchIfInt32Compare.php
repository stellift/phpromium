<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Maglev\Ir;

use Phpromium\Js\Jit\Maglev\MaglevAssembler;
use Phpromium\Js\Jit\Maglev\Operation;

final class BranchIfInt32Compare extends BranchControlNode
{
    public function __construct(public readonly Operation $operation, ValueNode $left, ValueNode $right)
    {
        parent::__construct($left, $right);
    }

    public function setValueLocationConstraints(): void
    {
        $this->useRegister(0);
        $this->useRegisterOrInt32Constant(1);
    }

    public function generateCode(MaglevAssembler $masm): void
    {
        $masm->cmpl($this->register(), $this->registerOrImmediate(1));
        $masm->branch($this->operation->int32Condition(), $this->ifTrue, $this->ifFalse);
    }
}
