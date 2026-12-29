<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Maglev;

use Phpromium\Js\Jit\Maglev\Ir\ValueNode;

final class InterpreterFrameState
{
    /** @param array<int,ValueNode> $registers */
    public function __construct(public array $registers, public KnownNodeAspects $aspects) {}

    public function __clone()
    {
        $this->aspects = clone $this->aspects;
    }
}
