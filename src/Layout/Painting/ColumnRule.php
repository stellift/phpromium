<?php

declare(strict_types=1);

namespace Phpromium\Layout\Painting;

use Phpromium\Dom\Node;
use Phpromium\Layout\Box;
use Phpromium\Layout\BoxGeometry;

final class ColumnRule
{
    private const DEFAULT_WIDTH = '3px';

    public static function isRequestedBy(Box $box): bool
    {
        return !in_array($box->style['column-rule-style'] ?? 'none', ['none', 'hidden'], true) && self::width($box) > 0;
    }

    public static function width(Box $box): float
    {
        return isset($box->style['column-rule-width']) ? $box->length('column-rule-width', 0) ?? 0.0 : (float) self::DEFAULT_WIDTH;
    }

    public static function decorate(Box $box): Node
    {
        $rule = clone $box->node;
        $rule->style = [
            'border-left-width' => self::width($box) . 'px',
            'border-left-style' => $box->style['column-rule-style'],
            'border-left-color' => $box->style['column-rule-color'] ?? 'currentcolor',
        ] + array_filter($box->style, static fn(string $property) => !str_starts_with($property, 'border-') && !str_starts_with($property, 'outline'), ARRAY_FILTER_USE_KEY);

        return $rule;
    }

    public static function geometry(float $center, float $y, float $width): BoxGeometry
    {
        $x = $center - $width / 2;

        return new BoxGeometry($x, $y, $width, $width, $x, $y, 0.0, 0.0, 0.0, 0.0, 0.0, $width);
    }
}
