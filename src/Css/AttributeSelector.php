<?php

declare(strict_types=1);

namespace Phpromium\Css;

use Phpromium\Dom\Node;

final readonly class AttributeSelector implements SimpleSelector
{
    public function __construct(private string $name, private ?string $operator, private string $expected) {}

    public function matches(Node $node): bool
    {
        $actual = $node->attribute($this->name);
        if ($actual === null) {
            return false;
        }

        return match ($this->operator) {
            null => true,
            '=' => $actual === $this->expected,
            '~=' => in_array($this->expected, explode(' ', $actual), true),
            '|=' => $actual === $this->expected || str_starts_with($actual, "$this->expected-"),
            '^=' => $this->expected !== '' && str_starts_with($actual, $this->expected),
            '$=' => $this->expected !== '' && str_ends_with($actual, $this->expected),
            '*=' => $this->expected !== '' && str_contains($actual, $this->expected),
        };
    }
}
