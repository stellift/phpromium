<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Maglev\Ir;

use Phpromium\Js\Jit\Maglev\MaglevAssembler;
use Phpromium\Js\Jit\Maglev\StackSlot;
use Phpromium\Js\Jit\Maglev\ValueRepresentation;

final class InitialValue extends ValueNode
{
    public function __construct(private readonly int $index, public readonly int $observedType)
    {
        parent::__construct();
    }

    public function representation(): ValueRepresentation
    {
        return ValueRepresentation::Tagged;
    }

    public function expressionKey(): ?string
    {
        return null;
    }

    public function setValueLocationConstraints(): void
    {
        $this->spillSlot = StackSlot::argument($this->index);
    }

    public function isRooted(): bool
    {
        return true;
    }

    public function generateCode(MaglevAssembler $masm): void {}
}
