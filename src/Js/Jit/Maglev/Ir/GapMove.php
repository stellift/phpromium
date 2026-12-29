<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Maglev\Ir;

use Phpromium\Js\Jit\Codegen\DoubleRegister;
use Phpromium\Js\Jit\Codegen\Register;
use Phpromium\Js\Jit\Maglev\MaglevAssembler;
use Phpromium\Js\Jit\Maglev\StackSlot;

final class GapMove extends NodeBase
{
    public function __construct(
        private readonly Register|DoubleRegister|StackSlot|Constant $source,
        private readonly Register|DoubleRegister $target,
    ) {
        parent::__construct();
    }

    public function setValueLocationConstraints(): void {}

    public function generateCode(MaglevAssembler $masm): void
    {
        $masm->move($this->target, $this->source);
    }
}
