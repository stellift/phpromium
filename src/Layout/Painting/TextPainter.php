<?php

declare(strict_types=1);

namespace Phpromium\Layout\Painting;

use Phpromium\Layout\Display\DisplayList;
use Phpromium\Layout\Display\TextDecoration;
use Phpromium\Layout\Display\TextItem;
use Phpromium\Layout\Fragment\TextFragment;
use Phpromium\Layout\Inline\InlineMetrics;
use Phpromium\Layout\TextStyle;

final class TextPainter
{
    public function __construct(private readonly DisplayList $display) {}

    public function paint(TextFragment $fragment): void
    {
        $style = $fragment->box->style;
        $decoration = TextDecoration::fromStyle($style['text-decoration'] ?? 'none');
        if ($decoration === TextDecoration::None && trim($fragment->text) === '') {
            return;
        }
        $metrics = InlineMetrics::of($fragment->box);
        $color = TextStyle::color($style);
        $this->display->add(new TextItem(
            $fragment->pageX,
            $fragment->pageY,
            $fragment->width,
            $fragment->height,
            $fragment->box->node,
            $fragment->text,
            $fragment->font,
            $metrics->size,
            $color,
            $fragment->pageY + $fragment->ascent,
            $decoration,
            $metrics->letterSpacing,
        ));
    }
}
