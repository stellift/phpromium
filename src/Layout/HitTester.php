<?php

declare(strict_types=1);

namespace Phpromium\Layout;

use Phpromium\Dom\Node;
use Phpromium\Layout\Display\DisplayItem;
use Phpromium\Layout\Display\PopEffectItem;
use Phpromium\Layout\Display\PushEffectItem;
use Phpromium\Layout\Painting\EffectMapper;

final class HitTester
{
    /** @param list<DisplayItem> $items */
    public static function find(array $items, float $x, float $y, float $scroll = 0.0): ?Node
    {
        $mapper = new EffectMapper($scroll);
        $outer = [];
        $point = [$x, $y];
        $found = null;
        foreach ($items as $item) {
            if ($item instanceof PushEffectItem) {
                $outer[] = $point;
                $point = $point === null ? null : $mapper->toContents($item, ...$point);
            } elseif ($item instanceof PopEffectItem) {
                $point = array_pop($outer);
            } elseif ($point !== null && $item->contains($point[0], $point[1]) && self::isTarget($item->node)) {
                $found = $item->node;
            }
        }

        return $found === null || $found->isElement() ? $found : $found->parent;
    }

    private static function isTarget(Node $node): bool
    {
        if (($node->style['visibility'] ?? 'visible') !== 'visible') {
            return false;
        }
        for (; $node !== null; $node = $node->renderedParent()) {
            if (isset($node->style['pointer-events'])) {
                return $node->style['pointer-events'] !== 'none';
            }
        }

        return true;
    }

    /**
     * @param list<DisplayItem> $items
     * @return array{float,float,float,float}
     */
    public static function bounds(array $items, Node $element): array
    {
        $left = $top = INF;
        $right = $bottom = -INF;
        foreach ($items as $item) {
            if ($element->contains($item->node) && !$item instanceof PushEffectItem && !$item instanceof PopEffectItem) {
                $left = min($left, $item->x);
                $top = min($top, $item->y);
                $right = max($right, $item->x + $item->width);
                $bottom = max($bottom, $item->y + $item->height);
            }
        }

        return $left === INF ? [0.0, 0.0, 0.0, 0.0] : [$left, $top, $right - $left, $bottom - $top];
    }
}
