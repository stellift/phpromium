<?php

declare(strict_types=1);

namespace Phpromium\Layout\Inline;

use Phpromium\Dom\FormControl;
use Phpromium\Layout\Box;
use Phpromium\Layout\Controls\ControlText;
use Phpromium\Layout\Controls\ControlType;
use Phpromium\Layout\Fragment\BoxFragment;
use Phpromium\Layout\StyleLength;

final class VerticalAlignment
{
    private const SUPERSCRIPT_RISE = 3;
    private const SUBSCRIPT_DROP = 5;
    private const TAG_DEFAULTS = ['sup' => 'super', 'sub' => 'sub'];
    private const TEXT_CONTROLS = ['input', 'select'];

    public static function keyword(Box $box): string
    {
        return $box->style['vertical-align'] ?? self::TAG_DEFAULTS[$box->node->tag] ?? 'baseline';
    }

    public static function isLineRelative(Box $box): bool
    {
        $keyword = self::keyword($box);

        return $keyword === 'top' || $keyword === 'bottom';
    }

    public static function inlineShift(Box $box, InlineMetrics $metrics, InlineState $parent): float
    {
        return self::shift($box, $parent, $metrics->ascent, $metrics->ascent + $metrics->descent);
    }

    public static function atomicTop(Box $box, InlineState $parent, float $baseline, float $height): float
    {
        return self::shift($box, $parent, $baseline, $height) - $baseline;
    }

    private static function shift(Box $box, InlineState $parent, float $baseline, float $height): float
    {
        $keyword = self::keyword($box);
        $size = $parent->metrics->size;

        return $parent->shift + match ($keyword) {
            'baseline', 'top', 'bottom', 'initial', 'unset', 'inherit' => 0.0,
            'middle' => $baseline - $height / 2 - $parent->metrics->font->xHeight * $size / 2,
            'super' => -$size / self::SUPERSCRIPT_RISE - 1,
            'sub' => $size / self::SUBSCRIPT_DROP + 1,
            'text-top' => $baseline - $parent->metrics->contentAscent,
            'text-bottom' => $parent->metrics->contentDescent - $height + $baseline,
            default => -(StyleLength::resolve($keyword, $box->fontSize, InlineMetrics::of($box)->lineHeight) ?? 0.0),
        };
    }

    public static function baselineOf(BoxFragment $fragment, float $marginBottom): float
    {
        $box = $fragment->box;
        if ($box->isReplaced) {
            return match (true) {
                FormControl::isTickable($box->node) => $fragment->height + (ControlType::hasNativeLook($box->node) ? 0 : $marginBottom),
                in_array($box->node->tag, self::TEXT_CONTROLS, true) => ControlText::baseline($box->node, $fragment->height),
                default => $fragment->height + $marginBottom,
            };
        }
        $isFlexible = str_ends_with($box->display, 'flex') || str_ends_with($box->display, 'grid') || str_ends_with($box->display, 'table');
        if ($box->isScrollContainer() && !$isFlexible && $box->node->tag !== 'button') {
            return $fragment->height + $marginBottom;
        }

        if ($box->node->tag === 'button' && $fragment->firstBaseline === null) {
            return $fragment->height - $fragment->edges->bottom;
        }

        return ($isFlexible ? $fragment->firstBaseline : $fragment->lastBaseline ?? $fragment->firstBaseline) ?? $fragment->height + $marginBottom;
    }
}
