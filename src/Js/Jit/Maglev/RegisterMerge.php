<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Maglev;

use Phpromium\Js\Jit\Codegen\DoubleRegister;
use Phpromium\Js\Jit\Codegen\Register;
use Phpromium\Js\Jit\Maglev\Ir\Constant;
use Phpromium\Js\Jit\Maglev\Ir\ValueNode;

final class RegisterMerge
{
    /** @var array<int,Register|DoubleRegister|StackSlot|Constant> */
    public array $operands = [];

    public function __construct(public readonly Register|DoubleRegister $register, public readonly ValueNode $node) {}
}
