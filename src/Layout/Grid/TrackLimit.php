<?php

declare(strict_types=1);

namespace Phpromium\Layout\Grid;

enum TrackLimit
{
    case Fixed;
    case MinContent;
    case MaxContent;
    case Auto;
    case Flexible;
    case FitContent;
}
