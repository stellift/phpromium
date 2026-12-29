<?php

declare(strict_types=1);

namespace Phpromium\Platform;

enum X11Request: int
{
    case CreateWindow = 1;
    case ChangeWindowAttributes = 2;
    case MapWindow = 8;
    case InternAtom = 16;
    case ChangeProperty = 18;
    case GetProperty = 20;
    case SetSelectionOwner = 22;
    case ConvertSelection = 24;
    case SendEvent = 25;
    case OpenFont = 45;
    case CreateGraphicsContext = 55;
    case PutImage = 72;
    case CreateGlyphCursor = 94;
    case GetKeyboardMapping = 101;
}
