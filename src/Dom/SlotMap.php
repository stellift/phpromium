<?php

declare(strict_types=1);

namespace Phpromium\Dom;

final class SlotMap
{
    public readonly int $version;
    /** @var array<string,Node> */
    private array $slots = [];
    /** @var array<string,list<Node>> */
    private array $assigned = [];

    public function __construct(Node $shadowRoot)
    {
        $this->version = Node::$version;
        foreach ($shadowRoot->descendants() as $node) {
            if ($node->tag === 'slot') {
                $this->slots[$node->attribute('name') ?? ''] ??= $node;
            }
        }
        foreach ($shadowRoot->host->children as $child) {
            if ($child->tag === Node::TEXT || $child->isElement()) {
                $this->assigned[$child->attribute('slot') ?? ''][] = $child;
            }
        }
    }

    /** @return list<Node> */
    public function assignedTo(Node $slot): array
    {
        $name = $slot->attribute('name') ?? '';

        return ($this->slots[$name] ?? null) === $slot ? $this->assigned[$name] ?? [] : [];
    }

    public function slotFor(Node $child): ?Node
    {
        return $child->tag === Node::TEXT || $child->isElement() ? $this->slots[$child->attribute('slot') ?? ''] ?? null : null;
    }
}
