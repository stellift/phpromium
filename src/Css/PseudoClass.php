<?php

declare(strict_types=1);

namespace Phpromium\Css;

use Phpromium\Dom\Node;

final readonly class PseudoClass implements SimpleSelector
{
    private ?NthPattern $pattern;

    public function __construct(private string $name, string $argument)
    {
        $this->pattern = $name === 'nth-child' ? NthPattern::parse($argument) : null;
    }

    public function matches(Node $node): bool
    {
        return match ($this->name) {
            'link', 'any-link' => $node->tag === 'a' && $node->attribute('href') !== null,
            'root' => $node->tag === 'html',
            'checked', 'disabled' => $node->attribute($this->name) !== null,
            'enabled' => $node->attribute('disabled') === null,
            'first-child', 'last-child', 'only-child', 'nth-child' => $this->matchesPosition($node),
            default => false,
        };
    }

    private function matchesPosition(Node $node): bool
    {
        $position = $total = 0;
        foreach ($node->parent->children ?? [] as $sibling) {
            if ($sibling->tag === Node::TEXT) {
                continue;
            }
            $total++;
            if ($sibling === $node) {
                $position = $total;
            }
        }

        return match ($this->name) {
            'first-child' => $position === 1,
            'last-child' => $position === $total,
            'only-child' => $total === 1,
            default => $this->pattern?->matches($position) ?? false,
        };
    }
}
