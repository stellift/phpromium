<?php

declare(strict_types=1);

namespace Phpromium\Css;

use Phpromium\Dom\Node;

final readonly class LogicalPseudoClass implements NameCondition
{
    private int $weight;

    /** @param list<Selector> $selectors */
    public function __construct(private string $name, private array $selectors)
    {
        $this->weight = $name === 'where' ? 0 : Specificity::highest($selectors);
    }

    public function mayMatch(Node $node): bool
    {
        return $this->name === 'not' || array_any($this->selectors, static fn(Selector $selector) => $selector->mayMatch($node));
    }

    public function matches(Node $node): bool
    {
        $isNegated = $this->name === 'not';
        foreach ($this->selectors as $selector) {
            if ($selector->matches($node)) {
                return !$isNegated;
            }
        }

        return $isNegated;
    }

    public function specificity(): int
    {
        return $this->weight;
    }

    public function isDecidedByPath(bool $knowsAttributes): bool
    {
        return array_all($this->selectors, static fn(Selector $selector) => $selector->isDecidedByPath($knowsAttributes));
    }

    public function isDecidedByLineage(): bool
    {
        return array_all($this->selectors, static fn(Selector $selector) => $selector->isDecidedByLineage());
    }
}
