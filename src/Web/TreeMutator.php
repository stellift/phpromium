<?php

declare(strict_types=1);

namespace Phpromium\Web;

use Phpromium\Dom\Node;
use Phpromium\Js\Runtime\JsNull;
use Phpromium\Web\Elements\CustomElements;
use Phpromium\Web\Observers\MutationObservers;

final class TreeMutator
{
    /** @var array<int,Node> */
    private array $changedSlots = [];

    public function __construct(
        private readonly ScriptHost $host,
        private readonly CustomElements $customElements,
        private readonly MutationObservers $observers,
    ) {}

    public function insert(Node $parent, Node $child, ?Node $reference): void
    {
        $nodes = $child->tag === Node::FRAGMENT ? $child->children : [$child];
        if ($nodes === []) {
            return;
        }
        if ($child->parent !== null) {
            $reference = $reference === $child ? $child->sibling(1) : $reference;
            $this->remove($child);
        } elseif ($child->tag === Node::FRAGMENT && $this->observers->isActive()) {
            $this->observers->recordChildren($child, [], $nodes, null, null);
        }
        $previous = $reference === null ? array_last($parent->children) : $reference->sibling(-1);
        $parent->insertBefore($child, $reference);
        if ($this->observers->isActive()) {
            $this->observers->recordChildren($parent, $nodes, [], $previous, $reference);
        }
        $this->afterInsertion($parent, $nodes);
    }

    /** @param list<Node> $nodes */
    private function afterInsertion(Node $parent, array $nodes): void
    {
        if ($parent->shadowRoot !== null) {
            array_walk($nodes, $this->signalSlotOf(...));
        }
        if (!$this->host->isConnected($parent)) {
            return;
        }
        $this->host->markChanged();
        foreach ($nodes as $node) {
            $this->connect($node);
        }
    }

    public function connect(Node $root): void
    {
        if ($root->tag === Node::TEXT) {
            return;
        }
        foreach ($root->composedDescendants() as $node) {
            if ($node->tag === 'script') {
                $this->host->scripts->scheduleInserted($node);
            } elseif ($node->tag === 'slot') {
                $node->assignedNodes() === [] || $this->signalSlot($node);
            } elseif ($node->tag === 'iframe' || $node->tag === 'link') {
                $this->host->resources->start($node);
            }
            $this->customElements->connect($node);
        }
    }

    public function remove(Node $child): void
    {
        $parent = $child->parent;
        if ($parent === null) {
            return;
        }
        $wasConnected = $this->host->isConnected($parent);
        if ($parent->shadowRoot !== null) {
            $this->signalSlotOf($child);
        }
        [$previous, $next] = $this->observers->isActive() ? [$child->sibling(-1), $child->sibling(1)] : [null, null];
        $child->detach();
        if ($this->observers->isActive()) {
            $this->observers->recordChildren($parent, [], [$child], $previous, $next);
        }
        if ($wasConnected) {
            $this->host->markChanged();
            $this->customElements->disconnectTree($child);
        }
    }

    public function replaceChildren(Node $parent, ?Node $replacement): void
    {
        $removed = $parent->children;
        $added = match (true) {
            $replacement === null => [],
            $replacement->tag === Node::FRAGMENT => $replacement->children,
            default => [$replacement],
        };
        if ($removed === [] && $added === []) {
            return;
        }
        $replacement?->tag === Node::FRAGMENT || $replacement === null || $this->remove($replacement);
        $parent->removeChildren();
        $replacement === null || $parent->append($replacement);
        if ($this->observers->isActive()) {
            $this->observers->recordChildren($parent, $added, $removed, null, null);
        }
        if ($this->host->isConnected($parent)) {
            $this->host->markChanged();
            array_walk($removed, $this->customElements->disconnectTree(...));
        }
        $this->afterInsertion($parent, $added);
    }

    public function setAttribute(Node $node, string $name, ?string $value): void
    {
        $old = $node->attribute($name);
        if ($value === null && $old === null) {
            return;
        }
        if ($name === 'slot' && $node->parent?->shadowRoot !== null) {
            $this->signalSlotOf($node);
        }
        $value === null ? $node->removeAttribute($name) : $node->setAttribute($name, $value);
        if ($name === 'slot' && $node->parent?->shadowRoot !== null) {
            $this->signalSlotOf($node);
        }
        if ($this->observers->isActive()) {
            $this->observers->recordAttribute($node, $name, $old);
        }
        if ($old !== $value && $this->host->isConnected($node)) {
            $this->host->markChanged();
        }
        $this->customElements->attributeChanged($node, $name, $old, $value);
        $this->host->elementChanged($node, $name);
    }

    public function setText(Node $node, string $text): void
    {
        $old = $node->text;
        $node->text = $text;
        Node::$version++;
        if ($this->observers->isActive()) {
            $this->observers->recordText($node, $old);
        }
        if ($old !== $text && $this->host->isConnected($node)) {
            $this->host->markChanged();
        }
    }

    public function toText(mixed $value, bool $treatsNullAsEmpty = false): string
    {
        return $treatsNullAsEmpty && $value === JsNull::Null ? '' : $this->host->engine->conversions->toString($value);
    }

    private function signalSlotOf(Node $child): void
    {
        $slot = $child->assignedSlot();
        if ($slot !== null) {
            $this->signalSlot($slot);
        }
    }

    private function signalSlot(Node $slot): void
    {
        if ($this->changedSlots === []) {
            $this->host->engine->enqueueMicrotask($this->notifySlots(...));
        }
        $this->changedSlots[spl_object_id($slot)] = $slot;
    }

    private function notifySlots(): void
    {
        $slots = $this->changedSlots;
        $this->changedSlots = [];
        foreach ($slots as $slot) {
            $this->host->fire($slot, 'slotchange', ['bubbles' => true]);
        }
    }

    public function adopt(Node $node, ?Node $document): void
    {
        $this->remove($node);
        $previous = $node->ownerDocument;
        $node->ownerDocument = $document;
        if ($previous !== $document) {
            $this->customElements->adoptTree($node, $previous, $document);
        }
    }
}
