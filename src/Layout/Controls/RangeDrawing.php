<?php

declare(strict_types=1);

namespace Phpromium\Layout\Controls;

use Phpromium\Dom\Node;
use Phpromium\Layout\Drawing;

final class RangeDrawing
{
    private const THUMB_SIZE = 16;
    private const TRACK_HEIGHT = 8;
    private const TRACK_INSET = 1;

    public static function create(Node $control, float $width, float $height): Node
    {
        $colors = ControlColors::of($control);
        $radius = self::THUMB_SIZE / 2;
        $thumb = $radius + self::progress($control) * max(0.0, $width - self::THUMB_SIZE);
        $track = ControlType::hasNativeLook($control)
            ? sprintf(
                '<g transform="translate(%d)">%s</g>',
                self::TRACK_INSET,
                BarDrawing::shapes(($height - self::TRACK_HEIGHT) / 2, $width - 2 * self::TRACK_INSET, self::TRACK_HEIGHT, $thumb - self::TRACK_INSET, $colors->track, $colors->accent, $colors->trackBorder),
            )
            : '';

        return Drawing::of("viewBox=\"0 0 $width $height\"", $track . sprintf('<circle cx="%s" cy="%s" r="%s" fill="%s"/>', $thumb, $height / 2, $radius, $colors->accent));
    }

    private static function progress(Node $control): float
    {
        $minimum = ControlNumber::of($control, 'min', 0.0);
        $maximum = max($minimum, ControlNumber::of($control, 'max', 100.0));

        return ControlNumber::share(ControlNumber::of($control, 'value', ($minimum + $maximum) / 2), $minimum, $maximum);
    }
}
