<?php

declare(strict_types=1);

namespace Phpromium\Paint;

use Phpromium\Graphics\AffineTransform;
use Phpromium\Graphics\PixelBounds;
use Phpromium\Layout\Display\DisplayItem;
use Phpromium\Layout\Display\PopEffectItem;
use Phpromium\Layout\Display\PushEffectItem;

final class LayerExtent
{
    /** @param list<DisplayItem> $items */
    public static function measure(array $items, int $start, int $end, float $offset): ?PixelBounds
    {
        $left = $top = INF;
        $right = $bottom = -INF;
        $transforms = [new AffineTransform()];
        $reaches = [0.0];
        for ($index = $start; $index < $end; $index++) {
            $item = $items[$index];
            $transform = $transforms[count($transforms) - 1];
            if ($item instanceof PushEffectItem) {
                $reaches[] = $reaches[count($reaches) - 1] + ($item->effects->reach ?? 0.0);
                $transforms[] = $index === $start || $item->transform === null ? $transform : $transform->after(new AffineTransform(...$item->transform));
            } elseif ($item instanceof PopEffectItem) {
                array_pop($transforms);
                array_pop($reaches);
            } elseif ($item->isVisible()) {
                $reach = $item->reach() + $reaches[count($reaches) - 1];
                [$itemLeft, $itemTop, $itemRight, $itemBottom] = $transform->boundsOf(
                    $item->x - $reach,
                    $item->y - $reach,
                    $item->x + $item->width + $reach,
                    $item->y + $item->height + $reach,
                );
                $left = min($left, $itemLeft);
                $top = min($top, $itemTop);
                $right = max($right, $itemRight);
                $bottom = max($bottom, $itemBottom);
            }
        }

        return $left === INF ? null : PixelBounds::around($left - 1, $top + $offset - 1, $right + 1, $bottom + $offset + 1);
    }
}
