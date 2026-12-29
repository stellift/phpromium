<?php

declare(strict_types=1);

namespace Phpromium\Paint;

use Phpromium\Layout\Display\PushEffectItem;

final class ScrollView
{
    public readonly float $offset;

    public function __construct(int $top, public readonly float $scroll, private readonly float $height)
    {
        $this->offset = $top - $scroll;
    }

    public function stickyShift(PushEffectItem $effect): float
    {
        $sticky = $effect->sticky;
        $bottom = $effect->y + $effect->height;
        if (isset($sticky['top'])) {
            $shift = max(0.0, $this->scroll + $sticky['top'] - $effect->y);
            return max(0.0, min($shift, $sticky['limit'] - $effect->y));
        }

        return isset($sticky['bottom']) ? min(0.0, $this->scroll + $this->height - $sticky['bottom'] - $bottom) : 0.0;
    }
}
