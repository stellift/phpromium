<?php

declare(strict_types=1);

namespace Phpromium\Css;

final class NestedSelector
{
    private const MAX_EXPANSION = 64;

    public static function resolve(string $nested, string $parent): string
    {
        $parents = Splitter::split($parent, ',');
        $children = Splitter::split($nested, ',');
        if (count($parents) * count($children) > self::MAX_EXPANSION) {
            $parents = [":is($parent)"];
        }
        $resolved = [];
        foreach ($children as $child) {
            foreach ($parents as $ancestor) {
                $resolved[] = self::combine($child, $ancestor, $parent);
            }
        }

        return implode(',', array_unique($resolved));
    }

    private static function combine(string $child, string $ancestor, string $parent): string
    {
        if (!str_contains($child, '&')) {
            return "$ancestor $child";
        }
        $isSuffix = $child[0] === '&' && !preg_match('/^&[\w-]/', $child);
        if ($isSuffix) {
            $child = $ancestor . substr($child, 1);
        }

        return str_replace('&', ":is($parent)", $child);
    }
}
