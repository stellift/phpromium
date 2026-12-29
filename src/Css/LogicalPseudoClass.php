<?php

declare(strict_types=1);

namespace Phpromium\Css;

use Phpromium\Dom\Node;

final readonly class LogicalPseudoClass implements SimpleSelector
{
    public const NAMES = ['not', 'is', 'where'];

    /** @param non-empty-list<Selector> $selectors */
    public function __construct(private bool $isNegated, private array $selectors) {}

    public function matches(Node $node): bool
    {
        foreach ($this->selectors as $selector) {
            if ($selector->matches($node)) {
                return !$this->isNegated;
            }
        }

        return $this->isNegated;
    }
}
