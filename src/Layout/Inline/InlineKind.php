<?php

declare(strict_types=1);

namespace Phpromium\Layout\Inline;

enum InlineKind
{
    case Word;
    case Run;
    case Space;
    case PreservedSpace;
    case LineBreak;
    case Open;
    case Close;
    case Atomic;
    case Floating;
    case Absolute;
}
