<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Maglev\Ir;

use Phpromium\Js\Jit\Codegen\Condition;
use Phpromium\Js\Jit\Codegen\Register;
use Phpromium\Js\Jit\Maglev\MaglevAssembler;

final class BranchIfRootConstant extends BranchControlNode
{
    public function __construct(public readonly int $bits, ValueNode $value)
    {
        parent::__construct($value);
    }

    public function setValueLocationConstraints(): void
    {
        $this->useRegister(0);
    }

    public function generateCode(MaglevAssembler $masm): void
    {
        $masm->movq(Register::SCRATCH, $this->bits);
        $masm->cmpq($this->register(), Register::SCRATCH);
        $masm->branch(Condition::Equal, $this->ifTrue, $this->ifFalse);
    }
}
