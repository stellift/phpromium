<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Codegen;

enum DeoptimizeKind: int
{
    case None = 0;
    case Eager = 1;
    case InterpreterEntry = 2;
    case Exception = 3;
}
