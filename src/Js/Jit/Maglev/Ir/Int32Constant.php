<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Maglev\Ir;

use Phpromium\Js\Jit\Maglev\ValueRepresentation;

final class Int32Constant extends Constant
{
    public function representation(): ValueRepresentation
    {
        return ValueRepresentation::Int32;
    }

    public function bits(): int
    {
        return $this->value & 0xFFFF_FFFF;
    }
}
