<?php

declare(strict_types=1);

namespace Phpromium\Css;

use Phpromium\Dom\Node;

final class RuleSelection
{
    /** @var list<StyleRule> in cascade order */
    public readonly array $rules;
    public readonly string $key;
    public readonly bool $isDecidedByLineage;
    private readonly bool $hasContainerQueries;
    /** @var array<string,RuleSelection> */
    private array $subsets = [];

    /**
     * @param list<StyleRule> $rules
     * @param array<int,true> $undecided positions of the rules that still depend on the node itself
     */
    public function __construct(array $rules, private readonly array $undecided = [])
    {
        $this->rules = $rules;
        $this->key = implode(',', array_map(static fn(StyleRule $rule) => $rule->block->id, $rules));
        $this->hasContainerQueries = array_any($rules, static fn(StyleRule $rule) => $rule->block->containerQueries !== []);
        $this->isDecidedByLineage = !$this->hasContainerQueries && array_all(array_intersect_key($rules, $undecided), static fn(StyleRule $rule) => $rule->isDecidedByLineage);
    }

    public function match(Node $node): self
    {
        if ($this->undecided === []) {
            return $this;
        }
        $rejected = [];
        foreach ($this->undecided as $position => $isUndecided) {
            if (!$this->rules[$position]->selector->matchesBeyondNames($node)) {
                $rejected[$position] = true;
            }
        }

        return $this->without($rejected);
    }

    public function matchContainers(Containers $containers, ?Node $innermost): self
    {
        if (!$this->hasContainerQueries) {
            return $this;
        }
        $rejected = [];
        foreach ($this->rules as $position => $rule) {
            if ($rule->block->containerQueries !== [] && !$containers->satisfy($innermost, $rule->block->containerQueries)) {
                $rejected[$position] = true;
            }
        }

        return $rejected === [] ? $this : $this->without($rejected);
    }

    /** @param array<int,true> $rejected */
    private function without(array $rejected): self
    {
        return $this->subsets[implode(',', array_keys($rejected))] ??= new self(array_values(array_diff_key($this->rules, $rejected)));
    }

    public function append(self $other): self
    {
        return $other->rules === [] ? $this : ($this->rules === [] ? $other : new self([...$this->rules, ...$other->rules]));
    }
}
