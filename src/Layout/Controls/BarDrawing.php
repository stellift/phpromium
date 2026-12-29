<?php

declare(strict_types=1);

namespace Phpromium\Layout\Controls;

final class BarDrawing
{
    public static function shapes(float $y, float $width, float $height, float $filled, string $track, string $fill, string $border): string
    {
        return self::outline($y, $width, $height, $track, 'none')
            . self::filling($y, $width, $height, $filled, $fill)
            . self::outline($y, $width, $height, 'none', $border);
    }

    private static function outline(float $y, float $width, float $height, string $fill, string $stroke): string
    {
        return sprintf(
            '<rect x=".5" y="%s" width="%s" height="%s" rx="%s" fill="%s" stroke="%s"/>',
            $y + .5,
            max(0.0, $width - 1),
            max(0.0, $height - 1),
            ($height - 1) / 2,
            $fill,
            $stroke,
        );
    }

    private static function filling(float $y, float $width, float $height, float $filled, string $color): string
    {
        if ($filled <= 0) {
            return '';
        }
        $radius = min($height / 2, $filled);
        if ($filled > $width - $radius) {
            return sprintf('<rect y="%s" width="%s" height="%s" rx="%s" fill="%s"/>', $y, $filled, $height, $radius, $color);
        }

        return sprintf('<path d="M%1$s %2$sH%3$sV%4$sH%1$sA%1$s %5$s 0 0 1 %1$s %2$sZ" fill="%6$s"/>', $radius, $y, $filled, $y + $height, $height / 2, $color);
    }
}
