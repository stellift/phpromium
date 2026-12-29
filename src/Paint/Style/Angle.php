<?php

declare(strict_types=1);

namespace Phpromium\Paint\Style;

final class Angle
{
    private const RADIANS = ['deg' => M_PI / 180, 'grad' => M_PI / 200, 'rad' => 1.0, 'turn' => 2 * M_PI];

    public static function parse(string $value): ?float
    {
        if (!preg_match('/^([+-]?[\d.]+(?:e[+-]?\d+)?)(deg|grad|rad|turn)$/i', $value, $match)) {
            return $value === '0' ? 0.0 : null;
        }

        return (float) $match[1] * self::RADIANS[strtolower($match[2])];
    }
}
