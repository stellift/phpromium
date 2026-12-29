<?php

declare(strict_types=1);

namespace Phpromium\Web\Traversal;

use Phpromium\Dom\Node;
use Phpromium\Js\Runtime\JsObject;

final class JsNodeIterator extends JsObject
{
    private bool $isBefore = true;

    public function __construct(?JsObject $prototype, public readonly Node $root, public readonly NodeFilter $filter, public Node $reference)
    {
        parent::__construct($prototype);
    }

    public function className(): string
    {
        return 'NodeIterator';
    }

    public function isBefore(): bool
    {
        return $this->isBefore;
    }

    public function advance(bool $isForward): ?Node
    {
        $node = $this->reference;
        $isBefore = $this->isBefore;
        do {
            if ($isBefore === $isForward) {
                $isBefore = !$isForward;
            } else {
                $node = $isForward ? $node->children[0] ?? JsTreeWalker::following($node, $this->root) : $this->preceding($node);
            }
            if ($node === null) {
                return null;
            }
        } while ($this->filter->test($node) !== NodeFilter::ACCEPT);
        $this->reference = $node;
        $this->isBefore = $isBefore;

        return $node;
    }

    private function preceding(Node $node): ?Node
    {
        if ($node === $this->root) {
            return null;
        }
        $previous = $node->sibling(-1);
        if ($previous === null) {
            return $node->parent;
        }
        while ($previous->children !== []) {
            $previous = array_last($previous->children);
        }

        return $previous;
    }
}
