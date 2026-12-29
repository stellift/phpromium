<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Maglev\Ir;

use Phpromium\Js\Jit\Codegen\Condition;
use Phpromium\Js\Jit\Maglev\MaglevAssembler;
use Phpromium\Js\Jit\Maglev\Operation;

final class BranchIfFloat64Compare extends BranchControlNode
{
    public function __construct(public readonly Operation $operation, ValueNode $left, ValueNode $right)
    {
        parent::__construct($left, $right);
    }

    public function setValueLocationConstraints(): void
    {
        $this->useRegister(0);
        $this->useRegister(1);
    }

    public function generateCode(MaglevAssembler $masm): void
    {
        $masm->compareFloat64($this->operation, $this->doubleRegister(), $this->doubleRegister(1));
        if ($this->operation === Operation::Equal) {
            $masm->j(Condition::ParityEven, $this->ifFalse->label);
        }
        $masm->branch($this->operation->float64Condition(), $this->ifTrue, $this->ifFalse);
    }
}
