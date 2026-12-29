<?php

declare(strict_types=1);

namespace Phpromium\Platform;

enum X11Event: int
{
    case Error = 0;
    case Reply = 1;
    case KeyPress = 2;
    case ButtonPress = 4;
    case ButtonRelease = 5;
    case MotionNotify = 6;
    case LeaveNotify = 8;
    case FocusIn = 9;
    case FocusOut = 10;
    case Expose = 12;
    case VisibilityNotify = 15;
    case UnmapNotify = 18;
    case MapNotify = 19;
    case ConfigureNotify = 22;
    case PropertyNotify = 28;
    case SelectionRequest = 30;
    case SelectionNotify = 31;
    case ClientMessage = 33;
    case MappingNotify = 34;

    private const SENT_BY_CLIENT = 0x80;

    public static function of(string $packet): ?self
    {
        return self::tryFrom(ord($packet[0]) & ~self::SENT_BY_CLIENT);
    }
}
