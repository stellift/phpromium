<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Maglev;

enum ValueRepresentation
{
    case Tagged;
    case Int32;
    case Uint32;
    case Float64;
}
