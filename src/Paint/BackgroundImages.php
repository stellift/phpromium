<?php

declare(strict_types=1);

namespace Phpromium\Paint;

use Phpromium\Dom\Node;
use Phpromium\Paint\Style\BackgroundLayer;

final class BackgroundImages
{
    /**
     * @param iterable<Node> $nodes
     * @return list<string>
     */
    public static function urls(iterable $nodes): array
    {
        $urls = [];
        foreach ($nodes as $node) {
            foreach ([$node, $node->before ?? null, $node->after ?? null] as $styled) {
                foreach (['background', 'mask'] as $prefix) {
                    if (str_contains($styled->style["$prefix-image"] ?? '', 'url(')) {
                        $urls += self::layerUrls($styled->style, $prefix);
                    }
                }
            }
        }

        return array_map(strval(...), array_keys($urls));
    }

    /**
     * @param array<string,mixed> $style
     * @return array<string,true>
     */
    private static function layerUrls(array $style, string $prefix): array
    {
        $urls = array_filter(array_map(static fn(BackgroundLayer $layer) => $layer->url, BackgroundLayer::fromStyle($style, $prefix)));

        return array_fill_keys($urls, true);
    }
}
