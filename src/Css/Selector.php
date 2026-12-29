<?php

declare(strict_types=1);

namespace Phpromium\Css;

use Phpromium\Dom\Node;

final readonly class Selector
{
    public const SLOT_COMBINATOR = '::slotted';
    public const PART_COMBINATOR = '::part';

    public int $specificity;

    /** @param non-empty-list<CompoundSelector> $compounds ordered from right to left */
    public function __construct(private array $compounds, public string $pseudoElement = '')
    {
        $specificity = $pseudoElement === '' ? 0 : Specificity::TYPE;
        foreach ($compounds as $compound) {
            $specificity += $compound->specificity();
        }
        $this->specificity = min(Specificity::MAXIMUM, $specificity);
    }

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

    public function length(): int
    {
        return count($this->compounds);
    }

    public function subjectCombinator(): string
    {
        return $this->compounds[count($this->compounds) - 2]->leftCombinator;
    }

    /** @return non-empty-list<string> */
    public function indexKeys(): array
    {
        $subject = $this->compounds[0];

        return match (true) {
            $subject->isHost => [SelectorKeys::HOST],
            $subject->leftCombinator === self::SLOT_COMBINATOR => [SelectorKeys::SLOTTED],
            $subject->leftCombinator === self::PART_COMBINATOR => [SelectorKeys::PART],
            default => $subject->names() ?: [SelectorKeys::UNIVERSAL],
        };
    }

    /** @return list<string> names every match needs in its ancestors */
    public function ancestorNames(): array
    {
        $names = [];
        $isAncestor = false;
        foreach ($this->compounds as $compound) {
            if ($isAncestor && !$compound->isHost) {
                array_push($names, ...$compound->names());
            }
            $isAncestor = $compound->leftCombinator === ' ' || $compound->leftCombinator === '>';
        }

        return $names;
    }

    public function matches(Node $node): bool
    {
        return $this->pseudoElement === '' && $this->matchesFrom(0, $node);
    }

    public function mayMatch(Node $node): bool
    {
        return $this->compounds[0]->mayMatch($node);
    }

    public function matchesBeyondNames(Node $node): bool
    {
        return $this->compounds[0]->matchesConditions($node) && $this->matchesLeft(0, $node);
    }

    /** @param bool $knowsAttributes whether the names of the attributes of the node are part of what is known */
    public function isDecidedByPath(bool $knowsAttributes): bool
    {
        foreach ($this->compounds as $index => $compound) {
            if (!$compound->isAncestral() || !$compound->isDecidedByPath($knowsAttributes && $index === 0)) {
                return false;
            }
        }

        return true;
    }

    public function isDecidedByLineage(): bool
    {
        return array_all($this->compounds, static fn(CompoundSelector $compound) => $compound->isAncestral() && $compound->isDecidedByLineage());
    }

    private function matchesFrom(int $index, Node $node): bool
    {
        return $this->compounds[$index]->matches($node) && $this->matchesLeft($index, $node);
    }

    private function matchesLeft(int $index, Node $node): bool
    {
        $next = $index + 1;
        if (!isset($this->compounds[$next])) {
            return true;
        }

        return match ($this->compounds[$index]->leftCombinator) {
            '>' => $this->matchesParent($next, $node),
            ' ' => $this->matchesAncestor($next, $node),
            '+' => $this->matchesPreviousSibling($next, $node),
            '~' => $this->matchesAnyPrecedingSibling($next, $node),
            self::SLOT_COMBINATOR => $this->matchesSlot($next, $node),
            self::PART_COMBINATOR => $this->matchesPartHost($next, $node),
            default => false,
        };
    }

    private function matchesParent(int $index, Node $node): bool
    {
        $parent = $this->compounds[$index]->isHost ? $node->parent?->host : $node->parent;

        return $parent !== null && $parent->isElement() && $this->matchesFrom($index, $parent);
    }

    private function matchesAncestor(int $index, Node $node): bool
    {
        $isHost = $this->compounds[$index]->isHost;
        for ($ancestor = $node->parent; $ancestor !== null && $ancestor->isElement(); $ancestor = $ancestor->parent) {
            if (!$isHost && $this->matchesFrom($index, $ancestor)) {
                return true;
            }
        }

        return $isHost && $ancestor?->host !== null && $this->matchesFrom($index, $ancestor->host);
    }

    private function matchesPreviousSibling(int $index, Node $node): bool
    {
        $previous = Siblings::previous($node);

        return $previous !== null && $this->matchesFrom($index, $previous);
    }

    private function matchesAnyPrecedingSibling(int $index, Node $node): bool
    {
        foreach ($node->parent->children ?? [] as $sibling) {
            if ($sibling === $node) {
                return false;
            }
            if ($sibling->isElement() && $this->matchesFrom($index, $sibling)) {
                return true;
            }
        }

        return false;
    }

    private function matchesPartHost(int $index, Node $node): bool
    {
        $host = $node->root()->host;

        return $host !== null && $this->matchesFrom($index, $host);
    }

    private function matchesSlot(int $index, Node $node): bool
    {
        $slot = $node->renderedParent();

        return $slot !== null && $this->matchesFrom($index, $slot);
    }
}
