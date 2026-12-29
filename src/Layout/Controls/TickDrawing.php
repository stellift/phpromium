<?php

declare(strict_types=1);

namespace Phpromium\Layout\Controls;

use Phpromium\Dom\Node;
use Phpromium\Layout\Drawing;

final class TickDrawing
{
    private const CORNER_RADIUS = 2;
    private const MARK_THICKNESS = .16;
    private const DOT_RADIUS = .3;

    public static function create(Node $control, float $width, float $height): Node
    {
        $colors = ControlColors::of($control);
        $isChecked = isset($control->attributes['checked']);
        $shapes = ControlType::isInput($control, 'radio')
            ? self::circle($colors, $isChecked, $width, $height)
            : self::box($colors, $isChecked, $width, $height);

        return Drawing::of("viewBox=\"0 0 $width $height\"", $shapes);
    }

    private static function circle(ControlColors $colors, bool $isChecked, float $width, float $height): string
    {
        $size = min($width, $height);
        $ring = sprintf(
            '<circle cx="%s" cy="%s" r="%s" fill="%s" stroke="%s"/>',
            $width / 2,
            $height / 2,
            ($size - 1) / 2,
            $colors->field,
            $isChecked ? $colors->accent : $colors->border,
        );

        return $ring . ($isChecked ? sprintf('<circle cx="%s" cy="%s" r="%s" fill="%s"/>', $width / 2, $height / 2, $size * self::DOT_RADIUS, $colors->accent) : '');
    }

    private static function box(ControlColors $colors, bool $isChecked, float $width, float $height): string
    {
        if (!$isChecked) {
            return sprintf('<rect x=".5" y=".5" width="%s" height="%s" rx="%d" fill="%s" stroke="%s"/>', $width - 1, $height - 1, self::CORNER_RADIUS, $colors->field, $colors->border);
        }
        $mark = sprintf('M%s %sL%s %sL%s %s', $width * .2, $height * .5, $width * .4, $height * .7, $width * .8, $height * .2);

        return sprintf('<rect width="%s" height="%s" rx="%d" fill="%s"/>', $width, $height, self::CORNER_RADIUS, $colors->accent)
            . sprintf('<path d="%s" fill="none" stroke="%s" stroke-width="%s"/>', $mark, $colors->field, $height * self::MARK_THICKNESS);
    }
}
