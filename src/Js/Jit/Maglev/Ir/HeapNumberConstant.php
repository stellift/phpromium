<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Maglev\Ir;

use Phpromium\Js\Jit\Maglev\ValueRepresentation;

final class HeapNumberConstant extends Constant
{
    public function representation(): ValueRepresentation
    {
        return ValueRepresentation::Tagged;
    }
}
