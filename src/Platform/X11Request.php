<?php

declare(strict_types=1);

namespace Phpromium\Platform;

enum X11Request: int
{
    case CreateWindow = 1;
    case MapWindow = 8;
    case InternAtom = 16;
    case ChangeProperty = 18;
    case CreateGraphicsContext = 55;
    case PutImage = 72;
    case GetKeyboardMapping = 101;
}
