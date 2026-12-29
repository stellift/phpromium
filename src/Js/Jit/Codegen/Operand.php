<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Codegen;

final readonly class Operand
{
    public function __construct(public Register $base, public int $displacement = 0) {}
}
