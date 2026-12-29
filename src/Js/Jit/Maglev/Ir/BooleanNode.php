<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Maglev\Ir;

use Phpromium\Js\Jit\Maglev\NodeType;
use Phpromium\Js\Jit\Maglev\ValueRepresentation;

abstract class BooleanNode extends ValueNode
{
    public function representation(): ValueRepresentation
    {
        return ValueRepresentation::Tagged;
    }

    public function type(): int
    {
        return NodeType::BOOLEAN;
    }
}
