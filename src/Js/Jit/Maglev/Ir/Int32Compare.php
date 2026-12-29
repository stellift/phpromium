<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Maglev\Ir;

use Phpromium\Js\Jit\Maglev\MaglevAssembler;
use Phpromium\Js\Jit\Maglev\Operation;

final class Int32Compare extends BooleanNode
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
        $this->useRegisterOrInt32Constant(1);
        $this->defineAsRegister();
    }

    public function generateCode(MaglevAssembler $masm): void
    {
        $masm->cmpl($this->register(), $this->registerOrImmediate(1));
        $masm->materializeBoolean($this->resultRegister(), $this->operation->int32Condition());
    }
}
