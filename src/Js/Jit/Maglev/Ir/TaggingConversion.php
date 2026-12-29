<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Maglev\Ir;

use Phpromium\Js\Jit\Maglev\ValueRepresentation;

abstract class TaggingConversion extends ValueNode
{
    public function representation(): ValueRepresentation
    {
        return ValueRepresentation::Tagged;
    }

    public function type(): int
    {
        return $this->input()->type();
    }

    public function setValueLocationConstraints(): void
    {
        $this->useRegister(0);
        $this->defineAsRegister();
    }
}
