<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Maglev\Ir;

use Phpromium\Js\Jit\Maglev\BasicBlock;
use Phpromium\Js\Jit\Maglev\MaglevAssembler;
use Phpromium\Js\Jit\Maglev\ValueRepresentation;

final class Phi extends ValueNode
{
    public ValueRepresentation $representation = ValueRepresentation::Tagged;

    public function __construct(public readonly BasicBlock $block, private readonly int $type, ValueNode ...$inputs)
    {
        parent::__construct(...$inputs);
    }

    public function representation(): ValueRepresentation
    {
        return $this->representation;
    }

    public function type(): int
    {
        return $this->type;
    }

    public function expressionKey(): ?string
    {
        return null;
    }

    public function setValueLocationConstraints(): void {}

    public function generateCode(MaglevAssembler $masm): void {}
}
