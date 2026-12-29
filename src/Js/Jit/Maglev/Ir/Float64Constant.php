<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Maglev\Ir;

use Phpromium\Js\Jit\Maglev\NodeType;
use Phpromium\Js\Jit\Maglev\ValueRepresentation;

final class Float64Constant extends Constant
{
    public function representation(): ValueRepresentation
    {
        return ValueRepresentation::Float64;
    }

    public function type(): int
    {
        return NodeType::NUMBER;
    }
}
