<?php

declare(strict_types=1);

namespace Phpromium\Css;

use Phpromium\Dom\Node;

final readonly class RelationalPseudoClass implements SimpleSelector
{
    private const CHILD_DISTANCE = 1;

    /** @param non-empty-list<Selector> $selectors each one ends in the subject reference */
    public function __construct(private SubjectReference $subject, private array $selectors) {}

    public function matches(Node $node): bool
    {
        $previous = $this->subject->node;
        $this->subject->node = $node;
        try {
            return array_any($this->selectors, static fn(Selector $selector) => self::hasRelative($selector, $node));
        } finally {
            $this->subject->node = $previous;
        }
    }

    private static function hasRelative(Selector $selector, Node $node): bool
    {
        $relation = $selector->subjectCombinator();
        if ($relation === ' ' || $relation === '>') {
            return self::hasMatchBelow($selector, $node, $relation === '>' && $selector->length() === 2 ? self::CHILD_DISTANCE : PHP_INT_MAX);
        }
        $depth = $selector->length() === 2 ? 0 : PHP_INT_MAX;
        for ($sibling = Siblings::next($node); $sibling !== null; $sibling = Siblings::next($sibling)) {
            if ($selector->matches($sibling) || self::hasMatchBelow($selector, $sibling, $depth)) {
                return true;
            }
        }

        return false;
    }

    private static function hasMatchBelow(Selector $selector, Node $node, int $depth): bool
    {
        foreach ($depth > 0 ? $node->children : [] as $child) {
            if ($child->isElement() && ($selector->matches($child) || self::hasMatchBelow($selector, $child, $depth - 1))) {
                return true;
            }
        }

        return false;
    }

    public function specificity(): int
    {
        return Specificity::highest($this->selectors);
    }

    public function isDecidedByPath(bool $knowsAttributes): bool
    {
        return false;
    }

    public function isDecidedByLineage(): bool
    {
        return false;
    }
}
