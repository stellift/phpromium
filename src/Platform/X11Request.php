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
    case GetSelectionOwner = 23;
    case ConvertSelection = 24;
    case SendEvent = 25;
    case UngrabPointer = 27;
    case OpenFont = 45;
    case CreatePixmap = 53;
    case FreePixmap = 54;
    case CreateGraphicsContext = 55;
    case FreeGraphicsContext = 60;
    case PutImage = 72;
    case CreateColormap = 78;
    case CreateGlyphCursor = 94;
    case QueryExtension = 98;
    case GetKeyboardMapping = 101;
}
