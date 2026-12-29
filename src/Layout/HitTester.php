<?php

declare(strict_types=1);

namespace Phpromium\Layout;

use Phpromium\Dom\Node;
use Phpromium\Layout\Display\DisplayItem;

final class HitTester
{
    /** @param list<DisplayItem> $items */
    public static function find(array $items, float $x, float $y): ?Node
    {
        for ($index = count($items) - 1; $index >= 0; $index--) {
            $item = $items[$index];
            if ($item->contains($x, $y) && ($item->isVisible() || self::isInteractive($item->node))) {
                return $item->node->isElement() ? $item->node : $item->node->parent;
            }
        }

        return null;
    }

    private static function isInteractive(Node $node): bool
    {
        return $node->closest('a', 'button', 'input', 'textarea', 'select') !== null;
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
            if ($element->contains($item->node)) {
                $left = min($left, $item->x);
                $top = min($top, $item->y);
                $right = max($right, $item->x + $item->width);
                $bottom = max($bottom, $item->y + $item->height);
            }
        }

        return $left === INF ? [0.0, 0.0, 0.0, 0.0] : [$left, $top, $right - $left, $bottom - $top];
    }
}
