<?php

declare(strict_types=1);

namespace Phpromium\Css;

use Phpromium\Dom\Node;

final class RuleCandidates
{
    private static int $created = 0;

    public readonly int $id;
    /** @var list<string> */
    public readonly array $names;
    public readonly string $pathKey;
    public readonly bool $mayHaveHints;
    /** @var array<string,list<StyleRule>> */
    private array $rulesByPseudoElement = [];

    /**
     * @param list<string> $names
     * @param list<StyleRule> $rules
     * @param list<list<string>> $schemeAncestors names that the ancestors need for each rule that depends on the color scheme
     * @param list<array{StyleBlock,Selector}> $schemeRules
     */
    public function __construct(Node $node, array $names, array $rules, public readonly array $schemeAncestors = [], private readonly array $schemeRules = [])
    {
        $this->id = self::$created++;
        $this->names = array_values(array_filter($names, static fn(string $name) => $name[0] !== '['));
        $this->pathKey = implode(' ', $this->names);
        $this->mayHaveHints = PresentationalHints::mayApplyTo($node);
        usort($rules, static fn(StyleRule $first, StyleRule $second) => $first->order <=> $second->order);
        foreach ($rules as $rule) {
            $this->rulesByPseudoElement[$rule->selector->pseudoElement][] = $rule;
        }
    }

    public function mayMoveBoxes(Node $node): bool
    {
        return array_any($this->schemeRules, static fn(array $rule) => $rule[0]->mayMoveBoxes() && $rule[1]->matchesBeyondNames($node));
    }

    /** @return list<StyleRule> in cascade order */
    public function rulesFor(string $pseudoElement): array
    {
        return $this->rulesByPseudoElement[$pseudoElement] ?? [];
    }
}
