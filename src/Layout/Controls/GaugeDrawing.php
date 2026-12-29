<?php

declare(strict_types=1);

namespace Phpromium\Layout\Controls;

use Phpromium\Dom\Node;
use Phpromium\Layout\Drawing;

final class GaugeDrawing
{
    private const INDETERMINATE_SHARE = .2;
    private const BAR_SHARE = .5;

    public static function create(Node $gauge, float $width, float $height): Node
    {
        $colors = ControlColors::of($gauge);
        $share = $gauge->tag === 'meter' ? self::level($gauge) : self::progress($gauge);
        $fill = $gauge->tag === 'meter' ? self::meterColor($gauge, $colors) : $colors->accent;
        $border = $gauge->tag === 'meter' ? $colors->meterBorder : $colors->trackBorder;
        $barHeight = $height * self::BAR_SHARE;
        $shapes = ControlType::hasNativeLook($gauge)
            ? BarDrawing::shapes(($height - $barHeight) / 2, $width, $barHeight, $share * $width, $colors->track, $fill, $border)
            : sprintf('<rect width="%s" height="%s" fill="%s"/>', $share * $width, $height, $fill);

        return Drawing::of("viewBox=\"0 0 $width $height\"", $shapes);
    }

    private static function progress(Node $progress): float
    {
        if ($progress->attribute('value') === null) {
            return self::INDETERMINATE_SHARE;
        }
        $maximum = ControlNumber::of($progress, 'max', 1.0);

        return ControlNumber::share(ControlNumber::of($progress, 'value', 0.0), 0.0, $maximum > 0 ? $maximum : 1.0);
    }

    private static function level(Node $meter): float
    {
        [$minimum, $maximum] = self::limits($meter);

        return ControlNumber::share(ControlNumber::of($meter, 'value', 0.0), $minimum, $maximum);
    }

    /** @return array{float,float} */
    private static function limits(Node $meter): array
    {
        $minimum = ControlNumber::of($meter, 'min', 0.0);

        return [$minimum, max($minimum, ControlNumber::of($meter, 'max', 1.0))];
    }

    private static function meterColor(Node $meter, ControlColors $colors): string
    {
        [$minimum, $maximum] = self::limits($meter);
        $value = max($minimum, min($maximum, ControlNumber::of($meter, 'value', 0.0)));
        $low = max($minimum, min($maximum, ControlNumber::of($meter, 'low', $minimum)));
        $high = max($low, min($maximum, ControlNumber::of($meter, 'high', $maximum)));
        $optimum = max($minimum, min($maximum, ControlNumber::of($meter, 'optimum', ($minimum + $maximum) / 2)));
        $region = static fn(float $point): int => $point < $low ? 0 : ($point > $high ? 2 : 1);

        return match (abs($region($value) - $region($optimum))) {
            0 => $colors->optimal,
            1 => $colors->suboptimal,
            default => $colors->poor,
        };
    }
}
