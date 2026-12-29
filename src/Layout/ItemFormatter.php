<?php

declare(strict_types=1);

namespace Phpromium\Layout;

use Phpromium\Css\Stylesheet;
use Phpromium\Dom\Node;

abstract class ItemFormatter extends Formatter
{
    private const ANONYMOUS_TAG = '#anon';

    /** @return list<Node> */
    protected function collectItems(): array
    {
        $items = [];
        foreach ($this->container->children as $child) {
            if (BoxType::isHidden($child)) {
                continue;
            }
            if ($child->tag === Node::TEXT) {
                if (trim($child->text) !== '') {
                    $items[] = $this->wrapText($child);
                }
            } elseif (BoxType::isAbsolute($child)) {
                $this->boxes->placeAbsolute($child, $this->x, $this->y);
            } else {
                $items[] = self::blockify($child);
            }
        }
        usort($items, static fn(Node $first, Node $second) => self::order($first) <=> self::order($second));

        return $items;
    }

    private function wrapText(Node $text): Node
    {
        $wrapper = new Node(self::ANONYMOUS_TAG);
        $wrapper->children = [$text];
        $wrapper->parent = $this->container;
        $wrapper->style = array_intersect_key($this->container->style, Stylesheet::INITIAL) + ['display' => 'block'];

        return $wrapper;
    }

    private static function blockify(Node $node): Node
    {
        if ($node->style['display'] === 'inline') {
            $node->style['display'] = 'block';
        }
        unset($node->style['float']);

        return $node;
    }

    private static function order(Node $node): int
    {
        return (int) ($node->style['order'] ?? 0);
    }
}
