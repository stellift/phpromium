<?php

declare(strict_types=1);

namespace Phpromium\Css;

use Phpromium\Dom\Node;

final readonly class PartCondition implements NameCondition
{
    /** @param non-empty-list<string> $names */
    public function __construct(private array $names) {}

    public function mayMatch(Node $node): bool
    {
        return isset($node->attributes['part']);
    }

    public function matches(Node $node): bool
    {
        return array_diff($this->names, preg_split('/\s+/', $node->attributes['part'] ?? '')) === [];
    }

    public function specificity(): int
    {
        return Specificity::TYPE;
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
