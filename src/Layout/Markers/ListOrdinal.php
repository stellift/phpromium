<?php

declare(strict_types=1);

namespace Phpromium\Layout\Markers;

use Phpromium\Dom\Node;

final class ListOrdinal
{
    public static function of(Node $item): int
    {
        $list = $item->parent;
        $step = isset($list?->attributes['reversed']) ? -1 : 1;
        $distance = 0;
        for ($index = array_search($item, $list->children ?? [], true); $index !== false && $index >= 0; $index--) {
            $sibling = $list->children[$index];
            if ($sibling->tag !== $item->tag) {
                continue;
            }
            $value = $sibling->attributes['value'] ?? '';
            if (is_numeric($value)) {
                return (int) $value + $distance * $step;
            }
            $distance++;
        }

        return self::start($list, $item->tag, $step) + ($distance - 1) * $step;
    }

    private static function start(?Node $list, string $tag, int $step): int
    {
        $start = $list?->attributes['start'] ?? '';
        if (is_numeric($start)) {
            return (int) $start;
        }

        return $step === 1 ? 1 : count(array_filter($list->children, static fn(Node $child) => $child->tag === $tag));
    }
}
