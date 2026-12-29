<?php

declare(strict_types=1);

namespace Phpromium\Graphics\WebP\Vp8;

final class PredictionMode
{
    public const DC = 0;
    public const TRUE_MOTION = 1;
    public const VERTICAL = 2;
    public const HORIZONTAL = 3;
    public const DOWN_LEFT = 4;
    public const DOWN_RIGHT = 5;
    public const VERTICAL_RIGHT = 6;
    public const VERTICAL_LEFT = 7;
    public const HORIZONTAL_DOWN = 8;
    public const HORIZONTAL_UP = 9;
}
