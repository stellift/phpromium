<?php

declare(strict_types=1);

namespace Phpromium\Layout\Markers;

use Phpromium\Dom\Node;
use WeakMap;

final class ListOrdinal
{
    /** @var ?WeakMap<Node,array{int,int}> index and ordinal of the item numbered last in each list */
    private static ?WeakMap $latest = null;

    public static function forget(): void
    {
        self::$latest = null;
    }

    public static function of(Node $item): int
    {
        $list = $item->parent;
        if ($list === null) {
            return 1;
        }
        self::$latest ??= new WeakMap();
        $found = isset(self::$latest[$list]) ? self::countTo($item, $list, ...self::$latest[$list]) : null;
        $found ??= self::countTo($item, $list, -1, self::start($list, $item->tag) - self::step($list)) ?? [0, 1];
        self::$latest[$list] = $found;

        return $found[1];
    }

    /** @return ?array{int,int} */
    private static function countTo(Node $item, Node $list, int $index, int $ordinal): ?array
    {
        $step = self::step($list);
        $count = count($list->children);
        while (++$index < $count) {
            $sibling = $list->children[$index];
            if ($sibling->tag !== $item->tag) {
                continue;
            }
            $value = $sibling->attributes['value'] ?? '';
            $ordinal = is_numeric($value) ? (int) $value : $ordinal + $step;
            if ($sibling === $item) {
                return [$index, $ordinal];
            }
        }

        return null;
    }

    private static function step(Node $list): int
    {
        return isset($list->attributes['reversed']) ? -1 : 1;
    }

    private static function start(Node $list, string $tag): int
    {
        $start = $list->attributes['start'] ?? '';
        if (is_numeric($start)) {
            return (int) $start;
        }

        return self::step($list) === 1 ? 1 : count(array_filter($list->children, static fn(Node $child) => $child->tag === $tag));
    }
}
