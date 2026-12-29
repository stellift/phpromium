<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Maglev\Ir;

use Phpromium\Js\Jit\Maglev\MaglevAssembler;

final class Deopt extends ControlNode
{
    public function setValueLocationConstraints(): void {}

    public function generateCode(MaglevAssembler $masm): void
    {
        $masm->emitEagerDeopt($this);
    }
}
