<?php

declare(strict_types=1);

namespace Phpromium\Css;

use Closure;
use Phpromium\Dom\Node;

final class TreeStyler
{
    private const PSEUDO_ELEMENTS = ['before', 'after'];
    private const PLACEHOLDER = 'placeholder';

    /** @var array<int,SchemeDependent> by the object id of the node */
    public private(set) array $schemeDependents = [];
    private readonly Counters $counters;
    private readonly GeneratedContent $generated;
    /** @var array<int,RuleSet> */
    private array $rulesOfHosts = [];

    /** @param Closure(Node): RuleSet $shadowRules */
    public function __construct(
        private readonly StyleComputer $computer,
        private readonly RuleSet $userAgentRules,
        private readonly Closure $shadowRules,
        private readonly string $baseUrl,
        private readonly Containers $containers,
    ) {
        $this->counters = new Counters();
        $this->generated = new GeneratedContent($this->counters);
    }

    public function measureRoot(Node $node, StyleRecord $parent, RuleSet $rules): float
    {
        $record = $this->resolveRecord($node, $parent, new AncestorPath(), $this->userAgentRules->candidatesFor($node), $rules->candidatesFor($node));

        return $record->style['font-size'];
    }

    public function apply(Node $node, StyleRecord $parent, RuleSet $rules, AncestorPath $path, int $depth = 0): void
    {
        $defaults = $this->userAgentRules->candidatesFor($node);
        $candidates = $rules->candidatesFor($node);
        $record = $this->resolveRecord($node, $parent, $path, $defaults, $candidates);
        if ($candidates->schemeAncestors !== [] && $path->mayFollowColorScheme($candidates)) {
            $this->schemeDependents[spl_object_id($node)] = new SchemeDependent($node, $parent, $rules, $path, $depth);
        }
        $node->style = $record->style;
        $node->customProperties = $record->customProperties;
        $node->before = $node->after = $node->placeholderStyle = null;
        if ($record->style['display'] === 'none') {
            return;
        }
        if (isset($node->attributes['placeholder']) && $candidates->rulesFor(self::PLACEHOLDER) !== []) {
            $selection = $this->selectAuthorRules($node, $path, $candidates, self::PLACEHOLDER);
            $node->placeholderStyle = $selection->rules === [] ? null : $this->computer->compute($record, [], null, $selection->rules, null, new ContainerUnits($this->containers, $node))->style;
        }
        $this->counters->update($record->style, $depth);
        [$before, $after] = $this->resolvePseudoElements($node, $record, $path, $defaults, $candidates);
        $node->before = $before === null ? null : $this->generated->create($node, $before, $depth + 1);
        $this->applyToChildren($node, $record, $rules, $path->descend($candidates), $depth + 1);
        $node->after = $after === null ? null : $this->generated->create($node, $after, $depth + 1);
        $this->counters->leave($depth + 1);
    }

    public function usesCounters(): bool
    {
        return $this->counters->isUsed;
    }

    public function isStale(SchemeDependent $dependent): bool
    {
        $node = $dependent->node;
        $candidates = $dependent->rules->candidatesFor($node);

        return array_any([...self::PSEUDO_ELEMENTS, self::PLACEHOLDER], static fn(string $pseudoElement) => $candidates->rulesFor($pseudoElement) !== [])
            || $this->resolveRecord($node, $dependent->parent, $dependent->path, $this->userAgentRules->candidatesFor($node), $candidates)->style !== $node->style;
    }

    public function keep(SchemeDependent $dependent): void
    {
        $this->schemeDependents[spl_object_id($dependent->node)] = $dependent;
    }

    private function applyToChildren(Node $node, StyleRecord $record, RuleSet $rules, AncestorPath $path, int $depth): void
    {
        $shadowRoot = $node->shadowRoot;
        if ($shadowRoot !== null) {
            $this->rulesOfHosts[spl_object_id($node)] = $rules;
        }
        foreach ($node->renderedChildren() as $child) {
            if ($child->tag === Node::TEXT) {
                $child->style = $record->textStyle;
            } elseif ($child->isElement()) {
                $childRules = match (true) {
                    $child->parent === $node => $rules,
                    $shadowRoot !== null && $child->parent === $shadowRoot => ($this->shadowRules)($shadowRoot),
                    default => $this->rulesOfHosts[spl_object_id($child->parent)] ?? $rules,
                };
                $this->apply($child, $record, $childRules, $path, $depth);
            }
        }
    }

    private function resolveRecord(Node $node, StyleRecord $parent, AncestorPath $path, RuleCandidates $defaults, RuleCandidates $candidates): StyleRecord
    {
        $userAgentRules = $path->select($defaults, $node, '')->match($node);
        $authorRules = $this->selectAuthorRules($node, $path, $candidates, '');
        $hints = $candidates->mayHaveHints ? PresentationalHints::of($node) : [];
        $inline = $node->attributes['style'] ?? '';
        $key = "$userAgentRules->key|$authorRules->key|$inline";
        foreach ($hints as $property => $value) {
            $key .= "|$property:$value";
        }

        $known = $parent->children[$key] ?? null;
        if ($known !== null && !$known->usesContainerUnits) {
            return $known;
        }

        return $this->shareRecord($parent, $key, $node->renderedParent(), fn(ContainerUnits $units) => $this->computer->compute(
            $parent,
            $userAgentRules->rules,
            $hints === [] ? null : Declarations::fromValues($hints),
            $authorRules->rules,
            $inline === '' ? null : Declarations::parseInline($inline, $this->baseUrl),
            $units,
        ));
    }

    /** @param Closure(ContainerUnits): StyleRecord $compute */
    private function shareRecord(StyleRecord $parent, string $key, ?Node $innermostContainer, Closure $compute): StyleRecord
    {
        $units = new ContainerUnits($this->containers, $innermostContainer);
        $record = $parent->children[$key] ??= $compute($units);

        return $record->usesContainerUnits ? $parent->children["$key|{$units->key()}"] ??= $compute($units) : $record;
    }

    private function selectAuthorRules(Node $node, AncestorPath $path, RuleCandidates $candidates, string $pseudoElement): RuleSelection
    {
        $selection = $path->select($candidates, $node, $pseudoElement)->match($node);
        $containerRoot = $node->parent?->shadowRoot;
        if ($containerRoot !== null) {
            $slotted = ($this->shadowRules)($containerRoot)->shadowCandidates($node, SelectorKeys::SLOTTED);
            $selection = $path->select($slotted, $node, $pseudoElement)->match($node)->append($selection);
        }
        if ($node->shadowRoot !== null) {
            $host = ($this->shadowRules)($node->shadowRoot)->shadowCandidates($node, SelectorKeys::HOST);
            $selection = $path->select($host, $node, $pseudoElement)->match($node)->append($selection);
        }

        $partRules = isset($node->attributes['part']) ? $this->rulesOfHosts[spl_object_id($node->root()->host ?? $node)] ?? null : null;
        if ($partRules !== null) {
            $selection = $selection->append($path->select($partRules->shadowCandidates($node, SelectorKeys::PART), $node, $pseudoElement)->match($node));
        }

        return $selection->matchContainers($this->containers, $pseudoElement === '' ? $node->renderedParent() : $node);
    }

    /** @return array{?StyleRecord,?StyleRecord} */
    private function resolvePseudoElements(Node $node, StyleRecord $record, AncestorPath $path, RuleCandidates $defaults, RuleCandidates $candidates): array
    {
        $records = [];
        $isShadowRelated = isset($node->attributes['part']) || $node->shadowRoot !== null || $node->parent?->shadowRoot !== null;
        foreach (self::PSEUDO_ELEMENTS as $pseudoElement) {
            if (!$isShadowRelated && $candidates->rulesFor($pseudoElement) === [] && $defaults->rulesFor($pseudoElement) === []) {
                $records[] = null;
                continue;
            }
            $userAgentRules = $path->select($defaults, $node, $pseudoElement)->match($node);
            $authorRules = $this->selectAuthorRules($node, $path, $candidates, $pseudoElement);
            if (($userAgentRules->rules === [] && $authorRules->rules === []) || !GeneratedContent::isAllowedIn($node)) {
                $records[] = null;
                continue;
            }
            $key = "$pseudoElement|$userAgentRules->key|$authorRules->key";
            $records[] = $this->shareRecord($record, $key, $node, fn(ContainerUnits $units) => $this->computer->compute($record, $userAgentRules->rules, null, $authorRules->rules, null, $units));
        }

        return $records;
    }
}
