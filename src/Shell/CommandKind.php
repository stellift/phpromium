<?php

declare(strict_types=1);

namespace Phpromium\Shell;

enum CommandKind
{
    case Open;
    case Travel;
    case Reload;
    case Stop;
    case Restyle;
    case Quit;
}
