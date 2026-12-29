<?php

declare(strict_types=1);

namespace Phpromium\Css;

use Phpromium\Dom\Node;

final class Siblings
{
    public static function next(Node $node): ?Node
    {
        return self::step($node, 1);
    }

    public static function previous(Node $node): ?Node
    {
        return self::step($node, -1);
    }

    private static function step(Node $node, int $direction): ?Node
    {
        if ($node->parent === null) {
            return null;
        }
        $siblings = $node->parent->children;
        for ($index = $node->index() + $direction; isset($siblings[$index]); $index += $direction) {
            if ($siblings[$index]->isElement()) {
                return $siblings[$index];
            }
        }

        return null;
    }

    /** @param int $direction 1 to look after the node, -1 to look before it */
    public static function count(Node $node, int $direction, ?string $tag, ?Selector $filter): int
    {
        if ($node->parent === null) {
            return 0;
        }
        $siblings = $node->parent->children;
        $count = 0;
        for ($index = $node->index() + $direction; isset($siblings[$index]); $index += $direction) {
            $sibling = $siblings[$index];
            if ($sibling->isElement() && ($tag === null || $sibling->tag === $tag) && ($filter === null || $filter->matches($sibling))) {
                $count++;
            }
        }

        return $count;
    }

    public static function hasOfSameType(Node $node, int $direction): bool
    {
        for ($sibling = self::step($node, $direction); $sibling !== null; $sibling = self::step($sibling, $direction)) {
            if ($sibling->tag === $node->tag) {
                return true;
            }
        }

        return false;
    }
}
