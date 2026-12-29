<?php

declare(strict_types=1);

namespace Phpromium\Css;

use Phpromium\Dom\Node;

final readonly class AttributeSelector implements NameCondition
{
    private const CASE_INSENSITIVE = ['type', 'lang', 'dir', 'method', 'rel', 'media', 'align', 'checked', 'disabled', 'selected', 'multiple', 'readonly'];

    private string $expected;
    private bool $ignoresCase;

    public function __construct(private string $name, private ?string $operator, string $expected, string $flag)
    {
        $this->ignoresCase = $flag === 'i' || ($flag === '' && in_array($name, self::CASE_INSENSITIVE, true));
        $this->expected = $this->ignoresCase ? strtolower($expected) : $expected;
    }

    public function mayMatch(Node $node): bool
    {
        return isset($node->attributes[$this->name]);
    }

    public function matches(Node $node): bool
    {
        $actual = $node->attributes[$this->name] ?? null;
        if ($actual === null || $this->operator === null) {
            return $actual !== null;
        }
        if ($this->ignoresCase) {
            $actual = strtolower($actual);
        }

        return match ($this->operator) {
            '=' => $actual === $this->expected,
            '~=' => in_array($this->expected, preg_split('/\s+/', $actual, -1, PREG_SPLIT_NO_EMPTY), true),
            '|=' => $actual === $this->expected || str_starts_with($actual, "$this->expected-"),
            '^=' => $this->expected !== '' && str_starts_with($actual, $this->expected),
            '$=' => $this->expected !== '' && str_ends_with($actual, $this->expected),
            '*=' => $this->expected !== '' && str_contains($actual, $this->expected),
        };
    }

    public function specificity(): int
    {
        return Specificity::CLASS_LIKE;
    }

    public function isDecidedByPath(bool $knowsAttributes): bool
    {
        return $knowsAttributes && $this->operator === null;
    }

    public function isDecidedByLineage(): bool
    {
        return true;
    }
}
