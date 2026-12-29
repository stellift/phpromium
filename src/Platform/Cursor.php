<?php

declare(strict_types=1);

namespace Phpromium\Platform;

enum Cursor: int
{
    case BottomLeft = 12;
    case BottomRight = 14;
    case Bottom = 16;
    case Arrow = 68;
    case Left = 70;
    case Right = 96;
    case Resize = 108;
    case TopLeft = 134;
    case TopRight = 136;
    case Top = 138;
    case Text = 152;
}
