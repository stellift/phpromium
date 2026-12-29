<?php

declare(strict_types=1);

namespace Phpromium\Layout\Inline;

enum InlineKind
{
    case Word;
    case Space;
    case LineBreak;
    case Indent;
    case Anchor;
    case Box;
    case Floating;
    case Absolute;
}
