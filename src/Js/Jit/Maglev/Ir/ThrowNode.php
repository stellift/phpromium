<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Maglev\Ir;

use Phpromium\Js\Jit\Deoptimizer\LazyDeoptInfo;
use Phpromium\Js\Jit\Maglev\MaglevAssembler;

final class ThrowNode extends ControlNode
{
    public function __construct(private readonly LazyDeoptInfo $lazyDeoptInfo, ValueNode $value)
    {
        parent::__construct($value);
    }

    public function setValueLocationConstraints(): void {}

    public function generateCode(MaglevAssembler $masm): void
    {
        $masm->push($this->inputs[0]->location);
        $masm->callRuntime('throwValue', 1, $this->lazyDeoptInfo);
    }
}
