<?php

declare(strict_types=1);

namespace Phpromium\Paint\Style;

enum GradientKind: string
{
    case Linear = 'linear';
    case Radial = 'radial';
    case Conic = 'conic';
}
