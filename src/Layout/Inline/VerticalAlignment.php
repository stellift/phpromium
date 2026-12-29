<?php

declare(strict_types=1);

namespace Phpromium\Layout\Inline;

use Phpromium\Layout\Box;
use Phpromium\Layout\Fragment\BoxFragment;
use Phpromium\Layout\StyleLength;

final class VerticalAlignment
{
    private const MIDDLE_ABOVE_BASELINE = 0.26;
    private const SUPERSCRIPT_RISE = 0.34;
    private const SUBSCRIPT_DROP = 0.2;
    private const CONTROL_BASELINE = 0.35;
    private const TAG_DEFAULTS = ['sup' => 'super', 'sub' => 'sub'];
    private const UNALIGNED_CONTROLS = ['img', 'svg', 'canvas', 'video', 'iframe'];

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
        return self::shift($box, $parent, $metrics->contentAscent, $metrics->contentAscent + $metrics->contentDescent);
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
            'middle' => $baseline - $height / 2 - $size * self::MIDDLE_ABOVE_BASELINE,
            'super' => -$size * self::SUPERSCRIPT_RISE,
            'sub' => $size * self::SUBSCRIPT_DROP,
            'text-top' => $baseline - $parent->metrics->contentAscent,
            'text-bottom' => $parent->metrics->contentDescent - $height + $baseline,
            default => -(StyleLength::resolve($keyword, $box->fontSize, $parent->metrics->lineHeight) ?? 0.0),
        };
    }

    public static function baselineOf(BoxFragment $fragment, float $marginBottom): float
    {
        $box = $fragment->box;
        if ($box->isReplaced) {
            $isTextControl = !in_array($box->node->tag, self::UNALIGNED_CONTROLS, true) && !in_array($box->node->attribute('type'), ['checkbox', 'radio'], true);

            return $isTextControl ? $fragment->height / 2 + $box->fontSize * self::CONTROL_BASELINE : $fragment->height + $marginBottom;
        }
        $isFlexible = str_ends_with($box->display, 'flex') || str_ends_with($box->display, 'grid') || str_ends_with($box->display, 'table');
        if ($box->isScrollContainer() && !$isFlexible && $box->node->tag !== 'button') {
            return $fragment->height + $marginBottom;
        }

        return ($isFlexible ? $fragment->firstBaseline : $fragment->lastBaseline) ?? $fragment->height + $marginBottom;
    }
}
