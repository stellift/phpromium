<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit;

use Closure;
use Phpromium\Js\Bytecode\CodeObject;

interface Tier
{
    public function name(): string;

    public function compile(CodeObject $code): ?Closure;
}
