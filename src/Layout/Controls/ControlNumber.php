<?php

declare(strict_types=1);

namespace Phpromium\Layout\Controls;

use Phpromium\Dom\Node;

final class ControlNumber
{
    public static function of(Node $control, string $attribute, float $default): float
    {
        $value = trim($control->attribute($attribute) ?? '');

        return is_numeric($value) ? (float) $value : $default;
    }

    public static function share(float $value, float $minimum, float $maximum): float
    {
        return $maximum > $minimum ? max(0.0, min(1.0, ($value - $minimum) / ($maximum - $minimum))) : 0.0;
    }
}
