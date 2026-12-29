<?php

declare(strict_types=1);

namespace Phpromium\Layout\Display;

final class PopEffectItem extends DisplayItem
{
    public function isVisible(): bool
    {
        return false;
    }

    public function contains(float $x, float $y): bool
    {
        return false;
    }
}
