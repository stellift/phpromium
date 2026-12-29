<?php

declare(strict_types=1);

namespace Phpromium\Css;

use Phpromium\Dom\Node;

final class AncestorPath
{
    /** @var array<string,AncestorPath> */
    private array $children = [];
    /** @var array<string,RuleSelection> */
    private array $selections = [];
    /** @var array<int,bool> */
    private array $schemeAnswers = [];

    /** @param array<string,true> $names every tag, id and class found on the way */
    public function __construct(private readonly array $names = []) {}

    public function descend(RuleCandidates $candidates): self
    {
        return $this->children[$candidates->pathKey] ??= new self($this->names + array_fill_keys($candidates->names, true));
    }

    public function select(RuleCandidates $candidates, Node $node, string $pseudoElement): RuleSelection
    {
        return $this->selections["$candidates->id$pseudoElement"] ??= $this->filter($candidates->rulesFor($pseudoElement), $node);
    }

    /** @param list<StyleRule> $rules */
    private function filter(array $rules, Node $node): RuleSelection
    {
        $selected = $undecided = [];
        foreach ($rules as $rule) {
            if (!$this->hasAll($rule->selector->ancestorNames())) {
                continue;
            }
            if (!$rule->isDecidedByPath) {
                $undecided[count($selected)] = true;
                $selected[] = $rule;
            } elseif ($rule->selector->matchesBeyondNames($node)) {
                $selected[] = $rule;
            }
        }

        return new RuleSelection($selected, $undecided);
    }

    public function mayFollowColorScheme(RuleCandidates $candidates): bool
    {
        return $this->schemeAnswers[$candidates->id] ??= array_any($candidates->schemeAncestors, $this->hasAll(...));
    }

    /** @param list<string> $names */
    private function hasAll(array $names): bool
    {
        foreach ($names as $name) {
            if (!isset($this->names[$name])) {
                return false;
            }
        }

        return true;
    }
}
