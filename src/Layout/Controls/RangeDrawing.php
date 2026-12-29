<?php

declare(strict_types=1);

namespace Phpromium\Layout\Controls;

use Phpromium\Dom\Node;
use Phpromium\Layout\Drawing;

final class RangeDrawing
{
    private const THUMB_SIZE = 16;
    private const TRACK_HEIGHT = 7;
    private const ACCENT_COLOR = '#0075ff';

    public static function create(Node $control, float $width, float $height): Node
    {
        $middle = $height / 2;
        $radius = self::THUMB_SIZE / 2;
        $thumb = $radius + self::progress($control) * max(0.0, $width - self::THUMB_SIZE);
        $trackY = $middle - self::TRACK_HEIGHT / 2;
        $track = sprintf('<rect x=".5" y="%s" width="%s" height="%d" rx="3.5" fill="#efefef" stroke="#b2b2b2"/>', $trackY, max(0.0, $width - 1), self::TRACK_HEIGHT);
        $filled = sprintf('<rect x="0" y="%s" width="%s" height="%d" rx="4" fill="%s"/>', $trackY - .5, $thumb, self::TRACK_HEIGHT + 1, self::ACCENT_COLOR);
        $knob = sprintf('<circle cx="%s" cy="%s" r="%s" fill="%s"/>', $thumb, $middle, $radius, self::ACCENT_COLOR);

        return Drawing::of("viewBox=\"0 0 $width $height\"", $track . $filled . $knob);
    }

    private static function progress(Node $control): float
    {
        $minimum = self::number($control, 'min', 0.0);
        $maximum = max($minimum, self::number($control, 'max', 100.0));
        $value = self::number($control, 'value', ($minimum + $maximum) / 2);

        return $maximum > $minimum ? max(0.0, min(1.0, ($value - $minimum) / ($maximum - $minimum))) : 0.0;
    }

    private static function number(Node $control, string $attribute, float $default): float
    {
        $value = $control->attribute($attribute);

        return is_numeric($value) ? (float) $value : $default;
    }
}
