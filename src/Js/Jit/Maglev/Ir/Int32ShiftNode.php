<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Maglev\Ir;

use Phpromium\Js\Jit\Codegen\Register;
use Phpromium\Js\Jit\Maglev\ValueRepresentation;

abstract class Int32ShiftNode extends ValueNode
{
    private const COUNT_MASK = 31;

    public function representation(): ValueRepresentation
    {
        return ValueRepresentation::Int32;
    }

    public function setValueLocationConstraints(): void
    {
        $this->useRegister(0);
        if (!$this->input(1) instanceof Int32Constant) {
            $this->useFixed(1, Register::RCX);
        }
        $this->defineSameAsFirst();
    }

    protected function count(): ?int
    {
        $count = $this->registerOrImmediate(1);

        return is_int($count) ? $count & self::COUNT_MASK : null;
    }
}
