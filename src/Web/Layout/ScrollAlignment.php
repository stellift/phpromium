<?php

declare(strict_types=1);

namespace Phpromium\Web\Layout;

enum ScrollAlignment: string
{
    case Start = 'start';
    case Center = 'center';
    case End = 'end';
    case Nearest = 'nearest';

    public function distance(float $offset, float $length, float $available): float
    {
        $toEnd = $offset + $length - $available;

        return match ($this) {
            self::Start => $offset,
            self::Center => $offset + ($length - $available) / 2,
            self::End => $toEnd,
            self::Nearest => $offset < 0 === $toEnd > 0 ? 0.0 : ($offset < 0 === $length <= $available ? $offset : $toEnd),
        };
    }
}
