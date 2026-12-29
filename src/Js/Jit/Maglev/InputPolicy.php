<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Maglev;

enum InputPolicy
{
    case Any;
    case MustHaveRegister;
    case FixedRegister;
}
