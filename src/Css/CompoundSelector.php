<?php

declare(strict_types=1);

namespace Phpromium\Css;

use Phpromium\Dom\Node;

final class CompoundSelector
{
    public string $tag = '';
    public string $id = '';
    /** @var list<string> */
    public array $classes = [];
    /** @var list<SimpleSelector> */
    public array $conditions = [];
    public bool $isHost = false;

    public function __construct(public readonly string $leftCombinator) {}

    public function matches(Node $node): bool
    {
        return $this->matchesNames($node) && $this->matchesConditions($node);
    }

    public function matchesNames(Node $node): bool
    {
        if ($this->tag !== '' && $this->tag !== $node->tag && $this->tag !== strtolower($node->tag)) {
            return false;
        }
        if ($this->id !== '' && $this->id !== ($node->attributes['id'] ?? '')) {
            return false;
        }

        return $this->classes === [] || $this->matchesClasses($node->classes());
    }

    public function mayMatch(Node $node): bool
    {
        return $this->matchesNames($node) && array_all($this->conditions, static fn(SimpleSelector $condition) => !$condition instanceof NameCondition || $condition->mayMatch($node));
    }

    public function matchesConditions(Node $node): bool
    {
        foreach ($this->conditions as $condition) {
            if (!$condition->matches($node)) {
                return false;
            }
        }

        return true;
    }

    public function isDecidedByPath(bool $knowsAttributes): bool
    {
        return array_all($this->conditions, static fn(SimpleSelector $condition) => $condition->isDecidedByPath($knowsAttributes));
    }

    public function isAncestral(): bool
    {
        return in_array($this->leftCombinator, ['', ' ', '>'], true) && !$this->isHost;
    }

    public function isDecidedByLineage(): bool
    {
        return array_all($this->conditions, static fn(SimpleSelector $condition) => $condition->isDecidedByLineage());
    }

    /** @param array<string,int> $nodeClasses */
    private function matchesClasses(array $nodeClasses): bool
    {
        foreach ($this->classes as $class) {
            if (!isset($nodeClasses[$class])) {
                return false;
            }
        }

        return true;
    }

    public function specificity(): int
    {
        return ($this->id === '' ? 0 : Specificity::ID)
            + Specificity::CLASS_LIKE * (count($this->classes) + ($this->isHost ? 1 : 0))
            + ($this->tag === '' ? 0 : Specificity::TYPE)
            + array_sum(array_map(static fn(SimpleSelector $condition) => $condition->specificity(), $this->conditions));
    }

    /** @return list<string> */
    public function names(): array
    {
        $names = array_map(static fn(string $class) => ".$class", $this->classes);
        if ($this->id !== '') {
            $names[] = "#$this->id";
        }
        if ($this->tag !== '') {
            $names[] = $this->tag;
        }

        return $names;
    }
}
