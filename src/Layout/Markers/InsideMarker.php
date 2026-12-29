<?php

declare(strict_types=1);

namespace Phpromium\Layout\Markers;

use Phpromium\Css\InheritedProperties;
use Phpromium\Dom\Node;
use Phpromium\Layout\Box;
use Phpromium\Layout\Drawing;
use Phpromium\Layout\Inline\InlineMetrics;
use Phpromium\Layout\TextStyle;

final class InsideMarker
{
    public const FLAG = '::marker';

    public static function create(Box $item): Node
    {
        $style = InheritedProperties::select($item->style);
        $symbol = MarkerSymbol::of($item->style, InlineMetrics::of($item));
        if ($symbol === null) {
            $marker = Node::text(ListMarker::text($item->node));
            $marker->style = ['display' => 'inline', 'white-space' => 'pre'] + $style;
        } else {
            $marker = clone $symbol->drawing();
            $marker->style = [
                'display' => 'inline-block',
                'width' => "{$symbol->size}px",
                'height' => "{$symbol->size}px",
                'margin-left' => "{$symbol->marginLeft}px",
                'margin-right' => "{$symbol->marginRight}px",
                'margin-bottom' => "{$symbol->bottom}px",
            ] + $style;
        }
        $marker->parent = $item->node;
        $marker->attributes[self::FLAG] = '';

        return $marker;
    }

    public static function recolor(Node $marker): void
    {
        $marker->style['color'] = $marker->parent->style['color'];
        foreach (['fill', 'stroke'] as $paint) {
            if (($marker->attributes[$paint] ?? 'none') !== 'none') {
                $marker->attributes[$paint] = Drawing::color(TextStyle::color($marker->parent->style));
            }
        }
    }
}
