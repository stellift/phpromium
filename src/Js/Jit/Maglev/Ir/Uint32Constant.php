<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Maglev\Ir;

use Phpromium\Js\Jit\Maglev\NodeType;
use Phpromium\Js\Jit\Maglev\ValueRepresentation;

final class Uint32Constant extends Constant
{
    public function representation(): ValueRepresentation
    {
        return ValueRepresentation::Uint32;
    }

    public function type(): int
    {
        return NodeType::NUMBER;
    }

    public function bits(): int
    {
        return $this->value;
    }
}
