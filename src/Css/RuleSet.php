<?php

declare(strict_types=1);

namespace Phpromium\Css;

use Phpromium\Dom\Node;

final class RuleSet
{
    private const UNLAYERED = 255;

    /** @var array<string,RuleCandidates> */
    private array $candidates = [];
    /** @var array<string,array<string,RuleCandidates>> by color scheme */
    private array $schemeCandidates = [];
    private string $colorScheme;
    /** @var array<string,int> */
    private array $layerRanks;
    /** @var array<string,true> */
    private array $mentionedIds = [];

    /** @param list<Sheet> $sheets */
    public function __construct(private readonly array $sheets)
    {
        $this->colorScheme = ColorScheme::current();
        foreach ($sheets as $sheet) {
            $this->mentionedIds += $sheet->rules->mentionedIds;
        }
        $this->layerRanks = LayerOrder::rank(array_merge(...array_map(static fn(Sheet $sheet) => array_keys($sheet->layers), $sheets)));
    }

    public function followColorScheme(): bool
    {
        if ($this->colorScheme === ColorScheme::current()) {
            return false;
        }
        $dependent = array_filter($this->candidates, static fn(RuleCandidates $candidates) => $candidates->schemeAncestors !== []);
        $this->schemeCandidates[$this->colorScheme] = $dependent;
        $this->colorScheme = ColorScheme::current();
        $this->candidates = ($this->schemeCandidates[$this->colorScheme] ?? []) + array_diff_key($this->candidates, $dependent);

        return $dependent !== [];
    }

    private function signatureOf(Node $node): string
    {
        $attributes = $node->attributes;
        $id = $attributes['id'] ?? '';
        if ($id !== '' && !isset($this->mentionedIds[$id])) {
            $id = '';
        }

        return $attributes === [] ? $node->tag : $node->tag . "\0" . $id . "\0" . ($attributes['class'] ?? '') . "\0" . implode(' ', array_keys($attributes));
    }

    public function candidatesFor(Node $node): RuleCandidates
    {
        return $this->candidates[$this->signatureOf($node)] ??= $this->collect($node, $this->namesOf($node));
    }

    public function shadowCandidates(Node $node, string $key): RuleCandidates
    {
        return $this->candidates[$key] ??= $this->collect($node, [$key]);
    }

    /** @return list<string> */
    private function namesOf(Node $node): array
    {
        $names = [strtolower($node->tag)];
        foreach ($node->attributes as $name => $value) {
            $names[] = "[$name";
        }
        if (isset($node->attributes['id'], $this->mentionedIds[$node->attributes['id']])) {
            $names[] = "#{$node->attributes['id']}";
        }
        foreach ($node->classes() as $class => $position) {
            $names[] = ".$class";
        }

        return $names;
    }

    /** @param list<string> $names */
    private function collect(Node $node, array $names): RuleCandidates
    {
        $isShadowLookup = $names[0][0] === ':';
        $rules = $schemeAncestors = $schemeRules = [];
        foreach ($this->sheets as $sheetPosition => $sheet) {
            foreach ($sheet->rules->lookUp($isShadowLookup ? $names : [...$names, SelectorKeys::UNIVERSAL]) as [$position, $block, $selector]) {
                if ($isShadowLookup || $selector->mayMatch($node)) {
                    if ($block->schemeQueries !== []) {
                        $schemeAncestors[] = $selector->ancestorNames();
                        $schemeRules[] = [$block, $selector];
                        if (!$block->isActive()) {
                            continue;
                        }
                    }
                    $rules[] = new StyleRule($selector, $block, $this->layerRanks[$block->layer] ?? self::UNLAYERED, $sheetPosition, $position);
                }
            }
        }

        return new RuleCandidates($node, $names, $rules, $schemeAncestors, $schemeRules);
    }
}
