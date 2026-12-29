<?php

declare(strict_types=1);

namespace Phpromium\Css;

use Phpromium\Dom\Node;

final readonly class StyledNode
{
    private string $colorScheme;
    private ?Node $before;
    private ?Node $after;

    public function __construct(
        Node $node,
        private Lineage $lineage,
        private StyleRecord $parent,
        private AncestorPath $path,
        private RuleSet $rules,
        private RuleSet $userAgentRules,
        public StyleRecord $record,
        public AncestorPath $childPath,
        public bool $followsColorScheme,
    ) {
        $this->colorScheme = ColorScheme::current();
        $this->before = $node->before;
        $this->after = $node->after;
    }

    public function isCurrent(Node $node, Lineage $lineage, StyleRecord $parent, AncestorPath $path, RuleSet $rules, RuleSet $userAgentRules): bool
    {
        return $this->lineage === $lineage && $this->parent === $parent && $this->path === $path && $this->rules === $rules && $this->userAgentRules === $userAgentRules
            && $node->shadowRoot === null && $node->parent?->shadowRoot === null
            && (!$this->followsColorScheme || $this->colorScheme === ColorScheme::current());
    }

    public function applyTo(Node $node): void
    {
        $node->style = $this->record->style;
        $node->customProperties = $this->record->customProperties;
        $node->before = $this->before;
        $node->after = $this->after;
    }
}
