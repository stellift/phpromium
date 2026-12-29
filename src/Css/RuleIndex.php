<?php

declare(strict_types=1);

namespace Phpromium\Css;

use Phpromium\Dom\Node;

final class RuleIndex
{
    /** @var array<string,array<int,StyleRule>> */
    private array $rulesByKey = [];
    private int $count = 0;

    public function add(StyleRule $rule): void
    {
        $this->rulesByKey[$rule->selector->indexKey()][$this->count++] = $rule;
    }

    /** @return list<StyleRule> */
    public function match(Node $node): array
    {
        $matched = [];
        foreach (self::keysOf($node) as $key) {
            foreach ($this->rulesByKey[$key] ?? [] as $order => $rule) {
                if ($rule->selector->matches($node)) {
                    $matched[$order] = $rule;
                }
            }
        }
        ksort($matched);
        usort($matched, static fn(StyleRule $first, StyleRule $second) => $first->specificity <=> $second->specificity);

        return $matched;
    }

    /** @return list<string> */
    private static function keysOf(Node $node): array
    {
        $keys = [$node->tag, '*'];
        $id = $node->attribute('id');
        if ($id !== null) {
            $keys[] = "#$id";
        }
        foreach ($node->classes() as $class => $_) {
            $keys[] = ".$class";
        }

        return $keys;
    }
}
