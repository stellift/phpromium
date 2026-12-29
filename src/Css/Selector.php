<?php

declare(strict_types=1);

namespace Phpromium\Css;

use Phpromium\Dom\Node;

final readonly class Selector
{
    /** @param non-empty-list<CompoundSelector> $compounds ordered from right to left */
    public function __construct(private array $compounds) {}

    /** @return ?list<Selector> */
    public static function parseList(string $source): ?array
    {
        $selectors = [];
        foreach (Splitter::split($source, ',') as $item) {
            $selector = SelectorParser::parse($item);
            if ($selector === null) {
                return null;
            }
            $selectors[] = $selector;
        }

        return $selectors;
    }

    public function matches(Node $node): bool
    {
        return $this->matchesFrom(0, $node);
    }

    public function specificity(): int
    {
        return array_sum(array_map(static fn(CompoundSelector $compound) => $compound->specificity(), $this->compounds));
    }

    public function indexKey(): string
    {
        return $this->compounds[0]->indexKey();
    }

    private function matchesFrom(int $index, Node $node): bool
    {
        $compound = $this->compounds[$index];
        if (!$compound->matches($node)) {
            return false;
        }
        $next = $index + 1;
        if (!isset($this->compounds[$next])) {
            return true;
        }

        return match ($compound->leftCombinator) {
            '>' => $this->matchesParent($next, $node),
            ' ' => $this->matchesAncestor($next, $node),
            '+' => $this->matchesPreviousSibling($next, $node),
            '~' => $this->matchesAnyPrecedingSibling($next, $node),
        };
    }

    private function matchesParent(int $index, Node $node): bool
    {
        $parent = $node->parent;

        return $parent !== null && $parent->tag !== Node::DOCUMENT && $this->matchesFrom($index, $parent);
    }

    private function matchesAncestor(int $index, Node $node): bool
    {
        for ($ancestor = $node->parent; $ancestor !== null && $ancestor->tag !== Node::DOCUMENT; $ancestor = $ancestor->parent) {
            if ($this->matchesFrom($index, $ancestor)) {
                return true;
            }
        }

        return false;
    }

    private function matchesPreviousSibling(int $index, Node $node): bool
    {
        $previous = array_last(self::precedingElements($node));

        return $previous !== null && $this->matchesFrom($index, $previous);
    }

    private function matchesAnyPrecedingSibling(int $index, Node $node): bool
    {
        return array_any(self::precedingElements($node), fn(Node $sibling) => $this->matchesFrom($index, $sibling));
    }

    /** @return list<Node> */
    private static function precedingElements(Node $node): array
    {
        $elements = [];
        foreach ($node->parent->children ?? [] as $sibling) {
            if ($sibling === $node) {
                break;
            }
            if ($sibling->tag !== Node::TEXT) {
                $elements[] = $sibling;
            }
        }

        return $elements;
    }
}
