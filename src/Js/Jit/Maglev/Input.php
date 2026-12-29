<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Maglev;

use Phpromium\Js\Jit\Codegen\DoubleRegister;
use Phpromium\Js\Jit\Codegen\Register;
use Phpromium\Js\Jit\Maglev\Ir\Constant;
use Phpromium\Js\Jit\Maglev\Ir\ValueNode;

final class Input
{
    public InputPolicy $policy = InputPolicy::Any;
    public ?Register $fixedRegister = null;
    public bool $isClobbered = false;
    public ?int $nextUse = null;
    public Register|DoubleRegister|StackSlot|Constant|null $location = null;

    public function __construct(public ValueNode $node) {}
}
