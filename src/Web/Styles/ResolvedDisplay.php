<?php

declare(strict_types=1);

namespace Phpromium\Web\Styles;

use Phpromium\Dom\Node;
use Phpromium\Layout\BoxTree;
use Phpromium\Layout\BoxType;

final class ResolvedDisplay
{
    private const ITEM_CONTAINERS = ['flex', 'inline-flex', 'grid', 'inline-grid'];

    public static function of(Node $node): string
    {
        $display = $node->style['display'] ?? '';
        if ($display === '' || $display === 'none' || $display === 'contents') {
            return $display;
        }

        return $node->tag === 'html' || BoxType::isOutOfFlow($node) || self::isItem($node) ? BoxTree::blockLevel($display) : $display;
    }

    private static function isItem(Node $node): bool
    {
        $container = $node->renderedParent();
        while (($container?->style['display'] ?? '') === 'contents') {
            $container = $container->renderedParent();
        }

        return in_array($container?->style['display'] ?? '', self::ITEM_CONTAINERS, true);
    }
}
