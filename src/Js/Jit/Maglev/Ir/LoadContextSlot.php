<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Maglev\Ir;

use Phpromium\Js\Jit\Codegen\Builtin;
use Phpromium\Js\Jit\Codegen\Register;
use Phpromium\Js\Jit\Maglev\MaglevAssembler;
use Phpromium\Js\Jit\Maglev\ValueRepresentation;

final class LoadContextSlot extends ValueNode
{
    public array $temporaries = [Register::RAX, Register::RCX, Register::RSI, Register::R8, Register::R11];

    public function __construct(private readonly int $slot, ValueNode $scope)
    {
        parent::__construct($scope);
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
        $this->useFixed(0, Register::RDI);
        $this->defineAsFixed(Register::RETURN);
    }

    public function generateCode(MaglevAssembler $masm): void
    {
        $masm->movl(Register::RSI, $this->slot);
        $masm->callBuiltin(Builtin::LoadScopeSlot);
    }
}
