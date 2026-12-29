<?php

declare(strict_types=1);

namespace Phpromium\Css;

use Phpromium\Dom\Node;

final class InteractionState
{
    /** @var array<int,Node> */
    private static array $hovered = [];
    /** @var array<int,Node> */
    private static array $active = [];
    /** @var array<int,Node> */
    private static array $focusPath = [];
    private static ?Node $focused = null;

    /** @return bool whether the set of hovered elements changed */
    public static function hover(?Node $target): bool
    {
        return self::replace(self::$hovered, $target);
    }

    /** @return bool whether the set of active elements changed */
    public static function activate(?Node $target): bool
    {
        return self::replace(self::$active, $target);
    }

    /** @return bool whether the focused element changed */
    public static function focus(?Node $target): bool
    {
        self::$focused = $target;

        return self::replace(self::$focusPath, $target);
    }

    /** @param array<int,Node> $path */
    private static function replace(array &$path, ?Node $target): bool
    {
        $updated = [];
        for ($node = $target; $node !== null; $node = $node->renderedParent()) {
            $updated[spl_object_id($node)] = $node;
        }
        $isChanged = array_keys($updated) !== array_keys($path);
        $path = $updated;

        return $isChanged;
    }

    public static function of(Node $node): int
    {
        return (int) self::isHovered($node) | (int) self::isActive($node) << 1 | (int) self::isFocused($node) << 2 | (int) self::hasFocusWithin($node) << 3;
    }

    public static function isHovered(Node $node): bool
    {
        return isset(self::$hovered[spl_object_id($node)]);
    }

    public static function isActive(Node $node): bool
    {
        return isset(self::$active[spl_object_id($node)]);
    }

    public static function isFocused(Node $node): bool
    {
        return self::$focused === $node;
    }

    public static function hasFocusWithin(Node $node): bool
    {
        return isset(self::$focusPath[spl_object_id($node)]);
    }
}
