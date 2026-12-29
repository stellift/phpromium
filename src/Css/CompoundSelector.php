<?php

declare(strict_types=1);

namespace Phpromium\Css;

use Phpromium\Dom\Node;

final class CompoundSelector
{
    private const ID_WEIGHT = 10000;
    private const CLASS_WEIGHT = 100;

    public string $tag = '';
    public string $id = '';
    /** @var list<string> */
    public array $classes = [];
    /** @var list<SimpleSelector> */
    public array $conditions = [];

    public function __construct(public readonly string $leftCombinator) {}

    public function matches(Node $node): bool
    {
        if ($this->tag !== '' && $this->tag !== $node->tag) {
            return false;
        }
        if ($this->id !== '' && $this->id !== $node->attribute('id')) {
            return false;
        }
        if ($this->classes !== [] && !$this->matchesClasses($node->classes())) {
            return false;
        }
        foreach ($this->conditions as $condition) {
            if (!$condition->matches($node)) {
                return false;
            }
        }

        return true;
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
        return ($this->id === '' ? 0 : self::ID_WEIGHT)
            + self::CLASS_WEIGHT * (count($this->classes) + count($this->conditions))
            + ($this->tag === '' ? 0 : 1);
    }

    public function indexKey(): string
    {
        return match (true) {
            $this->id !== '' => "#$this->id",
            $this->classes !== [] => ".{$this->classes[0]}",
            $this->tag !== '' => $this->tag,
            default => '*',
        };
    }
}
