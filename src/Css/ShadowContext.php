<?php

declare(strict_types=1);

namespace Phpromium\Css;

use Phpromium\Dom\Node;

final readonly class ShadowContext implements SimpleSelector
{
    /** @param list<Selector> $selectors */
    public function __construct(private array $selectors) {}

    public function matches(Node $node): bool
    {
        for ($ancestor = $node; $ancestor !== null; $ancestor = $ancestor->parent ?? $ancestor->host) {
            if ($ancestor->isElement() && array_any($this->selectors, static fn(Selector $selector) => $selector->matches($ancestor))) {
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
