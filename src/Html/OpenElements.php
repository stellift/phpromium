<?php

declare(strict_types=1);

namespace Phpromium\Html;

use Phpromium\Dom\Node;

final class OpenElements
{
    /** @var non-empty-list<Node> */
    private array $stack;

    public function __construct(Node $root)
    {
        $this->stack = [$root];
    }

    public function current(): Node
    {
        return $this->stack[count($this->stack) - 1];
    }

    public function push(Node $node): void
    {
        $this->stack[] = $node;
    }

    public function pop(): void
    {
        if (count($this->stack) > 1) {
            array_pop($this->stack);
        }
    }

    /** @return list<Node> */
    public function fromTop(): array
    {
        return array_reverse($this->stack);
    }

    public function position(Node $node): ?int
    {
        $position = array_search($node, $this->stack, true);

        return $position === false ? null : $position;
    }

    public function at(int $position): Node
    {
        return $this->stack[$position];
    }

    public function remove(Node $node): void
    {
        $position = $this->position($node);
        if ($position !== null && $position > 0) {
            array_splice($this->stack, $position, 1);
        }
    }

    public function replace(Node $old, Node $new): void
    {
        $this->stack[$this->position($old)] = $new;
    }

    public function insertAfter(Node $reference, Node $node): void
    {
        array_splice($this->stack, $this->position($reference) + 1, 0, [$node]);
    }

    /** @param list<string> $barriers */
    public function hasInScope(string $tag, array $barriers = Elements::DEFAULT_SCOPE): bool
    {
        for ($index = count($this->stack) - 1; $index > 0; $index--) {
            $candidate = $this->stack[$index]->tag;
            if ($candidate === $tag) {
                return true;
            }
            if (in_array($candidate, $barriers, true)) {
                return false;
            }
        }

        return false;
    }

    public function has(string $tag): bool
    {
        return array_any($this->stack, static fn(Node $node) => $node->tag === $tag);
    }

    public function popThrough(string ...$tags): void
    {
        while (count($this->stack) > 1) {
            if (in_array(array_pop($this->stack)->tag, $tags, true)) {
                return;
            }
        }
    }

    public function popUntil(string ...$tags): void
    {
        while (count($this->stack) > 1 && !in_array($this->current()->tag, $tags, true)) {
            array_pop($this->stack);
        }
    }

    public function popFrom(int $position): void
    {
        $this->stack = array_slice($this->stack, 0, max(1, $position));
    }

    public function closeImplied(string $except = ''): void
    {
        while ($this->current()->tag !== $except && in_array($this->current()->tag, Elements::IMPLIED_END, true) && count($this->stack) > 1) {
            array_pop($this->stack);
        }
    }
}
