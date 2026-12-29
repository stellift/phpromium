<?php

declare(strict_types=1);

namespace Phpromium\Css;

final class LayerOrder
{
    private const MAX_RANK = 254;

    /**
     * @param list<string> $paths in order of appearance
     * @return array<string,int>
     */
    public static function rank(array $paths): array
    {
        $children = [];
        foreach ($paths as $path) {
            $parent = '';
            foreach (explode('.', $path) as $name) {
                $qualified = $parent === '' ? $name : "$parent.$name";
                $children[$parent][$qualified] = true;
                $parent = $qualified;
            }
        }
        $ranks = [];
        self::visit('', $children, $ranks);

        return $ranks;
    }

    /**
     * @param array<string,array<string,true>> $children
     * @param array<string,int> $ranks
     */
    private static function visit(string $parent, array $children, array &$ranks): void
    {
        foreach ($children[$parent] ?? [] as $path => $isDeclared) {
            self::visit((string) $path, $children, $ranks);
            $ranks[$path] = min(self::MAX_RANK, count($ranks));
        }
    }
}
