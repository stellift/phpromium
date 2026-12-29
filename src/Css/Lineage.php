<?php

declare(strict_types=1);

namespace Phpromium\Css;

use Phpromium\Dom\Node;

final readonly class Lineage
{
    /**
     * @param array<string,string> $attributes
     * @param list<Node> $siblings
     */
    private function __construct(private ?Lineage $parent, private array $attributes, private array $siblings, private int $interaction) {}

    /** @return self the same object for as long as the attributes, siblings and interaction state of the node and of its ancestors stay the same */
    public static function of(Node $node, ?self $parent): self
    {
        $known = $node->lineage;
        $siblings = $node->parent->children ?? [];
        $interaction = InteractionState::of($node);

        return $known !== null && $known->parent === $parent && $known->attributes === $node->attributes && $known->siblings === $siblings && $known->interaction === $interaction
            ? $known
            : $node->lineage = new self($parent, $node->attributes, $siblings, $interaction);
    }
}
