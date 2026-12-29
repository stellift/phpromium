<?php

declare(strict_types=1);

namespace Phpromium\Layout;

use Phpromium\Dom\Node;

final class BoxType
{
    private const REPLACED_TAGS = ['img', 'input', 'select', 'textarea'];

    public static function isHidden(Node $node): bool
    {
        return ($node->style['display'] ?? 'none') === 'none';
    }

    public static function isInlineLevel(Node $node): bool
    {
        return str_starts_with($node->style['display'], 'inline') || $node->style['display'] === 'contents';
    }

    public static function isTransparent(Node $node): bool
    {
        return ($node->style['display'] === 'inline' || $node->style['display'] === 'contents') && !self::isReplaced($node);
    }

    public static function isReplaced(Node $node): bool
    {
        return in_array($node->tag, self::REPLACED_TAGS, true);
    }

    public static function isAbsolute(Node $node): bool
    {
        return in_array($node->style['position'] ?? '', ['absolute', 'fixed'], true);
    }

    public static function isFloating(Node $node): bool
    {
        return in_array($node->style['float'] ?? '', ['left', 'right'], true);
    }

    public static function isOutOfFlow(Node $node): bool
    {
        return self::isAbsolute($node) || self::isFloating($node);
    }

    public static function isTable(Node $node): bool
    {
        return $node->style['display'] === 'table' || $node->style['display'] === 'inline-table';
    }

    public static function isFlexRow(Node $node): bool
    {
        return ($node->style['display'] === 'flex' || $node->style['display'] === 'inline-flex')
            && !str_starts_with($node->style['flex-direction'] ?? '', 'column');
    }

    public static function hasBlock(Node $node): bool
    {
        return $node->hasBlock ??= array_any($node->children, self::bringsBlock(...));
    }

    private static function bringsBlock(Node $child): bool
    {
        if ($child->tag === Node::TEXT || self::isHidden($child) || self::isOutOfFlow($child)) {
            return false;
        }

        return !self::isInlineLevel($child) || (self::isTransparent($child) && self::hasBlock($child));
    }
}
