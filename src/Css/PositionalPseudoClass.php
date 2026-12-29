<?php

declare(strict_types=1);

namespace Phpromium\Css;

use Phpromium\Dom\Node;

final readonly class PositionalPseudoClass implements SimpleSelector
{
    private const NAMES = ['nth-child', 'nth-last-child', 'nth-of-type', 'nth-last-of-type'];

    private function __construct(private string $name, private NthPattern $pattern, private ?Selector $filter) {}

    public static function isPositional(string $name): bool
    {
        return in_array($name, self::NAMES, true);
    }

    public static function create(string $name, string $argument): ?self
    {
        [$pattern, $filterSource] = preg_split('/\s+of\s+/i', trim($argument), 2) + [1 => null];
        $pattern = NthPattern::parse($pattern);
        $filter = $filterSource === null ? null : SelectorParser::parse($filterSource);

        return $pattern === null || ($filterSource !== null && $filter === null) ? null : new self($name, $pattern, $filter);
    }

    public function matches(Node $node): bool
    {
        if ($this->filter !== null && !$this->filter->matches($node)) {
            return false;
        }
        $direction = str_contains($this->name, 'last') ? 1 : -1;
        $tag = str_ends_with($this->name, 'type') ? $node->tag : null;

        return $this->pattern->matches(1 + Siblings::count($node, $direction, $tag, $this->filter));
    }

    public function specificity(): int
    {
        return Specificity::CLASS_LIKE + ($this->filter?->specificity ?? 0);
    }

    public function isDecidedByPath(bool $knowsAttributes): bool
    {
        return false;
    }

    public function isDecidedByLineage(): bool
    {
        return $this->filter === null;
    }
}
