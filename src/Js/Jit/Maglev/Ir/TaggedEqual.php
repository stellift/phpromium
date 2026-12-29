<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Maglev\Ir;

use Phpromium\Js\Jit\Codegen\Condition;
use Phpromium\Js\Jit\Codegen\Register;
use Phpromium\Js\Jit\Maglev\MaglevAssembler;

final class TaggedEqual extends BooleanNode
{
    public function __construct(public readonly int $bits, ValueNode $value)
    {
        parent::__construct($value);
    }

    public function expressionKey(): ?string
    {
        return parent::expressionKey() . " {$this->bits}";
    }

    public function setValueLocationConstraints(): void
    {
        $this->useRegister(0);
        $this->defineAsRegister();
    }

    public function generateCode(MaglevAssembler $masm): void
    {
        $masm->movq(Register::SCRATCH, $this->bits);
        $masm->cmpq($this->register(), Register::SCRATCH);
        $masm->materializeBoolean($this->resultRegister(), Condition::Equal);
    }
}
