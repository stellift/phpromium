<?php

declare(strict_types=1);

namespace Phpromium\Platform;

enum Cursor: int
{
    case Arrow = 68;
    case Resize = 108;
    case Text = 152;
}
