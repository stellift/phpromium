<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Maglev\Ir;

use Phpromium\Js\Jit\Maglev\MaglevAssembler;
use Phpromium\Js\Jit\Maglev\Operation;

final class Float64Compare extends BooleanNode
{
    public function __construct(public readonly Operation $operation, ValueNode $left, ValueNode $right)
    {
        parent::__construct($left, $right);
    }

    public function expressionKey(): string
    {
        return "{$this->operation->name} " . parent::expressionKey();
    }

    public function setValueLocationConstraints(): void
    {
        $this->useRegister(0);
        $this->useRegister(1);
        $this->defineAsRegister();
    }

    public function generateCode(MaglevAssembler $masm): void
    {
        $masm->compareFloat64($this->operation, $this->doubleRegister(), $this->doubleRegister(1));
        $masm->materializeBoolean($this->resultRegister(), $this->operation->float64Condition(), $this->operation === Operation::Equal);
    }
}
