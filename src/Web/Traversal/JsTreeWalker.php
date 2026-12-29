<?php

declare(strict_types=1);

namespace Phpromium\Web\Traversal;

use Phpromium\Dom\Node;
use Phpromium\Js\Runtime\JsObject;

final class JsTreeWalker extends JsObject
{
    public function __construct(?JsObject $prototype, public readonly Node $root, public readonly NodeFilter $filter, public Node $current)
    {
        parent::__construct($prototype);
    }

    public function className(): string
    {
        return 'TreeWalker';
    }

    public function nextNode(): ?Node
    {
        $node = $this->current;
        $result = NodeFilter::ACCEPT;
        while (true) {
            while ($result !== NodeFilter::REJECT && $node->children !== []) {
                $node = $node->children[0];
                $result = $this->filter->test($node);
                if ($result === NodeFilter::ACCEPT) {
                    return $this->current = $node;
                }
            }
            $following = self::following($node, $this->root);
            if ($following === null) {
                return null;
            }
            $node = $following;
            $result = $this->filter->test($node);
            if ($result === NodeFilter::ACCEPT) {
                return $this->current = $node;
            }
        }
    }

    public static function following(Node $node, Node $root): ?Node
    {
        for (; $node !== null && $node !== $root; $node = $node->parent) {
            $sibling = $node->sibling(1);
            if ($sibling !== null) {
                return $sibling;
            }
        }

        return null;
    }

    public function previousNode(): ?Node
    {
        $node = $this->current;
        while ($node !== $this->root) {
            for ($sibling = $node->sibling(-1); $sibling !== null; $sibling = $node->sibling(-1)) {
                $node = $sibling;
                $result = $this->filter->test($node);
                while ($result !== NodeFilter::REJECT && $node->children !== []) {
                    $node = array_last($node->children);
                    $result = $this->filter->test($node);
                }
                if ($result === NodeFilter::ACCEPT) {
                    return $this->current = $node;
                }
            }
            if ($node === $this->root || $node->parent === null) {
                return null;
            }
            $node = $node->parent;
            if ($this->filter->test($node) === NodeFilter::ACCEPT) {
                return $this->current = $node;
            }
        }

        return null;
    }

    public function parentNode(): ?Node
    {
        for ($node = $this->current; $node !== $this->root && $node->parent !== null;) {
            $node = $node->parent;
            if ($this->filter->test($node) === NodeFilter::ACCEPT) {
                return $this->current = $node;
            }
        }

        return null;
    }

    public function child(bool $isFirst): ?Node
    {
        $node = $this->edge($this->current, $isFirst);
        while ($node !== null) {
            $result = $this->filter->test($node);
            if ($result === NodeFilter::ACCEPT) {
                return $this->current = $node;
            }
            $inner = $result === NodeFilter::SKIP ? $this->edge($node, $isFirst) : null;
            if ($inner !== null) {
                $node = $inner;
                continue;
            }
            while ($node !== null && ($sibling = $node->sibling($isFirst ? 1 : -1)) === null) {
                $node = $node->parent === $this->root || $node->parent === $this->current ? null : $node->parent;
            }
            $node = $node === null ? null : $sibling;
        }

        return null;
    }

    public function sibling(bool $isNext): ?Node
    {
        $node = $this->current;
        while ($node !== $this->root) {
            for ($sibling = $node->sibling($isNext ? 1 : -1); $sibling !== null;) {
                $node = $sibling;
                $result = $this->filter->test($node);
                if ($result === NodeFilter::ACCEPT) {
                    return $this->current = $node;
                }
                $sibling = $result === NodeFilter::REJECT ? null : $this->edge($node, $isNext);
                $sibling ??= $node->sibling($isNext ? 1 : -1);
            }
            $node = $node->parent;
            if ($node === null || $node === $this->root || $this->filter->test($node) === NodeFilter::ACCEPT) {
                return null;
            }
        }

        return null;
    }

    private function edge(Node $node, bool $isFirst): ?Node
    {
        return $isFirst ? $node->children[0] ?? null : array_last($node->children);
    }
}
