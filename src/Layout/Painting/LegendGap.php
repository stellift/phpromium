<?php

declare(strict_types=1);

namespace Phpromium\Layout\Painting;

use Phpromium\Layout\Display\PushEffectItem;
use Phpromium\Layout\Fragment\BoxFragment;

final class LegendGap
{
    private const SQUARE = [0.0, 0.0, 0.0, 0.0];

    /** @return list<PushEffectItem> clips that together leave the legend out of the border */
    public static function clipsAround(BoxFragment $fieldset): array
    {
        $legend = $fieldset->legend;
        $top = $fieldset->pageY;
        $bottom = $top + $fieldset->height;
        $legendRight = $legend->pageX + $legend->width;
        $legendBottom = $legend->pageY + $legend->height;
        $right = $fieldset->pageX + $fieldset->width;

        return array_values(array_filter([
            self::clip($fieldset, $fieldset->pageX, $top, $legend->pageX, $bottom),
            self::clip($fieldset, $legendRight, $top, $right, $bottom),
            self::clip($fieldset, max($fieldset->pageX, $legend->pageX), $legendBottom, min($right, $legendRight), $bottom),
        ]));
    }

    private static function clip(BoxFragment $fieldset, float $left, float $top, float $right, float $bottom): ?PushEffectItem
    {
        return $right > $left && $bottom > $top
            ? new PushEffectItem($left, $top, $right - $left, $bottom - $top, $fieldset->box->node, clipRadii: self::SQUARE)
            : null;
    }
}
