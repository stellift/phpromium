<?php

declare(strict_types=1);

namespace Phpromium\Layout\Markers;

use Phpromium\Layout\Display\DisplayItem;
use Phpromium\Layout\Display\SvgItem;
use Phpromium\Layout\Display\TextItem;
use Phpromium\Layout\Fragment\BoxFragment;
use Phpromium\Layout\Inline\InlineMetrics;
use Phpromium\Layout\TextStyle;

final class OutsideMarker
{
    public static function create(BoxFragment $fragment): DisplayItem
    {
        $box = $fragment->box;
        $metrics = InlineMetrics::of($box);
        $x = $fragment->pageX + $fragment->edges->left;
        $baseline = $fragment->pageY + ($fragment->firstBaseline ?? $fragment->edges->top + $metrics->ascent);
        $symbol = MarkerSymbol::of($box->style, $metrics);
        if ($symbol !== null) {
            $offset = MarkerSymbol::outsideOffset($metrics);

            return new SvgItem($x - $offset, $baseline - $symbol->bottom - $symbol->size, $symbol->size, $symbol->size, $box->node, $symbol->drawing());
        }
        $text = ListMarker::text($box->node);
        $width = $metrics->width($text);

        return new TextItem($x - $width, $baseline - $metrics->ascent, $width, $metrics->lineHeight, $box->node, $text, $metrics->font, $metrics->size, TextStyle::color($box->style), $baseline);
    }
}
