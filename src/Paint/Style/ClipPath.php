<?php

declare(strict_types=1);

namespace Phpromium\Paint\Style;

use Phpromium\Css\Length;
use Phpromium\Css\Splitter;
use Phpromium\Graphics\ClipShape;
use Phpromium\Layout\BoxGeometry;

final class ClipPath
{
    private const BOXES = ['margin-box', 'border-box', 'padding-box', 'content-box', 'fill-box', 'stroke-box', 'view-box'];

    /** @param array<string,mixed> $style */
    public static function fromStyle(array $style, BoxGeometry $box, float $height): ?ClipShape
    {
        $value = $style['clip-path'] ?? 'none';
        if ($value === 'none') {
            return null;
        }
        $reference = 'border-box';
        $source = null;
        foreach (Splitter::split($value, ' ') as $part) {
            if (in_array(strtolower($part), self::BOXES, true)) {
                $reference = strtolower($part);
            } else {
                $source = $part;
            }
        }
        $insets = self::insets($reference, $style, $box);
        if ($source === null) {
            return self::boxShape($insets, $style, $box, $height);
        }
        [$top, $right, $bottom, $left] = $insets;

        return BasicShape::parse($source, [$box->x + $left, $box->y + $top, $box->width - $left - $right, $height - $top - $bottom], $style['font-size']);
    }

    /**
     * @param array<string,mixed> $style
     * @return array{float,float,float,float}
     */
    private static function insets(string $reference, array $style, BoxGeometry $box): array
    {
        $borders = [$box->borderTop, $box->borderRight, $box->borderBottom, $box->borderLeft];

        return match ($reference) {
            'padding-box' => $borders,
            'content-box', 'fill-box' => array_map(static fn(float $border, float $padding) => $border + $padding, $borders, self::sides('padding', $style, $box)),
            'margin-box' => array_map(static fn(float $margin) => -$margin, self::sides('margin', $style, $box)),
            default => [0.0, 0.0, 0.0, 0.0],
        };
    }

    /**
     * @param array<string,mixed> $style
     * @return array{float,float,float,float}
     */
    private static function sides(string $property, array $style, BoxGeometry $box): array
    {
        return array_map(
            static fn(string $side) => Length::resolve($style["$property-$side"] ?? null, $style['font-size'], $box->width) ?? 0.0,
            ['top', 'right', 'bottom', 'left'],
        );
    }

    /**
     * @param array{float,float,float,float} $insets
     * @param array<string,mixed> $style
     */
    private static function boxShape(array $insets, array $style, BoxGeometry $box, float $height): ClipShape
    {
        $shape = CornerRadii::outline($style, $box->x, $box->y, $box->width, $height);

        return new ClipShape([$shape->inset(...$insets)->contour()]);
    }
}
