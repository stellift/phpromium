<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Maglev\Ir;

use Phpromium\Js\Jit\Codegen\TaggedValue;
use Phpromium\Js\Jit\Maglev\MaglevAssembler;
use Phpromium\Js\Jit\Maglev\MaglevBailout;
use Phpromium\Js\Jit\Maglev\NodeType;

abstract class Constant extends ValueNode
{
    public function __construct(public readonly mixed $value)
    {
        parent::__construct();
    }

    public function type(): int
    {
        return NodeType::ofValue($this->value);
    }

    public function bits(): int
    {
        return TaggedValue::encode($this->value) ?? throw new MaglevBailout('constant has no native representation');
    }

    public function expressionKey(): ?string
    {
        return null;
    }

    public function setValueLocationConstraints(): void {}

    public function isRooted(): bool
    {
        return true;
    }

    public function generateCode(MaglevAssembler $masm): void {}
}
