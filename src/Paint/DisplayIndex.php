<?php

declare(strict_types=1);

namespace Phpromium\Paint;

use Phpromium\Layout\Display\DisplayItem;
use Phpromium\Layout\Display\PopEffectItem;
use Phpromium\Layout\Display\PushEffectItem;
use Phpromium\Layout\LayoutEngine;
use WeakMap;

final class DisplayIndex
{
    private const RUN_LENGTH = 32;

    /** @var ?WeakMap<LayoutEngine,array<int,array{int,float,float}>> */
    private static ?WeakMap $cache = null;

    /** @return array<int,array{int,float,float}> end, top and bottom of a run of items by its first index */
    public static function of(LayoutEngine $layout): array
    {
        self::$cache ??= new WeakMap();

        return self::$cache[$layout] ??= self::build($layout->items);
    }

    /**
     * @param list<DisplayItem> $items
     * @return array<int,array{int,float,float}>
     */
    private static function build(array $items): array
    {
        $runs = [];
        $start = 0;
        $top = INF;
        $bottom = -INF;
        foreach ($items as $index => $item) {
            $isEffect = $item instanceof PushEffectItem || $item instanceof PopEffectItem;
            if ($isEffect || $index - $start >= self::RUN_LENGTH) {
                $runs[$start] = [$index, $top, $bottom];
                $start = $isEffect ? $index + 1 : $index;
                $top = INF;
                $bottom = -INF;
            }
            if (!$isEffect && $item->isVisible()) {
                $reach = $item->reach();
                $top = min($top, $item->y - $reach);
                $bottom = max($bottom, $item->y + $item->height + $reach);
            }
        }
        $runs[$start] = [count($items), $top, $bottom];

        return array_filter($runs, static fn(array $run, int $first) => $run[0] > $first, ARRAY_FILTER_USE_BOTH);
    }
}
