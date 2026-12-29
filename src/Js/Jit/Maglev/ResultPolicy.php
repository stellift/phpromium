<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Maglev;

enum ResultPolicy
{
    case None;
    case MustHaveRegister;
    case FixedRegister;
    case SameAsFirstInput;
}
