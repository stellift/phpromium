<?php

declare(strict_types=1);

namespace Phpromium\Graphics\Variation;

final class AxisInfluence
{
    public static function of(float $coordinate, float $start, float $peak, float $end): float
    {
        if ($peak === 0.0 || $coordinate === $peak || $start > $peak || $peak > $end || ($start < 0 && $end > 0)) {
            return 1.0;
        }
        if ($coordinate <= $start || $coordinate >= $end) {
            return 0.0;
        }

        return $coordinate < $peak ? ($coordinate - $start) / ($peak - $start) : ($end - $coordinate) / ($end - $peak);
    }
}
